<?php

use App\Enums\MasterDataProjection;
use App\Services\MasterData\Contracts\MasterDataClientInterface;
use App\Services\MasterData\Data\MasterDataAccount;
use App\Services\MasterData\Data\MasterDataCustomer;
use App\Services\MasterData\Exceptions\MasterDataNotFoundException;
use App\Services\MasterData\Exceptions\MasterDataTimeoutException;
use App\Services\MasterData\Exceptions\MasterDataUpstreamException;
use Symfony\Component\HttpKernel\Exception\HttpException;

// covers: AC-1, AC-4
test('MasterDataProjection defines all five projections and balance visibility rules', function () {
    expect(MasterDataProjection::cases())->toHaveCount(5)
        ->and(MasterDataProjection::PrePin->value)->toBe('pre_pin')
        ->and(MasterDataProjection::PrePin->exposesBalances())->toBeFalse()
        ->and(MasterDataProjection::DepositOnly->value)->toBe('deposit_only')
        ->and(MasterDataProjection::DepositOnly->exposesBalances())->toBeFalse()
        ->and(MasterDataProjection::DepositSlip->value)->toBe('deposit_slip')
        ->and(MasterDataProjection::DepositSlip->exposesBalances())->toBeFalse()
        ->and(MasterDataProjection::Kiosk->value)->toBe('kiosk')
        ->and(MasterDataProjection::Kiosk->exposesBalances())->toBeTrue()
        ->and(MasterDataProjection::Staff->value)->toBe('staff')
        ->and(MasterDataProjection::Staff->exposesBalances())->toBeTrue();
});

// covers: AC-1
test('MasterDataAccount preserves leading zeros, names, decimal saldo, and Indonesian product labels', function () {
    expect(MasterDataAccount::resolveProdukLabel('T'))->toBe('Tabungan')
        ->and(MasterDataAccount::resolveProdukLabel('D'))->toBe('Deposito')
        ->and(MasterDataAccount::resolveProdukLabel('X'))->toBe('X');

    $account = new MasterDataAccount(
        kdunit: '100',
        produk: 'T',
        produkLabel: MasterDataAccount::resolveProdukLabel('T'),
        norek: '1000655001',
        cif: '000655',
        namaCif: 'gab',
        namaRek: '',
        namaRekening: 'gab',
        tanggalBuka: '2014-06-05',
        saldo: '123123.00',
    );

    expect($account->toArray())->toBe([
        'kdunit' => '100',
        'produk' => 'T',
        'produk_label' => 'Tabungan',
        'norek' => '1000655001',
        'cif' => '000655',
        'nama_cif' => 'gab',
        'nama_rek' => '',
        'nama_rekening' => 'gab',
        'tanggal_buka' => '2014-06-05',
        'saldo' => '123123.00',
    ]);
});

// covers: AC-1
test('MasterDataCustomer stores accounts and finds accounts strictly by norek', function () {
    $account = new MasterDataAccount(
        kdunit: '100',
        produk: 'D',
        produkLabel: 'Deposito',
        norek: '0001000655',
        cif: '000655',
        namaCif: 'gab',
        namaRek: 'gab',
        namaRekening: 'gab',
        tanggalBuka: '2026-11-09',
        saldo: '123123.00',
    );

    $customer = new MasterDataCustomer('000655', 'gab', [$account]);

    expect($customer->findAccount('0001000655'))->toBe($account)
        ->and($customer->findAccount('1000655'))->toBeNull()
        ->and(interface_exists(MasterDataClientInterface::class))->toBeTrue();
});

// covers: AC-4
test('MasterData HTTP exceptions extend HttpException with exact status codes and empty messages', function () {
    $previous = new RuntimeException('sensitive-host.internal secret-token');

    $notFound = new MasterDataNotFoundException($previous);
    $timeout = new MasterDataTimeoutException($previous);
    $upstream = new MasterDataUpstreamException($previous);

    expect($notFound)->toBeInstanceOf(HttpException::class)
        ->and($notFound->getStatusCode())->toBe(404)
        ->and($notFound->getMessage())->toBe('')
        ->and($notFound->getPrevious())->toBe($previous)
        ->and($timeout)->toBeInstanceOf(HttpException::class)
        ->and($timeout->getStatusCode())->toBe(504)
        ->and($timeout->getMessage())->toBe('')
        ->and($timeout->getPrevious())->toBe($previous)
        ->and($upstream)->toBeInstanceOf(HttpException::class)
        ->and($upstream->getStatusCode())->toBe(502)
        ->and($upstream->getMessage())->toBe('')
        ->and($upstream->getPrevious())->toBe($previous);
});
