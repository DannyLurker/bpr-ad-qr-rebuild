<?php

use App\Enums\ApiErrorCode;
use App\Enums\MasterDataProjection;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\User;
use App\Services\MasterData\Contracts\MasterDataClientInterface;
use App\Services\MasterData\Data\MasterDataAccount;
use App\Services\MasterData\Data\MasterDataCustomer;
use App\Services\MasterData\Data\MasterDataProbeResult;
use App\Services\MasterData\Exceptions\MasterDataNotFoundException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Yaml\Yaml;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertGuest;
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
    $requiredMiddleware = ['auth', 'active', 'password.changed', 'role:super_admin,admin,lobby_device', 'lobby.lock', 'throttle:60,1'];

    expect($cifRoute?->gatherMiddleware())->toContain(...$requiredMiddleware)
        ->and($accountRoute?->gatherMiddleware())->toContain(...$requiredMiddleware);
});

// covers: AC-5
test('LookupCifRequest and LookupAccountRequest trim inputs and return 422 before role checks run', function () {
    $kioskUser = actingAsLobbyDevice();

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
            ['cif' => '00101'],
            ['cif' => '0001011'],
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
    $kioskUser = actingAsLobbyDevice();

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

    foreach ([MasterDataProjection::Kiosk, MasterDataProjection::DepositOnly, MasterDataProjection::DepositSlip, MasterDataProjection::Staff] as $forbiddenProjection) {
        postJson(route('bff.master-data.lookup-cif'), [
            'cif' => '000655',
            'projection' => $forbiddenProjection->value,
        ])
            ->assertForbidden()
            ->assertJsonPath('error.code', ApiErrorCode::Forbidden->value);
    }

    foreach ([MasterDataProjection::Kiosk, MasterDataProjection::PrePin, MasterDataProjection::DepositSlip, MasterDataProjection::Staff] as $forbiddenProjection) {
        postJson(route('bff.master-data.lookup-account'), [
            'account_number' => '1000655002',
            'projection' => $forbiddenProjection->value,
        ])
            ->assertForbidden()
            ->assertJsonPath('error.code', ApiErrorCode::Forbidden->value);
    }
});

