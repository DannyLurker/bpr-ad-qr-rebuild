<?php

namespace App\Services\Kiosk\Data;

use App\Enums\KioskCustomerStage;
use App\Enums\KioskEntryMode;
use App\Enums\TransactionType;

/**
 * The session backed customer state for one kiosk journey.
 *
 * The state stores no balance, PIN, hash, full name, token code, or balance source.
 */
final readonly class KioskCustomerState
{
    public function __construct(
        public string $cif,
        public KioskEntryMode $entryMode,
        public KioskCustomerStage $stage,
        public ?string $maskedName,
        public ?int $accountCount,
        public ?string $matchedAccount,
        public ?TransactionType $transactionType,
        public int $lastActivityAt,
    ) {}

    /**
     * Rebuild a state from the session payload, returning null for any malformed shape.
     *
     * @param  array<mixed, mixed>  $payload
     */
    public static function fromArray(array $payload): ?self
    {
        $cif = $payload['cif'] ?? null;
        $entryMode = $payload['entry_mode'] ?? null;
        $stage = $payload['stage'] ?? null;
        $maskedName = $payload['masked_name'] ?? null;
        $accountCount = $payload['account_count'] ?? null;
        $matchedAccount = $payload['matched_account'] ?? null;
        $transactionType = $payload['transaction_type'] ?? null;
        $lastActivityAt = $payload['last_activity_at'] ?? null;

        if (! is_string($cif) || trim($cif) === '') {
            return null;
        }

        $resolvedEntryMode = is_string($entryMode) ? KioskEntryMode::tryFrom($entryMode) : null;
        $resolvedStage = is_string($stage) ? KioskCustomerStage::tryFrom($stage) : null;

        if (! $resolvedEntryMode instanceof KioskEntryMode || ! $resolvedStage instanceof KioskCustomerStage) {
            return null;
        }

        if ($maskedName !== null && ! is_string($maskedName)) {
            return null;
        }

        if ($accountCount !== null && (! is_int($accountCount) || $accountCount < 0)) {
            return null;
        }

        if ($matchedAccount !== null && (! is_string($matchedAccount) || trim($matchedAccount) === '')) {
            return null;
        }

        $resolvedTransactionType = null;

        if ($transactionType !== null) {
            $resolvedTransactionType = is_string($transactionType)
                ? TransactionType::tryFrom($transactionType)
                : null;

            if (! $resolvedTransactionType instanceof TransactionType) {
                return null;
            }
        }

        if (! is_int($lastActivityAt) || $lastActivityAt <= 0) {
            return null;
        }

        return new self(
            cif: trim($cif),
            entryMode: $resolvedEntryMode,
            stage: $resolvedStage,
            maskedName: $maskedName,
            accountCount: $accountCount,
            matchedAccount: $matchedAccount,
            transactionType: $resolvedTransactionType,
            lastActivityAt: $lastActivityAt,
        );
    }

    /**
     * Serialize the exact eight session keys, including null values.
     *
     * @return array{
     *     cif: string,
     *     entry_mode: string,
     *     stage: string,
     *     masked_name: string|null,
     *     account_count: int|null,
     *     matched_account: string|null,
     *     transaction_type: string|null,
     *     last_activity_at: int,
     * }
     */
    public function toArray(): array
    {
        return [
            'cif' => $this->cif,
            'entry_mode' => $this->entryMode->value,
            'stage' => $this->stage->value,
            'masked_name' => $this->maskedName,
            'account_count' => $this->accountCount,
            'matched_account' => $this->matchedAccount,
            'transaction_type' => $this->transactionType?->value,
            'last_activity_at' => $this->lastActivityAt,
        ];
    }

    /**
     * Return the wire step for the stored stage.
     */
    public function step(): string
    {
        return $this->stage->step();
    }

    /**
     * Return a copy with a new activity timestamp.
     */
    public function touch(int $timestamp): self
    {
        return new self(
            cif: $this->cif,
            entryMode: $this->entryMode,
            stage: $this->stage,
            maskedName: $this->maskedName,
            accountCount: $this->accountCount,
            matchedAccount: $this->matchedAccount,
            transactionType: $this->transactionType,
            lastActivityAt: $timestamp,
        );
    }

    /**
     * Return a copy with a new customer journey stage and activity timestamp.
     */
    public function withStage(KioskCustomerStage $stage, int $timestamp): self
    {
        return new self(
            cif: $this->cif,
            entryMode: $this->entryMode,
            stage: $stage,
            maskedName: $this->maskedName,
            accountCount: $this->accountCount,
            matchedAccount: $this->matchedAccount,
            transactionType: $this->transactionType,
            lastActivityAt: $timestamp,
        );
    }
}
