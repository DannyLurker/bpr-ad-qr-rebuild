<?php

use App\Models\ActivityLog;
use App\Models\LobbyDevice;
use App\Models\LobbyDeviceSession;
use App\Models\TransactionLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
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

it('fails closed when the page open audit insert fails', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    DB::unprepared("CREATE TRIGGER fail_log_viewer_audit BEFORE INSERT ON activity_logs WHEN NEW.action = 'log_viewer.page_viewed' BEGIN SELECT RAISE(ABORT, 'forced audit failure'); END");
    actingAs($superAdmin);

    get(route('logs.index'))->assertInternalServerError();

    expect(ActivityLog::query()->count())->toBe(0);
});
