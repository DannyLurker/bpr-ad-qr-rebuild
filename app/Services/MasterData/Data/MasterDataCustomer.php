<?php

namespace App\Services\MasterData\Data;

/**
 * Normalized bank customer aggregate containing one or more accounts.
 */
final readonly class MasterDataCustomer
{
    /**
     * @param  non-empty-list<MasterDataAccount>  $accounts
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
