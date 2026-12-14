<?php

namespace App\Enums;

enum MasterDataProjection: string
{
    case PrePin = 'pre_pin';
    case DepositOnly = 'deposit_only';
    case DepositSlip = 'deposit_slip';
    case Kiosk = 'kiosk';
    case Staff = 'staff';

    /**
     * Determine whether this projection may include account balances and full PII.
     */
    public function exposesBalances(): bool
    {
        return match ($this) {
            self::Kiosk, self::Staff => true,
            self::PrePin, self::DepositOnly, self::DepositSlip => false,
        };
    }
}
