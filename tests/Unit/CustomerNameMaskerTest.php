<?php

use App\Services\MasterData\Data\MasterDataAccount;
use App\Services\MasterData\Data\MasterDataCustomer;
use App\Services\MasterData\Support\CustomerNameMasker;

// covers: AC-2, AC-3
test('CustomerNameMasker masks words by length and falls back to Nasabah when blank', function () {
    $masker = new CustomerNameMasker;

    expect($masker->mask(''))->toBe('Nasabah')
        ->and($masker->mask("   \t\n "))->toBe('Nasabah')
        ->and($masker->mask('A'))->toBe('*')
        ->and($masker->mask('Li'))->toBe('L*')
        ->and($masker->mask('gab'))->toBe('g*')
        ->and($masker->mask('Budi Santoso'))->toBe('Bu* Sa*')
        ->and($masker->mask('  A   Li   gab   Budi   Santoso  '))->toBe('* L* g* Bu* Sa*')
        ->and($masker->mask('Éka Pratiwi'))->toBe('É* Pr*');
});

// covers: AC-2, AC-3
test('CustomerNameMasker resolves pre_pin from accounts[0] and deposit_only from matched account', function () {
    $masker = new CustomerNameMasker;

    $blankAccount = new MasterDataAccount(
        kdunit: '100',
        produk: 'T',
        produkLabel: 'Tabungan',
        norek: '1001000101',
        cif: '000101',
        namaCif: '   ',
        namaRek: '',
        namaRekening: '',
        tanggalBuka: '2020-03-15',
        saldo: '1000.00',
    );

    $blankCustomer = new MasterDataCustomer('000101', '', [$blankAccount]);

    expect($masker->maskCustomer($blankCustomer))->toBe('Nasabah')
        ->and($masker->maskAccount($blankAccount))->toBe('Nasabah');

    $account = new MasterDataAccount(
        kdunit: '100',
        produk: 'T',
        produkLabel: 'Tabungan',
        norek: '1000655001',
        cif: '000655',
        namaCif: 'Ahmad Fauzi',
        namaRek: 'Tabungan Anak',
        namaRekening: 'Siti Aminah',
        tanggalBuka: '2014-06-05',
        saldo: '123123.00',
    );

    $customer = new MasterDataCustomer('000655', 'Ahmad Fauzi', [$account]);

    expect($masker->maskCustomer($customer))->toBe('Ah* Fa*')
        ->and($masker->maskAccount($account))->toBe('Si* Am*');
});
