<?php

use App\Models\LobbyDevice;
use App\Models\LobbyDeviceSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Authenticate a lobby device with a matching open session and lock.
 */
function actingAsLobbyDevice(?User $user = null): User
{
    $user ??= User::factory()->lobbyDevice()->create();

    $device = $user->lobbyDevice()->first()
        ?? LobbyDevice::factory()->for($user)->create();

    $sessionId = session()->getId();

    LobbyDeviceSession::factory()->for($device)->create([
        'user_id' => $user->getKey(),
        'session_id' => $sessionId,
    ]);

    $device->forceFill(['active_session_id' => $sessionId])->save();

    test()->withCredentials();
    test()->withCookie(config('session.cookie'), $sessionId);
    test()->actingAs($user);

    return $user;
}
