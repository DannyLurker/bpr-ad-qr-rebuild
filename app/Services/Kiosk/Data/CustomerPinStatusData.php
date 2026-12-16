<?php

namespace App\Services\Kiosk\Data;

use App\Enums\CustomerPinStatus;
use App\Models\CustomerPin;
use Carbon\CarbonInterface;

final readonly class CustomerPinStatusData
{
    public function __construct(
        public string $cif,
        public bool $exists,
        public CustomerPinStatus $status,
        public bool $mustChangePin,
        public int $failedAttempts,
        public int $maxFailedAttempts,
        public ?CarbonInterface $lockedUntil,
        public ?CarbonInterface $pinChangedAt,
        public ?CarbonInterface $lastResetAt,
        public ?string $lastResetByName,
    ) {}

    public static function notProvisioned(string $cif, int $maxFailedAttempts): self
    {
        return new self(
            cif: $cif,
            exists: false,
            status: CustomerPinStatus::NotProvisioned,
            mustChangePin: false,
            failedAttempts: 0,
            maxFailedAttempts: $maxFailedAttempts,
            lockedUntil: null,
            pinChangedAt: null,
            lastResetAt: null,
            lastResetByName: null,
        );
    }

    public static function fromModel(CustomerPin $customerPin, int $maxFailedAttempts): self
    {
        return new self(
            cif: $customerPin->cif,
            exists: true,
            status: self::resolveStatus($customerPin),
            mustChangePin: (bool) $customerPin->must_change_pin,
            failedAttempts: (int) $customerPin->failed_attempts,
            maxFailedAttempts: $maxFailedAttempts,
            lockedUntil: $customerPin->locked_until,
            pinChangedAt: $customerPin->pin_changed_at,
            lastResetAt: $customerPin->last_reset_at,
            lastResetByName: $customerPin->lastResetBy?->name,
        );
    }

    public static function resolveStatus(CustomerPin $customerPin): CustomerPinStatus
    {
        if ($customerPin->locked_until !== null && $customerPin->locked_until->isFuture()) {
            return CustomerPinStatus::Locked;
        }

        if ($customerPin->must_change_pin) {
            return CustomerPinStatus::TempPin;
        }

        return CustomerPinStatus::Active;
    }

    /**
     * @return array{
     *     cif: string,
     *     exists: bool,
     *     status: string,
     *     must_change_pin: bool,
     *     failed_attempts: int,
     *     max_failed_attempts: int,
     *     locked_until: string|null,
     *     pin_changed_at: string|null,
     *     last_reset_at: string|null,
     *     last_reset_by_name: string|null,
     * }
     */
    public function toArray(): array
    {
        return [
            'cif' => $this->cif,
            'exists' => $this->exists,
            'status' => $this->status->value,
            'must_change_pin' => $this->mustChangePin,
            'failed_attempts' => $this->failedAttempts,
            'max_failed_attempts' => $this->maxFailedAttempts,
            'locked_until' => $this->lockedUntil?->toIso8601String(),
            'pin_changed_at' => $this->pinChangedAt?->toIso8601String(),
            'last_reset_at' => $this->lastResetAt?->toIso8601String(),
            'last_reset_by_name' => $this->lastResetByName,
        ];
    }
}
