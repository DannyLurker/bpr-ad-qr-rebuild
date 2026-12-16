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
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Coordinates role/PIN-gate authorization, projections, strict account matching, and staff balance audits.
 */
final class MasterDataLookupService
{
    public const AUDIT_ACTION_BALANCE_VIEWED = 'master_data.balance_viewed';

    public const AUDIT_ACTION_CUSTOMER_NAME_VIEWED = 'master_data.customer_name_viewed';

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
     * Return the name only projection available to Admin staff.
     *
     * @return array{cif: string, nama_cif: string}
     *
     * @throws HttpException
     */
    public function lookupCustomerNameByCif(?User $actor, string $cif, ?Request $request = null): array
    {
        if ($actor?->role?->code !== RoleCode::Admin) {
            throw new HttpException(403, '');
        }

        $customer = $this->client->findByCif(trim($cif));

        $this->recordCustomerNameViewAudit($actor, $customer, $request);

        return [
            'cif' => $customer->cif,
            'nama_cif' => $customer->namaCif,
        ];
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
     * Resolve the raw customer DTO for a kiosk QR entry under the lobby pre-PIN ceiling.
     *
     * The caller decides whether to provision a PIN and projects the DTO into the
     * explicit pre-PIN wire shape.
     *
     * @throws HttpException
     * @throws MasterDataNotFoundException
     */
    public function resolveKioskCustomerByCif(?User $actor, string $cif): MasterDataCustomer
    {
        $this->authorizeKioskActor($actor, 'cif', MasterDataProjection::PrePin);

        return $this->client->findByCif(trim($cif));
    }

    /**
     * Resolve the raw customer DTO for a kiosk account entry under the deposit only ceiling.
     *
     * The matched account number must appear exactly in the bank response, including
     * any leading zeros.
     *
     * @throws HttpException
     * @throws MasterDataNotFoundException
     */
    public function resolveKioskCustomerByAccountNumber(?User $actor, string $accountNumber): MasterDataCustomer
    {
        $this->authorizeKioskActor($actor, 'account_number', MasterDataProjection::DepositOnly);
        $normalizedAccount = trim($accountNumber);
        $customer = $this->client->findByAccountNumber($normalizedAccount);

        if ($customer->findAccount($normalizedAccount) === null) {
            Log::warning('Master data account lookup did not match any returned norek.', [
                'operation' => 'kiosk.entry.account_number',
            ]);

            throw new MasterDataNotFoundException;
        }

        return $customer;
    }

    /**
     * Resolve the unmasked owner name of one strictly matched account.
     *
     * This backs only the typed deposit kiosk entry response, whose slip
     * form strip shows the account owner name. The generic `deposit_only`
     * lookup projection remains masked and unchanged.
     *
     * @throws MasterDataNotFoundException
     */
    public function resolveDepositOwnerName(MasterDataCustomer $customer, string $accountNumber): string
    {
        $account = $customer->findAccount(trim($accountNumber));

        if (! $account instanceof MasterDataAccount) {
            throw new MasterDataNotFoundException;
        }

        return $this->nameMasker->accountOwnerName($account);
    }

    /**
     * Build the post-PIN kiosk projection for a verified lobby customer and audit the balance view.
     *
     * This is the only path that applies the `kiosk` projection to a lobby device. It is
     * called with the CIF from the server side session, never with a client supplied CIF.
     *
     * @return array<string, mixed>
     *
     * @throws HttpException
     * @throws MasterDataNotFoundException
     */
    public function lookupVerifiedKioskByCif(?User $actor, string $cif, ?Request $request = null): array
    {
        if ($actor?->role?->code !== RoleCode::LobbyDevice) {
            throw new HttpException(403, '');
        }

        $customer = $this->client->findByCif(trim($cif));

        if ($customer->accounts === []) {
            throw new MasterDataNotFoundException;
        }

        $payload = $this->projectCustomer($customer, MasterDataProjection::Kiosk);

        $this->recordBalanceViewAudit($actor, $customer, 'cif', MasterDataProjection::Kiosk, null, $request);

        return $payload;
    }

    /**
     * Resolve the narrow slip projection for an account selected from a verified customer.
     *
     * The account must belong to the CIF already held in kiosk session state. The
     * returned shape carries only the full owner name and matched account details,
     * never a CIF, balance, sibling account, or withdrawal data.
     *
     * @return array{owner_name: string, norek: string, produk: string, produk_label: string}
     *
     * @throws HttpException
     * @throws MasterDataNotFoundException
     */
    public function resolveKioskSlipAccountByCif(
        ?User $actor,
        string $cif,
        string $accountNumber,
    ): array {
        $this->authorizeKioskSlipActor($actor);

        $customer = $this->client->findByCif(trim($cif));

        return $this->projectDepositSlip($customer, trim($accountNumber));
    }

    /**
     * Resolve the narrow slip projection for a typed account number entry.
     *
     * The account number must match the bank response exactly. The result only
     * exposes the owner name and matched account details for the slip review.
     *
     * @return array{owner_name: string, norek: string, produk: string, produk_label: string}
     *
     * @throws HttpException
     * @throws MasterDataNotFoundException
     */
    public function resolveKioskSlipDepositByAccountNumber(?User $actor, string $accountNumber): array
    {
        $this->authorizeKioskSlipActor($actor);
        $normalizedAccount = trim($accountNumber);
        $customer = $this->client->findByAccountNumber($normalizedAccount);

        if ($customer->findAccount($normalizedAccount) === null) {
            Log::warning('Master data account lookup did not match any returned norek.', [
                'operation' => 'kiosk.slip.account_number',
            ]);

            throw new MasterDataNotFoundException;
        }

        return $this->projectDepositSlip($customer, $normalizedAccount);
    }

    /**
     * Fail closed when a withdrawal amount exceeds the matched account balance.
     *
     * This is a server internal validation read for the slip flow only. The
     * balance is never returned to the kiosk: callers learn only that the
     * amount passes or that a field level validation error applies.
     *
     * @throws HttpException
     * @throws MasterDataNotFoundException
     * @throws ValidationException
     */
    public function assertKioskSlipWithdrawalWithinBalance(
        ?User $actor,
        string $cif,
        string $accountNumber,
        int $amount,
    ): void {
        $this->authorizeKioskSlipActor($actor);

        $customer = $this->client->findByCif(trim($cif));
        $account = $this->requireMatchedAccount($customer, trim($accountNumber));

        if ($account->cif !== $customer->cif) {
            throw new MasterDataNotFoundException;
        }

        if (! is_numeric($account->saldo)) {
            throw ValidationException::withMessages([
                'amount' => 'Saldo rekening belum dapat diperiksa. Silakan coba lagi.',
            ]);
        }

        if (bccomp((string) $amount, $account->saldo, 2) > 0) {
            throw ValidationException::withMessages([
                'amount' => 'Jumlah penarikan melebihi saldo rekening.',
            ]);
        }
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
            RoleCode::SuperAdmin => $requestedProjection ?? MasterDataProjection::Staff,
            RoleCode::Admin => throw new HttpException(403, ''),
            RoleCode::LobbyDevice => $this->resolveLobbyDeviceProjection($lookupType, $requestedProjection),
        };
    }

