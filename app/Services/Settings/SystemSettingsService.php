<?php

namespace App\Services\Settings;

use App\Http\Middleware\AssignRequestId;
use App\Models\ActivityLog;
use App\Models\LobbyDevice;
use App\Models\Setting;
use App\Models\User;
use App\Services\Settings\Data\SystemSettingsData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SystemSettingsService
{
    public function show(): SystemSettingsData
    {
        $setting = Setting::current();
        $setting->loadMissing('updatedBy');

        return SystemSettingsData::fromModel($setting, $this->currentDeviceCount());
    }

    /**
     * @param  array{max_lobby_devices: int|string, kiosk_idle_timeout_seconds: int|string, pin_max_failed_attempts: int|string, pin_lockout_minutes: int|string}  $values
     */
    public function update(Request $request, User $actor, array $values): SystemSettingsData
    {
        return DB::transaction(function () use ($request, $actor, $values): SystemSettingsData {
            $setting = Setting::query()->whereKey(1)->lockForUpdate()->firstOrFail();

            $previous = [
                'max_lobby_devices' => (int) $setting->max_lobby_devices,
                'kiosk_idle_timeout_seconds' => (int) $setting->kiosk_idle_timeout_seconds,
                'pin_max_failed_attempts' => (int) $setting->pin_max_failed_attempts,
                'pin_lockout_minutes' => (int) $setting->pin_lockout_minutes,
            ];

            $newValues = [
                'max_lobby_devices' => (int) $values['max_lobby_devices'],
                'kiosk_idle_timeout_seconds' => (int) $values['kiosk_idle_timeout_seconds'],
                'pin_max_failed_attempts' => (int) $values['pin_max_failed_attempts'],
                'pin_lockout_minutes' => (int) $values['pin_lockout_minutes'],
            ];

            $setting->forceFill([
                ...$newValues,
                'updated_by' => $actor->id,
            ])->save();

            ActivityLog::query()->create([
                'actor_user_id' => $actor->id,
                'actor_role_id' => $actor->role_id,
                'lobby_device_id' => null,
                'action' => 'settings.updated',
                'target_type' => 'settings',
                'target_id' => '1',
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 512),
                'metadata' => [
                    'request_id' => AssignRequestId::resolve($request),
                    'previous' => $previous,
                    'new' => $newValues,
                    'description' => 'Memperbarui pengaturan sistem kios.',
                ],
            ]);

            $setting->setRelation('updatedBy', $actor);

            return SystemSettingsData::fromModel($setting, $this->currentDeviceCount());
        });
    }

    private function currentDeviceCount(): int
    {
        return LobbyDevice::query()->count();
    }
}
