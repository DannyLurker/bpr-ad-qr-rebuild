<?php

namespace App\Services\Kiosk\Data;

use App\Enums\KioskCustomerStage;
use App\Enums\PinVerificationOutcome;
use Carbon\CarbonImmutable;

/**
 * Outcome of a single kiosk PIN verification attempt.
 */
final readonly class PinVerificationResult
{
    private function __construct(
        public PinVerificationOutcome $outcome,
        public ?KioskCustomerStage $stage = null,
        public ?string $via = null,
        public ?int $remainingAttempts = null,
        public ?int $lockMinutes = null,
        public ?CarbonImmutable $lockedUntil = null,
    ) {}

    public static function verified(KioskCustomerStage $stage, string $via): self
    {
        return new self(
            outcome: PinVerificationOutcome::Verified,
            stage: $stage,
            via: $via,
        );
    }

    public static function wrongPin(int $remainingAttempts): self
    {
        return new self(
            outcome: PinVerificationOutcome::WrongPin,
            remainingAttempts: $remainingAttempts,
        );
    }

    public static function locked(int $lockMinutes, CarbonImmutable $lockedUntil): self
    {
        return new self(
            outcome: PinVerificationOutcome::Locked,
            lockMinutes: $lockMinutes,
            lockedUntil: $lockedUntil,
        );
    }
}
