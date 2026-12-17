<?php

namespace App\Services\Settings\Data;

use App\Models\Setting;
use Carbon\CarbonInterface;

final readonly class SystemSettingsData
{
    public function __construct(
        public int $maxLobbyDevices,
        public int $kioskIdleTimeoutSeconds,
        public int $pinMaxFailedAttempts,
        public int $pinLockoutMinutes,
        public int $currentDeviceCount,
        public ?CarbonInterface $updatedAt,
        public ?string $updatedByName,
    ) {}

    public static function fromModel(Setting $setting, int $currentDeviceCount): self
    {
        return new self(
            maxLobbyDevices: (int) $setting->max_lobby_devices,
            kioskIdleTimeoutSeconds: (int) $setting->kiosk_idle_timeout_seconds,
            pinMaxFailedAttempts: (int) $setting->pin_max_failed_attempts,
            pinLockoutMinutes: (int) $setting->pin_lockout_minutes,
            currentDeviceCount: $currentDeviceCount,
            updatedAt: $setting->updated_at,
            updatedByName: $setting->updatedBy?->name,
        );
    }

    /**
     * @return array{
     *     max_lobby_devices: int,
     *     kiosk_idle_timeout_seconds: int,
     *     pin_max_failed_attempts: int,
     *     pin_lockout_minutes: int,
     *     current_device_count: int,
     *     updated_at: string|null,
     *     updated_by_name: string|null,
     * }
     */
    public function toArray(): array
    {
        return [
            'max_lobby_devices' => $this->maxLobbyDevices,
            'kiosk_idle_timeout_seconds' => $this->kioskIdleTimeoutSeconds,
            'pin_max_failed_attempts' => $this->pinMaxFailedAttempts,
            'pin_lockout_minutes' => $this->pinLockoutMinutes,
            'current_device_count' => $this->currentDeviceCount,
            'updated_at' => $this->updatedAt?->toIso8601String(),
            'updated_by_name' => $this->updatedByName,
        ];
    }
}
