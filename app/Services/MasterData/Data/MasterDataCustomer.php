<?php

namespace App\Services\MasterData\Data;

/**
 * Normalized bank customer aggregate.
 *
 * The payload normalizer rejects an empty `balasan` list, but callers still
 * guard an empty aggregate at trust boundaries and in tests.
 */
final readonly class MasterDataCustomer
{
    /**
     * @param  list<MasterDataAccount>  $accounts
     */
    public function __construct(
        public string $cif,
        public string $namaCif,
        public array $accounts,
    ) {}

    /**
     * Locate an account within this customer by exact account number string.
     */
    public function findAccount(string $accountNumber): ?MasterDataAccount
    {
        foreach ($this->accounts as $account) {
            if ($account->norek === $accountNumber) {
                return $account;
            }
        }

        return null;
    }
}
