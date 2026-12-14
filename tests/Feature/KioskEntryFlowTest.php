<?php

use App\Models\CustomerPin;
use App\Models\TokenCif;
use App\Models\User;
use App\Services\MasterData\Contracts\MasterDataClientInterface;
use App\Services\MasterData\Data\MasterDataCustomer;
use App\Services\MasterData\MasterDataLookupService;
use Illuminate\Testing\Fluent\AssertableJson;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\get;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withSession;

// covers: AC-1, AC-3, AC-9
test('a public QR link redirects to the kiosk without resolving its token', function () {
    $code = '7GX2M9K4PQAZ';

    get(route('q.resolve', ['code' => $code]))
        ->assertRedirect(route('kiosk.receipt-generator', ['qr' => $code]));

    get('/q/not-a-token')->assertNotFound();
});

// covers: AC-1, AC-3, AC-8
test('a QR entry creates a masked PIN step and keeps the CIF only in the session', function () {
    $actor = actingAsLobbyDevice();
    $code = '7GX2M9K4PQAZ';
    TokenCif::factory()->create([
        'code' => $code,
        'customer_cif' => '000101',
    ]);

    $response = postJson(route('bff.kiosk.entry'), [
        'entry_type' => 'qr',
        'value' => 'https://bpr-ad.local/q/'.$code,
    ])->assertOk()->assertJson(fn (AssertableJson $json) => $json
        ->where('success', true)
        ->where('data.step', 'pin')
        ->where('data.account_count', 1)
        ->where('data.idle_timeout_seconds', 120)
        ->missing('data.cif')
        ->missing('data.code')
        ->missing('data.nama_cif')
        ->missing('data.accounts')
        ->etc());

    expect(array_keys($response->json('data')))->toBe([
        'step',
        'masked_name',
        'account_count',
        'last_activity_at',
        'idle_timeout_seconds',
    ]);

    expect(session('kiosk.customer.cif'))->toBe('000101')
        ->and(session('kiosk.customer.stage'))->toBe('identified_pin')
        ->and(session('kiosk.customer'))->not->toHaveKeys(['pin', 'pin_hash', 'temp_pin_hash', 'nama_cif', 'code']);

    expect(CustomerPin::query()->where('cif', '000101')->exists())->toBeTrue()
        ->and($actor->lobbyDevice->exists)->toBeTrue();
});

// covers: AC-1
test('QR entry validates payload types and hides malformed codes behind not found', function () {
    actingAsLobbyDevice();

    postJson(route('bff.kiosk.entry'), [])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');

    postJson(route('bff.kiosk.entry'), [
        'entry_type' => ['qr'],
        'value' => '7GX2M9K4PQAZ',
    ])->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');

    postJson(route('bff.kiosk.entry'), [
        'entry_type' => 'qr',
        'value' => ['not', 'text'],
    ])->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');

    postJson(route('bff.kiosk.entry'), [
        'entry_type' => 'qr',
        'value' => str_repeat(' ', 513),
    ])->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');

    postJson(route('bff.kiosk.entry'), [
        'entry_type' => 'qr',
        'value' => 'typed-cif-000101',
    ])->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND');

    expect(CustomerPin::query()->count())->toBe(0);
    expect(session('kiosk.customer'))->toBeNull();
});

test('a QR whose bank lookup has no accounts returns generic not found without provisioning a PIN', function () {
    $actor = actingAsLobbyDevice();
    TokenCif::factory()->create([
        'code' => '7GX2M9K4PQAZ',
        'customer_cif' => '000101',
    ]);

    $client = Mockery::mock(MasterDataClientInterface::class);
    $client->shouldReceive('findByCif')
        ->once()
        ->with('000101')
        ->andReturn(new MasterDataCustomer('000101', 'Budi Santoso', []));
    app()->instance(MasterDataLookupService::class, new MasterDataLookupService($client));

    postJson(route('bff.kiosk.entry'), [
        'entry_type' => 'qr',
        'value' => '7GX2M9K4PQAZ',
    ])->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND');

    expect(CustomerPin::query()->count())->toBe(0)
        ->and(session('kiosk.customer'))->toBeNull();
});

