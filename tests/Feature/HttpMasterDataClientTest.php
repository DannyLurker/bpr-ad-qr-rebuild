<?php

use App\Services\MasterData\Contracts\MasterDataClientInterface;
use App\Services\MasterData\Data\MasterDataProbeResult;
use App\Services\MasterData\Exceptions\MasterDataNotFoundException;
use App\Services\MasterData\Exceptions\MasterDataTimeoutException;
use App\Services\MasterData\Exceptions\MasterDataUpstreamException;
use App\Services\MasterData\HttpMasterDataClient;
use App\Services\MasterData\MockMasterDataClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;

// covers: AC-1
test('MasterDataClientInterface resolves lazily from config bpr.master_data.driver and rejects invalid drivers', function () {
    config(['bpr.master_data.driver' => 'mock']);
    expect(app(MasterDataClientInterface::class))->toBeInstanceOf(MockMasterDataClient::class);

    config(['bpr.master_data.driver' => 'http']);
    expect(app(MasterDataClientInterface::class))->toBeInstanceOf(HttpMasterDataClient::class);

    config(['bpr.master_data.driver' => 'soap']);
    expect(fn () => app(MasterDataClientInterface::class))
        ->toThrow(InvalidArgumentException::class, 'Unsupported master data driver [soap].');
});

test('mock probe reports simulation without making a network request', function () {
    Http::preventStrayRequests();

    $result = app(MockMasterDataClient::class)->probe();

    expect($result)->toEqual(new MasterDataProbeResult('mock', 'simulation', null, null));
    Http::assertNothingSent();
});

test('http probe records any HTTP status as reachable without sending an auth header', function (int $status) {
    Http::preventStrayRequests();
    config(['bpr.master_data.http' => [
        'base_url' => 'https://bank.internal/api/',
        'auth_header' => 'Authorization',
        'auth_scheme' => 'Bearer',
        'auth_token' => 'secret-token-123',
        'verify_tls' => false,
    ]]);
    Http::fake(['https://bank.internal/api/*' => Http::response('', $status)]);

    $result = app(HttpMasterDataClient::class)->probe();

    expect($result->mode)->toBe('http')
        ->and($result->state)->toBe('reachable')
        ->and($result->httpStatus)->toBe($status)
        ->and($result->latencyMs)->toBeGreaterThanOrEqual(0);

    Http::assertSent(fn (HttpClientRequest $request): bool => $request->method() === 'GET'
        && $request->url() === 'https://bank.internal/api/'
        && ! $request->hasHeader('Authorization'));
})->with([200, 404]);

test('http probe reports connection failures as unreachable with measured latency', function () {
    Http::preventStrayRequests();
    config(['bpr.master_data.http' => [
        'base_url' => 'https://bank.internal/api',
        'verify_tls' => true,
    ]]);
    Http::fake(['https://bank.internal/api' => Http::failedConnection()]);

    $result = app(HttpMasterDataClient::class)->probe();

    expect($result->mode)->toBe('http')
        ->and($result->state)->toBe('unreachable')
        ->and($result->httpStatus)->toBeNull()
        ->and($result->latencyMs)->toBeGreaterThanOrEqual(0);
});

test('http probe reports a blank or invalid base URL as not configured without a request', function (?string $baseUrl) {
    Http::preventStrayRequests();
    config(['bpr.master_data.http' => [
        'base_url' => $baseUrl,
    ]]);
    Http::fake();

    $result = app(HttpMasterDataClient::class)->probe();

    expect($result)->toEqual(new MasterDataProbeResult('http', 'not_configured', null, null));
    Http::assertNothingSent();
})->with([
    'blank' => ['  '],
    'invalid scheme' => ['ftp://bank.internal'],
    'missing' => [null],
]);

// covers: AC-2
test('http probe reports plain HTTP base URLs as not configured in production without a request', function () {
    Http::preventStrayRequests();
    config(['bpr.master_data.http' => [
        'base_url' => 'http://bank.internal/api',
        'verify_tls' => true,
    ]]);
    app()->detectEnvironment(static fn (): string => 'production');
    Http::fake();

    $result = app(HttpMasterDataClient::class)->probe();

    expect($result)->toEqual(new MasterDataProbeResult('http', 'not_configured', null, null));
    Http::assertNothingSent();
});

