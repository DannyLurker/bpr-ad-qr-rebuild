<?php

namespace App\Services\Kiosk;

use App\Enums\KioskCustomerStage;
use App\Enums\KioskEntryMode;
use App\Enums\MasterDataProjection;
use App\Exceptions\CustomerPinUnavailableException;
use App\Models\LobbyDevice;
use App\Models\TokenCif;
use App\Models\User;
use App\Services\Kiosk\Data\KioskCustomerState;
use App\Services\MasterData\Exceptions\MasterDataNotFoundException;
use App\Services\MasterData\Exceptions\MasterDataTimeoutException;
use App\Services\MasterData\Exceptions\MasterDataUpstreamException;
use App\Services\MasterData\MasterDataLookupService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use LogicException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Resolves a kiosk entry into a customer session state and its exact wire step.
 *
 * The QR path is the only path to the PIN gate. The account number path stays a
 * deposit only state with no balance, CIF, sibling account, or withdrawal.
 */
final class KioskEntryService
{
    public function __construct(
        private readonly QrCodeParser $qrCodeParser,
        private readonly KioskCustomerSession $customerSession,
        private readonly MasterDataLookupService $lookupService,
        private readonly CustomerPinService $pinService,
        private readonly KioskActivityLogger $activityLogger,
    ) {}

    /**
     * Clear any previous customer state, resolve the entry, and return the exact step shape.
     *
     * @return array<string, mixed>
     *
     * @throws HttpException
     */
    public function enter(
        Request $request,
        User $actor,
        KioskEntryMode $entryMode,
        string $value,
    ): array {
        // Entry starts a new state from any stage, so an old customer never leaks
        // into the new lookup and a failed lookup leaves no state behind.
        $this->customerSession->clear($request);

        return match ($entryMode) {
            KioskEntryMode::Qr => $this->enterWithQr($request, $actor, $value),
            KioskEntryMode::AccountNumber => $this->enterWithAccountNumber($request, $actor, $value),
        };
    }

    /**
     * @return array{
     *     step: string,
     *     masked_name: string,
     *     account_count: int,
     *     last_activity_at: int,
     *     idle_timeout_seconds: int,
     * }
     *
     * @throws HttpException
     */
    private function enterWithQr(Request $request, User $actor, string $value): array
    {
        $device = $actor->lobbyDevice;
        $code = $this->qrCodeParser->parse($value);

        if ($code === null) {
            $this->activityLogger->entryRejected(
                request: $request,
                actor: $actor,
                device: $device,
                entryMode: KioskEntryMode::Qr,
                reason: 'malformed_code',
            );

            throw new MasterDataNotFoundException;
        }

        $token = TokenCif::query()->where('code', $code)->first();

        if (! $token instanceof TokenCif) {
            $this->activityLogger->entryRejected(
                request: $request,
                actor: $actor,
                device: $device,
                entryMode: KioskEntryMode::Qr,
                reason: 'unknown_code',
            );

            throw new MasterDataNotFoundException;
        }

        $canonicalCif = $token->customer_cif;

        try {
            $customer = $this->lookupService->resolveKioskCustomerByCif($actor, $canonicalCif);
        } catch (MasterDataNotFoundException) {
            $this->logRejectedQrEntry($request, $actor, $device, 'customer_not_found', $canonicalCif);

            throw new MasterDataNotFoundException;
        } catch (MasterDataTimeoutException | MasterDataUpstreamException $exception) {
            $this->logRejectedQrEntry($request, $actor, $device, 'upstream_error', $canonicalCif);

            throw $exception;
        }

        if ($customer->cif !== $canonicalCif || $customer->accounts === []) {
            $this->logRejectedQrEntry($request, $actor, $device, 'customer_not_found', $canonicalCif);

            throw new MasterDataNotFoundException;
        }

        $prePin = $this->lookupService->projectCustomer($customer, MasterDataProjection::PrePin);
        $maskedName = $prePin['masked_name'] ?? null;
        $accountCount = $prePin['account_count'] ?? null;

        if (! is_string($maskedName) || ! is_int($accountCount)) {
            throw new LogicException('The pre-PIN projection did not return the expected shape.');
        }

        try {
            $this->pinService->provision($canonicalCif);
        } catch (CustomerPinUnavailableException) {
            $this->logRejectedQrEntry($request, $actor, $device, 'pin_unavailable', $canonicalCif);

            throw new HttpException(409, CustomerPinUnavailableException::MESSAGE);
        }

        $state = new KioskCustomerState(
            cif: $canonicalCif,
            entryMode: KioskEntryMode::Qr,
            stage: KioskCustomerStage::IdentifiedPin,
            maskedName: $maskedName,
            accountCount: $accountCount,
            matchedAccount: null,
            transactionType: null,
            lastActivityAt: CarbonImmutable::now()->getTimestamp(),
        );

        $this->customerSession->write($request, $state);

        $this->activityLogger->entryAccepted(
            request: $request,
            actor: $actor,
            device: $device,
            cif: $canonicalCif,
            entryMode: KioskEntryMode::Qr,
        );

        return [
            'step' => $state->step(),
            'masked_name' => $state->maskedName,
            'account_count' => $state->accountCount,
            'last_activity_at' => $state->lastActivityAt,
            'idle_timeout_seconds' => $this->customerSession->idleTimeoutSeconds(),
        ];
    }

