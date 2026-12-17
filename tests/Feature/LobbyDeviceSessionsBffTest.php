<?php

use App\Enums\TerminationReason;
use App\Models\ActivityLog;
use App\Models\LobbyDevice;
use App\Models\LobbyDeviceSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Yaml\Yaml;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

function openKioskSession(LobbyDevice $device, array $overrides = []): LobbyDeviceSession
{
    $sessionId = $overrides['session_id'] ?? 'kiosk-session-'.uniqid();

    $device->forceFill(['active_session_id' => $sessionId])->save();

    return LobbyDeviceSession::factory()->for($device)->create([
        'session_id' => $sessionId,
        'user_id' => $device->user_id,
        'ip_address' => '192.168.1.50',
        'user_agent' => 'Mozilla/5.0 (Kios Uji)',
        ...$overrides,
        'session_id' => $sessionId,
    ]);
}

it('lists active sessions with client IPs and paginated ended history', function () {
    $device = LobbyDevice::factory()->create(['device_code' => 'LOBBY-01']);
    $later = openKioskSession($device, [
        'session_id' => 'session-later',
        'started_at' => now()->subMinutes(5),
        'last_activity_at' => now()->subMinute(),
    ]);
    $earlier = openKioskSession($device, [
        'session_id' => 'session-earlier',
        'started_at' => now()->subHour(),
        'last_activity_at' => now()->subMinutes(30),
    ]);
    $ended = LobbyDeviceSession::factory()
        ->for($device)
        ->terminated(TerminationReason::Expired)
        ->create([
            'user_id' => $device->user_id,
            'ip_address' => '192.168.1.51',
            'ended_at' => now()->subMinutes(10),
        ]);
    actingAs(User::factory()->admin()->create());

    getJson(route('bff.lobby-device-sessions.index'))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.active_sessions.0.id', $later->id)
        ->assertJsonPath('data.active_sessions.0.device_code', 'LOBBY-01')
        ->assertJsonPath('data.active_sessions.0.account_email', $device->user->email)
        ->assertJsonPath('data.active_sessions.0.ip_address', '192.168.1.50')
        ->assertJsonPath('data.active_sessions.0.ended_at', null)
        ->assertJsonPath('data.active_sessions.1.id', $earlier->id)
        ->assertJsonPath('data.recent_sessions.0.id', $ended->id)
        ->assertJsonPath('data.recent_sessions.0.termination_reason', 'expired')
        ->assertJsonPath('data.recent_sessions.0.termination_reason_label', 'Sesi Kedaluwarsa')
        ->assertJsonPath('data.recent_sessions.0.ip_address', '192.168.1.51')
        ->assertJsonPath('meta.pagination.current_page', 1)
        ->assertJsonPath('meta.pagination.per_page', 15)
        ->assertJsonPath('meta.pagination.total', 1)
        ->assertJsonPath('meta.pagination.last_page', 1);
});

it('paginates ended session history fifteen per page', function () {
    $device = LobbyDevice::factory()->create();
    $base = now()->subDays(2);

    for ($i = 0; $i < 16; $i++) {
        LobbyDeviceSession::factory()
            ->for($device)
            ->terminated(TerminationReason::System)
            ->create([
                'user_id' => $device->user_id,
                'ended_at' => $base->copy()->addMinutes($i),
            ]);
    }
    actingAs(User::factory()->superAdmin()->create());

    getJson(route('bff.lobby-device-sessions.index'))
        ->assertOk()
        ->assertJsonCount(15, 'data.recent_sessions')
        ->assertJsonPath('meta.pagination.current_page', 1)
        ->assertJsonPath('meta.pagination.total', 16)
        ->assertJsonPath('meta.pagination.last_page', 2);

    getJson(route('bff.lobby-device-sessions.index', ['page' => 2]))
        ->assertOk()
        ->assertJsonCount(1, 'data.recent_sessions')
        ->assertJsonPath('meta.pagination.current_page', 2);
});

it('rejects guests, lobby devices, and invalid pages', function () {
    getJson(route('bff.lobby-device-sessions.index'))
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    assertGuest();

    actingAsLobbyDevice();
    getJson(route('bff.lobby-device-sessions.index'))
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');
    postJson(route('bff.lobby-device-sessions.terminate', 1))
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');

    actingAs(User::factory()->admin()->create());
    $response = getJson(route('bff.lobby-device-sessions.index', ['page' => 0]))
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');
    expect($response->json('error.details'))->toHaveKey('page');

    actingAs(User::factory()->admin()->create(['must_change_password' => true]));
    getJson(route('bff.lobby-device-sessions.index'))
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');
});

