<?php

use App\Enums\KioskCustomerStage;
use App\Enums\KioskEntryMode;
use App\Enums\TransactionType;
use App\Models\ActivityLog;
use App\Models\TransactionLog;
use App\Models\User;
use App\Services\Kiosk\Data\KioskCustomerState;
use App\Services\Kiosk\SlipPreviewTokenService;
use App\Services\Kiosk\TerbilangConverter;
use App\Services\MasterData\Contracts\MasterDataClientInterface;
use App\Services\MasterData\Data\MasterDataAccount;
use App\Services\MasterData\Data\MasterDataCustomer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;
use function Pest\Laravel\travelTo;
use function Pest\Laravel\withSession;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function slipKioskSession(array $overrides = []): array
{
    return array_merge([
        'cif' => '000101',
        'entry_mode' => 'qr',
        'stage' => 'transaction_selected',
        'masked_name' => 'Bu* Sa*',
        'account_count' => 1,
        'matched_account' => null,
        'transaction_type' => 'deposit',
        'last_activity_at' => now()->getTimestamp(),
    ], $overrides);
}

// covers: AC-1, AC-2, AC-3, AC-4, AC-5
test('a verified customer previews a deposit slip with server sourced review fields', function () {
    travelTo(CarbonImmutable::parse('2026-12-14 10:00:00'));
    actingAsLobbyDevice();
    withSession(['kiosk.customer' => slipKioskSession()]);

    $response = postJson(route('bff.kiosk.slips.preview'), [
        'account_number' => '1001000101',
        'initiator_phone_number' => '081234567890',
        'amount' => 1500000,
        'source_of_funds' => 'Gaji bulanan',
        'remarks' => 'Setoran gaji',
    ])->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.step', 'slip_review')
        ->assertJsonPath('data.owner_name', 'Budi Santoso')
        ->assertJsonPath('data.account_number', '1001000101')
        ->assertJsonPath('data.account_type', 'Tabungan')
        ->assertJsonPath('data.transaction_type', 'deposit')
        ->assertJsonPath('data.transaction_date', '2026-12-14')
        ->assertJsonPath('data.amount', 1500000)
        ->assertJsonPath('data.terbilang', 'satu juta lima ratus ribu rupiah')
        ->assertJsonPath('data.phone_number', '081234567890')
        ->assertJsonPath('data.source_of_funds', 'Gaji bulanan')
        ->assertJsonPath('data.remarks', 'Setoran gaji')
        ->assertJsonPath('data.last_activity_at', now()->getTimestamp())
        ->assertJsonPath('data.idle_timeout_seconds', 120)
        ->assertJsonMissingPath('data.cif')
        ->assertJsonMissingPath('data.nama_cif')
        ->assertJsonMissingPath('data.saldo')
        ->assertJsonMissingPath('data.accounts')
        ->assertJsonPath('message', 'Pratinjau slip siap diperiksa.');

    expect(array_keys($response->json('data')))->toBe([
        'step',
        'owner_name',
        'account_number',
        'account_type',
        'transaction_type',
        'transaction_date',
        'amount',
        'terbilang',
        'phone_number',
        'source_of_funds',
        'remarks',
        'idempotency_key',
        'preview_token',
        'last_activity_at',
        'idle_timeout_seconds',
    ]);

    expect($response->json('data.idempotency_key'))->toBeString()
        ->and($response->json('data.preview_token'))->toBeString()->not->toBeEmpty()
        ->and(TransactionLog::query()->count())->toBe(0)
        ->and(ActivityLog::query()->count())->toBe(0)
        ->and(session('kiosk.customer.stage'))->toBe('transaction_selected')
        ->and(session('kiosk.customer.last_activity_at'))->toBe(now()->getTimestamp());
});

