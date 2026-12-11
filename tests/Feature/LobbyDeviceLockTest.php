<?php

use App\Enums\ApiErrorCode;
use App\Enums\TerminationReason;
use App\Listeners\AuthActivityAuditListener;
use App\Models\ActivityLog;
use App\Models\LobbyDevice;
use App\Models\LobbyDeviceSession;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;

// covers: AC-1, AC-7
test('a lobby device login starts one session, locks the device, and writes the audit row', function () {
    $user = User::factory()->lobbyDevice()->create();
    $device = LobbyDevice::factory()->for($user)->create();

    post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect('/receipt-generator');

    assertAuthenticatedAs($user);

    $openSession = LobbyDeviceSession::query()
        ->where('lobby_device_id', $device->id)
        ->whereNull('ended_at')
        ->sole();

    expect($openSession->user_id)->toBe($user->id)
        ->and($openSession->session_id)->toBe(session()->getId())
        ->and($device->fresh()->active_session_id)->toBe($openSession->session_id);

    $log = ActivityLog::query()->where('action', 'kiosk.session_started')->sole();

    expect($log->actor_user_id)->toBe($user->id)
        ->and($log->actor_role_id)->toBe($user->role_id)
        ->and($log->lobby_device_id)->toBe($device->id)
        ->and($log->metadata['role'])->toBe('lobby_device')
        ->and($log->metadata['device_code'])->toBe($device->device_code)
        ->and(json_encode($log->metadata))->not->toContain($openSession->session_id);
});

// covers: AC-1
test('a lobby device login never remembers the browser session', function () {
    $user = User::factory()->lobbyDevice()->create();
    LobbyDevice::factory()->for($user)->create();

    $response = post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
        'remember' => true,
    ])->assertRedirect('/receipt-generator');

    $response->assertCookieMissing(Auth::guard('web')->getRecallerName());
});

// covers: AC-1, AC-7
test('a duplicate lobby device login is rejected while an open session exists', function () {
    $user = User::factory()->lobbyDevice()->create();
    $device = LobbyDevice::factory()->for($user)->create();

    $openSession = LobbyDeviceSession::factory()->for($device)->create([
        'user_id' => $user->id,
        'session_id' => (string) Str::uuid(),
    ]);

    $device->forceFill(['active_session_id' => $openSession->session_id])->save();

    post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertSessionHasErrors([
        'email' => 'Perangkat kios sedang digunakan pada sesi lain.',
    ]);

    assertGuest();

    expect(LobbyDeviceSession::query()->where('lobby_device_id', $device->id)->count())->toBe(1)
        ->and($openSession->fresh()->ended_at)->toBeNull()
        ->and($device->fresh()->active_session_id)->toBe($openSession->session_id);

    $kioskLog = ActivityLog::query()->where('action', 'kiosk.login_rejected_active')->sole();

    expect($kioskLog->actor_user_id)->toBe($user->id)
        ->and($kioskLog->lobby_device_id)->toBe($device->id)
        ->and($kioskLog->metadata['reason'])->toBe('device_locked');

    $authLog = ActivityLog::query()
        ->where('action', AuthActivityAuditListener::ACTION_LOGIN_FAILED)
        ->sole();

    expect($authLog->target_id)->toBe((string) $user->id)
        ->and($authLog->metadata['reason'])->toBe('device_locked');
});

// covers: AC-1, AC-7
test('an inactive lobby device login is rejected and audited', function () {
    $user = User::factory()->lobbyDevice()->create();
    $device = LobbyDevice::factory()->for($user)->inactive()->create();

    post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertSessionHasErrors([
        'email' => 'Perangkat kios tidak terdaftar atau tidak aktif.',
    ]);

    assertGuest();

    expect(LobbyDeviceSession::query()->count())->toBe(0);

    $kioskLog = ActivityLog::query()->where('action', 'kiosk.login_rejected_inactive')->sole();

    expect($kioskLog->actor_user_id)->toBe($user->id)
        ->and($kioskLog->lobby_device_id)->toBe($device->id)
        ->and($kioskLog->metadata['reason'])->toBe('device_inactive');

    $authLog = ActivityLog::query()
        ->where('action', AuthActivityAuditListener::ACTION_LOGIN_FAILED)
        ->sole();

    expect($authLog->target_id)->toBe((string) $user->id)
        ->and($authLog->metadata['reason'])->toBe('device_inactive');
});

