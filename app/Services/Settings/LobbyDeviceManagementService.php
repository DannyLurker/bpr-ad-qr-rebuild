<?php

namespace App\Services\Settings;

use App\Enums\RoleCode;
use App\Enums\TerminationReason;
use App\Exceptions\MaxLobbyDevicesReachedException;
use App\Http\Middleware\AssignRequestId;
use App\Models\ActivityLog;
use App\Models\LobbyDevice;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Kiosk\KioskSessionService;
use App\Services\Settings\Data\LobbyDeviceData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

final class LobbyDeviceManagementService
{
    public function __construct(
        private readonly KioskSessionService $kioskSessionService,
    ) {}

    /**
     * @return array{current_device_count: int, max_lobby_devices: int, devices: list<LobbyDeviceData>}
     */
    public function list(): array
    {
        $setting = Setting::current();

        $devices = [];

        foreach (LobbyDevice::query()->with('user:id,email')->orderBy('device_code')->get() as $device) {
            $devices[] = LobbyDeviceData::fromModel($device);
        }

        return [
            'current_device_count' => count($devices),
            'max_lobby_devices' => (int) $setting->max_lobby_devices,
            'devices' => $devices,
        ];
    }

    /**
     * @param  array{device_code: string, device_name: string, location?: string|null, printer_ip?: string|null, is_active?: bool|string|int, email: string, password: string}  $values
     *
     * @throws MaxLobbyDevicesReachedException
     */
    public function create(Request $request, User $actor, array $values): LobbyDeviceData
    {
        Setting::current();

        return DB::transaction(function () use ($request, $actor, $values): LobbyDeviceData {
            $setting = Setting::query()->whereKey(1)->lockForUpdate()->firstOrFail();

            $currentCount = LobbyDevice::query()->count();

            if ($currentCount >= (int) $setting->max_lobby_devices) {
                throw new MaxLobbyDevicesReachedException('Jumlah perangkat kios telah mencapai batas maksimum.');
            }

            $role = Role::query()->where('code', RoleCode::LobbyDevice->value)->firstOrFail();

            $isActive = (bool) ($values['is_active'] ?? true);

            $user = User::query()->create([
                'role_id' => $role->id,
                'name' => $values['device_name'],
                'email' => $values['email'],
                'password' => $values['password'],
                'is_active' => $isActive,
                'must_change_password' => true,
            ]);

            $device = LobbyDevice::query()->create([
                'user_id' => $user->id,
                'device_code' => $values['device_code'],
                'device_name' => $values['device_name'],
                'location' => $values['location'] ?? null,
                'printer_ip' => $values['printer_ip'] ?? null,
                'is_active' => $isActive,
                'created_by' => $actor->id,
            ]);

            $this->writeActivity($request, $actor, $device, 'lobby_device.created', [
                'request_id' => AssignRequestId::resolve($request),
                'device_code' => $device->device_code,
                'device_name' => $device->device_name,
                'location' => $device->location,
                'printer_ip' => $device->printer_ip,
                'is_active' => $isActive,
                'user_email' => $user->email,
                'description' => 'Membuat perangkat kios baru beserta akun login kiosnya.',
            ]);

            $device->setRelation('user', $user);

            return LobbyDeviceData::fromModel($device);
        });
    }