// covers: AC-1, AC-2, AC-3, AC-5
test('the preview token stays out of the response body as a signature over the reviewed values', function () {
    travelTo(CarbonImmutable::parse('2026-12-14 10:00:00'));
    actingAsLobbyDevice();
    withSession(['kiosk.customer' => slipKioskSession()]);

    $response = postJson(route('bff.kiosk.slips.preview'), [
        'account_number' => '1001000101',
        'initiator_phone_number' => '081234567890',
        'amount' => 250000,
    ])->assertOk();

    $decoded = json_decode(
        base64_decode(strtr(explode('.', (string) $response->json('data.preview_token'))[0], '-_', '+/'), true) ?: '{}',
        true,
    );

    expect($decoded)->toBeArray()
        ->and($decoded)->toHaveKeys(['v', 'sid', 'cif', 'mode', 'type', 'acct', 'owner', 'date', 'amount', 'phone', 'source', 'remarks', 'exp'])
        ->and($decoded)->not->toHaveKey('owner_name')
        ->and($decoded)->not->toHaveKey('account_number')
        ->and($decoded['date'])->toBe('2026-12-14')
        ->and($decoded['amount'])->toBe(250000);
});

// covers: AC-1, AC-3, AC-4
test('a verified customer previews a withdrawal slip and the server ignores a deposit source', function () {
    actingAsLobbyDevice();
    withSession(['kiosk.customer' => slipKioskSession([
        'transaction_type' => 'withdrawal',
    ])]);

    postJson(route('bff.kiosk.slips.preview'), [
        'account_number' => '1001000101',
        'initiator_phone_number' => '081234567890',
        'amount' => 750000,
        'source_of_funds' => 'Gaji',
    ])->assertOk()
        ->assertJsonPath('data.transaction_type', 'withdrawal')
        ->assertJsonPath('data.source_of_funds', null)
        ->assertJsonPath('data.terbilang', 'tujuh ratus lima puluh ribu rupiah');
});

// covers: AC-3
test('a withdrawal preview above the account balance fails with an amount validation error', function () {
    actingAsLobbyDevice();
    withSession(['kiosk.customer' => slipKioskSession([
        'transaction_type' => 'withdrawal',
    ])]);

    postJson(route('bff.kiosk.slips.preview'), [
        'account_number' => '1001000101',
        'initiator_phone_number' => '081234567890',
        'amount' => 5000001,
    ])->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR')
        ->assertJsonPath('error.details.amount.0', 'Jumlah penarikan melebihi saldo rekening.')
        ->assertJsonMissingPath('data.preview_token')
        ->assertJsonMissingPath('data.saldo');

    expect(TransactionLog::query()->count())->toBe(0)
        ->and(session('kiosk.customer.stage'))->toBe('transaction_selected');
});

// covers: AC-3
test('a withdrawal preview at exactly the account balance passes', function () {
    actingAsLobbyDevice();
    withSession(['kiosk.customer' => slipKioskSession([
        'transaction_type' => 'withdrawal',
    ])]);

    postJson(route('bff.kiosk.slips.preview'), [
        'account_number' => '1001000101',
        'initiator_phone_number' => '081234567890',
        'amount' => 5000000,
    ])->assertOk()
        ->assertJsonPath('data.amount', 5000000)
        ->assertJsonMissingPath('data.saldo');
});

// covers: AC-3
test('a deposit preview above the account balance still passes', function () {
    actingAsLobbyDevice();
    withSession(['kiosk.customer' => slipKioskSession()]);

    postJson(route('bff.kiosk.slips.preview'), [
        'account_number' => '1001000101',
        'initiator_phone_number' => '081234567890',
        'amount' => 9000000,
    ])->assertOk()
        ->assertJsonPath('data.amount', 9000000);
});

// covers: AC-1, AC-2, AC-4, AC-5
test('a typed account session previews the stored matched account and ignores a client account number', function () {
    actingAsLobbyDevice();
    withSession(['kiosk.customer' => slipKioskSession([
        'entry_mode' => 'account_number',
        'stage' => 'identified_deposit',
        'masked_name' => 'Bu* Sa*',
        'account_count' => null,
        'matched_account' => '1001000101',
        'transaction_type' => null,
    ])]);

    postJson(route('bff.kiosk.slips.preview'), [
        'account_number' => '1000655001',
        'initiator_phone_number' => '081234567890',
        'amount' => 500000,
    ])->assertOk()
        ->assertJsonPath('data.owner_name', 'Budi Santoso')
        ->assertJsonPath('data.account_number', '1001000101')
        ->assertJsonPath('data.transaction_type', 'deposit')
        ->assertJsonMissingPath('data.cif')
        ->assertJsonMissingPath('data.saldo');
});

