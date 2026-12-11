<?php

use App\Http\Middleware\EnsureUserRole;
use App\Listeners\AuthActivityAuditListener;
use App\Models\ActivityLog;
use App\Models\LobbyDevice;
use App\Models\LobbyDeviceSession;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\withServerVariables;
use function Pest\Laravel\withSession;

test('successful login records audit data and the proxy resolved client ip', function () {
    config()->set('trustedproxy.proxies', ['10.250.0.2']);

    $user = User::factory()->admin()->create();

    $response = withServerVariables([
        'REMOTE_ADDR' => '10.250.0.2',
        'HTTP_X_FORWARDED_FOR' => '192.168.10.55',
    ])->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect('/dashboard');
    assertAuthenticatedAs($user);

    expect($user->fresh()->last_login_ip)->toBe('192.168.10.55')
        ->and($user->fresh()->last_login_at)->not->toBeNull();

    $log = ActivityLog::query()->where('action', AuthActivityAuditListener::ACTION_LOGIN)->firstOrFail();

    expect(ActivityLog::query()->where('action', AuthActivityAuditListener::ACTION_LOGIN)->count())->toBe(1)
        ->and($log->actor_user_id)->toBe($user->id)
        ->and($log->actor_role_id)->toBe($user->role_id)
        ->and($log->target_type)->toBe('user')
        ->and($log->target_id)->toBe((string) $user->id)
        ->and($log->ip_address)->toBe('192.168.10.55')
        ->and($log->metadata['role'])->toBe('admin')
        ->and($log->metadata['must_change_password'])->toBeFalse()
        ->and($log->metadata['request_id'])->not->toBeEmpty()
        ->and($log->metadata['description'])->not->toBeEmpty()
        ->and($log->metadata)->not->toHaveKey('password');
});

test('inactive account login is rejected and audited', function () {
    $user = User::factory()->admin()->inactive()->create();

    $response = post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertSessionHasErrors('email');
    assertGuest();

    $log = ActivityLog::query()->where('action', AuthActivityAuditListener::ACTION_LOGIN_FAILED)->firstOrFail();

    expect($log->actor_user_id)->toBeNull()
        ->and($log->target_id)->toBe((string) $user->id)
        ->and($log->metadata['reason'])->toBe('inactive_account')
        ->and($log->metadata['email'])->toBe($user->email)
        ->and(json_encode($log->metadata))->not->toContain('password');
});

test('soft deleted account login is rejected and audited', function () {
    $user = User::factory()->admin()->create();
    $user->delete();

    post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertSessionHasErrors('email');

    assertGuest();

    $log = ActivityLog::query()->where('action', AuthActivityAuditListener::ACTION_LOGIN_FAILED)->firstOrFail();

    expect($log->metadata['reason'])->toBe('deleted_account')
        ->and($log->target_id)->toBe((string) $user->id);
});

test('unknown email and wrong password log the matching failure reason', function () {
    post(route('login.store'), [
        'email' => 'missing@example.com',
        'password' => 'password',
    ])->assertSessionHasErrors('email');

    $user = User::factory()->admin()->create();

    post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertSessionHasErrors('email');

    $reasons = ActivityLog::query()
        ->where('action', AuthActivityAuditListener::ACTION_LOGIN_FAILED)
        ->orderBy('id')
        ->pluck('metadata')
        ->map(static fn (array $metadata): mixed => $metadata['reason'])
        ->all();

    expect($reasons)->toBe(['unknown_user', 'invalid_credentials']);
});

test('login rejects an account whose stored role code is invalid without a server error', function () {
    $role = Role::factory()->admin()->create();
    DB::table('roles')->where('id', $role->id)->update(['code' => 'corrupted_role']);

    $user = User::factory()->create(['role_id' => $role->id]);

    post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertSessionHasErrors('email');

    assertGuest();

    $log = ActivityLog::query()
        ->where('action', AuthActivityAuditListener::ACTION_LOGIN_FAILED)
        ->firstOrFail();

    expect($log->target_id)->toBe((string) $user->id)
        ->and($log->metadata['reason'])->toBe('invalid_credentials');
});