test('http probe forwards TLS verification and its own timeouts to the HTTP client', function () {
    Http::preventStrayRequests();
    config(['bpr.master_data.http' => [
        'base_url' => 'https://bank.internal/api',
        'verify_tls' => false,
    ]]);
    $capturedOptions = null;
    Http::fake(function ($request, $options) use (&$capturedOptions) {
        $capturedOptions = $options;

        return Http::response('', 200);
    });

    app(HttpMasterDataClient::class)->probe();

    expect($capturedOptions['verify'] ?? null)->toBeFalse()
        ->and($capturedOptions['timeout'] ?? null)->toBe(3)
        ->and($capturedOptions['connect_timeout'] ?? null)->toBe(2);
});

// covers: AC-3
test('HttpMasterDataClient sends JSON POST payloads without diterima, preserves auth headers, and caches nothing', function () {
    config([
        'bpr.master_data.http' => [
            'base_url' => 'https://bank.internal/api/',
            'cif_path' => '/customers/lookup',
            'account_path' => '/accounts/lookup',
            'cif_payload_key' => 'cif',
            'account_payload_key' => 'account_number',
            'auth_header' => 'Authorization',
            'auth_scheme' => 'Bearer',
            'auth_token' => 'secret-token-123',
            'timeout' => 8,
            'connect_timeout' => 3,
            'retry_times' => 1,
            'retry_sleep_ms' => 0,
            'verify_tls' => true,
        ],
    ]);

    Http::fake([
        'https://bank.internal/api/customers/lookup' => Http::sequence()
            ->push([
                'status' => ['code' => '000', 'message' => 'Success'],
                'balasan' => [[
                    'kdunit' => '100',
                    'produk' => 'T',
                    'norek' => '1000655001',
                    'cif' => '000655',
                    'nama_cif' => 'gab',
                    'nama_rek' => '',
                    'nama_rekening' => 'gab',
                    'tanggal_buka' => '2014-06-05',
                    'saldo' => '123123.00',
                ]],
            ], 200)
            ->push([
                'status' => ['code' => '000', 'message' => 'Success'],
                'balasan' => [[
                    'kdunit' => '100',
                    'produk' => 'T',
                    'norek' => '1000655001',
                    'cif' => '000655',
                    'nama_cif' => 'gab',
                    'nama_rek' => '',
                    'nama_rekening' => 'gab',
                    'tanggal_buka' => '2014-06-05',
                    'saldo' => '999000.00',
                ]],
            ], 200),
        'https://bank.internal/api/accounts/lookup' => Http::response([
            'status' => ['code' => '000', 'message' => 'Success'],
            'balasan' => [[
                'kdunit' => '100',
                'produk' => 'D',
                'norek' => '1000655002',
                'cif' => '000655',
                'nama_cif' => 'gab',
                'nama_rek' => null,
                'nama_rekening' => 'gab',
                'tanggal_buka' => '2026-11-09',
                'saldo' => '500000.00',
            ]],
        ], 200),
    ]);

    $client = app(HttpMasterDataClient::class);

    $first = $client->findByCif(' 000655 ');
    $second = $client->findByCif('000655');
    $byAccount = $client->findByAccountNumber('1000655002');

    expect($first->cif)->toBe('000655')
        ->and($first->accounts[0]->saldo)->toBe('123123.00')
        ->and($second->accounts[0]->saldo)->toBe('999000.00')
        ->and($byAccount->accounts[0]->produkLabel)->toBe('Deposito')
        ->and($byAccount->accounts[0]->namaRek)->toBe('');

    Http::assertSentCount(3);
    Http::assertSent(function (HttpClientRequest $request): bool {
        if ($request->url() === 'https://bank.internal/api/customers/lookup') {
            return $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Bearer secret-token-123')
                && $request->data() === ['cif' => '000655']
                && ! array_key_exists('diterima', $request->data());
        }

        if ($request->url() === 'https://bank.internal/api/accounts/lookup') {
            return $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Bearer secret-token-123')
                && $request->data() === ['account_number' => '1000655002']
                && ! array_key_exists('diterima', $request->data());
        }

        return false;
    });
});

