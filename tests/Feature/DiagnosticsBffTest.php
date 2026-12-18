<?php

use App\Enums\ApiErrorCode;
use App\Models\ActivityLog;
use App\Models\LobbyDevice;
use App\Models\User;
use App\Services\Diagnostics\Contracts\PrinterProbeInterface;
use App\Services\Diagnostics\Data\PrinterProbeResult;
use App\Services\Diagnostics\TcpPrinterProbe;
use App\Services\Kiosk\Printing\Data\PrinterAddress;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

it('returns current diagnostics and active device options without writing audit rows on the all scope', function () {
    config(['bpr.master_data.driver' => 'mock']);
    $zDevice = LobbyDevice::factory()->create([
        'device_code' => 'KIOS-Z',
        'device_name' => 'Kios Z',
        'printer_ip' => '192.168.10.20',
    ]);
    LobbyDevice::factory()->create([
        'device_code' => 'KIOS-A',
        'device_name' => 'Kios A',
        'printer_ip' => null,
    ]);
    $selectedDevice = LobbyDevice::factory()->create([
        'device_code' => 'KIOS-B',
        'device_name' => 'Kios B',
        'printer_ip' => '192.168.10.21',
    ]);
    LobbyDevice::factory()->inactive()->create([
        'device_code' => 'KIOS-00',
        'printer_ip' => '192.168.10.22',
    ]);
    $actor = User::factory()->superAdmin()->create();
    actingAs($actor);

    $probe = Mockery::mock(PrinterProbeInterface::class);
    $probe->shouldReceive('probe')
        ->once()
        ->withArgs(fn ($address): bool => $address->ip === '192.168.10.21')
        ->andReturn(new PrinterProbeResult('reachable', 12));
    app()->instance(PrinterProbeInterface::class, $probe);

    getJson(route('bff.diagnostics.index'))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.master.mode', 'mock')
        ->assertJsonPath('data.master.driver_label', 'MockMasterDataClient')
        ->assertJsonPath('data.master.state', 'simulation')
        ->assertJsonPath('data.master.http_status', null)
        ->assertJsonPath('data.master.latency_ms', null)
        ->assertJsonPath('data.master.host_display', null)
        ->assertJsonPath('data.printer.device.id', $selectedDevice->id)
        ->assertJsonPath('data.printer.state', 'reachable')
        ->assertJsonPath('data.printer.printer_address', '192.168.10.21:9100')
        ->assertJsonPath('data.printer.port', 9100)
        ->assertJsonPath('data.printer.latency_ms', 12)
        ->assertJsonPath('data.devices.0.device_code', 'KIOS-A')
        ->assertJsonPath('data.devices.0.has_printer_ip', false)
        ->assertJsonPath('data.devices.1.device_code', 'KIOS-B')
        ->assertJsonPath('data.devices.1.has_printer_ip', true)
        ->assertJsonPath('data.devices.2.device_code', 'KIOS-Z')
        ->assertJsonPath('data.recent_checks', []);

    expect(ActivityLog::query()->count())->toBe(0)
        ->and($zDevice->is_active)->toBeTrue();
});

it('connects to the printer socket without sending bytes', function () {
    $server = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
    expect($server)->toBeResource();

    $serverAddress = stream_socket_get_name($server, false);
    expect($serverAddress)->toBeString();
    $port = (int) substr((string) $serverAddress, strrpos((string) $serverAddress, ':') + 1);

    $result = (new TcpPrinterProbe($port))->probe(new PrinterAddress('127.0.0.1'));
    $acceptedSocket = stream_socket_accept($server, 1);
    expect($acceptedSocket)->toBeResource();
    stream_set_timeout($acceptedSocket, 1);
    $receivedBytes = fread($acceptedSocket, 1);

    expect($result->state)->toBe('reachable')
        ->and($result->latencyMs)->toBeGreaterThanOrEqual(0)
        ->and($receivedBytes)->toBe('');

    fclose($acceptedSocket);
    fclose($server);
});

