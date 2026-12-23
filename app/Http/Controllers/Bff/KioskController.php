<?php

namespace App\Http\Controllers\Bff;

use App\Enums\ApiErrorCode;
use App\Enums\KioskCustomerStage;
use App\Enums\KioskEntryMode;
use App\Enums\PinChangeOutcome;
use App\Enums\PinVerificationOutcome;
use App\Enums\TransactionType;
use App\Exceptions\CustomerPinUnavailableException;
use App\Http\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bff\KioskEntryRequest;
use App\Http\Requests\Bff\KioskPinChangeRequest;
use App\Http\Requests\Bff\KioskPinRequest;
use App\Http\Requests\Bff\KioskSlipPreviewRequest;
use App\Http\Requests\Bff\KioskSlipPrintRequest;
use App\Http\Requests\Bff\KioskTransactionRequest;
use App\Models\User;
use App\Services\Kiosk\CustomerPinService;
use App\Services\Kiosk\Data\KioskCustomerState;
use App\Services\Kiosk\KioskActivityLogger;
use App\Services\Kiosk\KioskCustomerSession;
use App\Services\Kiosk\KioskEntryService;
use App\Services\Kiosk\SlipPreviewService;
use App\Services\Kiosk\SlipPrintService;
use App\Services\MasterData\Exceptions\MasterDataException;
use App\Services\MasterData\Exceptions\MasterDataNotFoundException;
use App\Services\MasterData\MasterDataLookupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class KioskController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly KioskEntryService $entryService,
        private readonly KioskCustomerSession $customerSession,
        private readonly CustomerPinService $pinService,
        private readonly MasterDataLookupService $lookupService,
        private readonly KioskActivityLogger $activityLogger,
        private readonly SlipPreviewService $previewService,
        private readonly SlipPrintService $printService,
    ) {}

    public function enter(KioskEntryRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $this->entryService->enter(
            request: $request,
            actor: $actor,
            entryMode: KioskEntryMode::from($request->validated('entry_type')),
            value: $request->validated('value'),
        );

        return $this->apiSuccess($data, 'Entri nasabah berhasil diproses.');
    }

    public function verifyPin(KioskPinRequest $request): JsonResponse
    {
        $state = $this->activeState($request, [KioskCustomerStage::IdentifiedPin]);

        if ($state instanceof JsonResponse) {
            return $state;
        }

        /** @var User $actor */
        $actor = $request->user();

        try {
            $result = $this->pinService->verify(
                request: $request,
                actor: $actor,
                device: $actor->lobbyDevice,
                cif: $state->cif,
                pin: $request->validated('pin'),
            );
        } catch (CustomerPinUnavailableException) {
            return $this->apiError(ApiErrorCode::Conflict, CustomerPinUnavailableException::MESSAGE, 409);
        }

        if ($result->outcome === PinVerificationOutcome::WrongPin) {
            $this->touchState($request, $state);

            return $this->apiError(
                ApiErrorCode::ValidationError,
                'PIN yang dimasukkan salah.',
                422,
                ['remaining_attempts' => $result->remainingAttempts],
            );
        }

        if ($result->outcome === PinVerificationOutcome::Locked) {
            $this->touchState($request, $state);

            return $this->apiError(
                ApiErrorCode::Locked,
                'Akses terkunci sementara. Silakan coba lagi nanti.',
                423,
                [
                    'lock_minutes' => $result->lockMinutes,
                    'locked_until' => $result->lockedUntil?->toIso8601String(),
                ],
            );
        }

        $updated = $this->replaceState($state, $result->stage ?? KioskCustomerStage::Verified, now()->getTimestamp());
        $this->customerSession->write($request, $updated);

        if ($updated->stage === KioskCustomerStage::PinChangeRequired) {
            return $this->apiSuccess($this->stepData($updated), 'Silakan buat PIN baru.');
        }

        return $this->verifiedResponse($request, $actor, $updated);
    }

    public function changePin(KioskPinChangeRequest $request): JsonResponse
    {
        $state = $this->activeState($request, [KioskCustomerStage::PinChangeRequired]);

        if ($state instanceof JsonResponse) {
            return $state;
        }

        /** @var User $actor */
        $actor = $request->user();
        $result = $this->pinService->change(
            request: $request,
            actor: $actor,
            device: $actor->lobbyDevice,
            cif: $state->cif,
            pin: $request->validated('pin'),
            pinConfirmation: $request->validated('pin_confirmation'),
        );

        if ($result->outcome === PinChangeOutcome::Stale) {
            $this->customerSession->clear($request);

            return $this->apiError(ApiErrorCode::Conflict, 'Sesi PIN sudah berubah. Silakan mulai kembali.', 409);
        }

        if ($result->outcome === PinChangeOutcome::Invalid) {
            $this->touchState($request, $state);

            return $this->apiError(ApiErrorCode::ValidationError, 'PIN baru belum memenuhi ketentuan.', 422, $result->errors);
        }

        $updated = $this->replaceState($state, KioskCustomerStage::Verified, now()->getTimestamp());
        $this->customerSession->write($request, $updated);

        return $this->verifiedResponse($request, $actor, $updated);
    }

    public function customer(Request $request): JsonResponse
    {
        $state = $this->activeState($request, [KioskCustomerStage::Verified, KioskCustomerStage::TransactionSelected]);

        if ($state instanceof JsonResponse) {
            return $state;
        }

        /** @var User $actor */
        $actor = $request->user();

        return $this->verifiedResponse($request, $actor, $state, false);
    }

    public function selectTransaction(KioskTransactionRequest $request): JsonResponse
    {
        $state = $this->activeState($request, [KioskCustomerStage::Verified, KioskCustomerStage::IdentifiedDeposit, KioskCustomerStage::TransactionSelected]);

        if ($state instanceof JsonResponse) {
            return $state;
        }

        $transactionType = TransactionType::from($request->validated('type'));

        if ($state->entryMode === KioskEntryMode::AccountNumber && $transactionType !== TransactionType::Deposit) {
            return $this->apiError(
                ApiErrorCode::Conflict,
                'Rekening tanpa QR hanya dapat digunakan untuk setoran.',
                409,
                ['current_step' => $state->step()],
            );
        }

        /** @var User $actor */
        $actor = $request->user();
        $this->activityLogger->transactionSelected($request, $actor, $actor->lobbyDevice, $state->cif, $transactionType->value);

        $updated = new KioskCustomerState(
            cif: $state->cif,
            entryMode: $state->entryMode,
            stage: $state->stage === KioskCustomerStage::IdentifiedDeposit ? $state->stage : KioskCustomerStage::TransactionSelected,
            maskedName: $state->maskedName,
            accountCount: $state->accountCount,
            matchedAccount: $state->matchedAccount,
            transactionType: $transactionType,
            lastActivityAt: now()->getTimestamp(),
        );
        $this->customerSession->write($request, $updated);

        $transactionLabel = $transactionType === TransactionType::Deposit ? 'Setor' : 'Penarikan';

        return $this->apiSuccess([
            'step' => 'transaction_form',
            'transaction_type' => $transactionType->value,
            'last_activity_at' => $updated->lastActivityAt,
            'idle_timeout_seconds' => $this->customerSession->idleTimeoutSeconds(),
        ], sprintf('Silakan lengkapi formulir %s.', $transactionLabel));
    }

    public function reset(Request $request): JsonResponse
    {
        $this->customerSession->clear($request);

        return $this->apiSuccess(['step' => 'idle'], 'Sesi nasabah telah selesai.');
    }

    public function previewSlip(KioskSlipPreviewRequest $request): JsonResponse
    {
        $state = $this->activeState($request, [
            KioskCustomerStage::TransactionSelected,
            KioskCustomerStage::IdentifiedDeposit,
        ]);

        if ($state instanceof JsonResponse) {
            return $state;
        }

        if ($state->entryMode === KioskEntryMode::Qr && ! $state->transactionType instanceof TransactionType) {
            return $this->apiError(
                ApiErrorCode::Conflict,
                'Pilih jenis transaksi terlebih dahulu.',
                409,
                ['current_step' => $state->step()],
            );
        }

        if ($state->entryMode === KioskEntryMode::AccountNumber && $state->transactionType === TransactionType::Withdrawal) {
            return $this->apiError(
                ApiErrorCode::Conflict,
                'Rekening tanpa QR hanya dapat digunakan untuk setoran.',
                409,
                ['current_step' => $state->step()],
            );
        }

        /** @var User $actor */
        $actor = $request->user();

        return $this->apiSuccess(
            $this->previewService->preview($request, $actor, $state, $request->validated()),
            'Pratinjau slip siap diperiksa.',
        );
    }

    public function printSlip(KioskSlipPrintRequest $request): JsonResponse
    {
        $state = $this->activeState($request, [
            KioskCustomerStage::TransactionSelected,
            KioskCustomerStage::IdentifiedDeposit,
            KioskCustomerStage::SlipPrinted,
        ]);

        if ($state instanceof JsonResponse) {
            return $state;
        }

        /** @var User $actor */
        $actor = $request->user();
        $result = $this->printService->print($request, $actor, $state, $request->validated());

        if ($result->accepted) {
            $this->printService->print($request, $actor, $state, $request->validated());

            return $this->apiSuccess($result->data, $result->message);
        }

        return $this->apiError(
            $result->errorCode ?? ApiErrorCode::InternalError,
            $result->message,
            $result->status,
            $result->details,
        );
    }

    /**
     * @param  list<KioskCustomerStage>  $allowedStages
     */
    private function activeState(Request $request, array $allowedStages): KioskCustomerState|JsonResponse
    {
        $state = $this->customerSession->read($request);

        if (! $state instanceof KioskCustomerState) {
            return $this->sessionExpiredResponse();
        }

        if ($this->customerSession->hasExpired($state)) {
            $this->customerSession->clear($request);

            return $this->sessionExpiredResponse();
        }

        if (! in_array($state->stage, $allowedStages, true)) {
            return $this->apiError(ApiErrorCode::Conflict, 'Langkah ini belum dapat dilakukan.', 409, ['current_step' => $state->step()]);
        }

        return $state;
    }

    private function sessionExpiredResponse(): JsonResponse
    {
        return $this->apiError(
            ApiErrorCode::KioskSessionExpired,
            ApiErrorCode::KioskSessionExpired->defaultMessage(),
            409,
            ['idle_timeout_seconds' => $this->customerSession->idleTimeoutSeconds()],
        );
    }

    private function verifiedResponse(Request $request, User $actor, KioskCustomerState $state, bool $allowUnavailable = true): JsonResponse
    {
        try {
            $customer = $this->lookupService->lookupVerifiedKioskByCif($actor, $state->cif, $request);
        } catch (MasterDataNotFoundException) {
            $customer = null;
        } catch (MasterDataException $exception) {
            if (! $allowUnavailable) {
                throw $exception;
            }

            $customer = null;
        }

        return $this->apiSuccess([
            'step' => $state->step(),
            'customer' => $customer,
            'availability' => $customer === null ? 'unavailable' : 'available',
            'last_activity_at' => $state->lastActivityAt,
            'idle_timeout_seconds' => $this->customerSession->idleTimeoutSeconds(),
        ], 'PIN berhasil diverifikasi.');
    }

    /**
     * @return array<string, mixed>
     */
    private function stepData(KioskCustomerState $state): array
    {
        return [
            'step' => 'pin_change',
            'last_activity_at' => $state->lastActivityAt,
            'idle_timeout_seconds' => $this->customerSession->idleTimeoutSeconds(),
        ];
    }

    private function touchState(Request $request, KioskCustomerState $state): void
    {
        $this->customerSession->write($request, $this->replaceState($state, $state->stage, now()->getTimestamp()));
    }

    private function replaceState(KioskCustomerState $state, KioskCustomerStage $stage, int $timestamp): KioskCustomerState
    {
        return new KioskCustomerState(
            cif: $state->cif,
            entryMode: $state->entryMode,
            stage: $stage,
            maskedName: $state->maskedName,
            accountCount: $state->accountCount,
            matchedAccount: $state->matchedAccount,
            transactionType: $state->transactionType,
            lastActivityAt: $timestamp,
        );
    }
}
