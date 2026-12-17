<?php

namespace App\Services\Settings\Data;

use App\Models\LobbyDevice;
use Carbon\CarbonInterface;

final readonly class LobbyDeviceData
{
    public function __construct(
        public int $id,
        public int $userId,
        public string $deviceCode,
        public string $deviceName,
        public ?string $location,
        public ?string $printerIp,
        public bool $isActive,
        public bool $hasActiveSession,
        public ?string $lastIpAddress,
        public ?CarbonInterface $lastSeenAt,
        public ?string $userEmail,
        public ?CarbonInterface $createdAt,
    ) {}

    public static function fromModel(LobbyDevice $device): self
    {
        return new self(
            id: (int) $device->id,
            userId: (int) $device->user_id,
            deviceCode: $device->device_code,
            deviceName: $device->device_name,
            location: $device->location,
            printerIp: $device->printer_ip,
            isActive: (bool) $device->is_active,
            hasActiveSession: $device->active_session_id !== null,
            lastIpAddress: $device->last_ip_address,
            lastSeenAt: $device->last_seen_at,
            userEmail: $device->user?->email,
            createdAt: $device->created_at,
        );
    }

    /**
     * @return array{
     *     id: int,
     *     user_id: int,
     *     device_code: string,
     *     device_name: string,
     *     location: string|null,
     *     printer_ip: string|null,
     *     is_active: bool,
     *     has_active_session: bool,
     *     last_ip_address: string|null,
     *     last_seen_at: string|null,
     *     user_email: string|null,
     *     created_at: string|null,
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->userId,
            'device_code' => $this->deviceCode,
            'device_name' => $this->deviceName,
            'location' => $this->location,
            'printer_ip' => $this->printerIp,
            'is_active' => $this->isActive,
            'has_active_session' => $this->hasActiveSession,
            'last_ip_address' => $this->lastIpAddress,
            'last_seen_at' => $this->lastSeenAt?->toIso8601String(),
            'user_email' => $this->userEmail,
            'created_at' => $this->createdAt?->toIso8601String(),
        ];
    }
}