// covers: AC-2, AC-5, AC-6
test('admin receives an audited name only projection while super_admin receives audited bank projections', function () {
    $admin = User::factory()->admin()->create();
    actingAs($admin);

    $response = withHeader('X-Request-Id', 'staff-lookup-001')
        ->postJson(route('bff.master-data.lookup-cif'), [
            'cif' => '000655',
            'projection' => MasterDataProjection::Staff->value,
        ]);

    $response
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Request-Id', 'staff-lookup-001')
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Nama nasabah ditemukan. Data rekening dan saldo hanya dapat dilihat oleh Super Admin.')
        ->assertJsonPath('data.cif', '000655')
        ->assertJsonPath('data.nama_cif', 'gab')
        ->assertJsonMissingPath('data.accounts')
        ->assertJsonMissingPath('data.saldo')
        ->assertJsonPath('meta.request_id', 'staff-lookup-001');

    $nameAudit = ActivityLog::query()
        ->where('action', 'master_data.customer_name_viewed')
        ->sole();

    expect(array_keys($response->json('data')))->toBe(['cif', 'nama_cif'])
        ->and($nameAudit->actor_user_id)->toBe($admin->id)
        ->and($nameAudit->target_id)->toBe('000655')
        ->and($nameAudit->metadata)->toMatchArray(['request_id' => 'staff-lookup-001'])
        ->and($nameAudit->metadata)->not->toHaveKeys(['nama_cif', 'accounts', 'saldo']);

    $accountResponse = postJson(route('bff.master-data.lookup-account'), ['account_number' => '1000655002']);
    $accountResponse
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Pencarian berhasil diproses. Data nasabah dari server bank hanya dapat dilihat oleh Super Admin.')
        ->assertJsonPath('data', null);

    expect(ActivityLog::query()->where('action', 'master_data.customer_name_viewed')->count())->toBe(1);

    $superAdmin = User::factory()->superAdmin()->create();
    actingAs($superAdmin);

    $staffResponse = withHeader('X-Request-Id', 'super-staff-001')
        ->postJson(route('bff.master-data.lookup-cif'), ['cif' => '000655']);

    $staffResponse
        ->assertOk()
        ->assertJsonPath('message', 'Data nasabah ditemukan.')
        ->assertJsonPath('data.cif', '000655')
        ->assertJsonPath('data.nama_cif', 'gab')
        ->assertJsonCount(3, 'data.accounts')
        ->assertJsonPath('data.accounts.0.saldo', '123123.00')
        ->assertJsonPath('meta.request_id', 'super-staff-001');

    $staffLog = ActivityLog::query()
        ->where('action', 'master_data.balance_viewed')
        ->first();
    expect($staffLog?->actor_user_id)->toBe($superAdmin->id)
        ->and($staffLog?->action)->toBe('master_data.balance_viewed')
        ->and($staffLog?->target_id)->toBe('000655')
        ->and($staffLog?->metadata['request_id'] ?? null)->toBe('super-staff-001');

    $accountResponse = withHeader('X-Request-Id', 'super-account-001')
        ->postJson(route('bff.master-data.lookup-account'), ['account_number' => '1000655002']);

    $accountResponse
        ->assertOk()
        ->assertJsonPath('message', 'Data nasabah ditemukan.')
        ->assertJsonPath('data.cif', '000655')
        ->assertJsonPath('data.matched_norek', '1000655002')
        ->assertJsonCount(3, 'data.accounts')
        ->assertJsonPath('meta.request_id', 'super-account-001');

    $accountLog = ActivityLog::query()->latest('id')->first();
    expect($accountLog?->actor_user_id)->toBe($superAdmin->id)
        ->and($accountLog?->actor_role_id)->toBe($superAdmin->role_id)
        ->and($accountLog?->action)->toBe('master_data.balance_viewed')
        ->and($accountLog?->target_type)->toBe('customer')
        ->and($accountLog?->target_id)->toBe('000655')
        ->and($accountLog?->metadata)->toMatchArray([
            'lookup_type' => 'account_number',
            'projection' => 'staff',
            'account_count' => 3,
            'request_id' => 'super-account-001',
            'matched_norek' => '1000655002',
        ])
        ->and($accountLog?->metadata)->not->toHaveKeys(['saldo', 'nama_cif', 'nama_rek', 'nama_rekening']);

    // Explicit kiosk inspection by Super Admin still audits the balance view without logging balances or PII.
    postJson(route('bff.master-data.lookup-cif'), [
        'cif' => '000655',
        'projection' => MasterDataProjection::Kiosk->value,
    ])
        ->assertOk()
        ->assertJsonPath('data.allowed_transactions', ['deposit', 'withdrawal'])
        ->assertJsonPath('data.accounts.0.saldo', '123123.00');

    $kioskLog = ActivityLog::query()->latest('id')->first();
    expect(ActivityLog::query()->where('action', 'master_data.customer_name_viewed')->count())->toBe(1)
        ->and(ActivityLog::query()->where('action', 'master_data.balance_viewed')->count())->toBe(3)
        ->and($kioskLog?->actor_user_id)->toBe($superAdmin->id)
        ->and($kioskLog?->action)->toBe('master_data.balance_viewed')
        ->and($kioskLog?->metadata)->toMatchArray([
            'lookup_type' => 'cif',
            'projection' => 'kiosk',
            'account_count' => 3,
        ])
        ->and($kioskLog?->metadata)->not->toHaveKeys(['saldo', 'nama_cif', 'nama_rek', 'nama_rekening']);
});

