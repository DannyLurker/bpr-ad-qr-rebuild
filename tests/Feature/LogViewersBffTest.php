<?php

use App\Models\ActivityLog;
use App\Models\LobbyDevice;
use App\Models\LobbyDeviceSession;
use App\Models\TransactionLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

it('returns filtered activity rows with safe metadata and deleted labels', function () {
    $actor = User::factory()->admin()->create(['name' => 'Riwayat Petugas']);
    $actorRole = $actor->role_id;
    $actor->delete();
    $device = LobbyDevice::factory()->create([
        'device_code' => 'LOBBY-HISTORY',
        'device_name' => 'Kios Riwayat',
    ]);
    $deviceUser = $device->user;
    $deviceUser->update(['email' => 'history-kiosk@bprad.local']);
    $device->delete();
    $log = ActivityLog::factory()->create([
        'actor_user_id' => $actor->id,
        'actor_role_id' => $actorRole,
        'lobby_device_id' => $device->id,
        'action' => 'customer_pin.reset',
        'target_type' => 'customer',
        'target_id' => '000655',
        'ip_address' => '192.168.1.80',
        'metadata' => [
            'description' => 'PIN direset oleh petugas.',
            'request_id' => 'activity-request',
            'pin_value' => '123456',
            'nested' => ['password_hint' => 'secret', 'safe_value' => 'tetap ada'],
        ],
        'created_at' => '2026-12-10 10:00:00',
    ]);
    ActivityLog::factory()->create([
        'action' => 'auth.login',
        'target_id' => '000655',
        'created_at' => '2026-12-10 11:00:00',
    ]);
    actingAs(User::factory()->superAdmin()->create());

    $response = getJson(route('bff.activity-logs.index', [
        'from' => '2026-12-10',
        'until' => '2026-12-10',
        'actor' => $actor->id,
        'action_group' => 'customer_pin',
        'cif' => ' 000655 ',
        'lobby_device_id' => $device->id,
        'lobby_device_email' => ' HISTORY-KIOSK@BPRAD.LOCAL ',
        'ip_address' => '192.168.1.80',
        'sort' => 'asc',
    ]))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('meta.pagination.per_page', 15)
        ->assertJsonPath('data.0.id', $log->id)
        ->assertJsonPath('data.0.actor.name', 'Riwayat Petugas')
        ->assertJsonPath('data.0.actor.is_deleted', true)
        ->assertJsonPath('data.0.actor.role_code', 'admin')
        ->assertJsonPath('data.0.device.device_code', 'LOBBY-HISTORY')
        ->assertJsonPath('data.0.device.is_deleted', true)
        ->assertJsonPath('data.0.metadata.request_id', 'activity-request')
        ->assertJsonPath('data.0.metadata.nested.safe_value', 'tetap ada')
        ->assertJsonMissingPath('data.0.metadata.pin_value')
        ->assertJsonMissingPath('data.0.metadata.nested.password_hint');

    expect($response->json('data'))->toHaveCount(1);
});

it('returns system activity rows when the actor filter is system', function () {
    $systemLog = ActivityLog::factory()->create([
        'actor_user_id' => null,
        'actor_role_id' => null,
        'action' => 'auth.login_failed',
    ]);
    ActivityLog::factory()->create(['action' => 'auth.login']);
    actingAs(User::factory()->superAdmin()->create());

    getJson(route('bff.activity-logs.index', ['actor' => 'system']))
        ->assertOk()
        ->assertJsonPath('data.0.id', $systemLog->id)
        ->assertJsonPath('data.0.actor', null);
});