test('lobby device login redirects to the kiosk workspace', function () {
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

    expect($device->fresh()->active_session_id)->toBe($openSession->session_id)
        ->and($openSession->session_id)->toBe(session()->getId());
});

test('staff login honors a compatible intended url and ignores a kiosk intended url', function () {
    $user = User::factory()->admin()->create();

    withSession(['url.intended' => 'http://localhost/settings/profile'])
        ->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])
        ->assertRedirect('http://localhost/settings/profile');

    post(route('logout'));

    withSession(['url.intended' => 'http://localhost/receipt-generator'])
        ->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])
        ->assertRedirect('/dashboard');
});

test('staff login ignores an intended url from a foreign host', function () {
    $user = User::factory()->admin()->create();

    withSession(['url.intended' => 'https://evil.example/settings/profile'])
        ->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])
        ->assertRedirect('/dashboard');

    post(route('logout'));

    withSession(['url.intended' => '//evil.example/settings/profile'])
        ->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])
        ->assertRedirect('/dashboard');
});

test('lobby device login ignores a staff intended url', function () {
    $user = User::factory()->lobbyDevice()->create();
    LobbyDevice::factory()->for($user)->create();

    withSession(['url.intended' => 'http://localhost/dashboard'])
        ->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])
        ->assertRedirect('/receipt-generator');
});

test('user with must change password is redirected to the force change page', function () {
    $user = User::factory()->admin()->mustChangePassword()->create();

    post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect('/password/force-change');
});

test('explicit logout records an auth logout entry', function () {
    $user = User::factory()->admin()->create();

    actingAs($user)
        ->post(route('logout'))
        ->assertRedirect('/login');

    assertGuest();

    $log = ActivityLog::query()->where('action', AuthActivityAuditListener::ACTION_LOGOUT)->firstOrFail();

    expect($log->actor_user_id)->toBe($user->id)
        ->and($log->target_id)->toBe((string) $user->id)
        ->and($log->metadata['role'])->toBe('admin');
});

test('deactivated user session is revoked on the next web request', function () {
    $user = User::factory()->admin()->create();

    actingAs($user);

    $user->update(['is_active' => false]);

    get('/dashboard')->assertRedirect('/login');

    assertGuest();

    $log = ActivityLog::query()
        ->where('action', AuthActivityAuditListener::ACTION_SESSION_REVOKED_INACTIVE)
        ->firstOrFail();

    expect($log->actor_user_id)->toBe($user->id)
        ->and($log->metadata['reason'])->toBe('inactive_or_deleted');
});

test('deactivated user session returns 401 on bff endpoints', function () {
    $user = User::factory()->admin()->create();

    actingAs($user);

    $user->update(['is_active' => false]);

    getJson('/bff/contract-ping')
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');

    assertGuest();

    expect(ActivityLog::query()
        ->where('action', AuthActivityAuditListener::ACTION_SESSION_REVOKED_INACTIVE)
        ->exists())->toBeTrue();
});

test('soft deleted user session is revoked on the next request', function () {
    $user = User::factory()->admin()->create();

    actingAs($user);

    $user->delete();

    get('/dashboard')->assertRedirect('/login');

    assertGuest();
});

test('roleless authenticated web session is revoked on the next request', function () {
    $user = User::factory()->admin()->create();
    $user->setRelation('role', null);

    actingAs($user);

    get('/dashboard')->assertRedirect('/login');

    assertGuest();

    expect(ActivityLog::query()
        ->where('action', AuthActivityAuditListener::ACTION_SESSION_REVOKED_INACTIVE)
        ->exists())->toBeTrue();
});

test('invalid stored role code revokes an authenticated session without a server error', function () {
    $user = User::factory()->admin()->create();

    actingAs($user);

    DB::table('roles')->where('id', $user->role_id)->update(['code' => 'corrupted_role']);
    $user->unsetRelation('role');

    get('/dashboard')->assertRedirect('/login');

    assertGuest();

    expect(ActivityLog::query()
        ->where('action', AuthActivityAuditListener::ACTION_SESSION_REVOKED_INACTIVE)
        ->exists())->toBeTrue();
});

