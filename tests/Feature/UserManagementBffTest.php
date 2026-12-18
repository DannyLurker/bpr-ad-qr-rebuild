<?php

use App\Enums\RoleCode;
use App\Enums\TerminationReason;
use App\Models\ActivityLog;
use App\Models\LobbyDevice;
use App\Models\LobbyDeviceSession;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

function roleFor(RoleCode $code): Role
{
    return Role::query()->firstOrCreate(
        ['code' => $code->value],
        ['name' => $code->label()],
    );
}

/**
 * @param  array<string, mixed>  $attributes
 */
function createUserWithRole(RoleCode $code, array $attributes = []): User
{
    $role = roleFor($code);

    return User::factory()->create(array_merge([
        'role_id' => $role->id,
        'is_active' => true,
        'must_change_password' => false,
    ], $attributes));
}

function insertDatabaseSession(string $sessionId, ?int $userId): void
{
    DB::table((string) config('session.table', 'sessions'))->insert([
        'id' => $sessionId,
        'user_id' => $userId,
        'ip_address' => '10.0.0.10',
        'user_agent' => 'PestTestAgent/1.0',
        'payload' => base64_encode('test-payload'),
        'last_activity' => now()->timestamp,
    ]);
}

function sessionExists(string $sessionId): bool
{
    return DB::table((string) config('session.table', 'sessions'))
        ->where('id', $sessionId)
        ->exists();
}

it('enforces authentication and role access on /settings/users and /bff/users* (AC-1, AC-7)', function (): void {
    $target = createUserWithRole(RoleCode::Admin);
    $mustChangeUser = createUserWithRole(RoleCode::SuperAdmin, [
        'must_change_password' => true,
    ]);
    $admin = createUserWithRole(RoleCode::Admin);
    $lobbyDevice = createUserWithRole(RoleCode::LobbyDevice);

    get('/settings/users')
        ->assertRedirect('/login');

    getJson('/bff/users')
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    postJson('/bff/users', [])
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    patchJson("/bff/users/{$target->id}", [])
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    deleteJson("/bff/users/{$target->id}")
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    postJson("/bff/users/{$target->id}/reset-password", [])
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');

    actingAs($admin)
        ->get('/settings/users')
        ->assertForbidden();

    actingAs($mustChangeUser)
        ->get('/settings/users')
        ->assertRedirect('/password/force-change');

    foreach ([$admin, $lobbyDevice] as $unauthorized) {
        if ($unauthorized === $lobbyDevice) {
            actingAsLobbyDevice($unauthorized);
        } else {
            actingAs($unauthorized);
        }

        get('/settings/users')
            ->assertForbidden();

        getJson('/bff/users')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        postJson('/bff/users', [])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        patchJson("/bff/users/{$target->id}", [])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        deleteJson("/bff/users/{$target->id}")
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        postJson("/bff/users/{$target->id}/reset-password", [])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');
    }

    $superAdmin = createUserWithRole(RoleCode::SuperAdmin);

    actingAs($superAdmin)
        ->get('/settings/users')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->component('settings/Users'));
});

