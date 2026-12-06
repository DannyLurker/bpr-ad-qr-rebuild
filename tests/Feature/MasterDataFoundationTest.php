<?php

use App\Enums\ApiErrorCode;
use App\Http\Responses\ApiExceptionRenderer;
use App\Services\MasterData\Exceptions\MasterDataNotFoundException;
use App\Services\MasterData\Exceptions\MasterDataTimeoutException;
use App\Services\MasterData\Exceptions\MasterDataUpstreamException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

// covers: AC-1
test('config bpr.master_data provides expected defaults for mock and http drivers', function () {
    expect(config('bpr.master_data'))->toBe([
        'driver' => 'mock',
        'mock_fail_triggers' => false,
        'http' => [
            'base_url' => null,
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
            'retry_sleep_ms' => 150,
            'verify_tls' => true,
        ],
    ]);
});

// covers: AC-1, AC-3
test('production Docker example never defaults to the mock master data driver', function () {
    $example = File::get(base_path('.env.docker.example'));

    expect($example)->toMatch('/^APP_ENV=production$/m')
        ->and($example)->toMatch('/^MASTER_DATA_DRIVER=http$/m');
});

// covers: AC-4
test('MasterData HTTP exceptions render fixed Indonesian defaults through ApiExceptionRenderer', function () {
    config(['app.debug' => false]);

    $request = Request::create('/bff/master-data/lookup-cif', 'POST');

    $cases = [
        [new MasterDataNotFoundException(new RuntimeException('leak')), 404, ApiErrorCode::NotFound],
        [new MasterDataTimeoutException(new RuntimeException('leak')), 504, ApiErrorCode::GatewayTimeout],
        [new MasterDataUpstreamException(new RuntimeException('leak')), 502, ApiErrorCode::BadGateway],
    ];

    foreach ($cases as [$exception, $status, $code]) {
        $response = ApiExceptionRenderer::render($exception, $request);

        expect($response)->not->toBeNull()
            ->and($response?->getStatusCode())->toBe($status);

        /** @var array<string, mixed> $payload */
        $payload = $response?->getData(true);

        expect($payload['success'] ?? null)->toBeFalse()
            ->and($payload['message'] ?? null)->toBe($code->defaultMessage())
            ->and($payload['error']['code'] ?? null)->toBe($code->value)
            ->and($payload['error']['details'] ?? null)->toBeNull();
    }
});
