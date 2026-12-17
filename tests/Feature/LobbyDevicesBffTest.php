<?php

use App\Enums\RoleCode;
use App\Models\ActivityLog;
use App\Models\LobbyDevice;
use App\Models\LobbyDeviceSession;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Yaml\Yaml;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

function lobbyDevicePayload(array $overrides = []): array
{
    return [
        'device_code' => 'LOBBY-01',
        'device_name' => 'Kios Lobi Utama',
        'location' => 'Lobi Utama',
        'printer_ip' => '192.168.1.50',
        'email' => 'lobby-01@bprad.local',
        'password' => 'RahasiaKiosk1!',
        ...$overrides,
    ];
}

function ensureLobbyDeviceRole(): void
{
    Role::query()->firstOrCreate(
        ['code' => RoleCode::LobbyDevice->value],
        [
            'name' => RoleCode::LobbyDevice->label(),
            'description' => RoleCode::LobbyDevice->description(),
        ],
    );
}

function openSessionFor(LobbyDevice $device, string $sessionId = 'kiosk-session-1'): LobbyDeviceSession
{
    $device->forceFill([
        'active_session_id' => $sessionId,
        'last_ip_address' => '192.168.1.50',
        'last_seen_at' => now(),
    ])->save();

    return LobbyDeviceSession::factory()->for($device)->create([
        'user_id' => $device->user_id,
        'session_id' => $sessionId,
        'ip_address' => '192.168.1.50',
    ]);
}

it('lists devices ordered by code with quota counts and session flags', function () {
    Setting::factory()->create(['max_lobby_devices' => 10]);
    $busy = LobbyDevice::factory()->create(['device_code' => 'LOBBY-B']);
    openSessionFor($busy);
    LobbyDevice::factory()->create(['device_code' => 'LOBBY-A']);
    LobbyDevice::factory()->create(['device_code' => 'LOBBY-C'])->delete();
    actingAs(User::factory()->superAdmin()->create());

    $response = getJson(route('bff.lobby-devices.index'))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.current_device_count', 2)
        ->assertJsonPath('data.max_lobby_devices', 10)
        ->assertJsonPath('data.devices.0.device_code', 'LOBBY-A')
        ->assertJsonPath('data.devices.0.has_active_session', false)
        ->assertJsonPath('data.devices.1.device_code', 'LOBBY-B')
        ->assertJsonPath('data.devices.1.has_active_session', true)
        ->assertJsonPath('data.devices.1.last_ip_address', '192.168.1.50');

    expect(array_keys($response->json('data.devices.0')))->toBe([
        'id',
        'user_id',
        'device_code',
        'device_name',
        'location',
        'printer_ip',
        'is_active',
        'has_active_session',
        'last_ip_address',
        'last_seen_at',
        'user_email',
        'created_at',
    ])->and($response->json('data.devices.0.user_email'))->not->toBeNull()
        ->and(ActivityLog::query()->count())->toBe(0);
});

it('rejects guests, admins, and lobby devices on every device endpoint', function () {
    $device = LobbyDevice::factory()->create();

    getJson(route('bff.lobby-devices.index'))
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    assertGuest();

    postJson(route('bff.lobby-devices.store'), lobbyDevicePayload())
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');

    actingAs(User::factory()->admin()->create());

    getJson(route('bff.lobby-devices.index'))->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
    postJson(route('bff.lobby-devices.store'), lobbyDevicePayload())->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
    patchJson(route('bff.lobby-devices.update', $device), lobbyDevicePayload())->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
    deleteJson(route('bff.lobby-devices.destroy', $device))->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

    actingAsLobbyDevice();

    getJson(route('bff.lobby-devices.index'))->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
    postJson(route('bff.lobby-devices.store'), lobbyDevicePayload())->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
    patchJson(route('bff.lobby-devices.update', $device), lobbyDevicePayload())->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
    deleteJson(route('bff.lobby-devices.destroy', $device))->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
});