it('returns no device when there are no active lobby devices', function () {
    config(['bpr.master_data.driver' => 'mock']);
    LobbyDevice::factory()->inactive()->create();
    actingAs(User::factory()->superAdmin()->create());

    getJson(route('bff.diagnostics.index'))
        ->assertOk()
        ->assertJsonPath('data.printer.device', null)
        ->assertJsonPath('data.printer.state', 'no_device')
        ->assertJsonPath('data.printer.printer_address', null)
        ->assertJsonPath('data.printer.port', 9100)
        ->assertJsonPath('data.devices', [])
        ->assertJsonPath('data.recent_checks', []);

    expect(ActivityLog::query()->count())->toBe(0);
});

it('falls back to the first active device with a printer address when a requested id is unknown', function () {
    LobbyDevice::factory()->create([
        'device_code' => 'KIOS-A',
        'printer_ip' => null,
    ]);
    $defaultDevice = LobbyDevice::factory()->create([
        'device_code' => 'KIOS-B',
        'printer_ip' => '192.168.10.31',
    ]);
    actingAs(User::factory()->superAdmin()->create());

    $probe = Mockery::mock(PrinterProbeInterface::class);
    $probe->shouldReceive('probe')
        ->once()
        ->withArgs(fn ($address): bool => $address->ip === '192.168.10.31')
        ->andReturn(new PrinterProbeResult('unreachable', 2000));
    app()->instance(PrinterProbeInterface::class, $probe);

    getJson(route('bff.diagnostics.index', ['probe' => 'printer', 'lobby_device_id' => 999999]))
        ->assertOk()
        ->assertJsonPath('data.master', null)
        ->assertJsonPath('data.printer.device.id', $defaultDevice->id)
        ->assertJsonPath('data.printer.state', 'unreachable')
        ->assertJsonPath('data.recent_checks.0.kind', 'printer_check')
        ->assertJsonPath('data.recent_checks.0.result', 'failed');

    $audit = ActivityLog::query()->sole();
    expect($audit->actor_user_id)->toBe(auth()->id())
        ->and($audit->action)->toBe('diagnostics.printer_checked')
        ->and($audit->target_type)->toBe('lobby_device')
        ->and($audit->target_id)->toBe((string) $defaultDevice->id)
        ->and($audit->lobby_device_id)->toBe($defaultDevice->id)
        ->and($audit->metadata)->toMatchArray([
            'device_code' => 'KIOS-B',
            'printer_ip' => '192.168.10.31',
            'state' => 'unreachable',
            'latency_ms' => 2000,
            'description' => 'Super Admin memeriksa koneksi printer perangkat KIOS-B.',
        ]);
});

it('returns a not configured printer state for invalid addresses without probing the socket', function () {
    $device = LobbyDevice::factory()->create([
        'device_code' => 'KIOS-BAD',
        'printer_ip' => 'not-an-ip',
    ]);
    actingAs(User::factory()->superAdmin()->create());

    $probe = Mockery::mock(PrinterProbeInterface::class);
    $probe->shouldNotReceive('probe');
    app()->instance(PrinterProbeInterface::class, $probe);

    getJson(route('bff.diagnostics.index', ['probe' => 'printer', 'lobby_device_id' => $device->id]))
        ->assertOk()
        ->assertJsonPath('data.printer.state', 'not_configured')
        ->assertJsonPath('data.printer.device.device_code', 'KIOS-BAD')
        ->assertJsonPath('data.printer.printer_address', null)
        ->assertJsonPath('data.printer.latency_ms', null)
        ->assertJsonPath('data.recent_checks.0.result', 'not_configured');

    expect(ActivityLog::query()->sole()->metadata['printer_ip'])->toBe('not-an-ip');
});

it('records only an explicit master check and returns its history result mapping', function () {
    config(['bpr.master_data.driver' => 'mock']);
    $actor = User::factory()->superAdmin()->create();
    actingAs($actor);

    getJson(route('bff.diagnostics.index', ['probe' => 'master']), [
        'X-Request-Id' => 'diag-check-001',
    ])
        ->assertOk()
        ->assertJsonPath('data.master.state', 'simulation')
        ->assertJsonPath('data.printer', null)
        ->assertJsonPath('data.recent_checks.0.kind', 'master_check')
        ->assertJsonPath('data.recent_checks.0.result', 'simulation');

    $audit = ActivityLog::query()->sole();
    expect($audit->actor_user_id)->toBe($actor->id)
        ->and($audit->actor_role_id)->toBe($actor->role_id)
        ->and($audit->action)->toBe('diagnostics.master_checked')
        ->and($audit->ip_address)->not->toBeNull()
        ->and($audit->metadata)->toMatchArray([
            'driver_mode' => 'mock',
            'state' => 'simulation',
            'http_status' => null,
            'latency_ms' => null,
            'request_id' => 'diag-check-001',
            'description' => 'Super Admin memeriksa koneksi layanan master data.',
        ]);
});

