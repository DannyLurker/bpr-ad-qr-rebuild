<?php

use App\Enums\KioskCustomerStage;
use App\Enums\PinVerificationOutcome;
use App\Models\ActivityLog;
use App\Models\CustomerPin;
use App\Models\LobbyDevice;
use App\Models\User;
use App\Services\Kiosk\CustomerPinService;
use App\Services\MasterData\Contracts\MasterDataClientInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Yaml\Yaml;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

it('returns local PIN status to staff without calling the bank or exposing PIN hashes', function () {
    $admin = User::factory()->admin()->create();
    $pin = CustomerPin::factory()->temporary()->create([
        'cif' => '000655',
        'temp_pin_hash' => Hash::make('000655'),
        'failed_attempts' => 2,
    ]);
    $bankClient = Mockery::mock(MasterDataClientInterface::class);
    $bankClient->shouldNotReceive('findByCif');
    $bankClient->shouldNotReceive('findByAccountNumber');
    app()->instance(MasterDataClientInterface::class, $bankClient);
    actingAs($admin);

    $response = getJson(route('bff.customer-pins.show', ['cif' => '000655']))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('message', 'Status PIN nasabah berhasil dimuat.')
        ->assertJsonPath('data.cif', '000655')
        ->assertJsonPath('data.exists', true)
        ->assertJsonPath('data.status', 'temp_pin')
        ->assertJsonPath('data.must_change_pin', true)
        ->assertJsonPath('data.failed_attempts', 2)
        ->assertJsonMissingPath('data.pin_hash')
        ->assertJsonMissingPath('data.temp_pin_hash');

    expect(array_keys($response->json('data')))->toBe([
        'cif',
        'exists',
        'status',
        'must_change_pin',
        'failed_attempts',
        'max_failed_attempts',
        'locked_until',
        'pin_changed_at',
        'last_reset_at',
        'last_reset_by_name',
    ])->and(ActivityLog::query()->count())->toBe(0)
        ->and($pin->exists)->toBeTrue();
});

it('requires authentication before returning local PIN status', function () {
    getJson(route('bff.customer-pins.show', ['cif' => '000655']))
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');

    assertGuest();
});

it('returns an unprovisioned status and forbids lobby devices from reading staff PIN status', function () {
    actingAs(User::factory()->admin()->create());

    getJson(route('bff.customer-pins.show', ['cif' => '000777']))
        ->assertOk()
        ->assertJsonPath('data.exists', false)
        ->assertJsonPath('data.status', 'not_provisioned')
        ->assertJsonPath('data.must_change_pin', false)
        ->assertJsonPath('data.failed_attempts', 0)
        ->assertJsonPath('data.locked_until', null);

    actingAsLobbyDevice();

    getJson(route('bff.customer-pins.show', ['cif' => '000777']))
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');

    postJson(route('bff.customer-pins.reset', ['cif' => '000777']))
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');
});

it('resets a locked PIN atomically and records only safe audit metadata', function () {
    $admin = User::factory()->admin()->create(['name' => 'Petugas Cabang']);
    $pin = CustomerPin::factory()->temporary()->locked(4, 15)->create([
        'cif' => '000655',
        'temp_pin_hash' => Hash::make('123456'),
    ]);
    actingAs($admin);

    $response = postJson(route('bff.customer-pins.reset', ['cif' => '000655']))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('message', 'PIN nasabah berhasil direset ke PIN sementara.')
        ->assertJsonPath('data.status', 'temp_pin')
        ->assertJsonPath('data.failed_attempts', 0)
        ->assertJsonPath('data.locked_until', null)
        ->assertJsonPath('data.last_reset_by_name', 'Petugas Cabang')
        ->assertJsonMissingPath('data.pin_hash')
        ->assertJsonMissingPath('data.temp_pin_hash');

    $pin->refresh();
    $audit = ActivityLog::query()->sole();

    expect($pin->pin_hash)->toBeNull()
        ->and(Hash::check('000655', (string) $pin->temp_pin_hash))->toBeTrue()
        ->and($pin->must_change_pin)->toBeTrue()
        ->and($pin->failed_attempts)->toBe(0)
        ->and($pin->locked_until)->toBeNull()
        ->and($pin->last_reset_by)->toBe($admin->id)
        ->and($audit->actor_user_id)->toBe($admin->id)
        ->and($audit->action)->toBe('customer_pin.reset')
        ->and($audit->target_id)->toBe('000655')
        ->and($audit->metadata['previous_status'])->toBe('locked')
        ->and($audit->metadata['was_locked'])->toBeTrue()
        ->and($audit->metadata['previous_failed_attempts'])->toBe(4)
        ->and(json_encode($audit->metadata))->not->toContain('123456')
        ->and(json_encode($audit->metadata))->not->toContain((string) $pin->temp_pin_hash);
});

