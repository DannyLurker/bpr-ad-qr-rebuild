<?php

namespace App\Services\Kiosk;

use App\Enums\KioskEntryMode;
use App\Enums\TransactionType;
use App\Models\User;
use App\Services\Kiosk\Data\KioskCustomerState;
use App\Services\MasterData\MasterDataLookupService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Builds the server reviewed slip preview for one kiosk customer.
 *
 * The preview reads the transaction type from session state, revalidates the
 * account against the bank response, computes the Indonesian amount words, and
 * returns a signed short lived token. It writes no transaction log and never
 * contacts the printer.
 */
final class SlipPreviewService
{
    public function __construct(
        private readonly MasterDataLookupService $lookupService,
        private readonly KioskCustomerSession $customerSession,
        private readonly TerbilangConverter $terbilang,
        private readonly SlipPreviewTokenService $tokens,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     *
     * @throws HttpException
     * @throws ValidationException
     */
    public function preview(
        Request $request,
        User $actor,
        KioskCustomerState $state,
        array $validated,
    ): array {
        $transactionType = $this->resolveTransactionType($state);
        $account = $this->resolveAccount($actor, $state, $validated);
        $amount = (int) $validated['amount'];

        if ($transactionType === TransactionType::Withdrawal) {
            $this->lookupService->assertKioskSlipWithdrawalWithinBalance($actor, $state->cif, $account['norek'], $amount);
        }
        $transactionDate = now()->timezone('Asia/Jakarta')->toDateString();
        $phoneNumber = $this->requiredString($validated['initiator_phone_number'] ?? null);
        $sourceOfFunds = $transactionType === TransactionType::Deposit
            ? $this->nullableString($validated['source_of_funds'] ?? null)
            : null;
        $remarks = $this->nullableString($validated['remarks'] ?? null);
        $idempotencyKey = (string) Str::uuid();
        $lastActivityAt = now()->getTimestamp();
        $idleTimeoutSeconds = $this->customerSession->idleTimeoutSeconds();
        $expiresAt = $lastActivityAt + $idleTimeoutSeconds;

        $previewToken = $this->tokens->issue(
            request: $request,
            state: $state,
            transactionType: $transactionType,
            idempotencyKey: $idempotencyKey,
            accountNumber: $account['norek'],
            ownerName: $account['owner_name'],
            accountType: $account['produk_label'],
            transactionDate: $transactionDate,
            amount: $amount,
            phoneNumber: $phoneNumber,
            sourceOfFunds: $sourceOfFunds,
            remarks: $remarks,
            expiresAt: $expiresAt,
        );

        $this->customerSession->write($request, $state->touch($lastActivityAt));

        return [
            'step' => 'slip_review',
            'owner_name' => $account['owner_name'],
            'account_number' => $account['norek'],
            'account_type' => $account['produk_label'],
            'transaction_type' => $transactionType->value,
            'transaction_date' => $transactionDate,
            'amount' => $amount,
            'terbilang' => $this->terbilang->toRupiah($amount),
            'phone_number' => $phoneNumber,
            'source_of_funds' => $sourceOfFunds,
            'remarks' => $remarks,
            'idempotency_key' => $idempotencyKey,
            'preview_token' => $previewToken,
            'last_activity_at' => $lastActivityAt,
            'idle_timeout_seconds' => $idleTimeoutSeconds,
        ];
    }

    /**
     * @throws HttpException
     */
    private function resolveTransactionType(KioskCustomerState $state): TransactionType
    {
        if ($state->entryMode === KioskEntryMode::AccountNumber) {
            if ($state->transactionType === TransactionType::Withdrawal) {
                throw new HttpException(409, 'Rekening tanpa QR hanya dapat digunakan untuk setoran.');
            }

            return TransactionType::Deposit;
        }

        if (! $state->transactionType instanceof TransactionType) {
            throw new HttpException(409, 'Pilih jenis transaksi terlebih dahulu.');
        }

        return $state->transactionType;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{owner_name: string, norek: string, produk: string, produk_label: string}
     *
     * @throws HttpException
     * @throws ValidationException
     */
    private function resolveAccount(User $actor, KioskCustomerState $state, array $validated): array
    {
        if ($state->entryMode === KioskEntryMode::AccountNumber) {
            $accountNumber = $state->matchedAccount;

            if ($accountNumber === null) {
                throw new HttpException(409, 'Rekening tujuan setoran tidak ditemukan pada sesi ini.');
            }

            return $this->lookupService->resolveKioskSlipDepositByAccountNumber($actor, $accountNumber);
        }

        $accountNumber = $this->nullableString($validated['account_number'] ?? null);

        if ($accountNumber === null) {
            throw ValidationException::withMessages([
                'account_number' => 'Pilih rekening yang akan digunakan.',
            ]);
        }

        return $this->lookupService->resolveKioskSlipAccountByCif($actor, $state->cif, $accountNumber);
    }

    private function nullableString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function requiredString(mixed $value): string
    {
        if (! is_string($value) || trim($value) === '') {
            throw ValidationException::withMessages([
                'initiator_phone_number' => 'Nomor telepon inisiator wajib diisi.',
            ]);
        }

        return trim($value);
    }
}