it('returns complete transaction fields and filters by their business values', function () {
    $device = LobbyDevice::factory()->create([
        'device_code' => 'LOBBY-TRANSACTION',
        'device_name' => 'Kios Transaksi',
    ]);
    $device->user->update(['email' => 'transaction-kiosk@bprad.local']);
    $session = LobbyDeviceSession::factory()->for($device)->create([
        'ip_address' => '192.168.1.90',
    ]);
    $transaction = TransactionLog::factory()->withdrawal()->create([
        'lobby_device_id' => $device->id,
        'lobby_session_id' => $session->id,
        'cif' => '000655',
        'account_number' => '010100000655',
        'account_owner_name' => 'Budi Santoso',
        'initiator_phone_number' => '081234567890',
        'amount' => '72500.50',
        'remarks' => 'Setoran hasil penjualan',
        'transaction_date' => '2026-12-10',
        'created_at' => '2026-12-11 08:00:00',
    ]);
    TransactionLog::factory()->withdrawal()->create([
        'lobby_device_id' => $device->id,
        'lobby_session_id' => $session->id,
        'cif' => '000777',
        'account_owner_name' => 'Budi Santoso',
        'transaction_date' => '2026-12-10',
    ]);
    TransactionLog::factory()->create([
        'cif' => '000655',
        'account_owner_name' => 'Budi Santoso',
        'transaction_date' => '2026-12-10',
    ]);
    actingAs(User::factory()->superAdmin()->create());

    $response = getJson(route('bff.transaction-logs.index', [
        'from' => '2026-12-10',
        'until' => '2026-12-10',
        'type' => 'withdrawal',
        'search' => ' BUDI ',
        'cif' => ' 000655 ',
        'lobby_device_id' => $device->id,
        'lobby_device_email' => 'TRANSACTION-KIOSK@BPRAD.LOCAL',
        'ip_address' => '192.168.1.90',
        'sort' => 'asc',
    ]))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('meta.pagination.per_page', 15)
        ->assertJsonPath('data.0.id', $transaction->id)
        ->assertJsonPath('data.0.type.value', 'withdrawal')
        ->assertJsonPath('data.0.type.label', 'Slip Penarikan')
        ->assertJsonPath('data.0.initiator_phone_number', '081234567890')
        ->assertJsonPath('data.0.amount', '72500.50')
        ->assertJsonPath('data.0.transaction_date', '2026-12-10')
        ->assertJsonPath('data.0.session_ip_address', '192.168.1.90')
        ->assertJsonMissingPath('data.0.idempotency_key')
        ->assertJsonMissingPath('data.0.session_id');

    expect($response->json('data'))->toHaveCount(1);
});

it('excludes transactions without a session from IP filtered results', function () {
    TransactionLog::factory()->create(['lobby_session_id' => null]);
    actingAs(User::factory()->superAdmin()->create());

    getJson(route('bff.transaction-logs.index', ['ip_address' => '192.168.1.99']))
        ->assertOk()
        ->assertJsonPath('data', []);
});

it('rejects invalid activity and transaction filters with 422', function (string $routeName, array $query) {
    actingAs(User::factory()->superAdmin()->create());

    getJson(route($routeName, $query))
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');
})->with([
    'activity date range' => ['bff.activity-logs.index', ['from' => '2026-12-11', 'until' => '2026-12-10']],
    'activity IP address' => ['bff.activity-logs.index', ['ip_address' => 'not-an-ip']],
    'activity action group' => ['bff.activity-logs.index', ['action_group' => 'unknown']],
    'activity actor' => ['bff.activity-logs.index', ['actor' => 'not-an-actor']],
    'activity page' => ['bff.activity-logs.index', ['page' => 0]],
    'transaction date range' => ['bff.transaction-logs.index', ['from' => '2026-12-11', 'until' => '2026-12-10']],
    'transaction IP address' => ['bff.transaction-logs.index', ['ip_address' => 'not-an-ip']],
    'transaction email' => ['bff.transaction-logs.index', ['lobby_device_email' => 'not-an-email']],
    'transaction search length' => ['bff.transaction-logs.index', ['search' => str_repeat('x', 101)]],
    'transaction type' => ['bff.transaction-logs.index', ['type' => 'transfer']],
]);

it('requires authentication and Super Admin role for both log endpoints', function () {
    getJson(route('bff.activity-logs.index'))
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    getJson(route('bff.transaction-logs.index'))
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');

    actingAs(User::factory()->admin()->create());
    getJson(route('bff.activity-logs.index'))
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');
    getJson(route('bff.transaction-logs.index'))
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');

    actingAsLobbyDevice();
    getJson(route('bff.activity-logs.index'))
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');
    getJson(route('bff.transaction-logs.index'))
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');
});

