<?php

use App\Enums\KioskCustomerStage;
use App\Enums\KioskEntryMode;
use App\Enums\PinChangeOutcome;
use App\Enums\PinVerificationOutcome;

// covers: AC-1, AC-8
test('KioskEntryMode enum defines the two supported entry paths', function () {
    expect(KioskEntryMode::cases())->toHaveCount(2)
        ->and(KioskEntryMode::Qr->value)->toBe('qr')
        ->and(KioskEntryMode::AccountNumber->value)->toBe('account_number');
});

// covers: AC-4, AC-8
test('KioskCustomerStage enum maps every stored stage to its wire step', function () {
    expect(KioskCustomerStage::cases())->toHaveCount(6)
        ->and(KioskCustomerStage::IdentifiedPin->value)->toBe('identified_pin')
        ->and(KioskCustomerStage::IdentifiedPin->step())->toBe('pin')
        ->and(KioskCustomerStage::PinChangeRequired->value)->toBe('pin_change_required')
        ->and(KioskCustomerStage::PinChangeRequired->step())->toBe('pin_change')
        ->and(KioskCustomerStage::Verified->value)->toBe('verified')
        ->and(KioskCustomerStage::Verified->step())->toBe('verified')
        ->and(KioskCustomerStage::TransactionSelected->value)->toBe('transaction_selected')
        ->and(KioskCustomerStage::TransactionSelected->step())->toBe('transaction_form')
        ->and(KioskCustomerStage::IdentifiedDeposit->value)->toBe('identified_deposit')
        ->and(KioskCustomerStage::IdentifiedDeposit->step())->toBe('deposit_only')
        ->and(KioskCustomerStage::SlipPrinted->value)->toBe('slip_printed')
        ->and(KioskCustomerStage::SlipPrinted->step())->toBe('slip_printed');
});

// covers: AC-4, AC-5
test('PIN outcome enums define the expected verification and change states', function () {
    expect(PinVerificationOutcome::cases())->toHaveCount(3)
        ->and(PinVerificationOutcome::Verified->value)->toBe('verified')
        ->and(PinVerificationOutcome::WrongPin->value)->toBe('wrong_pin')
        ->and(PinVerificationOutcome::Locked->value)->toBe('locked')
        ->and(PinChangeOutcome::cases())->toHaveCount(3)
        ->and(PinChangeOutcome::Changed->value)->toBe('changed')
        ->and(PinChangeOutcome::Invalid->value)->toBe('invalid')
        ->and(PinChangeOutcome::Stale->value)->toBe('stale');
});