test('reset clears the customer state and returns idle on repeated requests', function () {
    actingAsLobbyDevice();
    withSession(['kiosk.customer' => [
        'cif' => '000101',
        'entry_mode' => 'qr',
        'stage' => 'verified',
        'masked_name' => 'Bu* Sa*',
        'account_count' => 1,
        'matched_account' => null,
        'transaction_type' => 'deposit',
        'last_activity_at' => now()->getTimestamp(),
    ]]);

    postJson(route('bff.kiosk.reset'))
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.step', 'idle')
        ->assertJsonPath('message', 'Sesi nasabah telah selesai.');

    expect(session('kiosk.customer'))->toBeNull();

    postJson(route('bff.kiosk.reset'))
        ->assertOk()
        ->assertJsonPath('data.step', 'idle');
});

// covers: AC-4, AC-5, AC-6, AC-8
test('a temporary PIN must be changed before the kiosk returns its balance projection', function () {
    actingAsLobbyDevice();
    TokenCif::factory()->create([
        'code' => '7GX2M9K4PQAZ',
        'customer_cif' => '000101',
    ]);

    postJson(route('bff.kiosk.entry'), [
        'entry_type' => 'qr',
        'value' => '7GX2M9K4PQAZ',
    ])->assertOk();

    $pinResponse = postJson(route('bff.kiosk.pin'), ['pin' => '000101'])
        ->assertOk()
        ->assertJsonPath('data.step', 'pin_change')
        ->assertJsonMissingPath('data.customer');

    expect(array_keys($pinResponse->json('data')))->toBe([
        'step',
        'last_activity_at',
        'idle_timeout_seconds',
    ]);

    $response = postJson(route('bff.kiosk.pin.change'), [
        'pin' => '258369',
        'pin_confirmation' => '258369',
    ])->assertOk()->assertJsonPath('data.step', 'verified')
        ->assertJsonPath('data.availability', 'available')
        ->assertJsonPath('data.customer.nama_cif', 'Budi Santoso')
        ->assertJsonMissingPath('data.customer.masked_name');

    expect(array_keys($response->json('data')))->toBe([
        'step',
        'customer',
        'availability',
        'last_activity_at',
        'idle_timeout_seconds',
    ]);

    expect($response->json('data.customer.accounts.0.saldo'))->toBe('5000000.00')
        ->and(session('kiosk.customer.stage'))->toBe('verified')
        ->and(CustomerPin::query()->where('cif', '000101')->value('must_change_pin'))->toBeFalse();
});

// covers: AC-2, AC-7, AC-8
test('an account number entry stays deposit only with no PIN gate and no balance', function () {
    actingAsLobbyDevice();

    $response = postJson(route('bff.kiosk.entry'), [
        'entry_type' => 'account_number',
        'value' => ' 1001000101 ',
    ])->assertOk()
        ->assertJsonPath('data.step', 'deposit_only')
        ->assertJsonPath('data.matched_norek', '1001000101')
        ->assertJsonPath('data.masked_name', 'Bu* Sa*')
        ->assertJsonPath('data.owner_name', 'Budi Santoso')
        ->assertJsonPath('data.allowed_transactions', ['deposit'])
        ->assertJsonMissingPath('data.cif')
        ->assertJsonMissingPath('data.nama_cif')
        ->assertJsonMissingPath('data.accounts')
        ->assertJsonMissingPath('data.saldo');

    expect(array_keys($response->json('data')))->toBe([
        'step',
        'matched_norek',
        'kdunit',
        'produk',
        'produk_label',
        'owner_name',
        'masked_name',
        'allowed_transactions',
        'last_activity_at',
        'idle_timeout_seconds',
    ]);

    expect(session('kiosk.customer.stage'))->toBe('identified_deposit')
        ->and(session('kiosk.customer.entry_mode'))->toBe('account_number')
        ->and(session('kiosk.customer.matched_account'))->toBe('1001000101');

    postJson(route('bff.kiosk.pin'), ['pin' => '000101'])
        ->assertConflict()
        ->assertJsonPath('error.code', 'CONFLICT')
        ->assertJsonPath('error.details.current_step', 'deposit_only');

    postJson(route('bff.kiosk.transaction'), ['type' => 'withdrawal'])
        ->assertConflict()
        ->assertJsonPath('error.code', 'CONFLICT')
        ->assertJsonPath('error.details.current_step', 'deposit_only');

    postJson(route('bff.kiosk.transaction'), ['type' => 'deposit'])
        ->assertOk()
        ->assertJsonPath('data.step', 'transaction_form')
        ->assertJsonPath('data.transaction_type', 'deposit');
});

