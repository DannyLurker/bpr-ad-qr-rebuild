<?php

use App\Services\MasterData\Exceptions\MasterDataNotFoundException;
use App\Services\MasterData\Exceptions\MasterDataTimeoutException;
use App\Services\MasterData\Exceptions\MasterDataUpstreamException;
use App\Services\MasterData\MockMasterDataClient;

// covers: AC-2
test('MockMasterDataClient returns deterministic single and multi account fixtures with leading zeros intact', function () {
    $client = app(MockMasterDataClient::class);

    $single = $client->findByCif(' 000101 ');

    expect($single->cif)->toBe('000101')
        ->and($single->accounts)->toHaveCount(1)
        ->and($single->accounts[0]->norek)->toBe('1001000101')
        ->and($single->accounts[0]->produk)->toBe('T')
        ->and($single->accounts[0]->produkLabel)->toBe('Tabungan');

    $multi = $client->findByCif('000655');

    expect($multi->cif)->toBe('000655')
        ->and($multi->namaCif)->toBe('gab')
        ->and($multi->accounts)->toHaveCount(3)
        ->and($multi->accounts[0]->norek)->toBe('1000655001')
        ->and($multi->accounts[0]->produk)->toBe('T')
        ->and($multi->accounts[0]->produkLabel)->toBe('Tabungan')
        ->and($multi->accounts[0]->namaRek)->toBe('')
        ->and($multi->accounts[0]->namaRekening)->toBe('gab')
        ->and($multi->accounts[0]->saldo)->toBe('123123.00')
        ->and($multi->accounts[1]->norek)->toBe('1000655002')
        ->and($multi->accounts[1]->produk)->toBe('D')
        ->and($multi->accounts[1]->produkLabel)->toBe('Deposito')
        ->and($multi->accounts[2]->norek)->toBe('1000655003')
        ->and($multi->accounts[2]->produk)->toBe('D')
        ->and($multi->accounts[2]->produkLabel)->toBe('Deposito');
});

// covers: AC-2
test('MockMasterDataClient resolves account number lookups to owning CIF and preserves strict leading zeros', function () {
    $client = app(MockMasterDataClient::class);

    $bySingleAccount = $client->findByAccountNumber('1001000101');
    expect($bySingleAccount->cif)->toBe('000101')
        ->and($bySingleAccount->accounts)->toHaveCount(1);

    $byMultiAccount = $client->findByAccountNumber('1000655002');
    expect($byMultiAccount->cif)->toBe('000655')
        ->and($byMultiAccount->accounts)->toHaveCount(3);

    expect(fn () => $client->findByCif('101'))->toThrow(MasterDataNotFoundException::class);
    expect(fn () => $client->findByCif('655'))->toThrow(MasterDataNotFoundException::class);
    expect(fn () => $client->findByAccountNumber('9999999999'))->toThrow(MasterDataNotFoundException::class);
});

// covers: AC-2, AC-4
test('MockMasterDataClient enforces opt-in non-production failure triggers and disables them in production', function () {
    $client = app(MockMasterDataClient::class);

    // Disabled by default
    config(['bpr.master_data.mock_fail_triggers' => false]);
    expect(fn () => $client->findByCif('999504'))->toThrow(MasterDataNotFoundException::class);
    expect(fn () => $client->findByAccountNumber('999502'))->toThrow(MasterDataNotFoundException::class);

    // Enabled outside production
    config(['bpr.master_data.mock_fail_triggers' => true]);
    expect(fn () => $client->findByCif('999504'))->toThrow(MasterDataTimeoutException::class);
    expect(fn () => $client->findByAccountNumber('999504'))->toThrow(MasterDataTimeoutException::class);
    expect(fn () => $client->findByCif('999502'))->toThrow(MasterDataUpstreamException::class);
    expect(fn () => $client->findByAccountNumber('999502'))->toThrow(MasterDataUpstreamException::class);

    // Ignored whenever app()->isProduction() is true
    app()->detectEnvironment(static fn (): string => 'production');
    expect(fn () => $client->findByCif('999504'))->toThrow(MasterDataNotFoundException::class);
    expect(fn () => $client->findByAccountNumber('999502'))->toThrow(MasterDataNotFoundException::class);
});