it('audits each Super Admin page open and leaves list fetches unaudited', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    actingAs($superAdmin);

    get(route('logs.index'), [
        'User-Agent' => str_repeat('a', 520),
        'X-Request-ID' => 'log-page-request',
    ])->assertOk()->assertInertia(fn (Assert $page) => $page->component('logs/Index'));

    $audit = ActivityLog::query()->sole();
    expect($audit->action)->toBe('log_viewer.page_viewed')
        ->and($audit->actor_user_id)->toBe($superAdmin->id)
        ->and($audit->actor_role_id)->toBe($superAdmin->role_id)
        ->and($audit->user_agent)->toHaveLength(512)
        ->and($audit->metadata)->toBe([
            'request_id' => 'log-page-request',
            'description' => 'Super Admin membuka halaman log.',
        ]);

    get(route('logs.index'))->assertOk();
    expect(ActivityLog::query()->count())->toBe(2);

    getJson(route('bff.activity-logs.index'))->assertOk();
    getJson(route('bff.transaction-logs.index'))->assertOk();

    expect(ActivityLog::query()->count())->toBe(2);
});

it('redirects guests and forced password accounts before writing a page audit', function () {
    get(route('logs.index'))->assertRedirect(route('login'));
    expect(ActivityLog::query()->count())->toBe(0);

    actingAs(User::factory()->superAdmin()->mustChangePassword()->create());
    get(route('logs.index'))->assertRedirect(route('password.force-change'));
    expect(ActivityLog::query()->count())->toBe(0);
});

it('denies other roles from the log page and does not audit denied visits', function () {
    actingAs(User::factory()->admin()->create());
    get(route('logs.index'))->assertForbidden();
    expect(ActivityLog::query()->count())->toBe(0);

    actingAsLobbyDevice();
    get(route('logs.index'))->assertForbidden();
    expect(ActivityLog::query()->count())->toBe(0);
});

it('strips every secret shaped metadata fragment at any depth (AC-4)', function () {
    ActivityLog::factory()->create([
        'action' => 'auth.login',
        'metadata' => [
            'description' => 'Percobaan masuk.',
            'password' => 'leak-password-value',
            'my_secret' => 'leak-secret-value',
            'api_token' => 'leak-token-value',
            'credential_hint' => 'leak-credential-value',
            'PIN_CODE' => 'leak-pin-value',
            'nested' => ['deep_password' => 'leak-deep-value', 'safe' => 'tetap ada'],
        ],
    ]);
    actingAs(User::factory()->superAdmin()->create());

    $response = getJson(route('bff.activity-logs.index'))
        ->assertOk()
        ->assertJsonPath('data.0.description', 'Percobaan masuk.')
        ->assertJsonPath('data.0.metadata.nested.safe', 'tetap ada')
        ->assertJsonMissingPath('data.0.metadata.password')
        ->assertJsonMissingPath('data.0.metadata.my_secret')
        ->assertJsonMissingPath('data.0.metadata.api_token')
        ->assertJsonMissingPath('data.0.metadata.credential_hint')
        ->assertJsonMissingPath('data.0.metadata.PIN_CODE')
        ->assertJsonMissingPath('data.0.metadata.nested.deep_password');

    expect($response->getContent())
        ->not->toContain('leak-password-value')
        ->not->toContain('leak-secret-value')
        ->not->toContain('leak-token-value')
        ->not->toContain('leak-credential-value')
        ->not->toContain('leak-pin-value')
        ->not->toContain('leak-deep-value');
});

it('paginates activity logs at fifteen per page newest first by default (AC-2)', function () {
    $rows = collect(range(0, 15))
        ->map(fn (int $i): ActivityLog => ActivityLog::factory()->create([
            'action' => 'auth.login',
            'created_at' => sprintf('2026-12-10 00:%02d:00', $i),
        ]));
    actingAs(User::factory()->superAdmin()->create());

    $pageOne = getJson(route('bff.activity-logs.index'))
        ->assertOk()
        ->assertJsonPath('meta.pagination.current_page', 1)
        ->assertJsonPath('meta.pagination.per_page', 15)
        ->assertJsonPath('meta.pagination.total', 16)
        ->assertJsonPath('meta.pagination.last_page', 2)
        ->assertJsonPath('data.0.id', $rows->last()?->id);

    expect($pageOne->json('data'))->toHaveCount(15);

    getJson(route('bff.activity-logs.index', ['page' => 2]))
        ->assertOk()
        ->assertJsonPath('meta.pagination.current_page', 2)
        ->assertJsonPath('data.0.id', $rows->first()?->id)
        ->assertJsonPath('data', fn (array $data): bool => count($data) === 1);
});