// covers: AC-1, AC-7
test('a lobby device account without a device row is rejected and audited', function () {
    $user = User::factory()->lobbyDevice()->create();

    post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertSessionHasErrors([
        'email' => 'Perangkat kios tidak terdaftar atau tidak aktif.',
    ]);

    assertGuest();

    $kioskLog = ActivityLog::query()->where('action', 'kiosk.login_rejected_inactive')->sole();

    expect($kioskLog->actor_user_id)->toBe($user->id)
        ->and($kioskLog->lobby_device_id)->toBeNull()
        ->and($kioskLog->metadata['reason'])->toBe('device_inactive');

    expect(ActivityLog::query()
        ->where('action', AuthActivityAuditListener::ACTION_LOGIN_FAILED)
        ->sole()
        ->metadata['reason'])->toBe('device_inactive');
});

// covers: AC-1, AC-7
test('a soft deleted lobby device login is rejected and audited', function () {
    $user = User::factory()->lobbyDevice()->create();
    $device = LobbyDevice::factory()->for($user)->create();
    $device->delete();

    post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertSessionHasErrors([
        'email' => 'Perangkat kios tidak terdaftar atau tidak aktif.',
    ]);

    assertGuest();

    $kioskLog = ActivityLog::query()->where('action', 'kiosk.login_rejected_inactive')->sole();

    expect($kioskLog->actor_user_id)->toBe($user->id)
        ->and($kioskLog->lobby_device_id)->toBe($device->id)
        ->and($kioskLog->metadata['reason'])->toBe('device_inactive');
});

// covers: AC-1
test('an orphan device lock is replaced when a new login starts', function () {
    $user = User::factory()->lobbyDevice()->create();
    $device = LobbyDevice::factory()->for($user)->create();

    $device->forceFill(['active_session_id' => (string) Str::uuid()])->save();

    post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect('/receipt-generator');

    assertAuthenticatedAs($user);

    $openSession = LobbyDeviceSession::query()
        ->where('lobby_device_id', $device->id)
        ->whereNull('ended_at')
        ->sole();

    expect($device->fresh()->active_session_id)->toBe($openSession->session_id)
        ->and($openSession->session_id)->toBe(session()->getId());
});

// covers: AC-2, AC-7
test('a kiosk request with a mismatched session lock is revoked without ending the legitimate session', function () {
    $user = actingAsLobbyDevice();
    $device = LobbyDevice::query()->where('user_id', $user->id)->sole();
    $openSession = LobbyDeviceSession::query()
        ->where('lobby_device_id', $device->id)
        ->whereNull('ended_at')
        ->sole();

    $foreignSessionId = (string) Str::uuid();
    $device->forceFill(['active_session_id' => $foreignSessionId])->save();

    get(route('kiosk.receipt-generator'))->assertRedirect(route('login'));

    assertGuest();

    expect($openSession->fresh()->ended_at)->toBeNull()
        ->and($device->fresh()->active_session_id)->toBe($foreignSessionId);

    $log = ActivityLog::query()->where('action', 'kiosk.session_revoked')->sole();

    expect($log->actor_user_id)->toBe($user->id)
        ->and($log->lobby_device_id)->toBe($device->id)
        ->and($log->metadata['reason'])->toBe('session_mismatch');
});

// covers: AC-2, AC-7
test('a missing device lock revokes the request without ending the open session row', function () {
    $user = actingAsLobbyDevice();
    $device = LobbyDevice::query()->where('user_id', $user->id)->sole();
    $openSession = LobbyDeviceSession::query()
        ->where('lobby_device_id', $device->id)
        ->whereNull('ended_at')
        ->sole();

    $device->forceFill(['active_session_id' => null])->save();

    get(route('kiosk.receipt-generator'))->assertRedirect(route('login'));

    assertGuest();

    expect($openSession->fresh()->ended_at)->toBeNull()
        ->and($device->fresh()->active_session_id)->toBeNull();

    expect(ActivityLog::query()
        ->where('action', 'kiosk.session_revoked')
        ->sole()
        ->metadata['reason'])->toBe('session_mismatch');
});