// covers: AC-3, AC-4, AC-5
test('BFF endpoints work end-to-end with HttpMasterDataClient preserving raw names and mapping upstream errors', function () {
    config([
        'app.debug' => false,
        'bpr.master_data.driver' => 'http',
        'bpr.master_data.http' => [
            'base_url' => 'https://bank.internal',
            'cif_path' => '/customers/lookup',
            'account_path' => '/accounts/lookup',
            'cif_payload_key' => 'cif',
            'account_payload_key' => 'account_number',
            'auth_header' => 'Authorization',
            'auth_scheme' => 'Bearer',
            'auth_token' => 'secret-bank-token',
            'timeout' => 8,
            'connect_timeout' => 3,
            'retry_times' => 1,
            'retry_sleep_ms' => 0,
            'verify_tls' => true,
        ],
    ]);

    Http::fake([
        'https://bank.internal/customers/lookup' => Http::response([
            'status' => ['code' => '000', 'message' => 'Success'],
            'balasan' => [[
                'kdunit' => '100',
                'produk' => 'T',
                'norek' => '0010006551',
                'cif' => '000655',
                'nama_cif' => '  gab  ',
                'nama_rek' => null,
                'nama_rekening' => 'gab',
                'tanggal_buka' => '2014-06-05',
                'saldo' => '123123.00',
            ]],
        ], 200),
    ]);

    // Super Admin receives account data while Admin receives the name only projection.
    $superAdmin = User::factory()->superAdmin()->create();
    actingAs($superAdmin);

    postJson(route('bff.master-data.lookup-cif'), ['cif' => '000655'])
        ->assertOk()
        ->assertJsonPath('message', 'Data nasabah ditemukan.')
        ->assertJsonPath('data.nama_cif', '  gab  ')
        ->assertJsonPath('data.accounts.0.norek', '0010006551')
        ->assertJsonPath('data.accounts.0.nama_rek', '')
        ->assertJsonPath('data.accounts.0.nama_rekening', 'gab')
        ->assertJsonPath('data.accounts.0.produk_label', 'Tabungan');

    Http::assertSent(fn (HttpClientRequest $request): bool => $request->data() === ['cif' => '000655']
        && ! array_key_exists('diterima', $request->data())
        && $request->hasHeader('Authorization', 'Bearer secret-bank-token'));

    // Timeout via HTTP driver renders fixed Indonesian 504 without leaking hostnames or tokens
    Http::swap(new Factory);
    Http::fake(static function (): never {
        throw new ConnectionException('cURL error 28: Operation timed out connecting to https://bank.internal with secret-bank-token');
    });

    $timeoutResponse = postJson(route('bff.master-data.lookup-account'), ['account_number' => '0010006551']);
    $timeoutResponse
        ->assertStatus(504)
        ->assertJsonPath('error.code', ApiErrorCode::GatewayTimeout->value)
        ->assertJsonPath('message', ApiErrorCode::GatewayTimeout->defaultMessage());

    expect($timeoutResponse->getContent())
        ->not->toContain('bank.internal')
        ->not->toContain('secret-bank-token');
});

// covers: AC-6
test('BFF lookup endpoints return 401 UNAUTHENTICATED and revoke a roleless session', function () {
    $role = Role::factory()->admin()->create();
    $user = User::factory()->create(['role_id' => $role->id]);
    $user->setRelation('role', null);
    actingAs($user);

    postJson(route('bff.master-data.lookup-cif'), ['cif' => '000101'])
        ->assertUnauthorized()
        ->assertJsonPath('error.code', ApiErrorCode::Unauthenticated->value);

    assertGuest();

    expect(ActivityLog::query()->where('action', 'auth.session_revoked_inactive')->exists())->toBeTrue();
});

// covers: AC-4, AC-5
test('BFF lookup endpoints render Indonesian error envelopes for 404, 502, and 504 failures', function () {
    config([
        'app.debug' => false,
        'bpr.master_data.mock_fail_triggers' => true,
    ]);

    $superAdmin = User::factory()->superAdmin()->create();
    actingAs($superAdmin);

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

// covers: AC-2, AC-7
test('openapi.yaml defines the Admin name only CIF response and nullable account response', function () {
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

    $nullableAccountLookupData = [
        ['$ref' => '#/components/schemas/MasterDataLookupData'],
        ['type' => 'null'],
    ];

    expect($paths['/bff/master-data/lookup-cif']['post']['responses']['200']['content']['application/json']['schema']['allOf'][1]['properties']['data']['oneOf'] ?? [])
        ->toBe([['$ref' => '#/components/schemas/MasterDataCifLookupData']])
        ->and($paths['/bff/master-data/lookup-account']['post']['responses']['200']['content']['application/json']['schema']['allOf'][1]['properties']['data']['oneOf'] ?? [])
        ->toBe($nullableAccountLookupData);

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
        'MasterDataNameData',
        'MasterDataCifLookupData',
        'MasterDataLookupData',
    ]);

    $yamlProjections = $schemas['MasterDataProjection']['enum'] ?? [];
    $phpProjections = array_values(array_map(
        static fn (MasterDataProjection $case): string => $case->value,
        array_filter(
            MasterDataProjection::cases(),
            static fn (MasterDataProjection $case): bool => $case !== MasterDataProjection::DepositSlip,
        ),
    ));

    // The deposit_slip projection is internal to the slip preview path and is not a public lookup mode.
    expect($yamlProjections)->toBe($phpProjections);

    expect($schemas['MasterDataLookupData']['oneOf'] ?? [])->toBe([
        ['$ref' => '#/components/schemas/MasterDataPrePinData'],
        ['$ref' => '#/components/schemas/MasterDataDepositOnlyData'],
        ['$ref' => '#/components/schemas/MasterDataFullData'],
    ])->and($schemas['MasterDataCifLookupData']['oneOf'] ?? [])->toBe([
        ['$ref' => '#/components/schemas/MasterDataLookupData'],
        ['$ref' => '#/components/schemas/MasterDataNameData'],
    ])->and($schemas['MasterDataNameData']['required'] ?? [])->toBe(['cif', 'nama_cif'])
        ->and($schemas['MasterDataNameData']['properties'] ?? [])->toHaveKeys(['cif', 'nama_cif']);

    $accountDtoKeys = array_keys((new MasterDataAccount('100', 'T', 'Tabungan', '1001000101', '000101', 'Budi', 'Budi', 'Budi', '2020-03-15', '5000000.00'))->toArray());
    expect($schemas['MasterDataAccountData']['required'] ?? [])->toBe($accountDtoKeys)
        ->and($schemas['LookupCifRequest']['required'] ?? [])->toBe(['cif'])
        ->and($schemas['LookupAccountRequest']['required'] ?? [])->toBe(['account_number'])
        ->and($schemas['LookupAccountRequest']['properties']['account_number']['minLength'] ?? null)->toBe(4)
        ->and(file_exists(resource_path('js/routes/bff/master-data/index.ts')))->toBeTrue();
});

