<?php

use App\Listeners\AuthActivityAuditListener;
use App\Models\ActivityLog;
use App\Models\LobbyDevice;
use App\Models\LobbyDeviceSession;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\put;

test('guests cannot reach the forced password change page', function () {
    get(route('password.force-change'))
        ->assertRedirect(route('login'));

    put(route('password.force-change.update'), [
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertRedirect(route('login'));
});

test('users flagged for a password change see the force change page', function () {
    $user = User::factory()->admin()->mustChangePassword()->create();

    actingAs($user)
        ->get(route('password.force-change'))
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page
                ->component('auth/ForcePasswordChange')
                ->has('passwordRules')
                ->where('auth.user.id', $user->id)
                ->where('auth.user.must_change_password', true),
        );
});

test('users without the flag are redirected to their role home', function () {
    $admin = User::factory()->admin()->create();

    actingAs($admin)
        ->get(route('password.force-change'))
        ->assertRedirect('/dashboard');

    $kiosk = actingAsLobbyDevice();

    actingAs($kiosk)
        ->get(route('password.force-change'))
        ->assertRedirect('/receipt-generator');
});

test('a forced password change rotates the password, clears the flag, and records an audit row', function () {
    $user = User::factory()->admin()->mustChangePassword()->create();

    actingAs($user)
        ->get(route('password.force-change'))
        ->assertOk();

    $previousSessionId = session()->getId();

    $response = actingAs($user)->put(route('password.force-change.update'), [
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/dashboard');

    $user->refresh();

    expect(Hash::check('new-password', $user->password))->toBeTrue()
        ->and($user->must_change_password)->toBeFalse()
        ->and($user->password_changed_at)->not->toBeNull()
        ->and(session()->getId())->not->toBe($previousSessionId);

    $log = ActivityLog::query()
        ->where('action', AuthActivityAuditListener::ACTION_PASSWORD_FORCED_CHANGE)
        ->firstOrFail();

    expect($log->actor_user_id)->toBe($user->id)
        ->and($log->actor_role_id)->toBe($user->role_id)
        ->and($log->target_type)->toBe('user')
        ->and($log->target_id)->toBe((string) $user->id)
        ->and($log->metadata['request_id'])->not->toBeEmpty()
        ->and($log->metadata['description'])->not->toBeEmpty()
        ->and(json_encode($log->metadata))->not->toContain('new-password');
});

test('a lobby device is returned to the kiosk after a forced password change', function () {
    $user = User::factory()->lobbyDevice()->mustChangePassword()->create();

    actingAsLobbyDevice($user);

    $device = LobbyDevice::query()->where('user_id', $user->id)->sole();
    $previousSessionId = $device->active_session_id;

    $response = put(route('password.force-change.update'), [
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/receipt-generator');

    $device->refresh();

    $openSession = LobbyDeviceSession::query()
        ->where('lobby_device_id', $device->id)
        ->whereNull('ended_at')
        ->sole();

    expect($device->active_session_id)->not->toBe($previousSessionId)
        ->and($device->active_session_id)->toBe($openSession->session_id)
        ->and($device->active_session_id)->toBe(session()->getId());
});

test('the temporary password cannot be reused', function () {
    $user = User::factory()->admin()->mustChangePassword()->create();

    $response = actingAs($user)
        ->from(route('password.force-change'))
        ->put(route('password.force-change.update'), [
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

    $response
        ->assertSessionHasErrors('password')
        ->assertRedirect(route('password.force-change'));

    $user->refresh();

    expect($user->must_change_password)->toBeTrue()
        ->and(Hash::check('password', $user->password))->toBeTrue();
});

test('a weak or unconfirmed password is rejected', function () {
    $user = User::factory()->admin()->mustChangePassword()->create();

    actingAs($user)
        ->from(route('password.force-change'))
        ->put(route('password.force-change.update'), [
            'password' => 'short',
            'password_confirmation' => 'short',
        ])
        ->assertSessionHasErrors('password');

    actingAs($user)
        ->from(route('password.force-change'))
        ->put(route('password.force-change.update'), [
            'password' => 'new-password',
            'password_confirmation' => 'different-password',
        ])
        ->assertSessionHasErrors('password');

    expect($user->refresh()->must_change_password)->toBeTrue();
});

test('the force change endpoint does nothing for users without the flag', function () {
    $user = User::factory()->admin()->create();

    actingAs($user)
        ->put(route('password.force-change.update'), [
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertRedirect('/dashboard');

    expect(Hash::check('password', $user->refresh()->password))->toBeTrue();
});