it('rejects a super admin who must still change password', function () {
    actingAs(User::factory()->superAdmin()->create(['must_change_password' => true]));

    getJson(route('bff.lobby-devices.index'))
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');
});

it('creates a device and its kiosk user atomically without leaking the password', function () {
    ensureLobbyDeviceRole();
    Setting::factory()->create(['max_lobby_devices' => 10]);
    $actor = User::factory()->superAdmin()->create();
    actingAs($actor);

    $response = postJson(route('bff.lobby-devices.store'), lobbyDevicePayload([
        'device_code' => ' lobby-01 ',
        'email' => ' Lobby-01@BPRAD.local ',
    ]))
        ->assertCreated()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('message', 'Perangkat kios berhasil dibuat.')
        ->assertJsonPath('data.device_code', 'LOBBY-01')
        ->assertJsonPath('data.device_name', 'Kios Lobi Utama')
        ->assertJsonPath('data.printer_ip', '192.168.1.50')
        ->assertJsonPath('data.is_active', true)
        ->assertJsonPath('data.has_active_session', false)
        ->assertJsonPath('data.user_email', 'lobby-01@bprad.local')
        ->assertJsonMissingPath('data.password');

    expect($response->getContent())->not->toContain('RahasiaKiosk1!');

    $device = LobbyDevice::query()->sole();
    $user = $device->user;
    $audit = ActivityLog::query()->sole();

    expect($device->created_by)->toBe($actor->id)
        ->and($user)->not->toBeNull()
        ->and($user->role->code->value)->toBe('lobby_device')
        ->and($user->name)->toBe('Kios Lobi Utama')
        ->and($user->is_active)->toBeTrue()
        ->and($user->must_change_password)->toBeTrue()
        ->and(Hash::check('RahasiaKiosk1!', (string) $user->password))->toBeTrue()
        ->and($audit->action)->toBe('lobby_device.created')
        ->and($audit->actor_user_id)->toBe($actor->id)
        ->and($audit->lobby_device_id)->toBe($device->id)
        ->and(json_encode($audit->metadata))->not->toContain('RahasiaKiosk1!')
        ->and(json_encode($audit->metadata))->not->toContain('password');
});

it('blocks creation at the device quota with a dedicated error code', function () {
    Setting::factory()->create(['max_lobby_devices' => 1]);
    LobbyDevice::factory()->create();
    actingAs(User::factory()->superAdmin()->create());
    $usersBefore = User::query()->count();
    $devicesBefore = LobbyDevice::query()->count();

    postJson(route('bff.lobby-devices.store'), lobbyDevicePayload())
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'MAX_LOBBY_DEVICES_REACHED');

    expect(User::query()->count())->toBe($usersBefore)
        ->and(LobbyDevice::query()->count())->toBe($devicesBefore)
        ->and(ActivityLog::query()->count())->toBe(0);
});

it('validates device creation including soft deleted reservations', function () {
    Setting::factory()->create(['max_lobby_devices' => 10]);
    $trashedDevice = LobbyDevice::factory()->create(['device_code' => 'LOBBY-OLD']);
    $trashedEmail = $trashedDevice->user->email;
    $trashedDevice->delete();
    actingAs(User::factory()->superAdmin()->create());

    $cases = [
        'duplicate code including soft deleted' => [['device_code' => ' lobby-old '], 'device_code'],
        'duplicate email including soft deleted' => [['email' => $trashedEmail], 'email'],
        'invalid printer ip' => [['printer_ip' => 'bukan-ip'], 'printer_ip'],
        'invalid device code characters' => [['device_code' => 'LOBBY 01!'], 'device_code'],
        'short password' => [['password' => 'short'], 'password'],
        'invalid email' => [['email' => 'bukan-email'], 'email'],
    ];

    foreach ($cases as $overrides) {
        [$payload, $field] = $overrides;
        $response = postJson(route('bff.lobby-devices.store'), lobbyDevicePayload($payload))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
        expect($response->json('error.details'))->toHaveKey($field);
    }

    expect(LobbyDevice::withTrashed()->count())->toBe(1)
        ->and(ActivityLog::query()->count())->toBe(0);
});

