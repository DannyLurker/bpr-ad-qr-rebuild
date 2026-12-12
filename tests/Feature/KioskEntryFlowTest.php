<?php

use App\Models\CustomerPin;
use App\Models\TokenCif;
use App\Models\User;
use Illuminate\Testing\Fluent\AssertableJson;

use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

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

// covers: AC-4, AC-8, AC-9
test('PIN requests are lobby only and cannot run before a QR entry', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson(route('bff.kiosk.entry'), ['entry_type' => 'qr', 'value' => '7GX2M9K4PQAZ'])
        ->assertForbidden();

    actingAsLobbyDevice();

    postJson(route('bff.kiosk.pin'), ['pin' => '000101'])
        ->assertConflict()
        ->assertJsonPath('error.details.current_step', 'idle');
});