// covers: AC-4, AC-5, AC-6
test('strict norek mismatches return 404 and failed or forbidden lookups never write staff audit rows', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    actingAs($superAdmin);

    app()->instance(MasterDataClientInterface::class, new class implements MasterDataClientInterface
    {
        public function probe(): MasterDataProbeResult
        {
            return new MasterDataProbeResult('mock', 'simulation', null, null);
        }

        public function findByCif(string $cif): MasterDataCustomer
        {
            throw new MasterDataNotFoundException;
        }

        public function findByAccountNumber(string $accountNumber): MasterDataCustomer
        {
            return new MasterDataCustomer(
                cif: '000101',
                namaCif: 'Budi',
                accounts: [
                    new MasterDataAccount(
                        kdunit: '100',
                        produk: 'T',
                        produkLabel: 'Tabungan',
                        norek: '1001000101',
                        cif: '000101',
                        namaCif: 'Budi',
                        namaRek: 'Budi',
                        namaRekening: 'Budi',
                        tanggalBuka: '2020-03-15',
                        saldo: '5000000.00',
                    ),
                ],
            );
        }
    });

    // Same digits with an extra leading zero must not match the returned norek strictly.
    postJson(route('bff.master-data.lookup-account'), ['account_number' => '01001000101'])
        ->assertNotFound()
        ->assertJsonPath('error.code', ApiErrorCode::NotFound->value);

    postJson(route('bff.master-data.lookup-cif'), ['cif' => '000101'])
        ->assertNotFound()
        ->assertJsonPath('error.code', ApiErrorCode::NotFound->value);

    expect(ActivityLog::query()->count())->toBe(0);

    $kioskUser = actingAsLobbyDevice();

    postJson(route('bff.master-data.lookup-cif'), [
        'cif' => '000101',
        'projection' => MasterDataProjection::Staff->value,
    ])
        ->assertForbidden()
        ->assertJsonPath('error.code', ApiErrorCode::Forbidden->value);

    expect(ActivityLog::query()->count())->toBe(0);
});

// covers: AC-5
test('master data lookup endpoints enforce the 60 requests per minute throttle', function () {
    $kioskUser = actingAsLobbyDevice();

    for ($attempt = 1; $attempt <= 60; $attempt++) {
        postJson(route('bff.master-data.lookup-cif'), ['cif' => '000101'])
            ->assertOk();
    }

    postJson(route('bff.master-data.lookup-cif'), ['cif' => '000101'])
        ->assertTooManyRequests()
        ->assertJsonPath('error.code', ApiErrorCode::RateLimited->value)
        ->assertJsonPath('message', ApiErrorCode::RateLimited->defaultMessage());
});

// covers: AC-1, AC-5
test('frontend source never references bank master API configuration or upstream hosts', function () {
    $sources = collect(File::allFiles(resource_path('js')))
        ->map(static fn (SplFileInfo $file): string => $file->getContents())
        ->implode("\n");

    expect($sources)
        ->not->toContain('MASTER_DATA_')
        ->not->toContain('bpr.master_data')
        ->not->toContain('bank.internal');
});