// covers: AC-2, AC-7
test('a kiosk BFF request with a mismatched session lock returns 401 and leaves the lock intact', function () {
    $user = actingAsLobbyDevice();
    $device = LobbyDevice::query()->where('user_id', $user->id)->sole();

    $foreignSessionId = (string) Str::uuid();
    $device->forceFill(['active_session_id' => $foreignSessionId])->save();

    getJson(route('bff.contract-ping'))
        ->assertUnauthorized()
        ->assertJsonPath('error.code', ApiErrorCode::Unauthenticated->value);

    assertGuest();

    expect($device->fresh()->active_session_id)->toBe($foreignSessionId)
        ->and(LobbyDeviceSession::query()
            ->where('lobby_device_id', $device->id)
            ->whereNull('ended_at')
            ->count())->toBe(1);

    expect(ActivityLog::query()
        ->where('action', 'kiosk.session_revoked')
        ->sole()
        ->metadata['reason'])->toBe('session_mismatch');
});

// covers: AC-2, AC-7
test('a deactivated kiosk device ends its open session before revoking the request', function () {
    $user = actingAsLobbyDevice();
    $device = LobbyDevice::query()->where('user_id', $user->id)->sole();
    $openSession = LobbyDeviceSession::query()
        ->where('lobby_device_id', $device->id)
        ->whereNull('ended_at')
        ->sole();

    $device->forceFill(['is_active' => false])->save();

    get(route('kiosk.receipt-generator'))->assertRedirect(route('login'));

    assertGuest();

    $endedSession = $openSession->fresh();

    expect($endedSession->ended_at)->not->toBeNull()
        ->and($endedSession->termination_reason)->toBe(TerminationReason::System)
        ->and($device->fresh()->active_session_id)->toBeNull();

    $log = ActivityLog::query()->where('action', 'kiosk.session_revoked')->sole();

    expect($log->actor_user_id)->toBe($user->id)
        ->and($log->lobby_device_id)->toBe($device->id)
        ->and($log->metadata['reason'])->toBe('device_inactive');
});

// covers: AC-2
test('a matching kiosk request refreshes the session and device activity timestamps', function () {
    $user = actingAsLobbyDevice();
    $device = LobbyDevice::query()->where('user_id', $user->id)->sole();
    $openSession = LobbyDeviceSession::query()
        ->where('lobby_device_id', $device->id)
        ->whereNull('ended_at')
        ->sole();

    $previousActivityAt = $openSession->last_activity_at;

    travel(5)->seconds();

    getJson(route('bff.contract-ping'))->assertOk();

    $device->refresh();
    $openSession->refresh();

    expect($openSession->last_activity_at?->greaterThan($previousActivityAt))->toBeTrue()
        ->and($device->last_seen_at)->not->toBeNull()
        ->and($device->last_ip_address)->toBe('127.0.0.1');
});

// covers: AC-5, AC-7
test('active staff can end the kiosk session from the exit route', function (string $role) {
    $kiosk = actingAsLobbyDevice();
    $device = LobbyDevice::query()->where('user_id', $kiosk->id)->sole();
    $openSession = LobbyDeviceSession::query()->where('lobby_device_id', $device->id)->whereNull('ended_at')->sole();
    $admin = match ($role) {
        'admin' => User::factory()->admin()->create(),
        'super_admin' => User::factory()->superAdmin()->create(),
    };

    post(route('kiosk.exit'), [
        'email' => strtoupper($admin->email),
        'password' => 'password',
    ])->assertRedirect(route('login'))->assertSessionHas('status', 'Sesi kios telah diakhiri.');

    assertGuest();

    $openSession->refresh();
    $device->refresh();
    $exitLog = ActivityLog::query()->where('action', 'kiosk.exit_authorized')->sole();

    expect($openSession->ended_at)->not->toBeNull()
        ->and($openSession->termination_reason)->toBe(TerminationReason::KioskExitModal)
        ->and($openSession->terminated_by)->toBe($admin->id)
        ->and($device->active_session_id)->toBeNull()
        ->and($exitLog->actor_user_id)->toBe($admin->id)
        ->and($exitLog->lobby_device_id)->toBe($device->id)
        ->and(json_encode($exitLog->metadata))->not->toContain('password');
})->with([
    'admin' => 'admin',
    'super admin' => 'super_admin',
]);

