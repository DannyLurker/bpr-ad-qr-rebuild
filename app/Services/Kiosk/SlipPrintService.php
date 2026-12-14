<?php

namespace App\Services\Kiosk;

use App\Enums\ApiErrorCode;
use App\Enums\KioskCustomerStage;
use App\Enums\KioskEntryMode;
use App\Enums\PrinterResultCode;
use App\Enums\TransactionType;
use App\Http\Middleware\AssignRequestId;
use App\Models\ActivityLog;
use App\Models\LobbyDevice;
use App\Models\TransactionLog;
use App\Models\User;
use App\Services\Kiosk\Data\KioskCustomerState;
use App\Services\Kiosk\Data\SlipPreviewClaims;
use App\Services\Kiosk\Data\SlipPrintResult;
use App\Services\Kiosk\Printing\Data\PrinterResult;
use App\Services\Kiosk\Printing\Data\SlipDocument;
use App\Services\Kiosk\Printing\Exceptions\PrinterNotConfiguredException;
use App\Services\Kiosk\Printing\PrinterAddressResolver;
use App\Services\Kiosk\Printing\ReceiptPrinterInterface;
use App\Services\MasterData\MasterDataLookupService;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Revalidates and submits one reviewed slip to the configured thermal printer.
 */
final class SlipPrintService
{
    /**
     * The per key send lock outlives the worst case print duration: the
     * connector allows five seconds per write and a stalling printer can
     * stretch the payload across many slow writes, so 30 seconds was not
     * enough. The lock is released as soon as the send finishes, and a
     * deliberate retry always uses a fresh preview and key, so the longer
     * ceiling only ever blocks a duplicate of the same in flight send.
     */
    private const PRINT_LOCK_SECONDS = 300;

