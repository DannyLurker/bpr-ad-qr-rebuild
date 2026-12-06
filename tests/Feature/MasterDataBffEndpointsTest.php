<?php

use App\Enums\ApiErrorCode;
use App\Enums\MasterDataProjection;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Yaml\Yaml;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withHeader;

// covers: AC-5, AC-6
test('BFF master data lookup endpoints require auth, reject GET with 405, and attach throttle:60,1 middleware', function () {
    postJson(route('bff.master-data.lookup-cif'), ['cif' => '000101'])
        ->assertUnauthorized()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('error.code', ApiErrorCode::Unauthenticated->value);

    postJson(route('bff.master-data.lookup-account'), ['account_number' => '1001000101'])
        ->assertUnauthorized()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('error.code', ApiErrorCode::Unauthenticated->value);

    $user = User::factory()->admin()->create();
    actingAs($user);

    getJson(route('bff.master-data.lookup-cif'))
        ->assertMethodNotAllowed()
        ->assertJsonPath('error.code', ApiErrorCode::MethodNotAllowed->value);

    getJson(route('bff.master-data.lookup-account'))
        ->assertMethodNotAllowed()
        ->assertJsonPath('error.code', ApiErrorCode::MethodNotAllowed->value);

    $cifRoute = Route::getRoutes()->getByName('bff.master-data.lookup-cif');
    $accountRoute = Route::getRoutes()->getByName('bff.master-data.lookup-account');

    expect($cifRoute?->gatherMiddleware())->toContain('auth', 'throttle:60,1')
        ->and($accountRoute?->gatherMiddleware())->toContain('auth', 'throttle:60,1');
});

