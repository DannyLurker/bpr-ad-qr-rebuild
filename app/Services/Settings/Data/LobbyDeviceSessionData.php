<?php

namespace App\Services\Settings\Data;

use App\Models\LobbyDeviceSession;
use Carbon\CarbonInterface;

final readonly class LobbyDeviceSessionData
{
    public function __construct(
        public int $id,
        public int $lobbyDeviceId,
        public ?string $deviceCode,
        public ?string $deviceName,
        public ?string $location,
        public ?string $accountEmail,
        public string $ipAddress,
        public ?string $userAgent,
        public ?CarbonInterface $startedAt,
        public ?CarbonInterface $lastActivityAt,
        public ?CarbonInterface $endedAt,
        public ?string $terminationReason,
        public ?string $terminationReasonLabel,
        public ?string $terminatedByName,
    ) {}

    public static function fromModel(LobbyDeviceSession $session): self
    {
        return new self(
            id: (int) $session->id,
            lobbyDeviceId: (int) $session->lobby_device_id,
            deviceCode: $session->lobbyDevice?->device_code,
            deviceName: $session->lobbyDevice?->device_name,
            location: $session->lobbyDevice?->location,
            accountEmail: $session->user?->email,
            ipAddress: $session->ip_address,
            userAgent: $session->user_agent,
            startedAt: $session->started_at,
            lastActivityAt: $session->last_activity_at,
            endedAt: $session->ended_at,
            terminationReason: $session->termination_reason?->value,
            terminationReasonLabel: $session->termination_reason?->label(),
            terminatedByName: $session->terminatedBy?->name,
        );
    }

    /**
     * @return array{
     *     id: int,
     *     lobby_device_id: int,
     *     device_code: string|null,
     *     device_name: string|null,
     *     location: string|null,
     *     account_email: string|null,
     *     ip_address: string,
     *     user_agent: string|null,
     *     started_at: string|null,
     *     last_activity_at: string|null,
     *     ended_at: string|null,
     *     termination_reason: string|null,
     *     termination_reason_label: string|null,
     *     terminated_by_name: string|null,
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'lobby_device_id' => $this->lobbyDeviceId,
            'device_code' => $this->deviceCode,
            'device_name' => $this->deviceName,
            'location' => $this->location,
            'account_email' => $this->accountEmail,
            'ip_address' => $this->ipAddress,
            'user_agent' => $this->userAgent,
            'started_at' => $this->startedAt?->toIso8601String(),
            'last_activity_at' => $this->lastActivityAt?->toIso8601String(),
            'ended_at' => $this->endedAt?->toIso8601String(),
            'termination_reason' => $this->terminationReason,
            'termination_reason_label' => $this->terminationReasonLabel,
            'terminated_by_name' => $this->terminatedByName,
        ];
    }
}