test('must change password users are blocked from bff endpoints', function () {
    $user = User::factory()->admin()->mustChangePassword()->create();

    actingAs($user);

    getJson('/bff/contract-ping')
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');
});

test('must change password users can still log out', function () {
    $user = User::factory()->admin()->mustChangePassword()->create();

    actingAs($user)
        ->post(route('logout'))
        ->assertRedirect('/login');

    assertGuest();
});

test('fortify security endpoints stay closed to lobby device accounts', function () {
    $user = User::factory()->lobbyDevice()->create();

    actingAs($user)
        ->get('/user/confirmed-password-status')
        ->assertForbidden();

    actingAs($user)
        ->get('/user/two-factor-qr-code')
        ->assertForbidden();

    actingAs($user)
        ->get('/user/two-factor-recovery-codes')
        ->assertForbidden();
});

test('fortify account management still requires password confirmation for staff', function () {
    $user = User::factory()->admin()->create();

    actingAs($user)
        ->get('/user/two-factor-qr-code')
        ->assertRedirect('/user/confirm-password');

    actingAs($user)
        ->get('/user/two-factor-recovery-codes')
        ->assertRedirect('/user/confirm-password');
});

test('fortify security endpoints redirect must change password staff to the force change page', function () {
    $user = User::factory()->admin()->mustChangePassword()->create();

    actingAs($user)
        ->get('/user/confirmed-password-status')
        ->assertRedirect('/password/force-change');

    actingAs($user)
        ->get('/user/two-factor-qr-code')
        ->assertRedirect('/password/force-change');

    actingAs($user)
        ->get('/user/two-factor-recovery-codes')
        ->assertRedirect('/password/force-change');
});

test('role middleware throws on a misconfigured role name', function () {
    $user = User::factory()->admin()->create();

    $request = Request::create('/test', 'GET');
    $request->setUserResolver(fn (): User => $user);

    $middleware = app(EnsureUserRole::class);

    expect(fn () => $middleware->handle($request, fn () => response('ok'), 'not_a_role'))
        ->toThrow(InvalidArgumentException::class);
});

test('role middleware allows declared roles and rejects others', function () {
    $admin = User::factory()->admin()->create();
    $kiosk = User::factory()->lobbyDevice()->create();

    $middleware = app(EnsureUserRole::class);

    $requestFor = static function (User $user): Request {
        $request = Request::create('/test', 'GET');
        $request->setUserResolver(fn (): User => $user);

        return $request;
    };

    $response = $middleware->handle($requestFor($admin), fn () => response('ok'), 'super_admin', 'admin');

    expect($response->getContent())->toBe('ok');

    expect(fn () => $middleware->handle($requestFor($kiosk), fn () => response('ok'), 'super_admin', 'admin'))
        ->toThrow(HttpException::class);
});

test('admin can reach fortify security status endpoints', function () {
    $user = User::factory()->admin()->create();

    actingAs($user)
        ->get('/user/confirmed-password-status')
        ->assertOk();
});

test('session config defaults to a 540 minute http only lax session', function () {
    $previous = getenv('SESSION_LIFETIME');

    putenv('SESSION_LIFETIME');
    unset($_ENV['SESSION_LIFETIME'], $_SERVER['SESSION_LIFETIME']);

    try {
        /** @var array{lifetime: int, http_only: bool, same_site: string} $session */
        $session = require config_path('session.php');

        expect($session['lifetime'])->toBe(540)
            ->and($session['http_only'])->toBeTrue()
            ->and($session['same_site'])->toBe('lax');
    } finally {
        if ($previous === false) {
            putenv('SESSION_LIFETIME');
            unset($_ENV['SESSION_LIFETIME'], $_SERVER['SESSION_LIFETIME']);
        } else {
            putenv("SESSION_LIFETIME={$previous}");
            $_ENV['SESSION_LIFETIME'] = $previous;
            $_SERVER['SESSION_LIFETIME'] = $previous;
        }
    }
});