// covers: AC-1, AC-4
test('a typed account session cannot preview a withdrawal', function () {
    actingAsLobbyDevice();
    withSession(['kiosk.customer' => slipKioskSession([
        'entry_mode' => 'account_number',
        'stage' => 'identified_deposit',
        'matched_account' => '1001000101',
        'transaction_type' => 'withdrawal',
    ])]);

    postJson(route('bff.kiosk.slips.preview'), [
        'initiator_phone_number' => '081234567890',
        'amount' => 500000,
    ])->assertConflict()
        ->assertJsonPath('error.code', 'CONFLICT')
        ->assertJsonPath('error.details.current_step', 'deposit_only');

    expect(TransactionLog::query()->count())->toBe(0);
});

// covers: AC-1, AC-4
test('preview requires a selected transaction', function () {
    actingAsLobbyDevice();
    withSession(['kiosk.customer' => slipKioskSession([
        'transaction_type' => null,
    ])]);

    postJson(route('bff.kiosk.slips.preview'), [
        'account_number' => '1001000101',
        'initiator_phone_number' => '081234567890',
        'amount' => 500000,
    ])->assertConflict()
        ->assertJsonPath('error.code', 'CONFLICT')
        ->assertJsonPath('error.details.current_step', 'transaction_form');
});

// covers: AC-1, AC-2, AC-4
test('preview rejects an account outside the session CIF', function () {
    actingAsLobbyDevice();
    withSession(['kiosk.customer' => slipKioskSession()]);

    postJson(route('bff.kiosk.slips.preview'), [
        'account_number' => '1000655001',
        'initiator_phone_number' => '081234567890',
        'amount' => 500000,
    ])->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND');

    expect(TransactionLog::query()->count())->toBe(0);
});

// covers: AC-1, AC-3
test('preview requires an account number for a QR session', function () {
    actingAsLobbyDevice();
    withSession(['kiosk.customer' => slipKioskSession()]);

    postJson(route('bff.kiosk.slips.preview'), [
        'initiator_phone_number' => '081234567890',
        'amount' => 500000,
    ])->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR')
        ->assertJsonPath('error.details.account_number.0', 'Pilih rekening yang akan digunakan.');
});

// covers: AC-2, AC-4
test('preview fails closed when the matched bank account has no owner name', function () {
    actingAsLobbyDevice();
    withSession(['kiosk.customer' => slipKioskSession()]);

    $client = Mockery::mock(MasterDataClientInterface::class);
    $client->shouldReceive('findByCif')
        ->once()
        ->with('000101')
        ->andReturn(new MasterDataCustomer('000101', '', [
            new MasterDataAccount(
                kdunit: '100',
                produk: 'T',
                produkLabel: 'Tabungan',
                norek: '1001000101',
                cif: '000101',
                namaCif: '',
                namaRek: '',
                namaRekening: '',
                tanggalBuka: '2020-03-15',
                saldo: '5000000.00',
            ),
        ]));

    app()->instance(MasterDataClientInterface::class, $client);

    postJson(route('bff.kiosk.slips.preview'), [
        'account_number' => '1001000101',
        'initiator_phone_number' => '081234567890',
        'amount' => 500000,
    ])->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND');

    expect(TransactionLog::query()->count())->toBe(0);
});

// covers: AC-4
test('preview maps a master data timeout to a gateway timeout response', function () {
    config(['bpr.master_data.mock_fail_triggers' => true]);
    actingAsLobbyDevice();
    withSession(['kiosk.customer' => slipKioskSession(['cif' => '999504'])]);

    postJson(route('bff.kiosk.slips.preview'), [
        'account_number' => '1001000101',
        'initiator_phone_number' => '081234567890',
        'amount' => 500000,
    ])->assertStatus(504)
        ->assertJsonPath('error.code', 'GATEWAY_TIMEOUT');

    expect(TransactionLog::query()->count())->toBe(0);
});