// covers: AC-3
test('HttpMasterDataClient omits auth header when auth_token is blank and supports raw token without scheme', function () {
    config([
        'bpr.master_data.http' => [
            'base_url' => 'https://bank.internal',
            'cif_path' => '/customers/lookup',
            'account_path' => '/accounts/lookup',
            'cif_payload_key' => 'cif',
            'account_payload_key' => 'account_number',
            'auth_header' => 'X-Bank-Key',
            'auth_scheme' => '',
            'auth_token' => '',
            'timeout' => 8,
            'connect_timeout' => 3,
            'retry_times' => 0,
            'retry_sleep_ms' => 0,
            'verify_tls' => false,
        ],
    ]);

    Http::fake([
        '*' => Http::response([
            'status' => ['code' => '000'],
            'balasan' => [[
                'kdunit' => '100',
                'produk' => 'T',
                'norek' => '1001000101',
                'cif' => '000101',
                'nama_cif' => 'Budi',
                'nama_rek' => 'Budi',
                'nama_rekening' => 'Budi',
                'tanggal_buka' => '2020-03-15',
                'saldo' => '5000000.00',
            ]],
        ], 200),
    ]);

    $client = app(HttpMasterDataClient::class);
    $client->findByCif('000101');

    Http::assertSent(fn (HttpClientRequest $request): bool => ! $request->hasHeader('X-Bank-Key'));

    config(['bpr.master_data.http.auth_token' => 'raw-key-xyz']);
    $client->findByCif('000101');

    Http::assertSent(fn (HttpClientRequest $request): bool => $request->hasHeader('X-Bank-Key', 'raw-key-xyz'));
});

// covers: AC-3, AC-4
test('HttpMasterDataClient retries once on 5xx responses and recovers on subsequent 200', function () {
    config([
        'bpr.master_data.http' => [
            'base_url' => 'https://bank.internal',
            'cif_path' => '/customers/lookup',
            'account_path' => '/accounts/lookup',
            'cif_payload_key' => 'cif',
            'account_payload_key' => 'account_number',
            'auth_header' => 'Authorization',
            'auth_scheme' => 'Bearer',
            'auth_token' => null,
            'timeout' => 8,
            'connect_timeout' => 3,
            'retry_times' => 1,
            'retry_sleep_ms' => 0,
            'verify_tls' => true,
        ],
    ]);

    Http::fake([
        'https://bank.internal/customers/lookup' => Http::sequence()
            ->push(['error' => 'temp'], 503)
            ->push([
                'status' => ['code' => '000'],
                'balasan' => [[
                    'kdunit' => '100',
                    'produk' => 'T',
                    'norek' => '1001000101',
                    'cif' => '000101',
                    'nama_cif' => 'Budi',
                    'nama_rek' => 'Budi',
                    'nama_rekening' => 'Budi',
                    'tanggal_buka' => '2020-03-15',
                    'saldo' => '5000000.00',
                ]],
            ], 200),
    ]);

    $client = app(HttpMasterDataClient::class);
    expect($client->findByCif('000101')->cif)->toBe('000101');
    Http::assertSentCount(2);
});

// covers: AC-3, AC-4
test('HttpMasterDataClient never retries 4xx responses and maps 404 vs other 4xx errors', function (int $status, string $expectedException) {
    config([
        'bpr.master_data.http' => [
            'base_url' => 'https://bank.internal',
            'cif_path' => '/customers/lookup',
            'account_path' => '/accounts/lookup',
            'cif_payload_key' => 'cif',
            'account_payload_key' => 'account_number',
            'auth_header' => 'Authorization',
            'auth_scheme' => 'Bearer',
            'auth_token' => null,
            'timeout' => 8,
            'connect_timeout' => 3,
            'retry_times' => 1,
            'retry_sleep_ms' => 0,
            'verify_tls' => true,
        ],
    ]);

    Http::fake([
        'https://bank.internal/customers/lookup' => Http::sequence()
            ->push('Error', $status)
            ->push([
                'status' => ['code' => '000'],
                'balasan' => [],
            ], 200),
    ]);

    $client = app(HttpMasterDataClient::class);

    expect(fn () => $client->findByCif('000101'))->toThrow($expectedException);
    Http::assertSentCount(1);
})->with([
    'HTTP 404' => [404, MasterDataNotFoundException::class],
    'HTTP 400' => [400, MasterDataUpstreamException::class],
]);