it('updates device fields and syncs the linked user', function () {
    Setting::factory()->create(['max_lobby_devices' => 10]);
    $device = LobbyDevice::factory()->create([
        'device_code' => 'LOBBY-01',
        'device_name' => 'Nama Lama',
        'printer_ip' => '192.168.1.50',
    ]);
    $actor = User::factory()->superAdmin()->create();
    actingAs($actor);

    patchJson(route('bff.lobby-devices.update', $device), [
        'device_code' => ' lobby-02 ',
        'device_name' => 'Nama Baru',
        'location' => 'Gedung B',
        'printer_ip' => '   ',
        'is_active' => true,
    ])
        ->assertOk()
        ->assertJsonPath('data.device_code', 'LOBBY-02')
        ->assertJsonPath('data.device_name', 'Nama Baru')
        ->assertJsonPath('data.printer_ip', null)
        ->assertJsonPath('data.user_email', $device->user->email);

    $device->refresh();
    $audit = ActivityLog::query()->sole();

    expect($device->device_code)->toBe('LOBBY-02')
        ->and($device->user->name)->toBe('Nama Baru')
        ->and($device->user->is_active)->toBeTrue()
        ->and($audit->action)->toBe('lobby_device.updated')
        ->and($audit->metadata['previous']['device_code'])->toBe('LOBBY-01')
        ->and($audit->metadata['new']['device_code'])->toBe('LOBBY-02');
});

it('deactivating a device ends its open session as remote admin', function () {
    Setting::factory()->create(['max_lobby_devices' => 10]);
    $device = LobbyDevice::factory()->create(['device_code' => 'LOBBY-01']);
    $session = openSessionFor($device);
    $actor = User::factory()->superAdmin()->create();
    actingAs($actor);

    patchJson(route('bff.lobby-devices.update', $device), [
        'device_code' => 'LOBBY-01',
        'device_name' => $device->device_name,
        'location' => $device->location,
        'printer_ip' => $device->printer_ip,
        'is_active' => false,
    ])
        ->assertOk()
        ->assertJsonPath('data.is_active', false)
        ->assertJsonPath('data.has_active_session', false);

    $device->refresh();
    $session->refresh();

    expect($device->is_active)->toBeFalse()
        ->and($device->user->is_active)->toBeFalse()
        ->and($device->active_session_id)->toBeNull()
        ->and($session->ended_at)->not->toBeNull()
        ->and($session->termination_reason->value)->toBe('remote_admin')
        ->and($session->terminated_by)->toBe($actor->id);
});