// covers: AC-4
test('preview maps a master data upstream failure to a bad gateway response', function () {
    config(['bpr.master_data.mock_fail_triggers' => true]);
    actingAsLobbyDevice();
    withSession(['kiosk.customer' => slipKioskSession([
        'entry_mode' => 'account_number',
        'stage' => 'identified_deposit',
        'account_count' => null,
        'matched_account' => '999502',
        'transaction_type' => null,
    ])]);

    postJson(route('bff.kiosk.slips.preview'), [
        'initiator_phone_number' => '081234567890',
        'amount' => 500000,
    ])->assertStatus(502)
        ->assertJsonPath('error.code', 'BAD_GATEWAY');

    expect(TransactionLog::query()->count())->toBe(0);
});

// covers: AC-3
test('preview validation enforces whole rupiah bounds, phone format, and field lengths', function () {
    actingAsLobbyDevice();
    withSession(['kiosk.customer' => slipKioskSession()]);

    $cases = [
        ['amount' => 0],
        ['amount' => -1],
        ['amount' => 1500000.5],
        ['amount' => 'seribu'],
        ['amount' => 500000, 'initiator_phone_number' => '12345'],
        ['amount' => 500000, 'initiator_phone_number' => ''],
        ['amount' => 500000, 'initiator_phone_number' => '   '],
        ['amount' => 500000, 'initiator_phone_number' => str_repeat('0', 51)],
        ['amount' => 500000, 'source_of_funds' => str_repeat('a', 151)],
        ['amount' => 500000, 'remarks' => str_repeat('a', 501)],
    ];

    foreach ($cases as $payload) {
        postJson(route('bff.kiosk.slips.preview'), [
            'account_number' => '1001000101',
            'initiator_phone_number' => '081234567890',
            ...$payload,
        ])->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
    }

    postJson(route('bff.kiosk.slips.preview'), [
        'account_number' => '1001000101',
        'amount' => 500000,
    ])->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR')
        ->assertJsonStructure(['error' => ['details' => ['initiator_phone_number']]]);

    config(['bpr.kiosk.transaction_max_amount' => 1000000]);

    postJson(route('bff.kiosk.slips.preview'), [
        'account_number' => '1001000101',
        'initiator_phone_number' => '081234567890',
        'amount' => 1000001,
    ])->assertUnprocessable()
        ->assertJsonStructure(['error' => ['details' => ['amount']]]);

    postJson(route('bff.kiosk.slips.preview'), [
        'account_number' => '1001000101',
        'initiator_phone_number' => '081234567890',
        'amount' => 1000000,
    ])->assertOk();

    config([
        'bpr.kiosk.transaction_min_amount' => 10000,
        'bpr.kiosk.transaction_max_amount' => null,
    ]);

    postJson(route('bff.kiosk.slips.preview'), [
        'account_number' => '1001000101',
        'initiator_phone_number' => '081234567890',
        'amount' => 9999,
    ])->assertUnprocessable()
        ->assertJsonStructure(['error' => ['details' => ['amount']]]);
});

// covers: AC-9
test('preview expires with the kiosk idle window and is lobby only', function () {
    actingAsLobbyDevice();

    postJson(route('bff.kiosk.slips.preview'), ['initiator_phone_number' => '081234567890', 'amount' => 500000])
        ->assertConflict()
        ->assertJsonPath('error.code', 'KIOSK_SESSION_EXPIRED')
        ->assertJsonPath('error.details.idle_timeout_seconds', 120);

    withSession(['kiosk.customer' => slipKioskSession([
        'last_activity_at' => now()->getTimestamp() - 121,
    ])]);

    postJson(route('bff.kiosk.slips.preview'), [
        'account_number' => '1001000101',
        'initiator_phone_number' => '081234567890',
        'amount' => 500000,
    ])->assertConflict()
        ->assertJsonPath('error.code', 'KIOSK_SESSION_EXPIRED');

    expect(session('kiosk.customer'))->toBeNull();

    $admin = User::factory()->admin()->create();

    actingAs($admin)
        ->postJson(route('bff.kiosk.slips.preview'), [
            'account_number' => '1001000101',
            'initiator_phone_number' => '081234567890',
            'amount' => 500000,
        ])->assertForbidden();
});

