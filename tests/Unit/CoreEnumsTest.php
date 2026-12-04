<?php

use App\Enums\RoleCode;
use App\Enums\TerminationReason;
use App\Enums\TransactionType;

// covers: AC-2
test('RoleCode enum defines canonical cases, Indonesian labels, and descriptions', function () {
    expect(RoleCode::cases())->toHaveCount(3)
        ->and(RoleCode::SuperAdmin->value)->toBe('super_admin')
        ->and(RoleCode::SuperAdmin->label())->toBe('Super Admin')
        ->and(RoleCode::SuperAdmin->description())->toBe('Pengelola penuh sistem dan konfigurasi')
        ->and(RoleCode::Admin->value)->toBe('admin')
        ->and(RoleCode::Admin->label())->toBe('Admin')
        ->and(RoleCode::Admin->description())->toBe('Staf operasional pengelola QR, saldo, dan reset PIN nasabah')
        ->and(RoleCode::LobbyDevice->value)->toBe('lobby_device')
        ->and(RoleCode::LobbyDevice->label())->toBe('Perangkat Lobi')
        ->and(RoleCode::LobbyDevice->description())->toBe('Terminal kios lobi untuk cetak slip transaksi nasabah');
});

// covers: AC-2
test('TerminationReason enum defines canonical cases and Indonesian labels', function () {
    expect(TerminationReason::cases())->toHaveCount(4)
        ->and(TerminationReason::RemoteAdmin->value)->toBe('remote_admin')
        ->and(TerminationReason::RemoteAdmin->label())->toBe('Dihentikan Admin')
        ->and(TerminationReason::KioskExitModal->value)->toBe('kiosk_exit_modal')
        ->and(TerminationReason::KioskExitModal->label())->toBe('Keluar dari Kios')
        ->and(TerminationReason::Expired->value)->toBe('expired')
        ->and(TerminationReason::Expired->label())->toBe('Sesi Kedaluwarsa')
        ->and(TerminationReason::System->value)->toBe('system')
        ->and(TerminationReason::System->label())->toBe('Sistem');
});

// covers: AC-2
test('TransactionType enum defines canonical cases and Indonesian labels', function () {
    expect(TransactionType::cases())->toHaveCount(2)
        ->and(TransactionType::Deposit->value)->toBe('deposit')
        ->and(TransactionType::Deposit->label())->toBe('Slip Setoran')
        ->and(TransactionType::Withdrawal->value)->toBe('withdrawal')
        ->and(TransactionType::Withdrawal->label())->toBe('Slip Penarikan');
});