it('shows only the sanitized host for a live master probe', function () {
    config([
        'bpr.master_data.driver' => 'http',
        'bpr.master_data.http' => [
            'base_url' => 'https://bank.internal:8443/private/secret-path',
            'cif_path' => '/customers',
            'account_path' => '/accounts',
            'cif_payload_key' => 'cif',
            'account_payload_key' => 'account_number',
            'auth_header' => 'Authorization',
            'auth_scheme' => 'Bearer',
            'auth_token' => 'secret-token',
            'verify_tls' => true,
            'timeout' => 8,
            'connect_timeout' => 3,
            'retry_times' => 0,
            'retry_sleep_ms' => 0,
        ],
    ]);
    Http::fake(['https://bank.internal:8443/private/secret-path' => Http::response('', 404)]);
    actingAs(User::factory()->superAdmin()->create());

    getJson(route('bff.diagnostics.index'))
        ->assertOk()
        ->assertJsonPath('data.master.mode', 'http')
        ->assertJsonPath('data.master.driver_label', 'HttpMasterDataClient')
        ->assertJsonPath('data.master.state', 'reachable')
        ->assertJsonPath('data.master.http_status', 404)
        ->assertJsonPath('data.master.host_display', 'https://bank.internal:8443')
        ->assertJsonMissing(['private', 'secret-path', 'secret-token']);
});

it('validates probe scope and device identifiers without writing audit rows', function () {
    actingAs(User::factory()->superAdmin()->create());

    getJson(route('bff.diagnostics.index', ['probe' => 'unknown']))
        ->assertUnprocessable()
        ->assertJsonPath('error.code', ApiErrorCode::ValidationError->value);

    getJson('/bff/diagnostics?lobby_device_id=abc')
        ->assertUnprocessable()
        ->assertJsonPath('error.code', ApiErrorCode::ValidationError->value);

    expect(ActivityLog::query()->count())->toBe(0);
});

it('returns 403 to other roles and 401 to guests', function () {
    getJson(route('bff.diagnostics.index'))
        ->assertUnauthorized()
        ->assertJsonPath('error.code', ApiErrorCode::Unauthenticated->value);

    actingAs(User::factory()->admin()->create());
    getJson(route('bff.diagnostics.index'))
        ->assertForbidden()
        ->assertJsonPath('error.code', ApiErrorCode::Forbidden->value);

    actingAsLobbyDevice();
    getJson(route('bff.diagnostics.index'))
        ->assertForbidden()
        ->assertJsonPath('error.code', ApiErrorCode::Forbidden->value);

    expect(ActivityLog::query()->count())->toBe(0);
});

it('returns the latest five diagnostic checks in newest first order', function () {
    $base = now()->subMinutes(10);
    foreach (range(1, 6) as $index) {
        ActivityLog::factory()->create([
            'action' => $index % 2 === 0 ? 'diagnostics.printer_checked' : 'diagnostics.master_checked',
            'metadata' => [
                'description' => 'Pemeriksaan '.$index,
                'state' => $index % 2 === 0 ? 'unreachable' : 'reachable',
                'device_code' => $index % 2 === 0 ? 'KIOS-01' : null,
            ],
            'created_at' => $base->copy()->addMinutes($index),
        ]);
    }
    ActivityLog::factory()->create([
        'action' => 'settings.updated',
        'created_at' => now(),
    ]);
    actingAs(User::factory()->superAdmin()->create());

    getJson(route('bff.diagnostics.index'))
        ->assertOk()
        ->assertJsonCount(5, 'data.recent_checks')
        ->assertJsonPath('data.recent_checks.0.label', 'Pemeriksaan 6')
        ->assertJsonPath('data.recent_checks.0.result', 'failed')
        ->assertJsonPath('data.recent_checks.1.label', 'Pemeriksaan 5')
        ->assertJsonPath('data.recent_checks.1.result', 'success')
        ->assertJsonPath('data.recent_checks.4.label', 'Pemeriksaan 2');
});