// covers: AC-2
test('the preview token binds the session and values and expires with the preview window', function () {
    travelTo(CarbonImmutable::parse('2026-12-14 10:00:00'));

    $state = new KioskCustomerState(
        cif: '000101',
        entryMode: KioskEntryMode::Qr,
        stage: KioskCustomerStage::TransactionSelected,
        maskedName: null,
        accountCount: null,
        matchedAccount: null,
        transactionType: TransactionType::Deposit,
        lastActivityAt: now()->getTimestamp(),
    );

    $request = Request::create('/bff/kiosk/slips/preview', 'POST');
    $request->setLaravelSession(app('session')->driver());

    $service = app(SlipPreviewTokenService::class);
    $token = $service->issue(
        request: $request,
        state: $state,
        transactionType: TransactionType::Deposit,
        idempotencyKey: '11111111-1111-4111-8111-111111111111',
        accountNumber: '1001000101',
        ownerName: 'Budi Santoso',
        accountType: 'Tabungan',
        transactionDate: '2026-12-14',
        amount: 500000,
        phoneNumber: '081234567890',
        sourceOfFunds: null,
        remarks: null,
        expiresAt: now()->getTimestamp() + 120,
    );

    $claims = $service->verify($request, $state, $token);

    expect($claims)->not->toBeNull()
        ->and($claims?->amount)->toBe(500000)
        ->and($claims?->transactionDate)->toBe('2026-12-14')
        ->and($claims?->transactionType)->toBe(TransactionType::Deposit);

    $encoded = explode('.', $token, 2)[0];
    $padded = $encoded.str_repeat('=', (4 - strlen($encoded) % 4) % 4);
    $payload = json_decode((string) base64_decode(strtr($padded, '-_', '+/'), true), true);
    $serializedPayload = json_encode($payload, JSON_THROW_ON_ERROR);

    expect($payload)->toBeArray()
        ->and($payload['owner'] ?? null)->toMatch('/\A[0-9a-f]{64}\z/')
        ->and($payload['acct'] ?? null)->toMatch('/\A[0-9a-f]{64}\z/')
        ->and($payload['phone'] ?? null)->toMatch('/\A[0-9a-f]{64}\z/')
        ->and($serializedPayload)->not->toContain('Budi Santoso')
        ->and($serializedPayload)->not->toContain('1001000101')
        ->and($serializedPayload)->not->toContain('081234567890');

    expect($service->verify($request, $state, $token.'x'))->toBeNull();

    $otherSession = Request::create('/bff/kiosk/slips/preview', 'POST');
    $otherSession->setLaravelSession(
        new Store('other', new ArraySessionHandler(120), 'another-session-id'),
    );

    expect($service->verify($otherSession, $state, $token))->toBeNull();

    travel(119)->seconds();

    expect($service->verify($request, $state, $token))->not->toBeNull();

    travel(1)->seconds();

    expect($service->verify($request, $state, $token))->toBeNull();
});

// covers: AC-3
test('terbilang converts whole rupiah amounts into Indonesian words', function (int $amount, string $expected) {
    $converter = app(TerbilangConverter::class);

    expect($converter->toRupiah($amount))->toBe($expected);
})->with([
    [0, 'nol rupiah'],
    [1, 'satu rupiah'],
    [10, 'sepuluh rupiah'],
    [11, 'sebelas rupiah'],
    [12, 'dua belas rupiah'],
    [20, 'dua puluh rupiah'],
    [21, 'dua puluh satu rupiah'],
    [100, 'seratus rupiah'],
    [101, 'seratus satu rupiah'],
    [200, 'dua ratus rupiah'],
    [1000, 'seribu rupiah'],
    [1500, 'seribu lima ratus rupiah'],
    [2000, 'dua ribu rupiah'],
    [100000, 'seratus ribu rupiah'],
    [1000000, 'satu juta rupiah'],
    [1500000, 'satu juta lima ratus ribu rupiah'],
    [1000000000, 'satu miliar rupiah'],
    [1000000000000, 'satu triliun rupiah'],
    [1000000000000000, 'satu kuadriliun rupiah'],
    [1000000000000000000, 'satu kuintiliun rupiah'],
]);
