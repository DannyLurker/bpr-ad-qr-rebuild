<?php

use App\Actions\Fortify\CreateNewUser;
use App\Enums\RoleCode;
use App\Enums\TerminationReason;
use App\Enums\TransactionType;
use App\Models\ActivityLog;
use App\Models\CustomerPin;
use App\Models\LobbyDevice;
use App\Models\LobbyDeviceSession;
use App\Models\Role;
use App\Models\Setting;
use App\Models\TransactionLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\InitialSuperAdminSeeder;
use Database\Seeders\LocalDevelopmentSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\seed;

// covers: AC-1
test('migrations create all eight core tables and preserve starter kit tables and Fortify columns', function () {
    foreach ([
        'roles',
        'users',
        'settings',
        'lobby_devices',
        'lobby_device_sessions',
        'customer_pins',
        'transaction_logs',
        'activity_logs',
        'password_reset_tokens',
        'sessions',
        'cache',
        'jobs',
        'passkeys',
    ] as $table) {
        expect(Schema::hasTable($table))->toBeTrue("Expected table [{$table}] to exist.");
    }

    expect(Schema::hasColumns('users', [
        'role_id',
        'email_verified_at',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
        'remember_token',
        'is_active',
        'must_change_password',
        'password_changed_at',
        'last_login_ip',
        'last_login_at',
        'created_by',
        'deleted_at',
    ]))->toBeTrue();
});