    public function __construct(
        private readonly MasterDataLookupService $lookupService,
        private readonly SlipPreviewTokenService $tokens,
        private readonly TerbilangConverter $terbilang,
        private readonly PrinterAddressResolver $addressResolver,
        private readonly ReceiptPrinterInterface $printer,
        private readonly KioskSessionService $kioskSessions,
        private readonly KioskCustomerSession $customerSession,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public function print(
        Request $request,
        User $actor,
        KioskCustomerState $state,
        array $validated,
    ): SlipPrintResult {
        $transactionType = $this->resolveTransactionType($state);
        $amount = (int) $validated['amount'];
        $phoneNumber = $this->requiredString($validated['initiator_phone_number'] ?? null);
        $sourceOfFunds = $transactionType === TransactionType::Deposit
            ? $this->nullableString($validated['source_of_funds'] ?? null)
            : null;
        $remarks = $this->nullableString($validated['remarks'] ?? null);
        $previewToken = (string) $validated['preview_token'];
        $idempotencyKey = (string) $validated['idempotency_key'];
        $claims = $this->tokens->verify($request, $state, $previewToken);

        if (! $claims instanceof SlipPreviewClaims) {
            return $this->previewConflict();
        }

        $transactionDate = CarbonImmutable::createFromFormat('!Y-m-d', $claims->transactionDate, 'Asia/Jakarta');

        if (
            ! $transactionDate instanceof CarbonImmutable
            || $claims->transactionDate !== now()->timezone('Asia/Jakarta')->toDateString()
            || $claims->entryMode !== $state->entryMode
            || $claims->transactionType !== $transactionType
            || ! hash_equals($claims->idempotencyKeyHash, $this->tokens->hash($idempotencyKey))
            || $claims->amount !== $amount
            || ! hash_equals($claims->phoneNumberHash, $this->tokens->hash($phoneNumber))
            || ! $this->matchesNullableHash($claims->sourceOfFundsHash, $sourceOfFunds)
            || ! $this->matchesNullableHash($claims->remarksHash, $remarks)
        ) {
            return $this->previewConflict();
        }

        $account = $this->resolveAccount($actor, $state, $validated);

        if (
            ! hash_equals($claims->accountNumberHash, $this->tokens->hash($account['norek']))
            || ! hash_equals($claims->ownerNameHash, $this->tokens->hash($account['owner_name']))
            || ! hash_equals($claims->accountTypeHash, $this->tokens->hash($account['produk_label']))
        ) {
            return $this->previewConflict();
        }

        if ($state->stage === KioskCustomerStage::SlipPrinted) {
            $existing = TransactionLog::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if (! $existing instanceof TransactionLog) {
                return $this->previewConflict();
            }

            return $this->existingResult($request, $state, $existing);
        }

        if ($transactionType === TransactionType::Withdrawal) {
            $this->lookupService->assertKioskSlipWithdrawalWithinBalance($actor, $state->cif, $account['norek'], $amount);
        }

        $device = $actor->lobbyDevice;

        if (! $device instanceof LobbyDevice) {
            return SlipPrintResult::failure(
                ApiErrorCode::Forbidden,
                403,
                ApiErrorCode::Forbidden->defaultMessage(),
            );
        }

        $lobbySession = $this->kioskSessions->current($device, $request->session()->getId());

        if ($lobbySession === null) {
            return SlipPrintResult::failure(
                ApiErrorCode::Conflict,
                409,
                'Sesi perangkat kios sudah berakhir. Silakan masuk kembali.',
            );
        }

        // One in flight send per idempotency key. The transaction row is
        // written only after the printer accepts the payload, so the lock
        // is the duplicate guard while the send is unresolved.
        $lock = Cache::lock('kiosk-slip-print:'.$idempotencyKey, self::PRINT_LOCK_SECONDS);

        try {
            $acquired = $lock->get();
        } catch (Throwable) {
            $acquired = false;
        }

        if (! $acquired) {
            return SlipPrintResult::failure(
                ApiErrorCode::Conflict,
                409,
                'Permintaan cetak masih diproses. Periksa printer sebelum mencoba kembali.',
                ['retry_requires_new_preview' => true],
            );
        }

        try {
            try {
                $address = $this->addressResolver->resolve($device);
            } catch (PrinterNotConfiguredException) {
                $this->recordActivity(
                    $request,
                    $actor,
                    $device,
                    null,
                    'kiosk.slip_print_failed',
                    'not_configured',
                );

                $this->customerSession->write($request, $state->touch(now()->getTimestamp()));

                return $this->printerFailure(503, 'not_configured', false);
            }

            $document = new SlipDocument(
                ownerName: $account['owner_name'],
                accountNumber: $account['norek'],
                accountType: $account['produk_label'],
                transactionType: $transactionType,
                transactionDate: $transactionDate,
                amount: $amount,
                terbilang: $this->terbilang->toRupiah($amount),
                phoneNumber: $phoneNumber,
                sourceOfFunds: $sourceOfFunds,
                remarks: $remarks,
            );

            $printerResult = $this->printer->print($address, $document);

            if (! $printerResult->isAccepted()) {
                $this->recordActivity(
                    $request,
                    $actor,
                    $device,
                    null,
                    'kiosk.slip_print_failed',
                    $printerResult->code->value,
                    $printerResult->uncertain,
                );

                $this->customerSession->write($request, $state->touch(now()->getTimestamp()));

                return $this->printerFailure(
                    $this->statusFor($printerResult),
                    $printerResult->code->value,
                    $printerResult->uncertain,
                );
            }

            try {
                $transaction = DB::transaction(function () use ($request, $actor, $device, $lobbySession, $state, $account, $transactionType, $transactionDate, $amount, $phoneNumber, $sourceOfFunds, $remarks, $idempotencyKey): TransactionLog {
                    $transaction = TransactionLog::query()->create([
                        'idempotency_key' => $idempotencyKey,
                        'lobby_device_id' => $device->getKey(),
                        'lobby_session_id' => $lobbySession->getKey(),
                        'account_owner_name' => $account['owner_name'],
                        'initiator_phone_number' => $phoneNumber,
                        'cif' => $state->cif,
                        'transaction_type' => $transactionType,
                        'transaction_date' => $transactionDate,
                        'account_number' => $account['norek'],
                        'account_type' => $account['produk_label'],
                        'source_of_funds' => $sourceOfFunds,
                        'amount' => $amount,
                        'remarks' => $remarks,
                    ]);

                    $this->recordActivity($request, $actor, $device, $transaction, 'kiosk.slip_print_started', 'started');
                    $this->recordActivity($request, $actor, $device, $transaction, 'kiosk.slip_print_accepted', PrinterResultCode::WriteAccepted->value);

                    return $transaction;
                });
            } catch (UniqueConstraintViolationException) {
                $existing = TransactionLog::query()
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if (! $existing instanceof TransactionLog) {
                    throw new \LogicException('The idempotency key conflicted without an existing slip submission.');
                }

                return $this->existingResult($request, $state, $existing);
            }

            $lastActivityAt = now()->getTimestamp();
            $this->customerSession->write($request, $state->withStage(KioskCustomerStage::SlipPrinted, $lastActivityAt));

            return SlipPrintResult::success([
                'step' => 'slip_printed',
                'printer_status' => PrinterResultCode::WriteAccepted->value,
                'transaction_log_id' => $transaction->getKey(),
                'last_activity_at' => $lastActivityAt,
                'idle_timeout_seconds' => $this->customerSession->idleTimeoutSeconds(),
            ]);
        } finally {
            try {
                $lock->release();
            } catch (Throwable) {
                // The send already finished; a release failure must not mask its result.
            }
        }
    }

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
     */
    private function resolveAccount(User $actor, KioskCustomerState $state, array $validated): array
    {
        if ($state->entryMode === KioskEntryMode::AccountNumber) {
            if ($state->matchedAccount === null) {
                throw new HttpException(409, 'Rekening tujuan setoran tidak ditemukan pada sesi ini.');
            }

            return $this->lookupService->resolveKioskSlipDepositByAccountNumber($actor, $state->matchedAccount);
        }

        $accountNumber = $this->nullableString($validated['account_number'] ?? null);

        if ($accountNumber === null) {
            throw ValidationException::withMessages([
                'account_number' => 'Pilih rekening yang akan digunakan.',
            ]);
        }

        return $this->lookupService->resolveKioskSlipAccountByCif($actor, $state->cif, $accountNumber);
    }

    private function matchesNullableHash(?string $expectedHash, ?string $value): bool
    {
        if ($expectedHash === null || $value === null) {
            return $expectedHash === null && $value === null;
        }

        return hash_equals($expectedHash, $this->tokens->hash($value));
    }

    private function previewConflict(): SlipPrintResult
    {
        return SlipPrintResult::failure(
            ApiErrorCode::Conflict,
            409,
            'Pratinjau slip telah berubah atau kedaluwarsa. Periksa kembali slip sebelum mencetak.',
        );
    }

    private function printerFailure(int $status, string $resultCode, bool $uncertain): SlipPrintResult
    {
        $code = match ($status) {
            503 => ApiErrorCode::ServiceUnavailable,
            504 => ApiErrorCode::GatewayTimeout,
            default => ApiErrorCode::BadGateway,
        };

        $message = $uncertain
            ? 'Pengiriman slip terputus. Kertas mungkin sudah tercetak. Periksa hasil cetak sebelum membuat pratinjau baru.'
            : match ($status) {
                503 => 'Printer belum dikonfigurasi. Hubungi petugas sebelum mencoba kembali.',
                504 => 'Waktu tunggu printer habis. Periksa printer sebelum mencoba kembali.',
                default => 'Slip belum dapat dikirim ke printer. Periksa printer sebelum mencoba kembali.',
            };

        return SlipPrintResult::failure($code, $status, $message, [
            'printer_status' => $resultCode,
            'uncertain' => $uncertain,
            'retry_requires_new_preview' => true,
        ]);
    }

    private function statusFor(PrinterResult $result): int
    {
        return match ($result->code) {
            PrinterResultCode::Timeout => 504,
            PrinterResultCode::ConnectionFailed, PrinterResultCode::WriteFailed => 502,
            PrinterResultCode::WriteAccepted => 200,
        };
    }

    private function existingResult(Request $request, KioskCustomerState $state, TransactionLog $transaction): SlipPrintResult
    {
        // Only an accepted activity can point at a transaction row: failure
        // activities are recorded before any transaction exists and carry
        // no target, so a failed lookup here would be unreachable. A row
        // without its accepted activity is still in flight inside the
        // database transaction and gets the unresolved conflict.
        $activity = ActivityLog::query()
            ->where('target_type', 'transaction_log')
            ->where('target_id', (string) $transaction->getKey())
            ->where('action', 'kiosk.slip_print_accepted')
            ->latest('id')
            ->first();

        if (! $activity instanceof ActivityLog) {
            return SlipPrintResult::failure(
                ApiErrorCode::Conflict,
                409,
                'Permintaan cetak masih diproses. Periksa printer sebelum mencoba kembali.',
                ['retry_requires_new_preview' => true],
            );
        }

        $lastActivityAt = now()->getTimestamp();
        $this->customerSession->write($request, $state->withStage(KioskCustomerStage::SlipPrinted, $lastActivityAt));

        return SlipPrintResult::success([
            'step' => 'slip_printed',
            'printer_status' => PrinterResultCode::WriteAccepted->value,
            'transaction_log_id' => $transaction->getKey(),
            'last_activity_at' => $lastActivityAt,
            'idle_timeout_seconds' => $this->customerSession->idleTimeoutSeconds(),
        ]);
    }

    private function recordActivity(
        Request $request,
        User $actor,
        LobbyDevice $device,
        ?TransactionLog $transaction,
        string $action,
        string $resultCode,
        bool $uncertain = false,
    ): void {
        $metadata = [
            'request_id' => AssignRequestId::resolve($request),
            'printer_result' => $resultCode,
        ];

        if ($uncertain) {
            $metadata['uncertain'] = true;
        }

        ActivityLog::query()->create([
            'actor_user_id' => $actor->getKey(),
            'actor_role_id' => $actor->role_id,
            'lobby_device_id' => $device->getKey(),
            'action' => $action,
            'target_type' => $transaction instanceof TransactionLog ? 'transaction_log' : null,
            'target_id' => $transaction instanceof TransactionLog ? (string) $transaction->getKey() : null,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) ($request->userAgent() ?? ''), 512, ''),
            'metadata' => $metadata,
        ]);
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