    /**
     * @return array{
     *     step: string,
     *     matched_norek: string,
     *     kdunit: string,
     *     produk: string,
     *     produk_label: string,
     *     owner_name: string,
     *     masked_name: string,
     *     allowed_transactions: list<string>,
     *     last_activity_at: int,
     *     idle_timeout_seconds: int,
     * }
     *
     * @throws HttpException
     */
    private function enterWithAccountNumber(Request $request, User $actor, string $value): array
    {
        $device = $actor->lobbyDevice;
        $accountNumber = trim($value);

        try {
            $customer = $this->lookupService->resolveKioskCustomerByAccountNumber($actor, $accountNumber);
        } catch (MasterDataNotFoundException) {
            $this->logRejectedAccountEntry($request, $actor, $device, 'customer_not_found');

            throw new MasterDataNotFoundException;
        } catch (MasterDataTimeoutException | MasterDataUpstreamException $exception) {
            $this->logRejectedAccountEntry($request, $actor, $device, 'upstream_error');

            throw $exception;
        }

        // The canonical CIF is the internal DTO value before projection. The
        // response never carries it, but the PIN row and session use it.
        $canonicalCif = $customer->cif;

        $depositOnly = $this->lookupService->projectCustomer(
            $customer,
            MasterDataProjection::DepositOnly,
            $accountNumber,
        );

        $matchedNorek = $depositOnly['matched_norek'] ?? null;
        $kdunit = $depositOnly['kdunit'] ?? null;
        $produk = $depositOnly['produk'] ?? null;
        $produkLabel = $depositOnly['produk_label'] ?? null;
        $maskedName = $depositOnly['masked_name'] ?? null;

        if (
            ! is_string($matchedNorek)
            || ! is_string($kdunit)
            || ! is_string($produk)
            || ! is_string($produkLabel)
            || ! is_string($maskedName)
        ) {
            throw new LogicException('The deposit only projection did not return the expected shape.');
        }

        try {
            // Best effort: the account number path never uses the PIN, so a
            // missing temp PIN or malformed row cannot block the deposit.
            $this->pinService->provision($canonicalCif);
        } catch (CustomerPinUnavailableException) {
            // Intentionally ignored.
        }

        $state = new KioskCustomerState(
            cif: $canonicalCif,
            entryMode: KioskEntryMode::AccountNumber,
            stage: KioskCustomerStage::IdentifiedDeposit,
            maskedName: $maskedName,
            accountCount: null,
            matchedAccount: $matchedNorek,
            transactionType: null,
            lastActivityAt: CarbonImmutable::now()->getTimestamp(),
        );

        $this->customerSession->write($request, $state);

        $this->activityLogger->entryAccepted(
            request: $request,
            actor: $actor,
            device: $device,
            cif: $canonicalCif,
            entryMode: KioskEntryMode::AccountNumber,
        );

        return [
            'step' => $state->step(),
            'matched_norek' => $matchedNorek,
            'kdunit' => $kdunit,
            'produk' => $produk,
            'produk_label' => $produkLabel,
            'owner_name' => $this->lookupService->resolveDepositOwnerName($customer, $accountNumber),
            'masked_name' => $maskedName,
            'allowed_transactions' => ['deposit'],
            'last_activity_at' => $state->lastActivityAt,
            'idle_timeout_seconds' => $this->customerSession->idleTimeoutSeconds(),
        ];
    }

    private function logRejectedQrEntry(
        Request $request,
        User $actor,
        ?LobbyDevice $device,
        string $reason,
        string $cif,
    ): void {
        $this->activityLogger->entryRejected(
            request: $request,
            actor: $actor,
            device: $device,
            entryMode: KioskEntryMode::Qr,
            reason: $reason,
            cif: $cif,
        );
    }

    private function logRejectedAccountEntry(
        Request $request,
        User $actor,
        ?LobbyDevice $device,
        string $reason,
    ): void {
        $this->activityLogger->entryRejected(
            request: $request,
            actor: $actor,
            device: $device,
            entryMode: KioskEntryMode::AccountNumber,
            reason: $reason,
        );
    }
}