    /**
     * Project a normalized customer DTO into a strict response shape.
     *
     * Note: `MasterDataProjection::Kiosk` must only be invoked server-side after
     * customer PIN verification (or explicit Super Admin inspection).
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
            MasterDataProjection::DepositSlip => $this->projectDepositSlip($customer, $matchedAccountNumber),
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
     * Authorize a lobby device before resolving any kiosk entry data.
     *
     * @param  'cif'|'account_number'  $lookupType
     *
     * @throws HttpException
     */
    private function authorizeKioskActor(
        ?User $actor,
        string $lookupType,
        MasterDataProjection $projection,
    ): void {
        if ($actor?->role?->code !== RoleCode::LobbyDevice) {
            throw new HttpException(403, '');
        }

        $this->authorizeAndResolveProjection($actor, $lookupType, $projection);
    }

    /**
     * Authorize the lobby slip preview path without widening the generic lookup ceiling.
     *
     * @throws HttpException
     */
    private function authorizeKioskSlipActor(?User $actor): void
    {
        if ($actor?->role?->code !== RoleCode::LobbyDevice) {
            throw new HttpException(403, '');
        }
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
        if ($matchedAccountNumber !== null) {
            $account = $this->requireMatchedAccount($customer, $matchedAccountNumber);
        } else {
            $account = $customer->accounts[0] ?? null;

            if (! $account instanceof MasterDataAccount) {
                throw new MasterDataNotFoundException;
            }
        }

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
     * Build the narrow slip projection for one strictly matched account.
     *
     * This is the only projection that returns an unmasked owner name to the
     * kiosk. It never includes a CIF, balance, sibling account, or withdrawal data.
     *
     * @return array{owner_name: string, norek: string, produk: string, produk_label: string}
     *
     * @throws MasterDataNotFoundException
     */
    private function projectDepositSlip(MasterDataCustomer $customer, ?string $matchedAccountNumber): array
    {
        if ($matchedAccountNumber === null) {
            throw new MasterDataNotFoundException;
        }

        $account = $this->requireMatchedAccount($customer, $matchedAccountNumber);

        if ($account->cif !== $customer->cif) {
            throw new MasterDataNotFoundException;
        }

        $ownerName = trim($account->namaRekening);

        if ($ownerName === '') {
            $ownerName = trim($account->namaRek);
        }

        if ($ownerName === '') {
            throw new MasterDataNotFoundException;
        }

        return [
            'owner_name' => $ownerName,
            'norek' => $account->norek,
            'produk' => $account->produk,
            'produk_label' => $account->produkLabel,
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

    private function recordCustomerNameViewAudit(User $actor, MasterDataCustomer $customer, ?Request $request): void
    {
        ActivityLog::query()->create([
            'actor_user_id' => $actor->id,
            'actor_role_id' => $actor->role_id,
            'lobby_device_id' => null,
            'action' => self::AUDIT_ACTION_CUSTOMER_NAME_VIEWED,
            'target_type' => 'customer',
            'target_id' => Str::limit($customer->cif, 100, ''),
            'ip_address' => $request?->ip(),
            'user_agent' => Str::limit((string) ($request?->userAgent() ?? ''), 512, ''),
            'metadata' => [
                'request_id' => AssignRequestId::resolve($request),
                'description' => "Melihat nama nasabah untuk CIF {$customer->cif}.",
            ],
        ]);
    }
}
