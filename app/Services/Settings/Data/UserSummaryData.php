<?php

namespace App\Services\Settings\Data;

use App\Enums\RoleCode;
use App\Models\User;
use Carbon\CarbonInterface;

final readonly class UserSummaryData
{
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public ?RoleCode $roleCode,
        public bool $isActive,
        public bool $mustChangePassword,
        public bool $hasActiveSession,
        public ?string $lastLoginIp,
        public ?CarbonInterface $lastLoginAt,
        public ?CarbonInterface $createdAt,
        public ?string $createdByName,
        public ?string $deviceCode,
        public ?string $deviceName,
    ) {}

    public static function fromModel(User $user): self
    {
        $hasActiveSession = $user->getAttribute('has_active_session');

        return new self(
            id: (int) $user->getKey(),
            name: $user->name,
            email: $user->email,
            roleCode: $user->role?->code,
            isActive: (bool) $user->is_active,
            mustChangePassword: (bool) $user->must_change_password,
            hasActiveSession: is_bool($hasActiveSession)
                ? $hasActiveSession
                : $user->lobbyDevice?->active_session_id !== null,
            lastLoginIp: $user->last_login_ip,
            lastLoginAt: $user->last_login_at,
            createdAt: $user->created_at,
            createdByName: $user->creator?->name,
            deviceCode: $user->lobbyDevice?->device_code,
            deviceName: $user->lobbyDevice?->device_name,
        );
    }

    /**
     * @return array{
     *     id: int,
     *     name: string,
     *     email: string,
     *     role: array{code: string|null, label: string|null},
     *     is_active: bool,
     *     must_change_password: bool,
     *     has_active_session: bool,
     *     last_login_ip: string|null,
     *     last_login_at: string|null,
     *     created_at: string|null,
     *     created_by_name: string|null,
     *     device_code: string|null,
     *     device_name: string|null
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => [
                'code' => $this->roleCode?->value,
                'label' => $this->roleCode?->label(),
            ],
            'is_active' => $this->isActive,
            'must_change_password' => $this->mustChangePassword,
            'has_active_session' => $this->hasActiveSession,
            'last_login_ip' => $this->lastLoginIp,
            'last_login_at' => $this->lastLoginAt?->toIso8601String(),
            'created_at' => $this->createdAt?->toIso8601String(),
            'created_by_name' => $this->createdByName,
            'device_code' => $this->deviceCode,
            'device_name' => $this->deviceName,
        ];
    }
}