// covers: AC-5, AC-7
test('invalid admin credentials leave the kiosk session active and are audited without secrets', function () {
    $kiosk = actingAsLobbyDevice();
    $device = LobbyDevice::query()->where('user_id', $kiosk->id)->sole();
    $openSession = LobbyDeviceSession::query()->where('lobby_device_id', $device->id)->whereNull('ended_at')->sole();
    $admin = User::factory()->admin()->create();

    post(route('kiosk.exit'), [
        'email' => $admin->email,
        'password' => 'incorrect-password',
    ])->assertSessionHasErrors([
        'email' => 'Kredensial Admin tidak valid atau akun tidak aktif.',
    ]);

    expect($openSession->fresh()->ended_at)->toBeNull()
        ->and($device->fresh()->active_session_id)->toBe($openSession->session_id);

    $exitLog = ActivityLog::query()->where('action', 'kiosk.exit_rejected')->sole();

    expect($exitLog->actor_user_id)->toBe($kiosk->id)
        ->and($exitLog->lobby_device_id)->toBe($device->id)
        ->and($exitLog->metadata['reason'])->toBe('invalid_credentials')
        ->and(json_encode($exitLog->metadata))->not->toContain('incorrect-password');
});

// covers: AC-5
test('invalid admin credentials return 422 for a JSON request', function () {
    $kiosk = actingAsLobbyDevice();
    $admin = User::factory()->admin()->create();

    postJson(route('kiosk.exit'), [
        'email' => $admin->email,
        'password' => 'incorrect-password',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors([
            'email' => 'Kredensial Admin tidak valid atau akun tidak aktif.',
        ]);
});

// covers: AC-5
test('inactive and non staff accounts cannot authorize a kiosk exit', function (string $accountType) {
    $kiosk = actingAsLobbyDevice();
    $device = LobbyDevice::query()->where('user_id', $kiosk->id)->sole();
    $openSession = LobbyDeviceSession::query()->where('lobby_device_id', $device->id)->whereNull('ended_at')->sole();
    $account = match ($accountType) {
        'inactive' => User::factory()->admin()->inactive()->create(),
        'lobby_device' => User::factory()->lobbyDevice()->create(),
    };

    post(route('kiosk.exit'), [
        'email' => $account->email,
        'password' => 'password',
    ])->assertSessionHasErrors('email');

    expect($openSession->fresh()->ended_at)->toBeNull()
        ->and($device->fresh()->active_session_id)->toBe($openSession->session_id);
})->with([
    'inactive admin' => 'inactive',
    'lobby device' => 'lobby_device',
]);

// covers: AC-5
test('the kiosk exit route returns 429 after the configured attempts per IP', function () {
    $kiosk = actingAsLobbyDevice();
    $device = LobbyDevice::query()->where('user_id', $kiosk->id)->sole();
    $openSession = LobbyDeviceSession::query()->where('lobby_device_id', $device->id)->whereNull('ended_at')->sole();
    $limiterKey = 'kiosk-exit:127.0.0.1';
    foreach (range(1, (int) config('bpr.kiosk.exit_rate_limit_per_minute')) as $attempt) {
        RateLimiter::hit($limiterKey, 60);
    }

    post(route('kiosk.exit'), [
        'email' => 'admin@example.test',
        'password' => 'password',
    ])->assertTooManyRequests();

    expect($openSession->fresh()->ended_at)->toBeNull()
        ->and($device->fresh()->active_session_id)->toBe($openSession->session_id)
        ->and(ActivityLog::query()->where('action', 'kiosk.exit_rejected')->sole()->metadata['reason'])->toBe('rate_limited');
});

// covers: AC-6
test('a lobby device cannot use self logout outside a forced password change', function () {
    $kiosk = actingAsLobbyDevice();
    $device = LobbyDevice::query()->where('user_id', $kiosk->id)->sole();
    $openSession = LobbyDeviceSession::query()->where('lobby_device_id', $device->id)->whereNull('ended_at')->sole();

    post(route('logout'))->assertForbidden();

    expect($openSession->fresh()->ended_at)->toBeNull()
        ->and($device->fresh()->active_session_id)->toBe($openSession->session_id);
});

// covers: AC-6
test('a lobby device may self logout while a forced password change is required', function () {
    $kiosk = actingAsLobbyDevice(User::factory()->lobbyDevice()->mustChangePassword()->create());
    $device = LobbyDevice::query()->where('user_id', $kiosk->id)->sole();
    $openSession = LobbyDeviceSession::query()->where('lobby_device_id', $device->id)->whereNull('ended_at')->sole();

    post(route('logout'))->assertRedirect('/login');

    assertGuest();

    expect($openSession->fresh()->ended_at)->not->toBeNull()
        ->and($openSession->fresh()->termination_reason)->toBe(TerminationReason::System)
        ->and($device->fresh()->active_session_id)->toBeNull();
});

// covers: AC-3, AC-8
test('the kiosk heartbeat returns the standard envelope and refreshes activity timestamps', function () {
    $kiosk = actingAsLobbyDevice();
    $device = LobbyDevice::query()->where('user_id', $kiosk->id)->sole();
    $openSession = LobbyDeviceSession::query()->where('lobby_device_id', $device->id)->whereNull('ended_at')->sole();
    $previousActivityAt = $openSession->last_activity_at;
    travel(5)->seconds();

    $response = postJson(route('bff.lobby-device.heartbeat'));

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Sesi kios aktif.')
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.server_time', now()->toIso8601String())
        ->assertJsonPath('data.last_activity_at', now()->toIso8601String())
        ->assertHeader('Cache-Control', 'no-store, private');

    $openSession->refresh();
    $device->refresh();

    expect(array_keys($response->json('data')))->toBe(['status', 'server_time', 'last_activity_at'])
        ->and($openSession->last_activity_at?->greaterThan($previousActivityAt))->toBeTrue()
        ->and($device->last_seen_at?->toIso8601String())->toBe(now()->toIso8601String())
        ->and($device->active_session_id)->toBe($openSession->session_id)
        ->and($device->last_ip_address)->toBe('127.0.0.1');
});

// covers: AC-2, AC-3
test('a heartbeat with a mismatched kiosk lock returns 401 and preserves the legitimate lock', function () {
    $kiosk = actingAsLobbyDevice();
    $device = LobbyDevice::query()->where('user_id', $kiosk->id)->sole();
    $openSession = LobbyDeviceSession::query()->where('lobby_device_id', $device->id)->whereNull('ended_at')->sole();
    $legitimateSessionId = $openSession->session_id;
    $device->forceFill(['active_session_id' => (string) Str::uuid()])->save();

    postJson(route('bff.lobby-device.heartbeat'))
        ->assertUnauthorized()
        ->assertJsonPath('error.code', ApiErrorCode::Unauthenticated->value);

    expect($openSession->fresh()->ended_at)->toBeNull()
        ->and($device->fresh()->active_session_id)->not->toBe($legitimateSessionId);
});

// covers: AC-3
test('a lobby device can heartbeat while a forced password change is required', function () {
    $kiosk = actingAsLobbyDevice(User::factory()->lobbyDevice()->mustChangePassword()->create());

    postJson(route('bff.lobby-device.heartbeat'))
        ->assertOk()
        ->assertJsonPath('data.status', 'active');
});

// covers: AC-3, AC-8
test('an unauthenticated heartbeat request returns the standard 401 envelope', function () {
    postJson(route('bff.lobby-device.heartbeat'))
        ->assertUnauthorized()
        ->assertJsonPath('error.code', ApiErrorCode::Unauthenticated->value);
});

// covers: AC-3, AC-8
test('staff cannot access the lobby device heartbeat endpoint', function () {
    $admin = User::factory()->admin()->create();

    actingAs($admin)
        ->postJson(route('bff.lobby-device.heartbeat'))
        ->assertForbidden()
        ->assertJsonPath('error.code', ApiErrorCode::Forbidden->value);
});