it('lists paginated users with filters, active session flags, and no N+1 queries (AC-2)', function (): void {
    config()->set('session.driver', 'database');

    $superAdmin = createUserWithRole(RoleCode::SuperAdmin, [
        'name' => 'Root Super Admin',
        'email' => 'root@bpragradhana.test',
    ]);
    $activeAdmin = createUserWithRole(RoleCode::Admin, [
        'name' => 'Andi Staff',
        'email' => 'andi@bpragradhana.test',
        'is_active' => true,
        'created_by' => $superAdmin->id,
        'last_login_ip' => '10.0.0.21',
        'last_login_at' => now()->subMinutes(10),
    ]);
    insertDatabaseSession('staff-session-1', $activeAdmin->id);

    $inactiveAdmin = createUserWithRole(RoleCode::Admin, [
        'name' => 'Budi Inactive',
        'email' => 'budi@bpragradhana.test',
        'is_active' => false,
    ]);
    $deletedAdmin = createUserWithRole(RoleCode::Admin, [
        'name' => 'Deleted Staff',
        'email' => 'deleted@bpragradhana.test',
    ]);
    $deletedAdmin->delete();

    $deviceUser = createUserWithRole(RoleCode::LobbyDevice, [
        'name' => 'Kios Lobi 1',
        'email' => 'kios1@bpragradhana.test',
    ]);
    LobbyDevice::factory()->create([
        'user_id' => $deviceUser->id,
        'device_code' => 'KIOS-01',
        'device_name' => 'Kios Lobi Utama',
        'is_active' => true,
        'active_session_id' => 'kiosk-active-1',
    ]);

    $response = actingAs($superAdmin)
        ->getJson('/bff/users')
        ->assertOk()
        ->assertJsonPath('message', 'Pengguna berhasil dimuat.')
        ->assertJsonPath('meta.super_admin_count', 1)
        ->assertJsonPath('meta.pagination.per_page', 15)
        ->assertJsonPath('meta.pagination.total', 4);

    /** @var array<int, array<string, mixed>> $items */
    $items = $response->json('data');
    $byEmail = collect($items)->keyBy('email');

    expect($byEmail->has('deleted@bpragradhana.test'))->toBeFalse();
    expect($byEmail->get('andi@bpragradhana.test'))->toMatchArray([
        'id' => $activeAdmin->id,
        'name' => 'Andi Staff',
        'email' => 'andi@bpragradhana.test',
        'role' => ['code' => 'admin', 'label' => RoleCode::Admin->label()],
        'is_active' => true,
        'must_change_password' => false,
        'has_active_session' => true,
        'last_login_ip' => '10.0.0.21',
        'created_by_name' => 'Root Super Admin',
        'device_code' => null,
        'device_name' => null,
    ]);
    expect($byEmail->get('kios1@bpragradhana.test'))->toMatchArray([
        'has_active_session' => true,
        'device_code' => 'KIOS-01',
        'device_name' => 'Kios Lobi Utama',
    ]);
    expect($byEmail->get('budi@bpragradhana.test')['has_active_session'])->toBeFalse();

    actingAs($superAdmin)
        ->getJson('/bff/users?search=ANDI')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.email', 'andi@bpragradhana.test');

    actingAs($superAdmin)
        ->getJson('/bff/users?role=admin&is_active=false')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $inactiveAdmin->id);

    actingAs($superAdmin)
        ->getJson('/bff/users?page=0&role=invalid_role')
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');

    // Verify soft-deleted targets return 404.
    actingAs($superAdmin)
        ->patchJson("/bff/users/{$deletedAdmin->id}", [
            'name' => 'Still Deleted',
            'email' => 'deleted@bpragradhana.test',
            'is_active' => false,
        ])
        ->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND');

    actingAs($superAdmin)
        ->deleteJson("/bff/users/{$deletedAdmin->id}")
        ->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND');

    actingAs($superAdmin)
        ->postJson("/bff/users/{$deletedAdmin->id}/reset-password", [
            'password' => 'TempPass!2026#',
        ])
        ->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND');

    // Verify constant query count (no N+1) when adding more admins and lobby devices.
    DB::enableQueryLog();
    DB::flushQueryLog();
    actingAs($superAdmin)->getJson('/bff/users')->assertOk();
    $baselineQueries = count(DB::getQueryLog());

    for ($i = 2; $i <= 5; $i++) {
        createUserWithRole(RoleCode::Admin, ['email' => "extra-admin-{$i}@bpragradhana.test"]);
        $extraDeviceUser = createUserWithRole(RoleCode::LobbyDevice, ['email' => "extra-kios-{$i}@bpragradhana.test"]);
        LobbyDevice::factory()->create([
            'user_id' => $extraDeviceUser->id,
            'device_code' => "KIOS-0{$i}",
            'device_name' => "Kios {$i}",
            'is_active' => true,
        ]);
    }

    DB::flushQueryLog();
    actingAs($superAdmin)->getJson('/bff/users')->assertOk();
    $scaledQueries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($scaledQueries)->toBe($baselineQueries);
});

