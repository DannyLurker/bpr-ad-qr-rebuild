<?php

namespace App\Enums;

/**
 * Customer journey stages persisted in the kiosk session under `kiosk.customer.stage`.
 *
 * `idle` is the absence of the session key, while `locked` and `expired` are
 * derived from `customer_pins.locked_until` and the idle window.
 */
enum KioskCustomerStage: string
{
    case IdentifiedPin = 'identified_pin';
    case PinChangeRequired = 'pin_change_required';
    case Verified = 'verified';
    case TransactionSelected = 'transaction_selected';
    case IdentifiedDeposit = 'identified_deposit';
    case SlipPrinted = 'slip_printed';

    /**
     * Map the stored stage to the wire step returned to the kiosk client.
     */
    public function step(): string
    {
        return match ($this) {
            self::IdentifiedPin => 'pin',
            self::PinChangeRequired => 'pin_change',
            self::Verified => 'verified',
            self::TransactionSelected => 'transaction_form',
            self::IdentifiedDeposit => 'deposit_only',
            self::SlipPrinted => 'slip_printed',
        };
    }
}