it('keeps the snapshot role on a row after the actor role changes (AC-2)', function () {
    $actor = User::factory()->admin()->create();
    $snapshotRoleId = $actor->role_id;
    $log = ActivityLog::factory()->create([
        'actor_user_id' => $actor->id,
        'actor_role_id' => $snapshotRoleId,
        'action' => 'auth.login',
    ]);
    $actor->update(['role_id' => User::factory()->superAdmin()->create()->role_id]);
    actingAs(User::factory()->superAdmin()->create());

    getJson(route('bff.activity-logs.index', ['actor' => $actor->id]))
        ->assertOk()
        ->assertJsonPath('data.0.id', $log->id)
        ->assertJsonPath('data.0.actor.role_code', 'admin');
});

it('returns deleted actors and devices in the activity filter options (AC-2, AC-3)', function () {
    $deletedActor = User::factory()->admin()->create(['name' => 'Zzz Petugas Terhapus']);
    $deletedActor->delete();
    $device = LobbyDevice::factory()->create(['device_code' => 'LOBBY-OPTIONS']);
    $device->user->update(['email' => 'options-kiosk@bprad.local']);
    $device->delete();
    actingAs(User::factory()->superAdmin()->create());

    $response = getJson(route('bff.activity-logs.index'))->assertOk();

    $actors = collect($response->json('meta.filter_options.actors'));
    $actorOption = $actors->firstWhere('id', $deletedActor->id);
    $devices = collect($response->json('meta.filter_options.devices'));
    $deviceOption = $devices->firstWhere('id', $device->id);
    $actorNames = $actors->pluck('name')->all();

    expect($actorOption['name'])->toBe('Zzz Petugas Terhapus')
        ->and($actorOption['is_deleted'])->toBeTrue()
        ->and($deviceOption['email'])->toBe('options-kiosk@bprad.local')
        ->and($deviceOption['is_deleted'])->toBeTrue()
        ->and($actorNames)->toBe(collect($actorNames)->sort()->values()->all());

    getJson(route('bff.transaction-logs.index'))
        ->assertOk()
        ->assertJsonPath('meta.filter_options.devices.0.device_code', $devices->first()['device_code'] ?? $device->device_code);

    $transactionOptions = getJson(route('bff.transaction-logs.index'))->json('meta.filter_options');
    expect(array_keys($transactionOptions))->toBe(['devices']);
});

it('finds transactions by phone and account fragments with a null session ip (AC-3)', function () {
    $transaction = TransactionLog::factory()->create([
        'lobby_session_id' => null,
        'cif' => '000655',
        'account_number' => '010100000655',
        'initiator_phone_number' => '081234567890',
    ]);
    actingAs(User::factory()->superAdmin()->create());

    getJson(route('bff.transaction-logs.index', ['search' => '345678']))
        ->assertOk()
        ->assertJsonPath('data.0.id', $transaction->id)
        ->assertJsonPath('data.0.session_ip_address', null);

    getJson(route('bff.transaction-logs.index', ['search' => '00000655']))
        ->assertOk()
        ->assertJsonPath('data.0.id', $transaction->id);
});

it('runs a constant query count on both lists as rows grow (AC-8)', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $actor = User::factory()->admin()->create();
    $device = LobbyDevice::factory()->create();

    ActivityLog::factory()->count(2)->create([
        'actor_user_id' => $actor->id,
        'actor_role_id' => $actor->role_id,
        'lobby_device_id' => $device->id,
    ]);
    TransactionLog::factory()->count(2)->create(['lobby_device_id' => $device->id]);

    actingAs($superAdmin)->getJson(route('bff.activity-logs.index'))->assertOk();
    actingAs($superAdmin)->getJson(route('bff.transaction-logs.index'))->assertOk();

    DB::enableQueryLog();
    DB::flushQueryLog();
    actingAs($superAdmin)->getJson(route('bff.activity-logs.index'))->assertOk();
    $activityBaseline = count(DB::getQueryLog());

    DB::flushQueryLog();
    actingAs($superAdmin)->getJson(route('bff.transaction-logs.index'))->assertOk();
    $transactionBaseline = count(DB::getQueryLog());
    DB::disableQueryLog();

    ActivityLog::factory()->count(10)->create([
        'actor_user_id' => $actor->id,
        'actor_role_id' => $actor->role_id,
        'lobby_device_id' => $device->id,
    ]);
    TransactionLog::factory()->count(10)->create(['lobby_device_id' => $device->id]);

    DB::enableQueryLog();
    DB::flushQueryLog();
    actingAs($superAdmin)->getJson(route('bff.activity-logs.index'))->assertOk();
    $activityScaled = count(DB::getQueryLog());

    DB::flushQueryLog();
    actingAs($superAdmin)->getJson(route('bff.transaction-logs.index'))->assertOk();
    $transactionScaled = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($activityScaled)->toBe($activityBaseline)
        ->and($transactionScaled)->toBe($transactionBaseline);
});