it('rejects updating to another device code and missing devices', function () {
    Setting::factory()->create(['max_lobby_devices' => 10]);
    LobbyDevice::factory()->create(['device_code' => 'LOBBY-09']);
    $device = LobbyDevice::factory()->create(['device_code' => 'LOBBY-01']);
    actingAs(User::factory()->superAdmin()->create());

    patchJson(route('bff.lobby-devices.update', $device), [
        'device_code' => 'LOBBY-09',
        'device_name' => 'Kios Lobi Utama',
        'location' => null,
        'printer_ip' => null,
        'is_active' => true,
    ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');

    patchJson(route('bff.lobby-devices.update', 999999), [
        'device_code' => 'LOBBY-01',
        'device_name' => 'Kios Lobi Utama',
        'location' => null,
        'printer_ip' => null,
        'is_active' => true,
    ])
        ->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND');
});

it('soft deletes device and user, ends the session, and reserves code and email', function () {
    Setting::factory()->create(['max_lobby_devices' => 10]);
    $device = LobbyDevice::factory()->create(['device_code' => 'LOBBY-01']);
    $email = $device->user->email;
    $session = openSessionFor($device);
    $actor = User::factory()->superAdmin()->create();
    actingAs($actor);

    deleteJson(route('bff.lobby-devices.destroy', $device))
        ->assertOk()
        ->assertJsonPath('data.deleted', true);

    expect(LobbyDevice::query()->count())->toBe(0)
        ->and(LobbyDevice::withTrashed()->findOrFail($device->id)->deleted_at)->not->toBeNull()
        ->and(User::withTrashed()->findOrFail($device->user_id)->deleted_at)->not->toBeNull()
        ->and(User::withTrashed()->findOrFail($device->user_id)->is_active)->toBeFalse();

    $session->refresh();
    $audit = ActivityLog::query()->sole();

    expect($session->ended_at)->not->toBeNull()
        ->and($session->termination_reason->value)->toBe('remote_admin')
        ->and($session->terminated_by)->toBe($actor->id)
        ->and($audit->action)->toBe('lobby_device.deleted');

    postJson(route('bff.lobby-devices.store'), lobbyDevicePayload([
        'device_code' => 'LOBBY-01',
        'email' => $email,
    ]))
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');

    deleteJson(route('bff.lobby-devices.destroy', $device->id))->assertNotFound();
});

it('rolls back device creation when the audit insert fails', function () {
    ensureLobbyDeviceRole();
    Setting::factory()->create(['max_lobby_devices' => 10]);
    DB::unprepared("CREATE TRIGGER fail_lobby_device_audit BEFORE INSERT ON activity_logs BEGIN SELECT RAISE(ABORT, 'forced audit failure'); END");
    actingAs(User::factory()->superAdmin()->create());
    $usersBefore = User::query()->count();

    postJson(route('bff.lobby-devices.store'), lobbyDevicePayload())
        ->assertInternalServerError()
        ->assertJsonPath('error.code', 'INTERNAL_ERROR');

    expect(LobbyDevice::query()->count())->toBe(0)
        ->and(User::query()->count())->toBe($usersBefore)
        ->and(ActivityLog::query()->count())->toBe(0);
});

it('serves the lobby devices page only to super admins', function () {
    get(route('lobby-devices.index'))->assertRedirect('/login');

    actingAs(User::factory()->superAdmin()->create());

    get(route('lobby-devices.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page->component('settings/LobbyDevices'));

    actingAs(User::factory()->admin()->create());
    get(route('lobby-devices.index'))->assertForbidden();

    actingAsLobbyDevice();
    get(route('lobby-devices.index'))->assertForbidden();

    actingAs(User::factory()->superAdmin()->create(['must_change_password' => true]));
    get(route('lobby-devices.index'))->assertRedirect('/password/force-change');
});

it('documents the lobby device endpoints and schemas in OpenAPI', function () {
    $openApi = Yaml::parse(File::get(base_path('openapi/openapi.yaml')));
    $paths = $openApi['paths'];
    $schemas = $openApi['components']['schemas'];

    expect($paths['/bff/lobby-devices']['get']['responses'])->toHaveKeys(['200', '401', '403', '405', '429', '500'])
        ->and($paths['/bff/lobby-devices']['post']['responses'])->toHaveKeys(['201', '401', '403', '405', '422', '429', '500'])
        ->and($paths['/bff/lobby-devices/{lobbyDevice}']['patch']['responses'])->toHaveKeys(['200', '401', '403', '404', '405', '422', '429', '500'])
        ->and($paths['/bff/lobby-devices/{lobbyDevice}']['delete']['responses'])->toHaveKeys(['200', '401', '403', '404', '405', '429', '500'])
        ->and($schemas['LobbyDeviceData']['required'])
        ->toContain('id', 'device_code', 'device_name', 'is_active', 'has_active_session', 'user_email')
        ->and($schemas['LobbyDevicesData']['required'])
        ->toBe(['current_device_count', 'max_lobby_devices', 'devices'])
        ->and($schemas['StoreLobbyDeviceRequest']['required'])
        ->toBe(['device_code', 'device_name', 'email', 'password']);
});