// covers: AC-5
test('LookupCifRequest and LookupAccountRequest trim inputs and return 422 before role checks run', function () {
    $kioskUser = User::factory()->lobbyDevice()->create();
    actingAs($kioskUser);

    // Trimmed CIF succeeds and preserves leading zeros
    postJson(route('bff.master-data.lookup-cif'), ['cif' => '  000101  ', 'projection' => '   '])
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('message', 'Data nasabah ditemukan.')
        ->assertJsonPath('data.cif', '000101');

    // Trimmed account_number succeeds
    postJson(route('bff.master-data.lookup-account'), ['account_number' => '  1001000101  '])
        ->assertOk()
        ->assertJsonPath('message', 'Data nasabah ditemukan.')
        ->assertJsonPath('data.matched_norek', '1001000101');

    // Invalid projection fails with 422 (before role check) even for lobby_device
    postJson(route('bff.master-data.lookup-cif'), [
        'cif' => '000101',
        'projection' => 'invalid_projection',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', ApiErrorCode::ValidationError->value)
        ->assertJsonStructure(['error' => ['details' => ['projection']]]);

    postJson(route('bff.master-data.lookup-account'), [
        'account_number' => '1001000101',
        'projection' => 'invalid_projection',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', ApiErrorCode::ValidationError->value)
        ->assertJsonStructure(['error' => ['details' => ['projection']]]);

    // Invalid cif and account_number payloads return 422
    foreach (
        [
            ['cif' => '   '],
            ['cif' => '000101!'],
            ['cif' => str_repeat('1', 33)],
        ] as $invalidCifPayload
    ) {
        postJson(route('bff.master-data.lookup-cif'), $invalidCifPayload)
            ->assertUnprocessable()
            ->assertJsonPath('error.code', ApiErrorCode::ValidationError->value)
            ->assertJsonStructure(['error' => ['details' => ['cif']]]);
    }

    foreach (
        [
            ['account_number' => '   '],
            ['account_number' => '123'],
            ['account_number' => '1001/0001'],
            ['account_number' => str_repeat('1', 33)],
        ] as $invalidAccountPayload
    ) {
        postJson(route('bff.master-data.lookup-account'), $invalidAccountPayload)
            ->assertUnprocessable()
            ->assertJsonPath('error.code', ApiErrorCode::ValidationError->value)
            ->assertJsonStructure(['error' => ['details' => ['account_number']]]);
    }
});

// covers: AC-5, AC-6
test('lobby_device receives pre_pin on lookup-cif, deposit_only on lookup-account, and 403 on unauthorized projections', function () {
    $kioskUser = User::factory()->lobbyDevice()->create();
    actingAs($kioskUser);

    config([
        'bpr.master_data.driver' => 'mock',
    ]);

    $cifResponse = postJson(route('bff.master-data.lookup-cif'), ['cif' => '000655']);
    $cifResponse
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Data nasabah ditemukan.')
        ->assertJsonPath('data', [
            'cif' => '000655',
            'exists' => true,
            'masked_name' => 'g*',
            'account_count' => 3,
            'allowed_transactions' => [],
        ]);

    $accountResponse = postJson(route('bff.master-data.lookup-account'), ['account_number' => '1000655002']);
    $accountResponse
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Data nasabah ditemukan.')
        ->assertJsonPath('data', [
            'matched_norek' => '1000655002',
            'kdunit' => '100',
            'produk' => 'D',
            'produk_label' => 'Deposito',
            'masked_name' => 'g*',
            'allowed_transactions' => ['deposit'],
        ]);

    foreach ([MasterDataProjection::Kiosk, MasterDataProjection::DepositOnly, MasterDataProjection::Staff] as $forbiddenProjection) {
        postJson(route('bff.master-data.lookup-cif'), [
            'cif' => '000655',
            'projection' => $forbiddenProjection->value,
        ])
            ->assertForbidden()
            ->assertJsonPath('error.code', ApiErrorCode::Forbidden->value);
    }

    foreach ([MasterDataProjection::Kiosk, MasterDataProjection::PrePin, MasterDataProjection::Staff] as $forbiddenProjection) {
        postJson(route('bff.master-data.lookup-account'), [
            'account_number' => '1000655002',
            'projection' => $forbiddenProjection->value,
        ])
            ->assertForbidden()
            ->assertJsonPath('error.code', ApiErrorCode::Forbidden->value);
    }
});

// covers: AC-5, AC-6
test('admin and super_admin receive staff projection with balances and write activity_logs audit rows', function () {
    $admin = User::factory()->admin()->create();
    actingAs($admin);

    $response = withHeader('X-Request-Id', 'staff-lookup-001')
        ->postJson(route('bff.master-data.lookup-cif'), ['cif' => '000655']);

    $response
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Request-Id', 'staff-lookup-001')
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Data nasabah ditemukan.')
        ->assertJsonPath('data.cif', '000655')
        ->assertJsonPath('data.nama_cif', 'gab')
        ->assertJsonCount(3, 'data.accounts')
        ->assertJsonPath('data.accounts.0.saldo', '123123.00')
        ->assertJsonPath('data.accounts.1.produk_label', 'Deposito')
        ->assertJsonPath('meta.request_id', 'staff-lookup-001');

    expect($response->json('data'))->not->toHaveKey('matched_norek');

    $log = ActivityLog::query()->first();
    expect($log)->not->toBeNull()
        ->and($log?->actor_user_id)->toBe($admin->id)
        ->and($log?->action)->toBe('master_data.balance_viewed')
        ->and($log?->target_id)->toBe('000655')
        ->and($log?->metadata['request_id'] ?? null)->toBe('staff-lookup-001');
});

// covers: AC-4, AC-5
test('BFF lookup endpoints render Indonesian error envelopes for 404, 502, and 504 failures', function () {
    config([
        'app.debug' => false,
        'bpr.master_data.mock_fail_triggers' => true,
    ]);

    $admin = User::factory()->admin()->create();
    actingAs($admin);

    postJson(route('bff.master-data.lookup-cif'), ['cif' => '888888'])
        ->assertNotFound()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('error.code', ApiErrorCode::NotFound->value)
        ->assertJsonPath('message', ApiErrorCode::NotFound->defaultMessage());

    postJson(route('bff.master-data.lookup-account'), ['account_number' => '999502'])
        ->assertStatus(502)
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('error.code', ApiErrorCode::BadGateway->value)
        ->assertJsonPath('message', ApiErrorCode::BadGateway->defaultMessage());

    postJson(route('bff.master-data.lookup-cif'), ['cif' => '999504'])
        ->assertStatus(504)
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('error.code', ApiErrorCode::GatewayTimeout->value)
        ->assertJsonPath('message', ApiErrorCode::GatewayTimeout->defaultMessage());
});

// covers: AC-7
test('openapi.yaml defines master data lookup endpoints, request schemas, projection enum, and MasterDataLookupData oneOf union', function () {
    /** @var array<string, mixed> $spec */
    $spec = Yaml::parseFile(base_path('openapi/openapi.yaml'));

    /** @var array<string, array<string, mixed>> $paths */
    $paths = $spec['paths'] ?? [];
    expect($paths)->toHaveKeys([
        '/bff/master-data/lookup-cif',
        '/bff/master-data/lookup-account',
    ]);

    expect($paths['/bff/master-data/lookup-cif']['post']['responses'] ?? [])
        ->toHaveKeys(['200', '401', '403', '404', '405', '422', '429', '502', '504']);
    expect($paths['/bff/master-data/lookup-account']['post']['responses'] ?? [])
        ->toHaveKeys(['200', '401', '403', '404', '405', '422', '429', '502', '504']);

    /** @var array<string, array<string, mixed>> $schemas */
    $schemas = $spec['components']['schemas'] ?? [];

    expect($schemas)->toHaveKeys([
        'MasterDataProjection',
        'MasterDataTransactionType',
        'LookupCifRequest',
        'LookupAccountRequest',
        'MasterDataPrePinData',
        'MasterDataDepositOnlyData',
        'MasterDataAccountData',
        'MasterDataFullData',
        'MasterDataLookupData',
    ]);

    $yamlProjections = $schemas['MasterDataProjection']['enum'] ?? [];
    $phpProjections = array_map(static fn (MasterDataProjection $case): string => $case->value, MasterDataProjection::cases());
    expect($yamlProjections)->toBe($phpProjections);

    expect($schemas['MasterDataLookupData']['oneOf'] ?? [])->toBe([
        ['$ref' => '#/components/schemas/MasterDataPrePinData'],
        ['$ref' => '#/components/schemas/MasterDataDepositOnlyData'],
        ['$ref' => '#/components/schemas/MasterDataFullData'],
    ]);
});
