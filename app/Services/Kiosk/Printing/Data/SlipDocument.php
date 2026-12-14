<?php

namespace App\Services\Kiosk\Printing\Data;

use App\Enums\TransactionType;
use Carbon\CarbonImmutable;

/**
 * The validated values printed on one deposit or withdrawal slip.
 *
 * Every value has already been sourced from the kiosk session, the matched
 * bank account, or the validated form request. The document is never built
 * from client supplied identity fields.
 */
final readonly class SlipDocument
{
    public function __construct(
        public string $ownerName,
        public string $accountNumber,
        public string $accountType,
        public TransactionType $transactionType,
        public CarbonImmutable $transactionDate,
        public int $amount,
        public string $terbilang,
        public ?string $phoneNumber = null,
        public ?string $sourceOfFunds = null,
        public ?string $remarks = null,
    ) {}
}
