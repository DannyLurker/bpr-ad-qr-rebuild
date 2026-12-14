<?php

namespace App\Services\MasterData\Support;

use App\Services\MasterData\Data\MasterDataAccount;
use App\Services\MasterData\Data\MasterDataCustomer;

/**
 * Masks customer display names for unverified `pre_pin` and `deposit_only` projections.
 */
final class CustomerNameMasker
{
    public const FALLBACK_NAME = 'Nasabah';

    /**
     * Resolve and mask the customer name from the first account for `pre_pin`.
     */
    public function maskCustomer(MasterDataCustomer $customer): string
    {
        $firstAccount = $customer->accounts[0] ?? null;

        if (! $firstAccount instanceof MasterDataAccount) {
            return self::FALLBACK_NAME;
        }

        return $this->maskFromCandidates([
            $firstAccount->namaCif,
            $firstAccount->namaRekening,
            $firstAccount->namaRek,
            $customer->namaCif,
        ]);
    }

    /**
     * Resolve and mask the account holder name from a matched account for `deposit_only`.
     */
    public function maskAccount(MasterDataAccount $account): string
    {
        return $this->maskFromCandidates([
            $account->namaRekening,
            $account->namaRek,
            $account->namaCif,
        ]);
    }

    /**
     * Resolve the unmasked account holder name from a matched account.
     *
     * Used only for the typed deposit slip form strip, where the maintainer
     * confirmed the account owner name is shown instead of the masked name.
     * The generic `deposit_only` projection stays masked.
     */
    public function accountOwnerName(MasterDataAccount $account): string
    {
        foreach ([$account->namaRekening, $account->namaRek, $account->namaCif] as $candidate) {
            if (trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        return self::FALLBACK_NAME;
    }

    /**
     * Mask a raw name string word by word (`<=1 -> '*'`, `2..3 -> 1 + '*'`, `>=4 -> 2 + '*'`).
     */
    public function mask(string $name): string
    {
        $trimmed = trim($name);

        if ($trimmed === '') {
            return self::FALLBACK_NAME;
        }

        $words = preg_split('/\s+/u', $trimmed, -1, PREG_SPLIT_NO_EMPTY);

        if ($words === false) {
            return self::FALLBACK_NAME;
        }

        $maskedWords = array_map(static function (string $word): string {
            $length = mb_strlen($word, 'UTF-8');

            if ($length <= 1) {
                return '*';
            }

            if ($length <= 3) {
                return mb_substr($word, 0, 1, 'UTF-8').'*';
            }

            return mb_substr($word, 0, 2, 'UTF-8').'*';
        }, $words);

        return implode(' ', $maskedWords);
    }

    /**
     * @param  list<string|null>  $candidates
     */
    private function maskFromCandidates(array $candidates): string
    {
        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return $this->mask($candidate);
            }
        }

        return self::FALLBACK_NAME;
    }
}
