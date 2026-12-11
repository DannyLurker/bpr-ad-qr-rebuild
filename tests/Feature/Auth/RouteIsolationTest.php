<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

test('the home route sends each session state to the right workspace', function () {
    get('/')->assertRedirect(route('login'));

    $admin = User::factory()->admin()->create();
    $kiosk = User::factory()->lobbyDevice()->create();
    $pending = User::factory()->admin()->mustChangePassword()->create();

    actingAs($admin)->get('/')->assertRedirect('/dashboard');
    actingAs($kiosk)->get('/')->assertRedirect('/receipt-generator');
    actingAs($pending)->get('/')->assertRedirect('/password/force-change');
});

test('authenticated users visiting the login page are redirected by role', function () {
    $admin = User::factory()->admin()->create();
    $kiosk = User::factory()->lobbyDevice()->create();
    $pending = User::factory()->admin()->mustChangePassword()->create();

    actingAs($admin)->get(route('login'))->assertRedirect('/dashboard');
    actingAs($kiosk)->get(route('login'))->assertRedirect('/receipt-generator');
    actingAs($pending)->get(route('login'))->assertRedirect('/password/force-change');
});

test('guests are sent to login from protected pages and receive 401 on bff routes', function () {
    get(route('dashboard'))->assertRedirect(route('login'));
    get(route('profile.edit'))->assertRedirect(route('login'));
    get(route('kiosk.receipt-generator'))->assertRedirect(route('login'));
    getJson(route('bff.contract-ping'))->assertUnauthorized();
});

test('staff can reach back office pages but not the kiosk', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $admin = User::factory()->admin()->create();

    actingAs($superAdmin)
        ->get(route('dashboard'))
        ->assertOk();

    actingAs($admin)
        ->get(route('profile.edit'))
        ->assertOk();

    actingAs($admin)
        ->get(route('appearance.edit'))
        ->assertOk();

    actingAs($admin)
        ->get(route('kiosk.receipt-generator'))
        ->assertForbidden();
});

test('lobby devices can reach the kiosk but not back office pages', function () {
    $kiosk = actingAsLobbyDevice();

    actingAs($kiosk)
        ->get(route('kiosk.receipt-generator'))
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page
                ->component('kiosk/ReceiptGenerator')
                ->where('auth.user.id', $kiosk->id)
                ->where('auth.user.role.code', 'lobby_device'),
        );

    actingAs($kiosk)
        ->get(route('dashboard'))
        ->assertForbidden();

    actingAs($kiosk)
        ->get(route('profile.edit'))
        ->assertForbidden();

    actingAs($kiosk)
        ->get(route('appearance.edit'))
        ->assertForbidden();
});

test('inertia shares sanitized auth user and role metadata without sensitive fields', function () {
    get(route('login'))
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page
                ->component('auth/Login')
                ->where('auth.user', null),
        );

    $admin = User::factory()->admin()->withTwoFactor()->create();

    actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('auth.user', [
                    'id' => $admin->id,
                    'name' => $admin->name,
                    'email' => $admin->email,
                    'is_active' => true,
                    'must_change_password' => false,
                    'role' => [
                        'id' => $admin->role->id,
                        'code' => 'admin',
                        'name' => $admin->role->name,
                    ],
                ])
                ->missing('auth.user.password')
                ->missing('auth.user.two_factor_secret')
                ->missing('auth.user.two_factor_recovery_codes')
                ->missing('auth.user.remember_token'),
        );
});

test('all active roles can call the BFF contract ping', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $admin = User::factory()->admin()->create();

    actingAs($superAdmin)
        ->getJson(route('bff.contract-ping'))
        ->assertOk();

    actingAs($admin)
        ->getJson(route('bff.contract-ping'))
        ->assertOk();

    $kiosk = actingAsLobbyDevice();

    actingAs($kiosk)
        ->getJson(route('bff.contract-ping'))
        ->assertOk();
});

test('protected routes declare the required isolation middleware', function () {
    $dashboard = Route::getRoutes()->getByName('dashboard');
    $profile = Route::getRoutes()->getByName('profile.edit');
    $kiosk = Route::getRoutes()->getByName('kiosk.receipt-generator');
    $forceChange = Route::getRoutes()->getByName('password.force-change');
    $contractPing = Route::getRoutes()->getByName('bff.contract-ping');

    expect($dashboard?->gatherMiddleware())
        ->toContain('auth', 'active', 'password.changed', 'role:super_admin,admin')
        ->and($profile?->gatherMiddleware())
        ->toContain('auth', 'active', 'password.changed', 'role:super_admin,admin')
        ->and($kiosk?->gatherMiddleware())
        ->toContain('auth', 'active', 'password.changed', 'role:lobby_device', 'lobby.lock')
        ->and($forceChange?->gatherMiddleware())
        ->toContain('auth', 'active', 'lobby.lock')
        ->and($forceChange?->gatherMiddleware())
        ->not->toContain('password.changed')
        ->and($contractPing?->gatherMiddleware())
        ->toContain('auth', 'active', 'password.changed', 'role:super_admin,admin,lobby_device', 'lobby.lock', 'throttle:60,1');
});
