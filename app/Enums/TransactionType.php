<?php

namespace App\Enums;

enum TransactionType: string
{
    case Deposit = 'deposit';
    case Withdrawal = 'withdrawal';

    /**
     * Get the Indonesian display label for the transaction type.
     */
    public function label(): string
    {
        return match ($this) {
            self::Deposit => 'Slip Setoran',
            self::Withdrawal => 'Slip Penarikan',
        };
    }
}