it('creates an admin account with normalized email, forced password change, and audit log (AC-3)', function (): void {
    $superAdmin = createUserWithRole(RoleCode::SuperAdmin);
    $softDeleted = createUserWithRole(RoleCode::Admin, ['email' => 'taken@bpragradhana.test']);
    $softDeleted->delete();

    $plainPassword = 'TempPass!2026#';

    $response = actingAs($superAdmin)
        ->postJson('/bff/users', [
            'name' => '  Siti Teller  ',
            'email' => '  SITI.TELLER@BPRAGRADHANA.TEST  ',
            'password' => $plainPassword,
            'is_active' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('message', 'Pengguna berhasil dibuat.')
        ->assertJsonPath('data.email', 'siti.teller@bpragradhana.test')
        ->assertJsonPath('data.role.code', 'admin')
        ->assertJsonPath('data.must_change_password', true)
        ->assertJsonPath('data.is_active', true)
        ->assertJsonPath('data.created_by_name', $superAdmin->name);

    expect($response->getContent())->not->toContain($plainPassword);

    $createdId = (int) $response->json('data.id');
    $created = User::query()->findOrFail($createdId);

    expect(Hash::check($plainPassword, $created->password))->toBeTrue();
    expect($created->created_by)->toBe($superAdmin->id);

    $log = ActivityLog::query()
        ->where('action', 'user.created')
        ->where('target_id', (string) $createdId)
        ->firstOrFail();

    expect($log->actor_user_id)->toBe($superAdmin->id);
    expect($log->actor_role_id)->toBe($superAdmin->role_id);
    expect($log->target_type)->toBe('user');
    expect($log->metadata)->toHaveKey('request_id');
    expect((string) json_encode($log->metadata))->not->toContain($plainPassword);

    foreach (['super_admin', 'lobby_device'] as $forbiddenRole) {
        actingAs($superAdmin)
            ->postJson('/bff/users', [
                'name' => 'Blocked Role User',
                'email' => "blocked-{$forbiddenRole}@bpragradhana.test",
                'password' => $plainPassword,
                'role' => $forbiddenRole,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
    }

    // Soft-deleted emails remain globally reserved.
    actingAs($superAdmin)
        ->postJson('/bff/users', [
            'name' => 'Reuse Deleted Email',
            'email' => 'TAKEN@bpragradhana.test',
            'password' => $plainPassword,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');
});

it('updates, deactivates, reactivates admins and protects super_admin and lobby_device targets (AC-4)', function (): void {
    config()->set('session.driver', 'database');

    $superAdmin = createUserWithRole(RoleCode::SuperAdmin);
    $otherDeviceUser = createUserWithRole(RoleCode::LobbyDevice);
    LobbyDevice::factory()->create([
        'user_id' => $otherDeviceUser->id,
        'device_code' => 'KIOS-99',
        'device_name' => 'Kios Protected',
        'is_active' => true,
    ]);
    $admin = createUserWithRole(RoleCode::Admin, [
        'name' => 'Initial Admin',
        'email' => 'initial@bpragradhana.test',
        'is_active' => true,
        'remember_token' => 'old-remember-token',
    ]);
    $otherAdmin = createUserWithRole(RoleCode::Admin, [
        'email' => 'other@bpragradhana.test',
    ]);
    insertDatabaseSession('admin-session-1', $admin->id);
    insertDatabaseSession('other-session-1', $otherAdmin->id);

    actingAs($superAdmin)
        ->patchJson("/bff/users/{$admin->id}", [
            'name' => 'Renamed Admin',
            'email' => 'INITIAL@bpragradhana.test',
            'is_active' => true,
        ])
        ->assertOk()
        ->assertJsonPath('message', 'Pengguna berhasil diperbarui.')
        ->assertJsonPath('data.name', 'Renamed Admin')
        ->assertJsonPath('data.email', 'initial@bpragradhana.test');

    expect(ActivityLog::query()->where('action', 'user.updated')->where('target_id', (string) $admin->id)->exists())->toBeTrue();
    expect(sessionExists('admin-session-1'))->toBeTrue();

    // Deactivation clears remember_token and revokes only that user's DB sessions.
    actingAs($superAdmin)
        ->patchJson("/bff/users/{$admin->id}", [
            'name' => 'Renamed Admin',
            'email' => 'initial@bpragradhana.test',
            'is_active' => false,
        ])
        ->assertOk()
        ->assertJsonPath('data.is_active', false);

    $admin->refresh();
    expect($admin->remember_token)->toBeNull();
    expect(sessionExists('admin-session-1'))->toBeFalse();
    expect(sessionExists('other-session-1'))->toBeTrue();
    expect(ActivityLog::query()->where('action', 'user.deactivated')->where('target_id', (string) $admin->id)->exists())->toBeTrue();

    // Reactivation writes user.reactivated.
    actingAs($superAdmin)
        ->patchJson("/bff/users/{$admin->id}", [
            'name' => 'Renamed Admin',
            'email' => 'initial@bpragradhana.test',
            'is_active' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.is_active', true);

    expect(ActivityLog::query()->where('action', 'user.reactivated')->where('target_id', (string) $admin->id)->exists())->toBeTrue();

    // Role changes, super_admin mutations, and lobby_device mutations are blocked.
    actingAs($superAdmin)
        ->patchJson("/bff/users/{$admin->id}", [
            'name' => 'Renamed Admin',
            'email' => 'initial@bpragradhana.test',
            'is_active' => true,
            'role' => 'super_admin',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');

    actingAs($superAdmin)
        ->patchJson("/bff/users/{$superAdmin->id}", [
            'name' => 'Changed',
            'email' => $superAdmin->email,
            'is_active' => false,
        ])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');

    actingAs($superAdmin)
        ->patchJson("/bff/users/{$otherDeviceUser->id}", [
            'name' => 'Changed Device',
            'email' => $otherDeviceUser->email,
            'is_active' => false,
        ])
        ->assertConflict()
        ->assertJsonPath('error.code', 'CONFLICT');
});

it('soft deletes an admin, revokes sessions, reserves email, and protects non-admin targets (AC-5)', function (): void {
    config()->set('session.driver', 'database');

    $superAdmin = createUserWithRole(RoleCode::SuperAdmin);
    $deviceUser = createUserWithRole(RoleCode::LobbyDevice);
    LobbyDevice::factory()->create([
        'user_id' => $deviceUser->id,
        'device_code' => 'KIOS-50',
        'device_name' => 'Kios 50',
        'is_active' => true,
    ]);
    $admin = createUserWithRole(RoleCode::Admin, [
        'email' => 'retire@bpragradhana.test',
        'remember_token' => 'retire-token',
    ]);
    insertDatabaseSession('retire-session-1', $admin->id);

    actingAs($superAdmin)
        ->deleteJson("/bff/users/{$superAdmin->id}")
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');

    actingAs($superAdmin)
        ->deleteJson("/bff/users/{$deviceUser->id}")
        ->assertConflict()
        ->assertJsonPath('error.code', 'CONFLICT');

    actingAs($superAdmin)
        ->deleteJson("/bff/users/{$admin->id}")
        ->assertOk()
        ->assertJsonPath('data.deleted', true)
        ->assertJsonPath('message', 'Pengguna berhasil dihapus.');

    $deleted = User::withTrashed()->findOrFail($admin->id);
    expect($deleted->trashed())->toBeTrue();
    expect($deleted->is_active)->toBeFalse();
    expect($deleted->remember_token)->toBeNull();
    expect(sessionExists('retire-session-1'))->toBeFalse();
    expect(ActivityLog::query()->where('action', 'user.deleted')->where('target_id', (string) $admin->id)->exists())->toBeTrue();

    actingAs($superAdmin)
        ->postJson('/bff/users', [
            'name' => 'Duplicate Retired Email',
            'email' => 'retire@bpragradhana.test',
            'password' => 'TempPass!2026#',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');
});

it('forces password reset for admin and lobby_device users while preserving 2FA and ending kiosk sessions (AC-6)', function (): void {
    config()->set('session.driver', 'database');

    $superAdmin = createUserWithRole(RoleCode::SuperAdmin);
    $admin = createUserWithRole(RoleCode::Admin, [
        'is_active' => false,
        'remember_token' => 'admin-remember',
        'two_factor_secret' => 'encrypted-secret-placeholder',
        'two_factor_recovery_codes' => 'encrypted-codes-placeholder',
        'two_factor_confirmed_at' => now()->subDay(),
    ]);
    insertDatabaseSession('admin-reset-session', $admin->id);

    $twoFactorBefore = DB::table('users')
        ->where('id', $admin->id)
        ->first(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']);

    $newAdminPassword = 'NewAdminPass!2026#';

    $response = actingAs($superAdmin)
        ->postJson("/bff/users/{$admin->id}/reset-password", [
            'password' => $newAdminPassword,
        ])
        ->assertOk()
        ->assertJsonPath('data.must_change_password', true)
        ->assertJsonPath('data.is_active', false);

    expect($response->getContent())->not->toContain($newAdminPassword);

    $admin->refresh();
    expect(Hash::check($newAdminPassword, $admin->password))->toBeTrue();
    expect($admin->remember_token)->toBeNull();
    expect(sessionExists('admin-reset-session'))->toBeFalse();

    $twoFactorAfter = DB::table('users')
        ->where('id', $admin->id)
        ->first(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']);
    expect($twoFactorAfter)->toEqual($twoFactorBefore);

    // Verify forced password reset triggers /password/force-change redirect on web access once active.
    $admin->forceFill(['is_active' => true])->save();
    actingAs($admin)
        ->get('/dashboard')
        ->assertRedirect('/password/force-change');

    // Lobby device with open kiosk session (session row user_id = null ensures Session::getHandler()->destroy runs).
    $kioskSessionId = 'kiosk-open-session-1';
    $deviceUser = createUserWithRole(RoleCode::LobbyDevice, ['is_active' => true]);
    $device = LobbyDevice::factory()->create([
        'user_id' => $deviceUser->id,
        'device_code' => 'KIOS-RESET',
        'device_name' => 'Kios Reset',
        'is_active' => true,
        'active_session_id' => $kioskSessionId,
    ]);
    $kioskSession = LobbyDeviceSession::factory()->create([
        'lobby_device_id' => $device->id,
        'user_id' => $deviceUser->id,
        'session_id' => $kioskSessionId,
        'ip_address' => '10.0.0.44',
        'started_at' => now()->subMinutes(5),
        'ended_at' => null,
    ]);
    insertDatabaseSession($kioskSessionId, null);

    $newKioskPassword = 'NewKioskPass!2026#';

    actingAs($superAdmin)
        ->postJson("/bff/users/{$deviceUser->id}/reset-password", [
            'password' => $newKioskPassword,
        ])
        ->assertOk()
        ->assertJsonPath('data.must_change_password', true)
        ->assertJsonPath('data.is_active', true);

    $device->refresh();
    $kioskSession->refresh();

    expect($device->active_session_id)->toBeNull();
    expect($kioskSession->ended_at)->not->toBeNull();
    expect($kioskSession->termination_reason)->toBe(TerminationReason::RemoteAdmin);
    expect($kioskSession->terminated_by)->toBe($superAdmin->id);
    expect(sessionExists($kioskSessionId))->toBeFalse();

    $log = ActivityLog::query()
        ->where('action', 'user.password_reset_forced')
        ->where('target_id', (string) $deviceUser->id)
        ->firstOrFail();
    expect((string) json_encode($log->metadata))->not->toContain($newKioskPassword);

    // Super Admin password reset is forbidden.
    actingAs($superAdmin)
        ->postJson("/bff/users/{$superAdmin->id}/reset-password", [
            'password' => 'Attempted!2026#',
        ])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');
});

it('rolls back mutations when activity log creation fails (AC-7)', function (): void {
    config()->set('session.driver', 'database');

    $shouldFailAudit = false;
    ActivityLog::creating(static function () use (&$shouldFailAudit): void {
        if ($shouldFailAudit) {
            throw new RuntimeException('Simulated audit failure');
        }
    });

    $superAdmin = createUserWithRole(RoleCode::SuperAdmin);
    $admin = createUserWithRole(RoleCode::Admin, [
        'name' => 'Original Name',
        'is_active' => true,
        'password' => 'OriginalPass!2026#',
    ]);
    insertDatabaseSession('rollback-session-1', $admin->id);

    try {
        $shouldFailAudit = true;

        actingAs($superAdmin)
            ->postJson('/bff/users', [
                'name' => 'Should Rollback',
                'email' => 'rollback@bpragradhana.test',
                'password' => 'TempPass!2026#',
            ])
            ->assertInternalServerError()
            ->assertJsonPath('error.code', 'INTERNAL_ERROR');

        expect(User::withTrashed()->where('email', 'rollback@bpragradhana.test')->exists())->toBeFalse();

        actingAs($superAdmin)
            ->patchJson("/bff/users/{$admin->id}", [
                'name' => 'Mutated Name',
                'email' => $admin->email,
                'is_active' => false,
            ])
            ->assertInternalServerError()
            ->assertJsonPath('error.code', 'INTERNAL_ERROR');

        $admin->refresh();
        expect($admin->name)->toBe('Original Name');
        expect($admin->is_active)->toBeTrue();
        expect(sessionExists('rollback-session-1'))->toBeTrue();

        actingAs($superAdmin)
            ->deleteJson("/bff/users/{$admin->id}")
            ->assertInternalServerError()
            ->assertJsonPath('error.code', 'INTERNAL_ERROR');

        expect(User::query()->whereKey($admin->id)->exists())->toBeTrue();
        expect(sessionExists('rollback-session-1'))->toBeTrue();

        actingAs($superAdmin)
            ->postJson("/bff/users/{$admin->id}/reset-password", [
                'password' => 'ShouldNotPersist!2026#',
            ])
            ->assertInternalServerError()
            ->assertJsonPath('error.code', 'INTERNAL_ERROR');

        $admin->refresh();
        expect($admin->must_change_password)->toBeFalse();
        expect(Hash::check('OriginalPass!2026#', $admin->password))->toBeTrue();
        expect(sessionExists('rollback-session-1'))->toBeTrue();
    } finally {
        $shouldFailAudit = false;
    }
});

it('exposes user_id on lobby device endpoints (AC-7)', function (): void {
    roleFor(RoleCode::LobbyDevice);
    Setting::current()->update(['max_lobby_devices' => 5]);
    $superAdmin = createUserWithRole(RoleCode::SuperAdmin);

    $createResponse = actingAs($superAdmin)
        ->postJson('/bff/lobby-devices', [
            'device_code' => 'KIOS-UID-01',
            'device_name' => 'Kios User ID Check',
            'location' => 'Lobi',
            'printer_ip' => '192.168.1.50',
            'is_active' => true,
            'email' => 'kios.uid@bpragradhana.test',
            'password' => 'TempPass!2026#',
        ])
        ->assertCreated();

    $deviceId = (int) $createResponse->json('data.id');
    $device = LobbyDevice::query()->findOrFail($deviceId);

    $createResponse->assertJsonPath('data.user_id', $device->user_id);

    actingAs($superAdmin)
        ->getJson('/bff/lobby-devices')
        ->assertOk()
        ->assertJsonPath('data.devices.0.user_id', $device->user_id);

    actingAs($superAdmin)
        ->patchJson("/bff/lobby-devices/{$deviceId}", [
            'device_code' => 'KIOS-UID-01',
            'device_name' => 'Kios User ID Updated',
            'location' => 'Lobi',
            'printer_ip' => '192.168.1.50',
            'is_active' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.user_id', $device->user_id);
});

it('defaults new admins to active and trims the name when is_active is omitted (AC-3)', function (): void {
    roleFor(RoleCode::Admin);
    $superAdmin = createUserWithRole(RoleCode::SuperAdmin);

    $response = actingAs($superAdmin)
        ->postJson('/bff/users', [
            'name' => '  Teller Baru  ',
            'email' => 'teller.baru@bpragradhana.test',
            'password' => 'TempPass!2026#',
        ])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Teller Baru')
        ->assertJsonPath('data.is_active', true);

    $created = User::query()->findOrFail((int) $response->json('data.id'));
    expect($created->is_active)->toBeTrue();
});

it('rejects invalid create payloads and duplicate active emails (AC-3)', function (): void {
    $superAdmin = createUserWithRole(RoleCode::SuperAdmin);
    createUserWithRole(RoleCode::Admin, ['email' => 'already@bpragradhana.test']);

    actingAs($superAdmin)
        ->postJson('/bff/users', [
            'name' => 'Bad Email',
            'email' => 'not-an-email',
            'password' => 'TempPass!2026#',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');

    actingAs($superAdmin)
        ->postJson('/bff/users', [
            'name' => '   ',
            'email' => 'blank.name@bpragradhana.test',
            'password' => 'TempPass!2026#',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');

    actingAs($superAdmin)
        ->postJson('/bff/users', [
            'name' => 'Weak Password',
            'email' => 'weak.pass@bpragradhana.test',
            'password' => 'weak',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');

    actingAs($superAdmin)
        ->postJson('/bff/users', [
            'name' => 'Duplicate Active',
            'email' => 'ALREADY@bpragradhana.test',
            'password' => 'TempPass!2026#',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');
});

it('rejects role_id changes and emails owned by other accounts on update (AC-4)', function (): void {
    $superAdmin = createUserWithRole(RoleCode::SuperAdmin);
    $admin = createUserWithRole(RoleCode::Admin, [
        'name' => 'Update Target',
        'email' => 'target@bpragradhana.test',
    ]);
    createUserWithRole(RoleCode::Admin, ['email' => 'owner@bpragradhana.test']);
    $softDeleted = createUserWithRole(RoleCode::Admin, ['email' => 'gone@bpragradhana.test']);
    $softDeleted->delete();

    actingAs($superAdmin)
        ->patchJson("/bff/users/{$admin->id}", [
            'name' => '  Renamed Target  ',
            'email' => 'target@bpragradhana.test',
            'is_active' => true,
            'role_id' => roleFor(RoleCode::SuperAdmin)->id,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');

    actingAs($superAdmin)
        ->patchJson("/bff/users/{$admin->id}", [
            'name' => 'Renamed Target',
            'email' => 'OWNER@bpragradhana.test',
            'is_active' => true,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');

    actingAs($superAdmin)
        ->patchJson("/bff/users/{$admin->id}", [
            'name' => 'Renamed Target',
            'email' => 'gone@bpragradhana.test',
            'is_active' => true,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');

    actingAs($superAdmin)
        ->patchJson("/bff/users/{$admin->id}", [
            'name' => '  Renamed Target  ',
            'email' => 'target@bpragradhana.test',
            'is_active' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Renamed Target');
});

it('searches users by email fragment as well as name (AC-2)', function (): void {
    $superAdmin = createUserWithRole(RoleCode::SuperAdmin);
    createUserWithRole(RoleCode::Admin, [
        'name' => 'Random Name',
        'email' => 'needle.address@bpragradhana.test',
    ]);

    actingAs($superAdmin)
        ->getJson('/bff/users?search=NEEDLE.ADDRESS')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.email', 'needle.address@bpragradhana.test');
});

it('reports no staff session when the session driver is not database (AC-2)', function (): void {
    config()->set('session.driver', 'array');

    $superAdmin = createUserWithRole(RoleCode::SuperAdmin);
    $admin = createUserWithRole(RoleCode::Admin, [
        'email' => 'driver.admin@bpragradhana.test',
    ]);
    insertDatabaseSession('driver-array-session', $admin->id);

    $deviceUser = createUserWithRole(RoleCode::LobbyDevice, [
        'email' => 'driver.kios@bpragradhana.test',
    ]);
    LobbyDevice::factory()->create([
        'user_id' => $deviceUser->id,
        'device_code' => 'KIOS-DRV',
        'device_name' => 'Kios Driver Check',
        'is_active' => true,
        'active_session_id' => 'driver-kiosk-session',
    ]);

    $response = actingAs($superAdmin)
        ->getJson('/bff/users')
        ->assertOk();

    /** @var array<int, array<string, mixed>> $items */
    $items = $response->json('data');
    $byEmail = collect($items)->keyBy('email');

    expect($byEmail->get('driver.admin@bpragradhana.test')['has_active_session'])->toBeFalse();
    expect($byEmail->get('driver.kios@bpragradhana.test')['has_active_session'])->toBeTrue();
});

it('resets a lobby device password when no kiosk session is open (AC-6)', function (): void {
    $superAdmin = createUserWithRole(RoleCode::SuperAdmin);
    $deviceUser = createUserWithRole(RoleCode::LobbyDevice, ['is_active' => true]);
    $device = LobbyDevice::factory()->create([
        'user_id' => $deviceUser->id,
        'device_code' => 'KIOS-IDLE',
        'device_name' => 'Kios Idle',
        'is_active' => true,
        'active_session_id' => null,
    ]);

    actingAs($superAdmin)
        ->postJson("/bff/users/{$deviceUser->id}/reset-password", [
            'password' => 'NewKioskPass!2026#',
        ])
        ->assertOk()
        ->assertJsonPath('data.must_change_password', true)
        ->assertJsonPath('data.has_active_session', false);

    $device->refresh();
    expect($device->active_session_id)->toBeNull();
    expect(ActivityLog::query()
        ->where('action', 'user.password_reset_forced')
        ->where('target_id', (string) $deviceUser->id)
        ->exists())->toBeTrue();
});

it('resets a lobby device user that has no device row at all (AC-6)', function (): void {
    $superAdmin = createUserWithRole(RoleCode::SuperAdmin);
    $deviceUser = createUserWithRole(RoleCode::LobbyDevice, ['is_active' => true]);

    $response = actingAs($superAdmin)
        ->postJson("/bff/users/{$deviceUser->id}/reset-password", [
            'password' => 'NewKioskPass!2026#',
        ])
        ->assertOk()
        ->assertJsonPath('data.must_change_password', true);

    $deviceUser->refresh();
    expect($deviceUser->must_change_password)->toBeTrue();
    expect(Hash::check('NewKioskPass!2026#', $deviceUser->password))->toBeTrue();
    expect($response->getContent())->not->toContain('NewKioskPass!2026#');
});

it('clears an orphaned kiosk session id when resetting a lobby device password (AC-6)', function (): void {
    config()->set('session.driver', 'database');

    $superAdmin = createUserWithRole(RoleCode::SuperAdmin);
    $deviceUser = createUserWithRole(RoleCode::LobbyDevice, ['is_active' => true]);
    $device = LobbyDevice::factory()->create([
        'user_id' => $deviceUser->id,
        'device_code' => 'KIOS-ORPHAN',
        'device_name' => 'Kios Orphan',
        'is_active' => true,
        'active_session_id' => 'orphan-session-1',
    ]);
    insertDatabaseSession('orphan-session-1', null);

    actingAs($superAdmin)
        ->postJson("/bff/users/{$deviceUser->id}/reset-password", [
            'password' => 'NewKioskPass!2026#',
        ])
        ->assertOk()
        ->assertJsonPath('data.must_change_password', true);

    $device->refresh();
    expect($device->active_session_id)->toBeNull();
    expect(sessionExists('orphan-session-1'))->toBeFalse();
});

it('allows resetting a password to the current password without a current password check (AC-6)', function (): void {
    $superAdmin = createUserWithRole(RoleCode::SuperAdmin);
    $admin = createUserWithRole(RoleCode::Admin, [
        'is_active' => true,
        'password' => 'CurrentPass!2026#',
    ]);

    actingAs($superAdmin)
        ->postJson("/bff/users/{$admin->id}/reset-password", [
            'password' => 'CurrentPass!2026#',
        ])
        ->assertOk()
        ->assertJsonPath('data.must_change_password', true);

    $admin->refresh();
    expect(Hash::check('CurrentPass!2026#', $admin->password))->toBeTrue();
    expect($admin->must_change_password)->toBeTrue();
});

it('rejects weak passwords on reset and keeps the current password (AC-6)', function (): void {
    $superAdmin = createUserWithRole(RoleCode::SuperAdmin);
    $admin = createUserWithRole(RoleCode::Admin, [
        'is_active' => true,
        'password' => 'CurrentPass!2026#',
    ]);

    actingAs($superAdmin)
        ->postJson("/bff/users/{$admin->id}/reset-password", [
            'password' => 'weak',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');

    $admin->refresh();
    expect(Hash::check('CurrentPass!2026#', $admin->password))->toBeTrue();
    expect($admin->must_change_password)->toBeFalse();
});
