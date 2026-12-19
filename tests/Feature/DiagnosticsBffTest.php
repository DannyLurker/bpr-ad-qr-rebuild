<?php

use App\Enums\ApiErrorCode;
use App\Models\ActivityLog;
use App\Models\LobbyDevice;
use App\Models\TransactionLog;
use App\Models\User;
use App\Services\Diagnostics\Contracts\PrinterProbeInterface;
use App\Services\Diagnostics\Data\PrinterProbeResult;
use App\Services\Diagnostics\TcpPrinterProbe;
use App\Services\Kiosk\Printing\Data\PrinterAddress;
use App\Services\Kiosk\Printing\Data\PrinterResult;
use App\Services\Kiosk\Printing\Data\SlipDocument;
use App\Services\Kiosk\Printing\ReceiptPrinterInterface;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travelTo;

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

it('shows the sanitized host for a whitespace padded live base URL (AC-3)', function () {
    config([
        'bpr.master_data.driver' => 'http',
        'bpr.master_data.http' => [
            'base_url' => '  https://bank.internal:8443/private/path  ',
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
    Http::fake(['https://bank.internal:8443/private/path' => Http::response('', 200)]);
    actingAs(User::factory()->superAdmin()->create());

    getJson(route('bff.diagnostics.index', ['probe' => 'master']))
        ->assertOk()
        ->assertJsonPath('data.master.state', 'reachable')
        ->assertJsonPath('data.master.http_status', 200)
        ->assertJsonPath('data.master.host_display', 'https://bank.internal:8443');
});

it('reports unreachable when the printer socket cannot be connected (AC-3)', function () {
    $server = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
    expect($server)->toBeResource();

    $serverAddress = stream_socket_get_name($server, false);
    $port = (int) substr((string) $serverAddress, strrpos((string) $serverAddress, ':') + 1);
    fclose($server);

    $result = (new TcpPrinterProbe($port))->probe(new PrinterAddress('127.0.0.1'));

    expect($result->state)->toBe('unreachable')
        ->and($result->latencyMs)->toBeGreaterThanOrEqual(0);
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

it('prints a fixed test slip to the selected device and records no transaction', function () {
    travelTo(now()->setDate(2026, 12, 18)->setTime(9, 0));
    config(['bpr.kiosk.printer_ip' => '192.168.10.99']);
    $device = LobbyDevice::factory()->create([
        'device_code' => 'KIOS-TEST',
        'printer_ip' => '192.168.10.20',
    ]);
    $actor = User::factory()->superAdmin()->create();
    actingAs($actor);

    $printer = Mockery::mock(ReceiptPrinterInterface::class);
    $printer->shouldReceive('print')
        ->once()
        ->withArgs(function (PrinterAddress $address, SlipDocument $document) use ($device): bool {
            expect($address->ip)->toBe('192.168.10.20')
                ->and($document->ownerName)->toBe('Tes Printer')
                ->and($document->accountNumber)->toBe('-')
                ->and($document->accountType)->toBe('-')
                ->and($document->transactionType->value)->toBe('deposit')
                ->and($document->transactionDate->format('Y-m-d'))->toBe('2026-12-18')
                ->and($document->amount)->toBe(0)
                ->and($document->terbilang)->toBe('Nol rupiah')
                ->and($document->phoneNumber)->toBe('-')
                ->and($document->sourceOfFunds)->toBeNull()
                ->and($document->remarks)->toBe('Slip uji diagnostik · '.$device->device_code.' · 2026-12-18 09:00:00 WIB');

            return true;
        })
        ->andReturn(PrinterResult::accepted(512));
    app()->instance(ReceiptPrinterInterface::class, $printer);

    postJson(route('bff.diagnostics.test-print'), ['lobby_device_id' => $device->id], [
        'X-Request-Id' => 'diag-print-001',
    ])
        ->assertOk()
        ->assertJsonPath('data.printed', true)
        ->assertJsonPath('data.code', 'write_accepted')
        ->assertJsonPath('data.bytes_written', 512)
        ->assertJsonPath('data.latency_ms', fn ($value): bool => is_int($value) && $value >= 0)
        ->assertJsonPath('data.checked_at', fn ($value): bool => is_string($value) && $value !== '')
        ->assertJsonPath('data.device_code', 'KIOS-TEST')
        ->assertJsonPath('data.printer_address', '192.168.10.20:9100');

    $audit = ActivityLog::query()->sole();
    expect($audit->actor_user_id)->toBe($actor->id)
        ->and($audit->actor_role_id)->toBe($actor->role_id)
        ->and($audit->action)->toBe('diagnostics.test_printed')
        ->and($audit->target_type)->toBe('lobby_device')
        ->and($audit->target_id)->toBe((string) $device->id)
        ->and($audit->metadata)->toMatchArray([
            'request_id' => 'diag-print-001',
            'device_code' => 'KIOS-TEST',
            'printer_ip' => '192.168.10.20',
            'bytes_written' => 512,
            'description' => 'Super Admin mengirim slip uji ke printer perangkat KIOS-TEST.',
        ])
        ->and(TransactionLog::query()->count())->toBe(0);
});

it('returns 502 and audits failed printer results without transaction rows', function (string $failure): void {
    $device = LobbyDevice::factory()->withPrinterIp('192.168.10.20')->create();
    actingAs(User::factory()->superAdmin()->create());

    $printerResult = match ($failure) {
        'connection_failed' => PrinterResult::connectionFailed(),
        'write_failed' => PrinterResult::writeFailed(128),
        'timeout' => PrinterResult::timeout(0),
    };
    $printer = Mockery::mock(ReceiptPrinterInterface::class);
    $printer->shouldReceive('print')->once()->andReturn($printerResult);
    app()->instance(ReceiptPrinterInterface::class, $printer);

    postJson(route('bff.diagnostics.test-print'), ['lobby_device_id' => $device->id])
        ->assertStatus(502)
        ->assertJsonPath('error.code', ApiErrorCode::BadGateway->value)
        ->assertJsonPath('meta.code', $failure)
        ->assertJsonPath('meta.uncertain', $failure === 'write_failed')
        ->assertJsonPath('meta.bytes_written', $printerResult->bytesWritten)
        ->assertJsonPath('meta.latency_ms', fn ($value): bool => is_int($value) && $value >= 0);

    $audit = ActivityLog::query()->sole();
    expect($audit->action)->toBe('diagnostics.test_print_failed')
        ->and($audit->metadata)->toMatchArray([
            'device_code' => $device->device_code,
            'printer_ip' => '192.168.10.20',
            'result_code' => $failure,
            'uncertain' => $failure === 'write_failed',
            'bytes_written' => $printerResult->bytesWritten,
        ])
        ->and(TransactionLog::query()->count())->toBe(0);
})->with(['connection_failed', 'write_failed', 'timeout']);

it('returns 422 for missing, invalid, unknown, inactive, or unconfigured print targets without audit rows', function (string $targetCase): void {
    actingAs(User::factory()->superAdmin()->create());

    $payload = match ($targetCase) {
        'missing' => [],
        'non_integer' => ['lobby_device_id' => 'abc'],
        'unknown' => ['lobby_device_id' => 999999],
        'inactive' => ['lobby_device_id' => LobbyDevice::factory()->inactive()->create()->id],
        'blank_ip' => ['lobby_device_id' => LobbyDevice::factory()->create(['printer_ip' => '  '])->id],
        'invalid_ip' => ['lobby_device_id' => LobbyDevice::factory()->create(['printer_ip' => 'printer-host'])->id],
    };

    $response = postJson(route('bff.diagnostics.test-print'), $payload)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', ApiErrorCode::ValidationError->value);

    if ($targetCase === 'blank_ip') {
        expect($response->json('error.details.lobby_device_id.0'))
            ->toBe('Alamat IP printer belum diatur untuk perangkat ini.');
    }

    expect(ActivityLog::query()->count())->toBe(0)
        ->and(TransactionLog::query()->count())->toBe(0);
})->with(['missing', 'non_integer', 'unknown', 'inactive', 'blank_ip', 'invalid_ip']);

it('falls back to the first active device when no device has a printer address (AC-3)', function () {
    LobbyDevice::factory()->create([
        'device_code' => 'KIOS-B',
        'printer_ip' => '  ',
    ]);
    $firstActive = LobbyDevice::factory()->create([
        'device_code' => 'KIOS-A',
        'printer_ip' => null,
    ]);
    actingAs(User::factory()->superAdmin()->create());

    $probe = Mockery::mock(PrinterProbeInterface::class);
    $probe->shouldNotReceive('probe');
    app()->instance(PrinterProbeInterface::class, $probe);

    getJson(route('bff.diagnostics.index', ['probe' => 'printer']))
        ->assertOk()
        ->assertJsonPath('data.printer.device.id', $firstActive->id)
        ->assertJsonPath('data.printer.state', 'not_configured')
        ->assertJsonPath('data.printer.printer_address', null)
        ->assertJsonPath('data.printer.checked_at', fn ($value): bool => is_string($value) && $value !== '');

    expect(ActivityLog::query()->sole()->action)->toBe('diagnostics.printer_checked');
});

it('falls back to the default device when the requested device is inactive (AC-3)', function () {
    $inactive = LobbyDevice::factory()->inactive()->create([
        'device_code' => 'KIOS-Z',
        'printer_ip' => '192.168.10.40',
    ]);
    $defaultDevice = LobbyDevice::factory()->create([
        'device_code' => 'KIOS-A',
        'printer_ip' => '192.168.10.41',
    ]);
    actingAs(User::factory()->superAdmin()->create());

    $probe = Mockery::mock(PrinterProbeInterface::class);
    $probe->shouldReceive('probe')
        ->once()
        ->withArgs(fn ($address): bool => $address->ip === '192.168.10.41')
        ->andReturn(new PrinterProbeResult('reachable', 9));
    app()->instance(PrinterProbeInterface::class, $probe);

    getJson(route('bff.diagnostics.index', ['probe' => 'printer', 'lobby_device_id' => $inactive->id]))
        ->assertOk()
        ->assertJsonPath('data.printer.device.id', $defaultDevice->id)
        ->assertJsonPath('data.printer.state', 'reachable');
});

it('keeps tokens and base URL paths out of the live master check audit row (AC-5)', function () {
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
    Http::fake(['https://bank.internal:8443/private/secret-path' => Http::response('', 200)]);
    actingAs(User::factory()->superAdmin()->create());

    getJson(route('bff.diagnostics.index', ['probe' => 'master']))
        ->assertOk()
        ->assertJsonPath('data.master.state', 'reachable')
        ->assertJsonPath('data.master.http_status', 200)
        ->assertJsonPath('data.master.latency_ms', fn ($value): bool => is_int($value) && $value >= 0)
        ->assertJsonPath('data.master.checked_at', fn ($value): bool => is_string($value) && $value !== '');

    $audit = ActivityLog::query()->sole();
    expect($audit->action)->toBe('diagnostics.master_checked')
        ->and($audit->metadata)->toMatchArray([
            'driver_mode' => 'http',
            'state' => 'reachable',
            'http_status' => 200,
        ])
        ->and(json_encode($audit->metadata))
        ->not->toContain('secret-token')
        ->not->toContain('secret-path');
});

it('audits an explicit printer probe when no active device exists (AC-3, AC-5)', function () {
    actingAs(User::factory()->superAdmin()->create());

    getJson(route('bff.diagnostics.index', ['probe' => 'printer']))
        ->assertOk()
        ->assertJsonPath('data.printer.state', 'no_device')
        ->assertJsonPath('data.printer.device', null)
        ->assertJsonPath('data.recent_checks.0.kind', 'printer_check')
        ->assertJsonPath('data.recent_checks.0.result', 'failed')
        ->assertJsonPath('data.recent_checks.0.device_code', null);

    $audit = ActivityLog::query()->sole();
    expect($audit->action)->toBe('diagnostics.printer_checked')
        ->and($audit->target_id)->toBeNull()
        ->and($audit->metadata)->toMatchArray([
            'device_code' => null,
            'printer_ip' => null,
            'state' => 'no_device',
            'description' => 'Super Admin memeriksa koneksi printer, tetapi belum ada perangkat aktif.',
        ]);
});

it('reports an invalid printer address as present but unusable in the picker (AC-3)', function () {
    LobbyDevice::factory()->create([
        'device_code' => 'KIOS-BAD',
        'printer_ip' => 'bukan-ip',
    ]);
    actingAs(User::factory()->superAdmin()->create());

    getJson(route('bff.diagnostics.index', ['probe' => 'master']))
        ->assertOk()
        ->assertJsonPath('data.devices.0.printer_ip', 'bukan-ip')
        ->assertJsonPath('data.devices.0.has_printer_ip', false);
});

it('returns 401 to guests and 403 to admin and lobby device callers', function () {
    postJson(route('bff.diagnostics.test-print'), ['lobby_device_id' => 1])
        ->assertUnauthorized()
        ->assertJsonPath('error.code', ApiErrorCode::Unauthenticated->value);

    actingAs(User::factory()->admin()->create());
    postJson(route('bff.diagnostics.test-print'), ['lobby_device_id' => 1])
        ->assertForbidden()
        ->assertJsonPath('error.code', ApiErrorCode::Forbidden->value);

    actingAsLobbyDevice();
    postJson(route('bff.diagnostics.test-print'), ['lobby_device_id' => 1])
        ->assertForbidden()
        ->assertJsonPath('error.code', ApiErrorCode::Forbidden->value);

    expect(ActivityLog::query()->count())->toBe(0);
});
