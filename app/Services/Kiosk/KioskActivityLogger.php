<?php

declare(strict_types=1);

namespace App\Services\Kiosk;

use App\Http\Middleware\AssignRequestId;
use App\Models\ActivityLog;
use App\Models\LobbyDevice;
use App\Models\User;
use BackedEnum;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class KioskActivityLogger
{
    public function sessionStarted(Request $request, User $user, LobbyDevice $device): ActivityLog
    {
        return $this->record(
            request: $request,
            action: 'kiosk.session_started',
            actor: $user,
            device: $device,
            reason: null,
            description: 'Memulai sesi perangkat kios lobi.',
        );
    }

    public function rejectedActive(Request $request, User $user, LobbyDevice $device): ActivityLog
    {
        return $this->record(
            request: $request,
            action: 'kiosk.login_rejected_active',
            actor: $user,
            device: $device,
            reason: 'device_locked',
            description: 'Menolak login kios karena perangkat masih memiliki sesi aktif.',
        );
    }

    public function loginRejectedInactive(Request $request, User $user, ?LobbyDevice $device = null): ActivityLog
    {
        return $this->record(
            request: $request,
            action: 'kiosk.login_rejected_inactive',
            actor: $user,
            device: $device,
            reason: 'device_inactive',
            description: 'Menolak login kios karena perangkat tidak terdaftar atau tidak aktif.',
        );
    }

    public function sessionRevoked(
        Request $request,
        User $user,
        ?LobbyDevice $device,
        string $reason = 'session_mismatch',
    ): ActivityLog {
        return $this->record(
            request: $request,
            action: 'kiosk.session_revoked',
            actor: $user,
            device: $device,
            reason: $reason,
            description: 'Mencabut sesi perangkat kios karena kunci sesi tidak cocok atau perangkat dinonaktifkan.',
        );
    }

    public function exitAuthorized(Request $request, User $admin, LobbyDevice $device): ActivityLog
    {
        return $this->record(
            request: $request,
            action: 'kiosk.exit_authorized',
            actor: $admin,
            device: $device,
            reason: 'kiosk_exit_modal',
            description: 'Mengakhiri sesi kios melalui otorisasi admin.',
        );
    }

    public function exitRejected(
        Request $request,
        User $kioskUser,
        LobbyDevice $device,
        string $reason = 'invalid_credentials',
    ): ActivityLog {
        return $this->record(
            request: $request,
            action: 'kiosk.exit_rejected',
            actor: $kioskUser,
            device: $device,
            reason: $reason,
            description: 'Menolak percobaan keluar dari kios karena kredensial admin tidak valid.',
        );
    }

    private function record(
        Request $request,
        string $action,
        ?User $actor,
        ?LobbyDevice $device,
        ?string $reason,
        string $description,
    ): ActivityLog {
        $actorRole = $this->resolveRole($actor);

        $metadata = array_filter([
            'request_id'  => AssignRequestId::resolve($request),
            'role'        => $actorRole,
            'device_id'   => $device?->getKey(),
            'device_code' => $device?->device_code,
            'reason'      => $reason,
            'description' => $description,
        ], static fn(mixed $value): bool => $value !== null);

        return ActivityLog::query()->create([
            'user_id'     => $actor?->getKey(),
            'actor_role'  => $actorRole,
            'action'      => $action,
            'target_type' => 'lobby_device',
            'target_id'   => $device !== null ? (string) $device->getKey() : null,
            'ip_address'  => $request->ip(),
            'user_agent'  => Str::limit((string) $request->userAgent(), 512, ''),
            'metadata'    => $metadata,
        ]);
    }

    private function resolveRole(?User $user): ?string
    {
        if (! $user instanceof User) {
            return null;
        }

        $role = $user->getAttribute('role');

        if ($role instanceof BackedEnum) {
            return (string) $role->value;
        }

        return is_string($role) && $role !== '' ? $role : null;
    }
}