// covers: AC-7
test('a verified kiosk selects a transaction with the type payload', function () {
    actingAsLobbyDevice();

    withSession(['kiosk.customer' => [
        'cif' => '000101',
        'entry_mode' => 'qr',
        'stage' => 'verified',
        'masked_name' => 'Bu* Sa*',
        'account_count' => 1,
        'matched_account' => null,
        'transaction_type' => null,
        'last_activity_at' => now()->getTimestamp(),
    ]]);

    postJson(route('bff.kiosk.transaction'), ['transaction_type' => 'deposit'])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');

    postJson(route('bff.kiosk.transaction'), ['type' => 'withdrawal'])
        ->assertOk()
        ->assertJsonPath('data.step', 'transaction_form')
        ->assertJsonPath('data.transaction_type', 'withdrawal')
        ->assertJsonPath('message', 'Silakan lengkapi formulir Penarikan.');

    expect(session('kiosk.customer.stage'))->toBe('transaction_selected')
        ->and(session('kiosk.customer.transaction_type'))->toBe('withdrawal');

    // The slip form toggle switches type from the form itself, so a
    // transaction_selected session must accept a fresh selection.
    postJson(route('bff.kiosk.transaction'), ['type' => 'deposit'])
        ->assertOk()
        ->assertJsonPath('data.transaction_type', 'deposit');

    expect(session('kiosk.customer.transaction_type'))->toBe('deposit');
});

// covers: AC-4, AC-8, AC-9
test('PIN requests are lobby only and cannot run before a QR entry', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson(route('bff.kiosk.entry'), ['entry_type' => 'qr', 'value' => '7GX2M9K4PQAZ'])
        ->assertForbidden();

    actingAsLobbyDevice();

    postJson(route('bff.kiosk.pin'), ['pin' => '000101'])
        ->assertConflict()
        ->assertJsonPath('error.code', 'KIOSK_SESSION_EXPIRED')
        ->assertJsonPath('error.details.idle_timeout_seconds', 120);
});

// covers: AC-8, AC-9
test('a kiosk page restore restores the step and touches the idle window', function () {
    $this->freezeTime();
    actingAsLobbyDevice();

    withSession(['kiosk.customer' => [
        'cif' => '000101',
        'entry_mode' => 'qr',
        'stage' => 'identified_pin',
        'masked_name' => 'Bu* Sa*',
        'account_count' => 1,
        'matched_account' => null,
        'transaction_type' => null,
        'last_activity_at' => now()->getTimestamp() - 30,
    ]]);

    get(route('kiosk.receipt-generator'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('kiosk/ReceiptGenerator')
            ->where('kiosk_state.step', 'pin')
            ->where('kiosk_state.masked_name', 'Bu* Sa*')
            ->where('kiosk_state.account_count', 1)
            ->missing('kiosk_state.transaction_type')
            ->where('last_activity_at', now()->getTimestamp())
            ->where('expired_notice', false)
            ->etc());

    expect(session('kiosk.customer.last_activity_at'))->toBe(now()->getTimestamp());
});

// covers: AC-5
test('a typed deposit page restore exposes the matched account for the blank slip form', function () {
    $this->freezeTime();
    actingAsLobbyDevice();

    withSession(['kiosk.customer' => [
        'cif' => '000101',
        'entry_mode' => 'account_number',
        'stage' => 'identified_deposit',
        'masked_name' => 'Bu* Sa*',
        'account_count' => null,
        'matched_account' => '1001000101',
        'transaction_type' => null,
        'last_activity_at' => now()->getTimestamp() - 30,
    ]]);

    get(route('kiosk.receipt-generator'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('kiosk/ReceiptGenerator')
            ->where('kiosk_state.step', 'deposit_only')
            ->where('kiosk_state.entry_mode', 'account_number')
            ->where('kiosk_state.matched_account', '1001000101')
            ->missing('kiosk_state.transaction_type')
            ->etc());
});

// covers: AC-8
test('an expired kiosk state renders entry with the Indonesian notice', function () {
    $this->freezeTime();
    actingAsLobbyDevice();

    withSession(['kiosk.customer' => [
        'cif' => '000101',
        'entry_mode' => 'qr',
        'stage' => 'identified_pin',
        'masked_name' => 'Bu* Sa*',
        'account_count' => 1,
        'matched_account' => null,
        'transaction_type' => null,
        'last_activity_at' => now()->getTimestamp() - 121,
    ]]);

    get(route('kiosk.receipt-generator'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('kiosk/ReceiptGenerator')
            ->where('kiosk_state.step', 'idle')
            ->where('last_activity_at', null)
            ->where('expired_notice', true)
            ->etc());

    expect(session('kiosk.customer'))->toBeNull();
});
