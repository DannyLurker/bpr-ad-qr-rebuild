<?php

use App\Models\ActivityLog;
use App\Models\LobbyDevice;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Yaml\Yaml;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\putJson;

function validSettingsPayload(array $overrides = []): array
{
    return [
        'max_lobby_devices' => 10,
        'kiosk_idle_timeout_seconds' => 180,
        'pin_max_failed_attempts' => 7,
        'pin_lockout_minutes' => 20,
        ...$overrides,
    ];
}

it('returns settings and the non deleted device count to a super admin', function () {
    Setting::factory()->create([
        'max_lobby_devices' => 10,
        'kiosk_idle_timeout_seconds' => 120,
        'pin_max_failed_attempts' => 5,
        'pin_lockout_minutes' => 15,
    ]);
    LobbyDevice::factory()->count(2)->create();
    LobbyDevice::factory()->create()->delete();
    actingAs(User::factory()->superAdmin()->create());

    $response = getJson(route('bff.settings.show'))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.max_lobby_devices', 10)
        ->assertJsonPath('data.kiosk_idle_timeout_seconds', 120)
        ->assertJsonPath('data.pin_max_failed_attempts', 5)
        ->assertJsonPath('data.pin_lockout_minutes', 15)
        ->assertJsonPath('data.current_device_count', 2)
        ->assertJsonPath('data.updated_by_name', null);

    expect(array_keys($response->json('data')))->toBe([
        'max_lobby_devices',
        'kiosk_idle_timeout_seconds',
        'pin_max_failed_attempts',
        'pin_lockout_minutes',
        'current_device_count',
        'updated_at',
        'updated_by_name',
    ])->and(ActivityLog::query()->count())->toBe(0);
});

it('rejects guests, admins, and lobby devices on the settings endpoints', function () {
    getJson(route('bff.settings.show'))
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    assertGuest();

    putJson(route('bff.settings.update'), validSettingsPayload())
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');

    actingAs(User::factory()->admin()->create());

    getJson(route('bff.settings.show'))
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');

    putJson(route('bff.settings.update'), validSettingsPayload())
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');

    actingAsLobbyDevice();

    getJson(route('bff.settings.show'))
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');

    putJson(route('bff.settings.update'), validSettingsPayload())
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');
});

it('rejects a super admin who must still change password', function () {
    actingAs(User::factory()->superAdmin()->create(['must_change_password' => true]));

    getJson(route('bff.settings.show'))
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');
});

it('updates settings atomically and audits previous and new values', function () {
    $setting = Setting::factory()->create([
        'max_lobby_devices' => 10,
        'kiosk_idle_timeout_seconds' => 120,
        'pin_max_failed_attempts' => 5,
        'pin_lockout_minutes' => 15,
    ]);
    $actor = User::factory()->superAdmin()->create(['name' => 'Super Admin Cabang']);
    actingAs($actor);

    putJson(route('bff.settings.update'), validSettingsPayload())
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('message', 'Pengaturan sistem berhasil disimpan.')
        ->assertJsonPath('data.max_lobby_devices', 10)
        ->assertJsonPath('data.kiosk_idle_timeout_seconds', 180)
        ->assertJsonPath('data.pin_max_failed_attempts', 7)
        ->assertJsonPath('data.pin_lockout_minutes', 20)
        ->assertJsonPath('data.updated_by_name', 'Super Admin Cabang');

    $setting->refresh();
    $audit = ActivityLog::query()->sole();

    expect($setting->kiosk_idle_timeout_seconds)->toBe(180)
        ->and($setting->pin_max_failed_attempts)->toBe(7)
        ->and($setting->updated_by)->toBe($actor->id)
        ->and($audit->actor_user_id)->toBe($actor->id)
        ->and($audit->action)->toBe('settings.updated')
        ->and($audit->target_type)->toBe('settings')
        ->and($audit->target_id)->toBe('1')
        ->and($audit->metadata['previous'])->toBe([
            'max_lobby_devices' => 10,
            'kiosk_idle_timeout_seconds' => 120,
            'pin_max_failed_attempts' => 5,
            'pin_lockout_minutes' => 15,
        ])
        ->and($audit->metadata['new'])->toBe(validSettingsPayload());
});

it('permits lowering max_lobby_devices below the current device count', function () {
    Setting::factory()->create(['max_lobby_devices' => 10]);
    LobbyDevice::factory()->count(2)->create();
    actingAs(User::factory()->superAdmin()->create());

    putJson(route('bff.settings.update'), validSettingsPayload(['max_lobby_devices' => 1]))
        ->assertOk()
        ->assertJsonPath('data.max_lobby_devices', 1)
        ->assertJsonPath('data.current_device_count', 2);

    expect(LobbyDevice::query()->count())->toBe(2)
        ->and(Setting::current()->max_lobby_devices)->toBe(1);
});

