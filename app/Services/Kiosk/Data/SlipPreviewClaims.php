<?php

namespace App\Services\Kiosk\Data;

use App\Enums\KioskEntryMode;
use App\Enums\TransactionType;

/**
 * The verified claims carried by a short lived slip preview token.
 *
 * Person identifying values are kept as keyed hashes, so the token can bind
 * the reviewed slip without exposing a CIF, owner name, account number, phone,
 * source, or remarks to the browser.
 */
final readonly class SlipPreviewClaims
{
    public function __construct(
        public KioskEntryMode $entryMode,
        public TransactionType $transactionType,
        public string $idempotencyKeyHash,
        public string $accountNumberHash,
        public string $ownerNameHash,
        public string $accountTypeHash,
        public string $transactionDate,
        public int $amount,
        public ?string $phoneNumberHash,
        public ?string $sourceOfFundsHash,
        public ?string $remarksHash,
        public int $expiresAt,
    ) {}
}