    /**
     * @param  array{device_code: string, device_name: string, location?: string|null, printer_ip?: string|null, is_active: bool|string|int}  $values
     */
    public function update(Request $request, User $actor, LobbyDevice $device, array $values): LobbyDeviceData
    {
        return DB::transaction(function () use ($request, $actor, $device, $values): LobbyDeviceData {
            /** @var LobbyDevice $lockedDevice */
            $lockedDevice = LobbyDevice::query()->whereKey($device->getKey())->lockForUpdate()->firstOrFail();
            /** @var User $user */
            $user = User::query()->whereKey($lockedDevice->user_id)->lockForUpdate()->firstOrFail();

            $previous = [
                'device_code' => $lockedDevice->device_code,
                'device_name' => $lockedDevice->device_name,
                'location' => $lockedDevice->location,
                'printer_ip' => $lockedDevice->printer_ip,
                'is_active' => (bool) $lockedDevice->is_active,
            ];

            $newValues = [
                'device_code' => $values['device_code'],
                'device_name' => $values['device_name'],
                'location' => $values['location'] ?? null,
                'printer_ip' => $values['printer_ip'] ?? null,
                'is_active' => (bool) $values['is_active'],
            ];

            $wasActive = (bool) $lockedDevice->is_active;
            $deactivating = $wasActive && $newValues['is_active'] === false;
            $sessionIdToDestroy = $lockedDevice->active_session_id;

            $lockedDevice->forceFill($newValues)->save();

            $user->forceFill([
                'name' => $newValues['device_name'],
                'is_active' => $newValues['is_active'],
            ])->save();

            $sessionEnded = false;

            if ($deactivating) {
                $closedSession = $this->kioskSessionService->end(
                    $lockedDevice,
                    TerminationReason::RemoteAdmin,
                    $actor,
                );
                $sessionEnded = $closedSession !== null;
                $lockedDevice->refresh();
            }

            $this->writeActivity($request, $actor, $lockedDevice, 'lobby_device.updated', [
                'request_id' => AssignRequestId::resolve($request),
                'device_code' => $newValues['device_code'],
                'previous' => $previous,
                'new' => $newValues,
                'session_ended' => $sessionEnded,
                'description' => 'Memperbarui perangkat kios.',
            ]);

            if ($deactivating) {
                $this->destroyLaravelSession($sessionIdToDestroy);
            }

            $lockedDevice->setRelation('user', $user);

            return LobbyDeviceData::fromModel($lockedDevice);
        });
    }

    public function destroy(Request $request, User $actor, LobbyDevice $device): void
    {
        DB::transaction(function () use ($request, $actor, $device): void {
            /** @var LobbyDevice $lockedDevice */
            $lockedDevice = LobbyDevice::query()->whereKey($device->getKey())->lockForUpdate()->firstOrFail();
            /** @var User $user */
            $user = User::query()->whereKey($lockedDevice->user_id)->lockForUpdate()->firstOrFail();

            $sessionIdToDestroy = $lockedDevice->active_session_id;
            $deviceCode = $lockedDevice->device_code;
            $userEmail = $user->email;

            $closedSession = $this->kioskSessionService->end(
                $lockedDevice,
                TerminationReason::RemoteAdmin,
                $actor,
            );
            $sessionEnded = $closedSession !== null;
            $lockedDevice->refresh();

            $user->forceFill(['is_active' => false])->save();
            $user->delete();

            $lockedDevice->forceFill(['is_active' => false])->save();
            $lockedDevice->delete();

            $this->writeActivity($request, $actor, $lockedDevice, 'lobby_device.deleted', [
                'request_id' => AssignRequestId::resolve($request),
                'device_code' => $deviceCode,
                'user_email' => $userEmail,
                'session_ended' => $sessionEnded,
                'description' => 'Menghapus perangkat kios beserta akun login kiosnya.',
            ]);

            $this->destroyLaravelSession($sessionIdToDestroy);
        });
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function writeActivity(Request $request, User $actor, LobbyDevice $device, string $action, array $metadata): void
    {
        ActivityLog::query()->create([
            'actor_user_id' => $actor->id,
            'actor_role_id' => $actor->role_id,
            'lobby_device_id' => $device->id,
            'action' => $action,
            'target_type' => 'lobby_device',
            'target_id' => (string) $device->id,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 512),
            'metadata' => $metadata,
        ]);
    }

    private function destroyLaravelSession(?string $sessionId): void
    {
        if ($sessionId !== null && $sessionId !== '') {
            Session::getHandler()->destroy($sessionId);
        }
    }
}
