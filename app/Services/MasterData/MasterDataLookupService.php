<?php

namespace App\Services\MasterData;

use App\Enums\MasterDataProjection;
use App\Enums\RoleCode;
use App\Http\Middleware\AssignRequestId;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\MasterData\Contracts\MasterDataClientInterface;
use App\Services\MasterData\Data\MasterDataAccount;
use App\Services\MasterData\Data\MasterDataCustomer;
use App\Services\MasterData\Exceptions\MasterDataNotFoundException;
use App\Services\MasterData\Support\CustomerNameMasker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Coordinates role/PIN-gate authorization, projections, strict account matching, and staff balance audits.
 */
final class MasterDataLookupService
{
    public const AUDIT_ACTION_BALANCE_VIEWED = 'master_data.balance_viewed';

    public function __construct(
        private readonly MasterDataClientInterface $client,
        private readonly CustomerNameMasker $nameMasker = new CustomerNameMasker,
    ) {}

    /**
     * Look up a customer by CIF and return the role-authorized projection payload.
     *
     * @return array<string, mixed>
     *
     * @throws HttpException
     */
    public function lookupByCif(
        ?User $actor,
        string $cif,
        ?MasterDataProjection $requestedProjection = null,
        ?Request $request = null,
    ): array {
        $projection = $this->authorizeAndResolveProjection($actor, 'cif', $requestedProjection);
        $customer = $this->client->findByCif(trim($cif));
        $payload = $this->projectCustomer($customer, $projection);

        if ($projection->exposesBalances()) {
            $this->recordBalanceViewAudit($actor, $customer, 'cif', $projection, null, $request);
        }

        return $payload;
    }

    /**
     * Look up a customer by account number (`norek`), verify strict match, and project payload.
     *
     * @return array<string, mixed>
     *
     * @throws HttpException
     * @throws MasterDataNotFoundException
     */
    public function lookupByAccountNumber(
        ?User $actor,
        string $accountNumber,
        ?MasterDataProjection $requestedProjection = null,
        ?Request $request = null,
    ): array {
        $projection = $this->authorizeAndResolveProjection($actor, 'account_number', $requestedProjection);
        $normalizedAccount = trim($accountNumber);
        $customer = $this->client->findByAccountNumber($normalizedAccount);
        $matchedAccount = $customer->findAccount($normalizedAccount);

        if ($matchedAccount === null) {
            Log::warning('Master data account lookup did not match any returned norek.', [
                'operation' => 'lookup.account_number',
            ]);

            throw new MasterDataNotFoundException;
        }

        $payload = $this->projectCustomer($customer, $projection, $matchedAccount->norek);

        if ($projection->exposesBalances()) {
            $this->recordBalanceViewAudit($actor, $customer, 'account_number', $projection, $matchedAccount->norek, $request);
        }

        return $payload;
    }

    /**
     * Authorize the actor role against endpoint ceilings and resolve the effective projection.
     *
     * @param  'cif'|'account_number'  $lookupType
     *
     * @throws HttpException
     */
    public function authorizeAndResolveProjection(
        ?User $actor,
        string $lookupType,
        ?MasterDataProjection $requestedProjection = null,
    ): MasterDataProjection {
        $roleCode = $actor?->role?->code;

        if (! $roleCode instanceof RoleCode) {
            throw new HttpException(403, '');
        }

        return match ($roleCode) {
            RoleCode::SuperAdmin, RoleCode::Admin => $requestedProjection ?? MasterDataProjection::Staff,
            RoleCode::LobbyDevice => $this->resolveLobbyDeviceProjection($lookupType, $requestedProjection),
        };
    }

    /**
     * Project a normalized customer DTO into a strict response shape.
     *
     * Note: `MasterDataProjection::Kiosk` must only be invoked server-side after
     * customer PIN verification (or explicit admin inspection).
     *
     * @return array<string, mixed>
     *
     * @throws MasterDataNotFoundException
     */
    public function projectCustomer(
        MasterDataCustomer $customer,
        MasterDataProjection $projection,
        ?string $matchedAccountNumber = null,
    ): array {
        return match ($projection) {
            MasterDataProjection::PrePin => [
                'cif' => $customer->cif,
                'exists' => true,
                'masked_name' => $this->nameMasker->maskCustomer($customer),
                'account_count' => count($customer->accounts),
                'allowed_transactions' => [],
            ],
            MasterDataProjection::DepositOnly => $this->projectDepositOnly($customer, $matchedAccountNumber),
            MasterDataProjection::Kiosk => $this->projectFull($customer, $matchedAccountNumber, ['deposit', 'withdrawal']),
            MasterDataProjection::Staff => $this->projectFull($customer, $matchedAccountNumber, null),
        };
    }

