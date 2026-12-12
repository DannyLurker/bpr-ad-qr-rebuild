<?php

namespace App\Services\Kiosk\Data;

use App\Enums\PinChangeOutcome;

/**
 * Outcome of a forced kiosk PIN change attempt.
 */
final readonly class PinChangeResult
{
    /**
     * @param  array<string, list<string>>  $errors
     */
    private function __construct(
        public PinChangeOutcome $outcome,
        public array $errors = [],
    ) {}

    public static function changed(): self
    {
        return new self(outcome: PinChangeOutcome::Changed);
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    public static function invalid(array $errors): self
    {
        return new self(
            outcome: PinChangeOutcome::Invalid,
            errors: $errors,
        );
    }

    public static function stale(): self
    {
        return new self(outcome: PinChangeOutcome::Stale);
    }
}
