<?php

use App\Services\MasterData\Exceptions\MasterDataNotFoundException;
use App\Services\MasterData\Exceptions\MasterDataUpstreamException;
use App\Services\MasterData\Support\MasterDataPayloadNormalizer;
use Illuminate\Support\Facades\Http;

// covers: AC-3, AC-4
test('MasterDataPayloadNormalizer normalizes HTTP responses preserving raw names, nulls, leading zeros, and produk labels', function () {
    Http::fake([
        '*' => Http::response([
            'status' => [
                'code' => '000',
                'message' => 'Success',
            ],
            'diterima' => [
                'user_id' => 'ad174',
            ],
            'balasan' => [
                [
                    'kdunit' => ' 100 ',
                    'produk' => 'T',
                    'norek' => '0010006551',
                    'cif' => ' 000655 ',
                    'nama_cif' => '  gab  ',
                    'nama_rek' => null,
                    'nama_rekening' => 'gab',
                    'tanggal_buka' => null,
                    'saldo' => '123123.00',
                ],
                [
                    'kdunit' => '100',
                    'produk' => 'D',
                    'norek' => '1000655002',
                    'cif' => '000655',
                    'nama_cif' => '  gab  ',
                    'nama_rek' => 'Deposito Berjangka',
                    'nama_rekening' => null,
                    'tanggal_buka' => '2026-11-09',
                    'saldo' => 500000,
                ],
                [
                    'kdunit' => '100',
                    'produk' => 'K',
                    'norek' => '1000655003',
                    'cif' => '000655',
                    'nama_cif' => null,
                    'nama_rek' => '',
                    'nama_rekening' => 'gab',
                    'tanggal_buka' => '2026-11-11',
                    'saldo' => '0.00',
                ],
            ],
        ], 200),
    ]);

    $response = Http::post('https://bank.internal/customers/lookup', ['cif' => '000655']);
    $customer = (new MasterDataPayloadNormalizer)->normalizeResponse($response, 'test');

    expect($customer->cif)->toBe('000655')
        ->and($customer->namaCif)->toBe('  gab  ')
        ->and($customer->accounts)->toHaveCount(3)
        ->and($customer->accounts[0]->kdunit)->toBe('100')
        ->and($customer->accounts[0]->norek)->toBe('0010006551')
        ->and($customer->accounts[0]->produkLabel)->toBe('Tabungan')
        ->and($customer->accounts[0]->namaCif)->toBe('  gab  ')
        ->and($customer->accounts[0]->namaRek)->toBe('')
        ->and($customer->accounts[0]->namaRekening)->toBe('gab')
        ->and($customer->accounts[0]->tanggalBuka)->toBe('')
        ->and($customer->accounts[0]->saldo)->toBe('123123.00')
        ->and($customer->accounts[1]->produkLabel)->toBe('Deposito')
        ->and($customer->accounts[1]->namaRek)->toBe('Deposito Berjangka')
        ->and($customer->accounts[1]->namaRekening)->toBe('')
        ->and($customer->accounts[1]->saldo)->toBe('500000')
        ->and($customer->accounts[2]->produk)->toBe('K')
        ->and($customer->accounts[2]->produkLabel)->toBe('K')
        ->and($customer->accounts[2]->namaCif)->toBe('');
});

// covers: AC-4
test('MasterDataPayloadNormalizer validates HTTP -> JSON -> status.code -> balasan in order', function () {
    Http::fake([
        'https://bank.internal/http-404' => Http::response('not-json', 404),
        'https://bank.internal/http-500' => Http::response(['status' => ['code' => '001'], 'balasan' => []], 500),
        'https://bank.internal/bad-json' => Http::response('{invalid-json', 200),
        'https://bank.internal/missing-status' => Http::response(['balasan' => []], 200),
        'https://bank.internal/status-001' => Http::response(['status' => ['code' => '001', 'message' => 'Not found'], 'balasan' => []], 200),
        'https://bank.internal/status-004' => Http::response(['status' => ['code' => '004', 'message' => 'Missing']], 200),
        'https://bank.internal/status-999' => Http::response(['status' => ['code' => '999', 'message' => 'Error'], 'balasan' => []], 200),
        'https://bank.internal/empty-balasan' => Http::response(['status' => ['code' => '000'], 'balasan' => []], 200),
        'https://bank.internal/bad-balasan' => Http::response(['status' => ['code' => '000'], 'balasan' => ['kdunit' => '100']], 200),
        'https://bank.internal/bad-saldo' => Http::response([
            'status' => ['code' => '000'],
            'balasan' => [[
                'kdunit' => '100',
                'produk' => 'T',
                'norek' => '1001000101',
                'cif' => '000101',
                'nama_cif' => 'Budi',
                'nama_rek' => 'Budi',
                'nama_rekening' => 'Budi',
                'tanggal_buka' => '2020-01-01',
                'saldo' => '1e5',
            ]],
        ], 200),
        'https://bank.internal/bad-cif' => Http::response([
            'status' => ['code' => '000'],
            'balasan' => [[
                'kdunit' => '100',
                'produk' => 'T',
                'norek' => '1001000101',
                'cif' => '0001011',
                'nama_cif' => 'Budi',
                'nama_rek' => 'Budi',
                'nama_rekening' => 'Budi',
                'tanggal_buka' => '2020-01-01',
                'saldo' => '5000000.00',
            ]],
        ], 200),
    ]);

    $normalizer = new MasterDataPayloadNormalizer;

    expect(fn () => $normalizer->normalizeResponse(Http::post('https://bank.internal/http-404')))
        ->toThrow(MasterDataNotFoundException::class);

    expect(fn () => $normalizer->normalizeResponse(Http::post('https://bank.internal/http-500')))
        ->toThrow(MasterDataUpstreamException::class);

    expect(fn () => $normalizer->normalizeResponse(Http::post('https://bank.internal/bad-json')))
        ->toThrow(MasterDataUpstreamException::class);

    expect(fn () => $normalizer->normalizeResponse(Http::post('https://bank.internal/missing-status')))
        ->toThrow(MasterDataUpstreamException::class);

    expect(fn () => $normalizer->normalizeResponse(Http::post('https://bank.internal/status-001')))
        ->toThrow(MasterDataNotFoundException::class);

    expect(fn () => $normalizer->normalizeResponse(Http::post('https://bank.internal/status-004')))
        ->toThrow(MasterDataNotFoundException::class);

    expect(fn () => $normalizer->normalizeResponse(Http::post('https://bank.internal/status-999')))
        ->toThrow(MasterDataUpstreamException::class);

    expect(fn () => $normalizer->normalizeResponse(Http::post('https://bank.internal/empty-balasan')))
        ->toThrow(MasterDataNotFoundException::class);

    expect(fn () => $normalizer->normalizeResponse(Http::post('https://bank.internal/bad-balasan')))
        ->toThrow(MasterDataUpstreamException::class);

    expect(fn () => $normalizer->normalizeResponse(Http::post('https://bank.internal/bad-saldo')))
        ->toThrow(MasterDataUpstreamException::class);

    expect(fn () => $normalizer->normalizeResponse(Http::post('https://bank.internal/bad-cif')))
        ->toThrow(MasterDataUpstreamException::class);
});