it('lets a kiosk verify the CIF temporary PIN after a staff reset', function () {
    $admin = User::factory()->admin()->create();
    $pin = CustomerPin::factory()->active()->create([
        'cif' => '000655',
        'pin_hash' => Hash::make('123456'),
    ]);
    actingAs($admin);

    postJson(route('bff.customer-pins.reset', ['cif' => '000655']))->assertOk();

    $kioskActor = actingAsLobbyDevice();
    $device = LobbyDevice::query()->where('user_id', $kioskActor->id)->sole();
    $result = app(CustomerPinService::class)->verify(
        request: request(),
        actor: $kioskActor,
        device: $device,
        cif: '000655',
        pin: '000655',
    );

    expect($result->outcome)->toBe(PinVerificationOutcome::Verified)
        ->and($result->stage)->toBe(KioskCustomerStage::PinChangeRequired)
        ->and($result->via)->toBe(CustomerPinService::TEMP_PIN_VIA);
});

it('returns 404 for missing or malformed CIF PIN routes', function () {
    actingAs(User::factory()->superAdmin()->create());

    postJson(route('bff.customer-pins.reset', ['cif' => '000888']))
        ->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND');

    getJson('/bff/customer-pins/12345')->assertNotFound();
    postJson('/bff/customer-pins/12345/reset')->assertNotFound();
});

it('rolls back the PIN reset when the audit insert fails', function () {
    $admin = User::factory()->superAdmin()->create();
    $pin = CustomerPin::factory()->temporary()->locked(3, 15)->create([
        'cif' => '000655',
        'temp_pin_hash' => Hash::make('111111'),
        'last_reset_at' => null,
    ]);
    DB::unprepared("CREATE TRIGGER fail_customer_pin_audit BEFORE INSERT ON activity_logs BEGIN SELECT RAISE(ABORT, 'forced audit failure'); END");
    actingAs($admin);

    postJson(route('bff.customer-pins.reset', ['cif' => '000655']))
        ->assertInternalServerError();

    $pin->refresh();

    expect(Hash::check('111111', (string) $pin->temp_pin_hash))->toBeTrue()
        ->and($pin->failed_attempts)->toBe(3)
        ->and($pin->locked_until)->not->toBeNull()
        ->and($pin->last_reset_at)->toBeNull()
        ->and(ActivityLog::query()->count())->toBe(0);
});

it('documents both PIN endpoints and their shared response data in OpenAPI', function () {
    $openApi = Yaml::parse(File::get(base_path('openapi/openapi.yaml')));
    $paths = $openApi['paths'];
    $status = $paths['/bff/customer-pins/{cif}']['get'];
    $reset = $paths['/bff/customer-pins/{cif}/reset']['post'];
    $schemas = $openApi['components']['schemas'];

    expect($status['responses'])->toHaveKeys(['200', '401', '403', '404', '429', '500'])
        ->and($reset['responses'])->toHaveKeys(['200', '401', '403', '404', '409', '429', '500'])
        ->and($status['responses']['200']['content']['application/json']['schema']['allOf'][1]['properties']['data']['$ref'])
        ->toBe('#/components/schemas/CustomerPinStatusData')
        ->and($reset['responses']['200']['content']['application/json']['schema']['allOf'][1]['properties']['data']['$ref'])
        ->toBe('#/components/schemas/CustomerPinStatusData')
        ->and($schemas['CustomerPinStatus']['enum'])
        ->toBe(['not_provisioned', 'locked', 'temp_pin', 'active'])
        ->and($schemas['CustomerPinStatusData']['required'])
        ->toContain('cif', 'exists', 'status', 'must_change_pin', 'failed_attempts', 'max_failed_attempts');
});