// covers: AC-5, AC-8
test('application timezone defaults to Asia/Jakarta and LobbyDeviceSession defaults started_at in +07:00 WIB', function () {
    expect(config('app.timezone'))->toBe('Asia/Jakarta')
        ->and(date_default_timezone_get())->toBe('Asia/Jakarta');

    $session = LobbyDeviceSession::factory()->create([
        'started_at' => null,
    ]);

    expect($session->started_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($session->started_at?->timezoneName)->toBe('Asia/Jakarta')
        ->and($session->started_at?->format('P'))->toBe('+07:00');
});

// covers: AC-2, AC-3
test('database CHECK constraints reject invalid enums, negative or zero amounts, and non-singleton settings', function () {
    $device = LobbyDevice::factory()->create();

    expect(fn () => DB::table('settings')->insert([
        'id' => 2,
        'max_lobby_devices' => 1,
        'kiosk_idle_timeout_seconds' => 120,
        'pin_max_failed_attempts' => 3,
        'pin_lockout_minutes' => 15,
    ]))->toThrow(QueryException::class);

    expect(fn () => DB::table('lobby_device_sessions')->insert([
        'lobby_device_id' => $device->id,
        'user_id' => $device->user_id,
        'session_id' => 'invalid-reason-session',
        'ip_address' => '127.0.0.1',
        'termination_reason' => 'invalid_reason',
    ]))->toThrow(QueryException::class);

    expect(fn () => DB::table('transaction_logs')->insert([
        'idempotency_key' => 'invalid-type-key',
        'lobby_device_id' => $device->id,
        'cif' => '000655',
        'transaction_type' => 'transfer',
        'transaction_date' => '2026-12-03',
        'account_number' => '01010001',
        'account_type' => 'Tabungan',
        'amount' => 10000,
    ]))->toThrow(QueryException::class);

    expect(fn () => DB::table('transaction_logs')->insert([
        'idempotency_key' => 'zero-amount-key',
        'lobby_device_id' => $device->id,
        'cif' => '000655',
        'transaction_type' => TransactionType::Deposit->value,
        'transaction_date' => '2026-12-03',
        'account_number' => '01010001',
        'account_type' => 'Tabungan',
        'amount' => 0,
    ]))->toThrow(QueryException::class);

    expect(fn () => DB::table('transaction_logs')->insert([
        'idempotency_key' => 'negative-amount-key',
        'lobby_device_id' => $device->id,
        'cif' => '000655',
        'transaction_type' => TransactionType::Withdrawal->value,
        'transaction_date' => '2026-12-03',
        'account_number' => '01010001',
        'account_type' => 'Tabungan',
        'amount' => -500,
    ]))->toThrow(QueryException::class);
});

// covers: AC-3
test('Setting model enforces singleton row and throws LogicException on non-1 create or delete', function () {
    $current = Setting::current();

    expect($current->id)->toBe(1)
        ->and($current->max_lobby_devices)->toBe(1)
        ->and($current->kiosk_idle_timeout_seconds)->toBe(120)
        ->and($current->pin_max_failed_attempts)->toBe(3)
        ->and($current->pin_lockout_minutes)->toBe(15);

    expect(fn () => Setting::factory()->create(['id' => 2]))->toThrow(LogicException::class)
        ->and(fn () => $current->delete())->toThrow(LogicException::class);
});

// covers: AC-4
test('database unique constraints and foreign key RESTRICT, CASCADE, and SET NULL rules are enforced', function () {
    $role = Role::factory()->admin()->create();
    $adminUser = User::factory()->admin()->create();
    $creator = User::factory()->superAdmin()->create();
    $lobbyUser = User::factory()->lobbyDevice()->create(['created_by' => $creator->id]);

    // Unique index on roles.code
    expect(fn () => DB::table('roles')->insert([
        'code' => RoleCode::Admin->value,
        'name' => 'Duplicate Admin',
    ]))->toThrow(QueryException::class);

    // Unique index on users.email
    expect(fn () => DB::table('users')->insert([
        'role_id' => $role->id,
        'name' => 'Dup',
        'email' => $lobbyUser->email,
        'password' => 'secret',
    ]))->toThrow(QueryException::class);

    $device = LobbyDevice::factory()->create([
        'user_id' => $lobbyUser->id,
        'device_code' => 'LOBBY-UNIQUE',
        'active_session_id' => 'sess-unique-1',
        'created_by' => $creator->id,
    ]);

    // Unique index on lobby_devices.user_id, device_code, active_session_id
    expect(fn () => LobbyDevice::factory()->create([
        'user_id' => $lobbyUser->id,
        'device_code' => 'LOBBY-OTHER',
    ]))->toThrow(QueryException::class);

    expect(fn () => LobbyDevice::factory()->create([
        'device_code' => 'LOBBY-UNIQUE',
    ]))->toThrow(QueryException::class);

    expect(fn () => LobbyDevice::factory()->create([
        'active_session_id' => 'sess-unique-1',
    ]))->toThrow(QueryException::class);

    $session = LobbyDeviceSession::factory()->create([
        'lobby_device_id' => $device->id,
        'user_id' => $lobbyUser->id,
        'session_id' => 'sess-unique-1',
        'terminated_by' => $creator->id,
    ]);

    // Unique index on lobby_device_sessions.session_id
    expect(fn () => LobbyDeviceSession::factory()->create([
        'lobby_device_id' => $device->id,
        'user_id' => $lobbyUser->id,
        'session_id' => 'sess-unique-1',
    ]))->toThrow(QueryException::class);

    // Unique index on customer_pins.cif
    $pin = CustomerPin::factory()->create([
        'cif' => '000655',
        'last_reset_by' => $creator->id,
    ]);

    expect(fn () => CustomerPin::factory()->create(['cif' => '000655']))->toThrow(QueryException::class);

    // Unique index on transaction_logs.idempotency_key
    $txLog = TransactionLog::factory()->create([
        'idempotency_key' => 'idem-key-1',
        'lobby_device_id' => $device->id,
        'lobby_session_id' => $session->id,
    ]);

    expect(fn () => TransactionLog::factory()->create([
        'idempotency_key' => 'idem-key-1',
        'lobby_device_id' => $device->id,
    ]))->toThrow(QueryException::class);

    // RESTRICT: cannot hard-delete referenced Role, User, or LobbyDevice
    expect($adminUser->role_id)->toBe($role->id);
    expect(fn () => DB::table('roles')->where('id', $role->id)->delete())->toThrow(QueryException::class);
    expect(fn () => DB::table('users')->where('id', $lobbyUser->id)->delete())->toThrow(QueryException::class);
    expect(fn () => DB::table('lobby_devices')->where('id', $device->id)->delete())->toThrow(QueryException::class);

    // SET NULL on lobby_session_id when session is deleted
    $session->delete();
    expect($txLog->fresh()?->lobby_session_id)->toBeNull();

    // SET NULL on creator/last_reset_by/actor when creator is force-deleted
    $activityLog = ActivityLog::factory()->create([
        'actor_user_id' => $creator->id,
        'actor_role_id' => $creator->role_id,
        'lobby_device_id' => $device->id,
    ]);

    $creator->forceDelete();

    expect($lobbyUser->fresh()?->created_by)->toBeNull()
        ->and($device->fresh()?->created_by)->toBeNull()
        ->and($pin->fresh()?->last_reset_by)->toBeNull()
        ->and($activityLog->fresh()?->actor_user_id)->toBeNull();

    // CASCADE on lobby_device_sessions when LobbyDevice (without transaction_logs) is force-deleted
    $cascadingDevice = LobbyDevice::factory()->create();
    $cascadingSession = LobbyDeviceSession::factory()->for($cascadingDevice)->create();
    $cascadingDevice->forceDelete();

    expect(LobbyDeviceSession::query()->find($cascadingSession->id))->toBeNull();
});

// covers: AC-5
test('models preserve leading zeros, hide sensitive attributes, enforce append-only logs, and wire relationships', function () {
    $pin = CustomerPin::factory()->active()->create([
        'cif' => '000655',
    ]);

    $pinArray = $pin->toArray();
    expect($pin->cif)->toBe('000655')
        ->and($pinArray)->not->toHaveKey('pin_hash')
        ->and($pinArray)->not->toHaveKey('temp_pin_hash');

    $user = User::factory()->superAdmin()->create();
    $userArray = $user->toArray();
    expect($userArray)->not->toHaveKeys([
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
    ]);

    $device = LobbyDevice::factory()->create();
    $session = LobbyDeviceSession::factory()->for($device)->terminated(TerminationReason::KioskExitModal, $user)->create();

    expect($session->user_id)->toBe($device->user_id)
        ->and($session->termination_reason)->toBe(TerminationReason::KioskExitModal)
        ->and($session->lobbyDevice->is($device))->toBeTrue()
        ->and($session->terminatedBy?->is($user))->toBeTrue();

    $txLog = TransactionLog::factory()->create([
        'lobby_device_id' => $device->id,
        'lobby_session_id' => $session->id,
        'cif' => '000655',
        'account_number' => '000123456789',
        'transaction_date' => '2026-12-03',
        'amount' => '1500000.50',
    ]);

    expect($txLog->cif)->toBe('000655')
        ->and($txLog->account_number)->toBe('000123456789')
        ->and($txLog->amount)->toBe('1500000.50')
        ->and($txLog->transaction_type)->toBe(TransactionType::Deposit)
        ->and($txLog->transaction_date)->toBeInstanceOf(CarbonImmutable::class)
        ->and($txLog->lobbyDevice->is($device))->toBeTrue()
        ->and($txLog->lobbySession?->is($session))->toBeTrue();

    expect(fn () => $txLog->update(['remarks' => 'tampered']))->toThrow(LogicException::class)
        ->and(fn () => $txLog->delete())->toThrow(LogicException::class);

    $activityLog = ActivityLog::factory()->create([
        'actor_user_id' => $user->id,
        'actor_role_id' => $user->role_id,
        'lobby_device_id' => $device->id,
        'metadata' => ['reason' => 'audit'],
    ]);

    expect($activityLog->metadata)->toBe(['reason' => 'audit'])
        ->and($activityLog->actor?->is($user))->toBeTrue()
        ->and($activityLog->actorRole?->is($user->role))->toBeTrue()
        ->and($activityLog->lobbyDevice?->is($device))->toBeTrue();

    expect(fn () => $activityLog->update(['action' => 'tampered']))->toThrow(LogicException::class)
        ->and(fn () => $activityLog->delete())->toThrow(LogicException::class);
});

// covers: AC-6
test('UserFactory and RoleFactory create valid records with states and idempotency', function () {
    $roleOne = Role::factory()->superAdmin()->create();
    $roleTwo = Role::factory()->superAdmin()->create();

    expect($roleOne->id)->toBe($roleTwo->id)
        ->and($roleOne->code)->toBe(RoleCode::SuperAdmin);

    $superAdmin = User::factory()->superAdmin()->mustChangePassword()->create();
    $inactiveAdmin = User::factory()->admin()->inactive()->create();
    $lobbyUser = User::factory()->lobbyDevice()->create();

    expect($superAdmin->role->code)->toBe(RoleCode::SuperAdmin)
        ->and($superAdmin->must_change_password)->toBeTrue()
        ->and($inactiveAdmin->role->code)->toBe(RoleCode::Admin)
        ->and($inactiveAdmin->is_active)->toBeFalse()
        ->and($lobbyUser->role->code)->toBe(RoleCode::LobbyDevice);

    $lockedPin = CustomerPin::factory()->temporary()->locked(3, 15)->create();
    expect($lockedPin->must_change_pin)->toBeTrue()
        ->and($lockedPin->failed_attempts)->toBe(3)
        ->and($lockedPin->locked_until)->not->toBeNull();
});

// covers: AC-7
test('db:seed populates roles, singleton settings, and initial Super Admin idempotently without overwriting live changes', function () {
    config()->set('bpr.seed.dev_samples', false);
    config()->set('bpr.seed.super_admin_password', null);

    seed(DatabaseSeeder::class);

    expect(Role::query()->count())->toBe(3)
        ->and(Setting::query()->count())->toBe(1)
        ->and(User::query()->where('email', 'test@example.com')->exists())->toBeFalse()
        ->and(User::query()->where('email', 'admin@bprad.local')->exists())->toBeFalse();

    $superAdmin = User::query()->where('email', 'superadmin@bprad.local')->firstOrFail();
    expect($superAdmin->role->code)->toBe(RoleCode::SuperAdmin)
        ->and($superAdmin->must_change_password)->toBeTrue()
        ->and($superAdmin->email_verified_at)->not->toBeNull()
        ->and(Hash::check('password', $superAdmin->password))->toBeTrue();

    // Simulate live operator updates
    $superAdmin->update([
        'password' => Hash::make('rotated-secret-123'),
        'must_change_password' => false,
    ]);
    Setting::current()->update([
        'max_lobby_devices' => 4,
    ]);

    // Re-running seeders preserves rotated credentials and modified settings
    seed(DatabaseSeeder::class);

    expect(Role::query()->count())->toBe(3)
        ->and(Setting::query()->count())->toBe(1)
        ->and(Setting::current()->max_lobby_devices)->toBe(4)
        ->and(Hash::check('rotated-secret-123', $superAdmin->fresh()->password))->toBeTrue()
        ->and($superAdmin->fresh()->must_change_password)->toBeFalse();
});

// covers: AC-7
test('InitialSuperAdminSeeder throws RuntimeException in production when password is empty and no super admin exists', function () {
    config()->set('bpr.seed.super_admin_password', null);
    app()->detectEnvironment(fn (): string => 'production');

    expect(fn () => app()->make(InitialSuperAdminSeeder::class)->run())
        ->toThrow(RuntimeException::class);

    // If a soft-deleted Super Admin exists, production re-seed does not throw or recreate
    $superAdmin = User::factory()->superAdmin()->create();
    $superAdmin->delete();

    app()->make(InitialSuperAdminSeeder::class)->run();

    expect(User::withTrashed()->where('role_id', $superAdmin->role_id)->count())->toBe(1);
});

// covers: AC-7
test('LocalDevelopmentSeeder seeds sample accounts only when dev_samples is enabled outside production', function () {
    config()->set('bpr.seed.dev_samples', true);

    seed(LocalDevelopmentSeeder::class);

    expect(User::query()->where('email', 'admin@bprad.local')->exists())->toBeTrue()
        ->and(User::query()->where('email', 'lobby-main@bprad.local')->exists())->toBeTrue()
        ->and(LobbyDevice::query()->where('device_code', 'LOBBY-01')->exists())->toBeTrue();

    // Idempotent repeat run
    seed(LocalDevelopmentSeeder::class);
    expect(LobbyDevice::query()->where('device_code', 'LOBBY-01')->count())->toBe(1);
});

// covers: AC-1
test('migrations create all composite query indexes across domain tables', function () {
    $expectedIndexes = [
        'users' => ['idx_users_role_active'],
        'lobby_device_sessions' => ['idx_lobby_sessions_device_ended'],
        'transaction_logs' => ['idx_tx_logs_cif_date', 'idx_tx_logs_device_date'],
        'activity_logs' => [
            'idx_activity_logs_actor_created',
            'idx_activity_logs_action_created',
            'idx_activity_logs_target',
        ],
    ];

    foreach ($expectedIndexes as $table => $indexNames) {
        $actualIndexes = collect(Schema::getIndexes($table))->pluck('name')->all();

        foreach ($indexNames as $indexName) {
            expect($actualIndexes)->toContain($indexName);
        }
    }
});

// covers: AC-2, AC-4, AC-5
test('nullable termination reason, remaining SET NULL foreign keys, and LobbyDevice soft deletes behave as specified', function () {
    $operator = User::factory()->superAdmin()->create();
    $setting = Setting::current();
    $setting->update(['updated_by' => $operator->id]);

    $device = LobbyDevice::factory()->create();
    $session = LobbyDeviceSession::factory()->for($device)->create([
        'termination_reason' => null,
        'terminated_by' => $operator->id,
    ]);

    expect($session->termination_reason)->toBeNull();

    $adminRole = Role::factory()->admin()->create();
    $activityLog = ActivityLog::factory()->create([
        'actor_user_id' => $operator->id,
        'actor_role_id' => $adminRole->id,
        'lobby_device_id' => $device->id,
    ]);

    $operator->forceDelete();
    $device->delete();

    expect($setting->fresh()?->updated_by)->toBeNull()
        ->and($session->fresh()?->terminated_by)->toBeNull()
        ->and($device->fresh()?->trashed())->toBeTrue();

    $device->forceDelete();
    $adminRole->delete();

    expect($activityLog->fresh()?->lobby_device_id)->toBeNull()
        ->and($activityLog->fresh()?->actor_role_id)->toBeNull();
});

// covers: AC-6
test('CreateNewUser assigns and reuses the default admin role and rejects invalid input', function () {
    $creator = app(CreateNewUser::class);

    $firstUser = $creator->create([
        'name' => 'First Admin',
        'email' => 'first-admin@bprad.local',
        'password' => 'StrongPass!123',
        'password_confirmation' => 'StrongPass!123',
    ]);

    $secondUser = $creator->create([
        'name' => 'Second Admin',
        'email' => 'second-admin@bprad.local',
        'password' => 'StrongPass!123',
        'password_confirmation' => 'StrongPass!123',
    ]);

    expect($firstUser->role->code)->toBe(RoleCode::Admin)
        ->and($secondUser->role_id)->toBe($firstUser->role_id)
        ->and(Role::query()->where('code', RoleCode::Admin->value)->count())->toBe(1);

    expect(fn () => $creator->create([
        'name' => '',
        'email' => 'not-an-email',
        'password' => 'short',
        'password_confirmation' => 'mismatch',
    ]))->toThrow(ValidationException::class);
});

// covers: AC-7
test('InitialSuperAdminSeeder rejects whitespace passwords in production, hashes configured secrets, and LocalDevelopmentSeeder skips production', function () {
    config()->set('bpr.seed.super_admin_password', '   ');
    config()->set('bpr.seed.dev_samples', true);
    app()->detectEnvironment(fn (): string => 'production');

    expect(fn () => app()->make(InitialSuperAdminSeeder::class)->run())
        ->toThrow(RuntimeException::class);

    config()->set('bpr.seed.super_admin_password', 'ProdSecret!987');

    app()->make(InitialSuperAdminSeeder::class)->run();
    app()->make(LocalDevelopmentSeeder::class)->run();

    $superAdmin = User::query()->where('email', 'superadmin@bprad.local')->firstOrFail();

    expect(Hash::check('ProdSecret!987', $superAdmin->password))->toBeTrue()
        ->and($superAdmin->must_change_password)->toBeTrue()
        ->and(User::query()->where('email', 'admin@bprad.local')->exists())->toBeFalse()
        ->and(LobbyDevice::query()->where('device_code', 'LOBBY-01')->exists())->toBeFalse();
});

// covers: AC-3, AC-5, AC-6
test('newly created CustomerPin, LobbyDevice, and User instances populate non-null default booleans and counters before refresh', function () {
    $role = Role::factory()->lobbyDevice()->create();

    $user = User::create([
        'role_id' => $role->id,
        'name' => 'Default User',
        'email' => 'default-user@bprad.local',
        'password' => 'StrongPass!123',
    ]);

    $device = LobbyDevice::create([
        'user_id' => $user->id,
        'device_code' => 'LOBBY-DEF-01',
        'device_name' => 'Kios Default',
    ]);

    $pin = CustomerPin::create([
        'cif' => '000999',
        'temp_pin_hash' => Hash::make('123456'),
    ]);

    $registeredUser = app(CreateNewUser::class)->create([
        'name' => 'Registered Admin',
        'email' => 'registered-admin@bprad.local',
        'password' => 'StrongPass!123',
        'password_confirmation' => 'StrongPass!123',
    ]);

    expect($user->is_active)->toBeTrue()
        ->and($user->must_change_password)->toBeFalse()
        ->and($device->is_active)->toBeTrue()
        ->and($pin->must_change_pin)->toBeTrue()
        ->and($pin->failed_attempts)->toBe(0)
        ->and($registeredUser->is_active)->toBeTrue()
        ->and($registeredUser->must_change_password)->toBeFalse();

    $setting = Setting::current();
    expect(function () use ($setting): void {
        $setting->id = 2;
        $setting->save();
    })->toThrow(LogicException::class);
});

// covers: AC-5, AC-6
test('secondary factory states and model relationships resolve correctly', function () {
    $lobbyRole = Role::factory()->lobbyDevice()->create();
    $admin = User::factory()->admin()->create();
    $lobbyUser = User::factory()->create(['role_id' => $lobbyRole->id]);

    $inactiveDevice = LobbyDevice::factory()->inactive()->create();
    $activeDevice = LobbyDevice::factory()->withActiveSession('sess-active-99')->create([
        'user_id' => $lobbyUser->id,
    ]);
    $withdrawal = TransactionLog::factory()->withdrawal()->create([
        'lobby_device_id' => $activeDevice->id,
    ]);
    $pin = CustomerPin::factory()->temporary()->create([
        'last_reset_by' => $admin->id,
    ]);
    $setting = Setting::current();
    $setting->update(['updated_by' => $admin->id]);

    expect($inactiveDevice->is_active)->toBeFalse()
        ->and($activeDevice->active_session_id)->toBe('sess-active-99')
        ->and($activeDevice->last_ip_address)->not->toBeNull()
        ->and($activeDevice->last_seen_at)->not->toBeNull()
        ->and($withdrawal->transaction_type)->toBe(TransactionType::Withdrawal)
        ->and($withdrawal->source_of_funds)->toBeNull()
        ->and($lobbyRole->users->pluck('id')->all())->toContain($lobbyUser->id)
        ->and($lobbyUser->lobbyDevice?->is($activeDevice))->toBeTrue()
        ->and($activeDevice->transactionLogs->pluck('id')->all())->toContain($withdrawal->id)
        ->and($pin->lastResetBy?->is($admin))->toBeTrue()
        ->and($setting->fresh()?->updatedBy?->is($admin))->toBeTrue();
});

// covers: AC-7
test('InitialSuperAdminSeeder supports custom and blank config fallbacks, email normalization, and config cache serialization', function () {
    config()->set('bpr.seed.super_admin_name', '  Bank Operator  ');
    config()->set('bpr.seed.super_admin_email', '  Custom.Admin@BPRAD.Local  ');
    config()->set('bpr.seed.super_admin_must_change_password', false);

    app()->make(InitialSuperAdminSeeder::class)->run();

    $customAdmin = User::query()->where('email', 'custom.admin@bprad.local')->firstOrFail();

    expect($customAdmin->name)->toBe('Bank Operator')
        ->and($customAdmin->must_change_password)->toBeFalse();

    $customAdmin->forceDelete();

    config()->set('bpr.seed.super_admin_name', '   ');
    config()->set('bpr.seed.super_admin_email', '   ');
    config()->set('bpr.seed.super_admin_must_change_password', true);

    app()->make(InitialSuperAdminSeeder::class)->run();

    $fallbackAdmin = User::query()->where('email', 'superadmin@bprad.local')->firstOrFail();

    expect($fallbackAdmin->name)->toBe('Super Admin')
        ->and($fallbackAdmin->must_change_password)->toBeTrue();

    $exported = var_export(require config_path('bpr.php'), true);
    expect($exported)->toContain("'seed'");
});

// covers: AC-1
test('all eight domain migrations roll back and re-apply cleanly on SQLite', function () {
    Artisan::call('migrate:rollback', ['--step' => 8, '--no-interaction' => true]);

    foreach ([
        'roles',
        'settings',
        'lobby_devices',
        'lobby_device_sessions',
        'customer_pins',
        'transaction_logs',
        'activity_logs',
    ] as $table) {
        expect(Schema::hasTable($table))->toBeFalse("Expected table [{$table}] to be dropped on rollback.");
    }

    expect(Schema::hasColumns('users', ['role_id', 'is_active', 'must_change_password', 'deleted_at']))->toBeFalse();

    Artisan::call('migrate', ['--no-interaction' => true]);

    expect(Schema::hasTable('activity_logs'))->toBeTrue()
        ->and(Schema::hasColumns('users', ['role_id', 'is_active', 'must_change_password', 'deleted_at']))->toBeTrue();
});