it('creates the four log viewer indexes (AC-7)', function () {
    $activityIndexes = collect(Schema::getIndexes('activity_logs'))->pluck('name');
    $transactionIndexes = collect(Schema::getIndexes('transaction_logs'))->pluck('name');

    expect($activityIndexes)->toContain('idx_activity_logs_created_at')
        ->and($activityIndexes)->toContain('idx_activity_logs_ip_address')
        ->and($transactionIndexes)->toContain('idx_tx_logs_transaction_date')
        ->and($transactionIndexes)->toContain('idx_tx_logs_created_at');
});

it('shows the Log navigation item only in the Super Admin branch (AC-1)', function () {
    $sidebar = File::get(resource_path('js/components/AppSidebar.vue'));
    $superAdminBranchStart = strpos($sidebar, '...(isSuperAdmin.value');
    expect($superAdminBranchStart)->not->toBeFalse();

    $superAdminBranchEnd = strpos($sidebar, ': []),', $superAdminBranchStart);
    expect($superAdminBranchEnd)->not->toBeFalse();

    $superAdminBranch = substr($sidebar, $superAdminBranchStart, $superAdminBranchEnd - $superAdminBranchStart);

    expect($superAdminBranch)
        ->toContain("title: 'Log'")
        ->toContain('href: logsIndex()')
        ->toContain('icon: ScrollText')
        ->and($sidebar)->not->toContain('!isSuperAdmin.value')
        ->and(strpos($superAdminBranch, "title: 'Log'"))
        ->toBeGreaterThan(strpos($superAdminBranch, "title: 'Diagnostik'"));
});

it('matches LIKE punctuation literally in transaction search (AC-3)', function () {
    $literal = TransactionLog::factory()->create([
        'account_owner_name' => 'Diskon %_Promo',
    ]);
    TransactionLog::factory()->create([
        'account_owner_name' => 'Diskon XYZ Promo',
    ]);
    actingAs(User::factory()->superAdmin()->create());

    getJson(route('bff.transaction-logs.index', ['search' => '%_']))
        ->assertOk()
        ->assertJsonPath('data.0.id', $literal->id)
        ->assertJsonPath('meta.pagination.total', 1);
});

it('resolves device emails when the device account user is soft deleted (AC-2, AC-3)', function () {
    $device = LobbyDevice::factory()->create(['device_code' => 'LOBBY-GONE-USER']);
    $device->user->update(['email' => 'gone-user-kiosk@bprad.local']);
    $device->user->delete();
    $activity = ActivityLog::factory()->create([
        'lobby_device_id' => $device->id,
        'action' => 'kiosk.pin_verified',
    ]);
    $transaction = TransactionLog::factory()->create([
        'lobby_device_id' => $device->id,
    ]);
    actingAs(User::factory()->superAdmin()->create());

    getJson(route('bff.activity-logs.index', ['lobby_device_email' => 'gone-user-kiosk@bprad.local']))
        ->assertOk()
        ->assertJsonPath('data.0.id', $activity->id)
        ->assertJsonPath('data.0.device.email', 'gone-user-kiosk@bprad.local')
        ->assertJsonPath('data.0.device.is_deleted', false);

    getJson(route('bff.transaction-logs.index', ['lobby_device_email' => 'gone-user-kiosk@bprad.local']))
        ->assertOk()
        ->assertJsonPath('data.0.id', $transaction->id)
        ->assertJsonPath('data.0.device.email', 'gone-user-kiosk@bprad.local');
});

it('fails closed when the page open audit insert fails', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    DB::unprepared("CREATE TRIGGER fail_log_viewer_audit BEFORE INSERT ON activity_logs WHEN NEW.action = 'log_viewer.page_viewed' BEGIN SELECT RAISE(ABORT, 'forced audit failure'); END");
    actingAs($superAdmin);

    get(route('logs.index'))->assertInternalServerError();

    expect(ActivityLog::query()->count())->toBe(0);
});