// covers: AC-3, AC-4
test('HttpMasterDataClient retries once on ConnectionException and classifies timeouts as 504 vs other failures as 502', function (string $exceptionMessage, string $expectedException) {
    config([
        'bpr.master_data.http' => [
            'base_url' => 'https://bank.internal',
            'cif_path' => '/customers/lookup',
            'account_path' => '/accounts/lookup',
            'cif_payload_key' => 'cif',
            'account_payload_key' => 'account_number',
            'auth_header' => 'Authorization',
            'auth_scheme' => 'Bearer',
            'auth_token' => null,
            'timeout' => 8,
            'connect_timeout' => 3,
            'retry_times' => 1,
            'retry_sleep_ms' => 0,
            'verify_tls' => true,
        ],
    ]);

    $attempts = 0;
    Http::fake(function () use (&$attempts, $exceptionMessage): never {
        $attempts++;
        throw new ConnectionException($exceptionMessage);
    });

    $client = app(HttpMasterDataClient::class);

    expect(fn () => $client->findByAccountNumber('1001000101'))->toThrow($expectedException);
    expect($attempts)->toBe(2);
})->with([
    'cURL timeout' => ['cURL error 28: Operation timed out after 8001 milliseconds', MasterDataTimeoutException::class],
    'connection refused' => ['cURL error 7: Connection refused', MasterDataUpstreamException::class],
]);

// covers: AC-3, AC-4
test('HttpMasterDataClient throws MasterDataUpstreamException when required config is missing or invalid', function (array $override) {
    Http::fake();

    config([
        'bpr.master_data.http' => array_merge([
            'base_url' => 'https://bank.internal',
            'cif_path' => '/customers/lookup',
            'account_path' => '/accounts/lookup',
            'cif_payload_key' => 'cif',
            'account_payload_key' => 'account_number',
            'auth_header' => 'Authorization',
            'auth_scheme' => 'Bearer',
            'auth_token' => null,
            'timeout' => 8,
            'connect_timeout' => 3,
            'retry_times' => 1,
            'retry_sleep_ms' => 0,
            'verify_tls' => true,
        ], $override),
    ]);

    $client = app(HttpMasterDataClient::class);

    expect(fn () => $client->findByCif('000101'))->toThrow(MasterDataUpstreamException::class);
    Http::assertNothingSent();
})->with([
    'null base_url' => [['base_url' => null]],
    'invalid base_url' => [['base_url' => 'ftp://bank.internal']],
    'blank cif_path' => [['cif_path' => '  ']],
    'blank account_path' => [['account_path' => '']],
    'blank auth_header' => [['auth_header' => '']],
]);

// covers: AC-3, AC-4
test('HttpMasterDataClient rejects plain HTTP base URLs in production', function () {
    config([
        'bpr.master_data.http' => [
            'base_url' => 'http://bank.internal',
            'cif_path' => '/customers/lookup',
            'account_path' => '/accounts/lookup',
            'cif_payload_key' => 'cif',
            'account_payload_key' => 'account_number',
            'auth_header' => 'Authorization',
            'auth_scheme' => 'Bearer',
            'auth_token' => 'secret-token',
            'timeout' => 8,
            'connect_timeout' => 3,
            'retry_times' => 1,
            'retry_sleep_ms' => 0,
            'verify_tls' => true,
        ],
    ]);

    app()->detectEnvironment(static fn (): string => 'production');
    Http::fake();

    $client = app(HttpMasterDataClient::class);

    expect(fn () => $client->findByCif('000101'))->toThrow(MasterDataUpstreamException::class);
    Http::assertNothingSent();
});