it('validates every settings bound', function (array $overrides, string $field) {
    Setting::factory()->create();
    actingAs(User::factory()->superAdmin()->create());

    $response = putJson(route('bff.settings.update'), validSettingsPayload($overrides))
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');

    expect($response->json('error.details'))->toHaveKey($field);

    expect(ActivityLog::query()->count())->toBe(0);
})->with([
    'max below range' => [['max_lobby_devices' => 0], 'max_lobby_devices'],
    'max above range' => [['max_lobby_devices' => 101], 'max_lobby_devices'],
    'idle below range' => [['kiosk_idle_timeout_seconds' => 29], 'kiosk_idle_timeout_seconds'],
    'idle above range' => [['kiosk_idle_timeout_seconds' => 3601], 'kiosk_idle_timeout_seconds'],
    'attempts below range' => [['pin_max_failed_attempts' => 0], 'pin_max_failed_attempts'],
    'attempts above range' => [['pin_max_failed_attempts' => 21], 'pin_max_failed_attempts'],
    'lockout below range' => [['pin_lockout_minutes' => 0], 'pin_lockout_minutes'],
    'lockout above range' => [['pin_lockout_minutes' => 1441], 'pin_lockout_minutes'],
    'non integer value' => [['max_lobby_devices' => 'banyak'], 'max_lobby_devices'],
]);

it('requires all four settings fields', function () {
    Setting::factory()->create();
    actingAs(User::factory()->superAdmin()->create());

    $payload = validSettingsPayload();
    unset($payload['pin_lockout_minutes']);

    $response = putJson(route('bff.settings.update'), $payload)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');

    expect($response->json('error.details'))->toHaveKey('pin_lockout_minutes');
});

it('rolls back the settings update when the audit insert fails', function () {
    $setting = Setting::factory()->create(['kiosk_idle_timeout_seconds' => 120]);
    DB::unprepared("CREATE TRIGGER fail_settings_audit BEFORE INSERT ON activity_logs BEGIN SELECT RAISE(ABORT, 'forced audit failure'); END");
    actingAs(User::factory()->superAdmin()->create());

    putJson(route('bff.settings.update'), validSettingsPayload())
        ->assertInternalServerError()
        ->assertJsonPath('error.code', 'INTERNAL_ERROR');

    $setting->refresh();

    expect($setting->kiosk_idle_timeout_seconds)->toBe(120)
        ->and($setting->updated_by)->toBeNull()
        ->and(ActivityLog::query()->count())->toBe(0);
});

it('rate limits settings reads after sixty requests per minute', function () {
    Setting::factory()->create();
    actingAs(User::factory()->superAdmin()->create());

    getJson(route('bff.settings.show'))->assertOk();

    for ($attempt = 1; $attempt < 60; $attempt++) {
        getJson(route('bff.settings.show'))->assertOk();
    }

    getJson(route('bff.settings.show'))
        ->assertTooManyRequests()
        ->assertHeader('Retry-After')
        ->assertJsonPath('error.code', 'RATE_LIMITED');
});

it('serves the system settings page only to super admins', function () {
    get(route('system-settings.edit'))->assertRedirect('/login');

    actingAs(User::factory()->superAdmin()->create());

    get(route('system-settings.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page->component('settings/System'));

    actingAs(User::factory()->admin()->create());
    get(route('system-settings.edit'))->assertForbidden();

    actingAsLobbyDevice();
    get(route('system-settings.edit'))->assertForbidden();
});

it('redirects a super admin who must change password away from the system page', function () {
    actingAs(User::factory()->superAdmin()->create(['must_change_password' => true]));

    get(route('system-settings.edit'))->assertRedirect('/password/force-change');
});

it('documents the settings endpoints, schemas, and error codes in OpenAPI', function () {
    $openApi = Yaml::parse(File::get(base_path('openapi/openapi.yaml')));
    $paths = $openApi['paths'];
    $show = $paths['/bff/settings']['get'];
    $update = $paths['/bff/settings']['put'];
    $schemas = $openApi['components']['schemas'];

    expect($show['responses'])->toHaveKeys(['200', '401', '403', '405', '429', '500'])
        ->and($update['responses'])->toHaveKeys(['200', '401', '403', '405', '422', '429', '500'])
        ->and($show['responses']['200']['content']['application/json']['schema']['allOf'][1]['properties']['data']['$ref'])
        ->toBe('#/components/schemas/SystemSettingsData')
        ->and($update['requestBody']['content']['application/json']['schema']['$ref'])
        ->toBe('#/components/schemas/SystemSettingsRequest')
        ->and($schemas['SystemSettingsData']['required'])
        ->toContain('max_lobby_devices', 'kiosk_idle_timeout_seconds', 'pin_max_failed_attempts', 'pin_lockout_minutes', 'current_device_count', 'updated_at', 'updated_by_name')
        ->and($schemas['SystemSettingsRequest']['properties']['max_lobby_devices']['maximum'])->toBe(100)
        ->and($schemas['ApiErrorCode']['enum'])
        ->toContain('MAX_LOBBY_DEVICES_REACHED', 'SESSION_ALREADY_ENDED');
});