    /**
     * @param  'cif'|'account_number'  $lookupType
     *
     * @throws HttpException
     */
    private function resolveLobbyDeviceProjection(
        string $lookupType,
        ?MasterDataProjection $requestedProjection,
    ): MasterDataProjection {
        $allowed = match ($lookupType) {
            'cif' => MasterDataProjection::PrePin,
            'account_number' => MasterDataProjection::DepositOnly,
        };

        if ($requestedProjection !== null && $requestedProjection !== $allowed) {
            throw new HttpException(403, '');
        }

        return $allowed;
    }

    /**
     * @return array{
     *     matched_norek: string,
     *     kdunit: string,
     *     produk: string,
     *     produk_label: string,
     *     masked_name: string,
     *     allowed_transactions: non-empty-list<string>,
     * }
     *
     * @throws MasterDataNotFoundException
     */
    private function projectDepositOnly(MasterDataCustomer $customer, ?string $matchedAccountNumber): array
    {
        $account = $matchedAccountNumber !== null
            ? $this->requireMatchedAccount($customer, $matchedAccountNumber)
            : $customer->accounts[0];

        return [
            'matched_norek' => $account->norek,
            'kdunit' => $account->kdunit,
            'produk' => $account->produk,
            'produk_label' => $account->produkLabel,
            'masked_name' => $this->nameMasker->maskAccount($account),
            'allowed_transactions' => ['deposit'],
        ];
    }

    /**
     * @param  list<string>|null  $allowedTransactions
     * @return array<string, mixed>
     *
     * @throws MasterDataNotFoundException
     */
    private function projectFull(
        MasterDataCustomer $customer,
        ?string $matchedAccountNumber,
        ?array $allowedTransactions,
    ): array {
        $payload = [
            'cif' => $customer->cif,
            'nama_cif' => $customer->namaCif,
            'accounts' => array_map(
                static fn (MasterDataAccount $account): array => $account->toArray(),
                $customer->accounts,
            ),
        ];

        if ($allowedTransactions !== null) {
            $payload['allowed_transactions'] = $allowedTransactions;
        }

        if ($matchedAccountNumber !== null) {
            $payload['matched_norek'] = $this->requireMatchedAccount($customer, $matchedAccountNumber)->norek;
        }

        return $payload;
    }

    /**
     * @throws MasterDataNotFoundException
     */
    private function requireMatchedAccount(MasterDataCustomer $customer, string $accountNumber): MasterDataAccount
    {
        $matched = $customer->findAccount($accountNumber);

        if ($matched === null) {
            throw new MasterDataNotFoundException;
        }

        return $matched;
    }

    /**
     * Audit every successful balance-exposing lookup (`staff` or post-PIN `kiosk`).
     *
     * @param  'cif'|'account_number'  $lookupType
     */
    private function recordBalanceViewAudit(
        ?User $actor,
        MasterDataCustomer $customer,
        string $lookupType,
        MasterDataProjection $projection,
        ?string $matchedNorek,
        ?Request $request,
    ): void {
        if ($actor === null) {
            return;
        }

        $metadata = [
            'lookup_type' => $lookupType,
            'projection' => $projection->value,
            'account_count' => count($customer->accounts),
            'request_id' => AssignRequestId::resolve($request),
            'description' => "Melihat data saldo nasabah untuk CIF {$customer->cif}.",
        ];

        if ($matchedNorek !== null) {
            $metadata['matched_norek'] = $matchedNorek;
        }

        ActivityLog::query()->create([
            'actor_user_id' => $actor->id,
            'actor_role_id' => $actor->role_id,
            'lobby_device_id' => $actor->lobbyDevice?->getKey(),
            'action' => self::AUDIT_ACTION_BALANCE_VIEWED,
            'target_type' => 'customer',
            'target_id' => Str::limit($customer->cif, 100, ''),
            'ip_address' => $request?->ip(),
            'user_agent' => Str::limit((string) ($request?->userAgent() ?? ''), 512, ''),
            'metadata' => $metadata,
        ]);
    }
}