it('terminates an active session remotely, audits it, and rejects the kiosk afterwards', function () {
    $device = LobbyDevice::factory()->create(['device_code' => 'LOBBY-01']);
    $session = openKioskSession($device, ['session_id' => 'kiosk-live-session']);
    $kioskUser = $device->user;
    $actor = User::factory()->admin()->create(['name' => 'Admin Cabang']);
    actingAs($actor);

    postJson(route('bff.lobby-device-sessions.terminate', $session))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('message', 'Sesi kios berhasil diakhiri.')
        ->assertJsonPath('data.id', $session->id)
        ->assertJsonPath('data.device_code', 'LOBBY-01')
        ->assertJsonPath('data.ip_address', '192.168.1.50')
        ->assertJsonPath('data.termination_reason', 'remote_admin')
        ->assertJsonPath('data.termination_reason_label', 'Dihentikan Admin')
        ->assertJsonPath('data.terminated_by_name', 'Admin Cabang');

    $device->refresh();
    $session->refresh();
    $audit = ActivityLog::query()->sole();

    expect($device->active_session_id)->toBeNull()
        ->and($session->ended_at)->not->toBeNull()
        ->and($session->termination_reason)->toBe(TerminationReason::RemoteAdmin)
        ->and($session->terminated_by)->toBe($actor->id)
        ->and($audit->action)->toBe('kiosk.session_terminated_remote')
        ->and($audit->actor_user_id)->toBe($actor->id)
        ->and($audit->lobby_device_id)->toBe($device->id)
        ->and($audit->metadata['device_code'])->toBe('LOBBY-01')
        ->and($audit->metadata['session_record_id'])->toBe($session->id)
        ->and($audit->metadata['kiosk_ip'])->toBe('192.168.1.50')
        ->and($audit->metadata['reason'])->toBe('remote_admin')
        ->and($audit->metadata)->toHaveKey('request_id');

    test()->actingAs($kioskUser);
    test()->withCredentials();
    test()->withCookie(config('session.cookie'), 'kiosk-live-session');

    getJson(route('bff.kiosk.customer'))
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');

    get('/receipt-generator')->assertRedirect('/login');
});

it('returns 409 for an already ended session without changing state', function () {
    $device = LobbyDevice::factory()->create();
    $firstActor = User::factory()->admin()->create();
    $session = LobbyDeviceSession::factory()
        ->for($device)
        ->terminated(TerminationReason::RemoteAdmin, $firstActor)
        ->create(['user_id' => $device->user_id]);
    $endedAt = $session->ended_at;
    actingAs(User::factory()->superAdmin()->create());

    postJson(route('bff.lobby-device-sessions.terminate', $session))
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'SESSION_ALREADY_ENDED')
        ->assertJsonPath('message', 'Sesi kios sudah berakhir.');

    $session->refresh();

    expect($session->ended_at->equalTo($endedAt))->toBeTrue()
        ->and($session->terminated_by)->toBe($firstActor->id)
        ->and(ActivityLog::query()->count())->toBe(0);
});

it('returns 404 for a missing session target', function () {
    actingAs(User::factory()->admin()->create());

    postJson(route('bff.lobby-device-sessions.terminate', 999999))
        ->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND');
});

it('rolls back termination when the audit insert fails', function () {
    $device = LobbyDevice::factory()->create();
    $session = openKioskSession($device);
    DB::unprepared("CREATE TRIGGER fail_terminate_audit BEFORE INSERT ON activity_logs BEGIN SELECT RAISE(ABORT, 'forced audit failure'); END");
    actingAs(User::factory()->admin()->create());

    postJson(route('bff.lobby-device-sessions.terminate', $session))
        ->assertInternalServerError()
        ->assertJsonPath('error.code', 'INTERNAL_ERROR');

    $device->refresh();
    $session->refresh();

    expect($session->ended_at)->toBeNull()
        ->and($session->termination_reason)->toBeNull()
        ->and($device->active_session_id)->not->toBeNull()
        ->and(ActivityLog::query()->count())->toBe(0);
});

it('serves the kiosk sessions page to staff only', function () {
    get(route('kiosk-sessions.index'))->assertRedirect('/login');

    actingAs(User::factory()->admin()->create());

    get(route('kiosk-sessions.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page->component('kiosk-sessions/Index'));

    actingAs(User::factory()->superAdmin()->create());
    get(route('kiosk-sessions.index'))->assertOk();

    actingAsLobbyDevice();
    get(route('kiosk-sessions.index'))->assertForbidden();

    actingAs(User::factory()->admin()->create(['must_change_password' => true]));
    get(route('kiosk-sessions.index'))->assertRedirect('/password/force-change');
});

it('documents the session endpoints and schemas in OpenAPI', function () {
    $openApi = Yaml::parse(File::get(base_path('openapi/openapi.yaml')));
    $paths = $openApi['paths'];
    $schemas = $openApi['components']['schemas'];

    expect($paths['/bff/lobby-device-sessions']['get']['responses'])->toHaveKeys(['200', '401', '403', '405', '422', '429', '500'])
        ->and($paths['/bff/lobby-device-sessions/{lobbyDeviceSession}/terminate']['post']['responses'])->toHaveKeys(['200', '401', '403', '404', '405', '409', '429', '500'])
        ->and($paths['/bff/lobby-device-sessions/{lobbyDeviceSession}/terminate']['post']['responses']['409']['$ref'])
        ->toBe('#/components/responses/SessionAlreadyEndedError')
        ->and($schemas['LobbyDeviceSessionData']['required'])
        ->toContain('id', 'lobby_device_id', 'device_code', 'account_email', 'ip_address', 'started_at', 'ended_at', 'termination_reason', 'terminated_by_name')
        ->and($schemas['LobbyDeviceSessionsData']['required'])
        ->toBe(['active_sessions', 'recent_sessions'])
        ->and($schemas['TerminationReason']['enum'])
        ->toBe(['remote_admin', 'kiosk_exit_modal', 'expired', 'system']);
});
