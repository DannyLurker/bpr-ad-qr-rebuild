<?php

use App\Models\ActivityLog;
use App\Models\TransactionLog;
use App\Models\User;
use App\Services\Kiosk\Printing\Exceptions\PrinterConnectionException;
use App\Services\Kiosk\Printing\Mike42ReceiptPrinter;
use App\Services\Kiosk\Printing\ReceiptPrinterInterface;
use App\Services\Kiosk\Printing\SlipReceiptRenderer;
use App\Services\MasterData\Contracts\MasterDataClientInterface;
use App\Services\MasterData\Exceptions\MasterDataTimeoutException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Tests\Support\Printing\FakePrinterConnector;
use Tests\Support\Printing\FakePrinterConnectorFactory;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travelTo;
use function Pest\Laravel\withSession;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function printSuiteKioskSession(array $overrides = []): array
{
    return array_merge([
        'cif' => '000101',
        'entry_mode' => 'qr',
        'stage' => 'transaction_selected',
        'masked_name' => 'Bu* Sa*',
        'account_count' => 1,
        'matched_account' => null,
        'transaction_type' => 'deposit',
        'last_activity_at' => now()->getTimestamp(),
    ], $overrides);
}

/**
 * @param  array<string, mixed>  $payload
 * @return array<string, mixed>
 */
function printSuitePreview(array $payload = []): array
{
    $response = postJson(route('bff.kiosk.slips.preview'), array_merge([
        'account_number' => '1001000101',
        'initiator_phone_number' => '081234567890',
        'amount' => 500000,
    ], $payload))->assertOk();

    /** @var array<string, mixed> $data */
    $data = $response->json('data');

    return $data;
}

/**
 * @param  array<string, mixed>  $review
 * @param  array<string, mixed>  $overrides
 */
function printSuitePrint(array $review, array $overrides = []): TestResponse
{
    return postJson(route('bff.kiosk.slips.print'), array_merge([
        'idempotency_key' => $review['idempotency_key'],
        'preview_token' => $review['preview_token'],
        'account_number' => $review['account_number'],
        'amount' => $review['amount'],
        'initiator_phone_number' => $review['phone_number'],
        'source_of_funds' => $review['source_of_funds'],
        'remarks' => $review['remarks'],
    ], $overrides));
}

function bindPrintSuitePrinter(FakePrinterConnector $connector): void
{
    app()->instance(
        ReceiptPrinterInterface::class,
        new Mike42ReceiptPrinter(new FakePrinterConnectorFactory($connector), new SlipReceiptRenderer),
    );
}

// covers: AC-6, AC-7, AC-10
test('a verified customer prints one reviewed deposit slip and persists the submission', function () {
    travelTo(CarbonImmutable::parse('2026-12-14 10:00:00'));
    $user = actingAsLobbyDevice();
    config()->set('bpr.kiosk.printer_ip', '192.168.10.234');
    $connector = new FakePrinterConnector;
    bindPrintSuitePrinter($connector);
    withSession(['kiosk.customer' => printSuiteKioskSession()]);

    $review = printSuitePreview([
        'initiator_phone_number' => '081234567890',
        'source_of_funds' => 'Gaji bulanan',
        'remarks' => 'Setoran gaji',
    ]);

    printSuitePrint($review)
        ->assertOk()
        ->assertJsonPath('data.step', 'slip_printed')
        ->assertJsonPath('data.printer_status', 'write_accepted');

    $transaction = TransactionLog::query()->firstOrFail();
    $device = $user->lobbyDevice()->firstOrFail();

    expect($transaction->idempotency_key)->toBe($review['idempotency_key'])
        ->and($transaction->lobby_device_id)->toBe($device->getKey())
        ->and($transaction->lobby_session_id)->not->toBeNull()
        ->and($transaction->account_owner_name)->toBe('Budi Santoso')
        ->and($transaction->initiator_phone_number)->toBe('081234567890')
        ->and($transaction->cif)->toBe('000101')
        ->and($transaction->transaction_type->value)->toBe('deposit')
        ->and($transaction->transaction_date->format('Y-m-d'))->toBe('2026-12-14')
        ->and($transaction->account_number)->toBe('1001000101')
        ->and($transaction->account_type)->toBe('Tabungan')
        ->and($transaction->source_of_funds)->toBe('Gaji bulanan')
        ->and((float) $transaction->amount)->toBe(500000.0)
        ->and($transaction->remarks)->toBe('Setoran gaji');

    $activities = ActivityLog::query()->orderBy('id')->get();

    expect($activities)->toHaveCount(2)
        ->and($activities[0]->action)->toBe('kiosk.slip_print_started')
        ->and($activities[1]->action)->toBe('kiosk.slip_print_accepted')
        ->and($activities[1]->actor_user_id)->toBe($user->getKey())
        ->and($activities[1]->lobby_device_id)->toBe($device->getKey())
        ->and($activities[1]->target_type)->toBe('transaction_log')
        ->and($activities[1]->target_id)->toBe((string) $transaction->getKey())
        ->and($activities[1]->metadata['printer_result'])->toBe('write_accepted')
        ->and($activities[1]->metadata['request_id'])->toBeString()->not->toBeEmpty();

    expect($connector->buffer)
        ->toContain('SLIP SETORAN')
        ->toContain('BUDI SANTOSO')
        ->toContain('Rp 500.000')
        ->toContain('Lima Ratus Ribu Rupiah')
        ->toContain('081234567890')
        ->toContain('Gaji bulanan')
        ->toContain('Setoran gaji')
        ->toContain('Penyetor')
        ->and(session('kiosk.customer.stage'))->toBe('slip_printed');
});

// covers: AC-2, AC-6
test('print rejects tampered amounts and phone numbers against the preview token', function () {
    travelTo(CarbonImmutable::parse('2026-12-14 10:00:00'));
    actingAsLobbyDevice();
    config()->set('bpr.kiosk.printer_ip', '192.168.10.234');
    $connector = new FakePrinterConnector;
    bindPrintSuitePrinter($connector);
    withSession(['kiosk.customer' => printSuiteKioskSession()]);

    $review = printSuitePreview([
        'initiator_phone_number' => '081234567890',
    ]);

    printSuitePrint($review, ['amount' => 600000])
        ->assertConflict()
        ->assertJsonPath('error.code', 'CONFLICT');

    printSuitePrint($review, ['initiator_phone_number' => '089999999999'])
        ->assertConflict()
        ->assertJsonPath('error.code', 'CONFLICT')
        ->assertJsonPath('message', 'Pratinjau slip telah berubah atau kedaluwarsa. Periksa kembali slip sebelum mencetak.');

    printSuitePrint($review, [
        'idempotency_key' => '99999999-9999-4999-8999-999999999999',
    ])
        ->assertConflict()
        ->assertJsonPath('error.code', 'CONFLICT');

    expect(TransactionLog::query()->count())->toBe(0)
        ->and($connector->buffer)->toBe('')
        ->and(session('kiosk.customer.stage'))->toBe('transaction_selected');
});

// covers: AC-2, AC-9
test('print after the idle window expires returns the session expired conflict and clears state', function () {
    travelTo(CarbonImmutable::parse('2026-12-14 10:00:00'));
    actingAsLobbyDevice();
    config()->set('bpr.kiosk.printer_ip', '192.168.10.234');
    $connector = new FakePrinterConnector;
    bindPrintSuitePrinter($connector);
    withSession(['kiosk.customer' => printSuiteKioskSession()]);

    $review = printSuitePreview();

    travelTo(CarbonImmutable::parse('2026-12-14 10:02:01'));

    printSuitePrint($review)
        ->assertConflict()
        ->assertJsonPath('error.code', 'KIOSK_SESSION_EXPIRED');

    expect(TransactionLog::query()->count())->toBe(0)
        ->and($connector->buffer)->toBe('')
        ->and(session('kiosk.customer'))->toBeNull();
});

// covers: AC-6, AC-8
test('repeating a successful print with the same key never sends a second receipt', function () {
    travelTo(CarbonImmutable::parse('2026-12-14 10:00:00'));
    actingAsLobbyDevice();
    config()->set('bpr.kiosk.printer_ip', '192.168.10.234');
    $connector = new FakePrinterConnector;
    bindPrintSuitePrinter($connector);
    withSession(['kiosk.customer' => printSuiteKioskSession()]);

    $review = printSuitePreview();

    $first = printSuitePrint($review)->assertOk();
    $bufferAfterFirst = $connector->buffer;

    printSuitePrint($review)
        ->assertOk()
        ->assertJsonPath('data.step', 'slip_printed')
        ->assertJsonPath('data.transaction_log_id', $first->json('data.transaction_log_id'));

    expect(TransactionLog::query()->count())->toBe(1)
        ->and($connector->buffer)->toBe($bufferAfterFirst)
        ->and(ActivityLog::query()->where('action', 'kiosk.slip_print_accepted')->count())->toBe(1);
});

// covers: AC-6, AC-8
test('a duplicate key whose first send is unresolved conflicts without another printer write', function () {
    travelTo(CarbonImmutable::parse('2026-12-14 10:00:00'));
    actingAsLobbyDevice();
    config()->set('bpr.kiosk.printer_ip', '192.168.10.234');
    $connector = new FakePrinterConnector;
    bindPrintSuitePrinter($connector);
    withSession(['kiosk.customer' => printSuiteKioskSession()]);

    $review = printSuitePreview();

    // Simulate the first send still being in flight for this key.
    $lock = Cache::lock('kiosk-slip-print:'.$review['idempotency_key'], 300);

    expect($lock->get())->toBeTrue();

    try {
        printSuitePrint($review)
            ->assertConflict()
            ->assertJsonPath('error.code', 'CONFLICT')
            ->assertJsonPath('error.details.retry_requires_new_preview', true);
    } finally {
        $lock->release();
    }

    expect(TransactionLog::query()->count())->toBe(0)
        ->and($connector->buffer)->toBe('')
        ->and(ActivityLog::query()->count())->toBe(0);
});

// covers: AC-8
test('a printer connection failure creates no transaction log and only records the failure audit row', function () {
    travelTo(CarbonImmutable::parse('2026-12-14 10:00:00'));
    actingAsLobbyDevice();
    config()->set('bpr.kiosk.printer_ip', '192.168.10.234');

    $connector = new FakePrinterConnector;
    app()->instance(
        ReceiptPrinterInterface::class,
        new Mike42ReceiptPrinter(
            new FakePrinterConnectorFactory($connector, new PrinterConnectionException(false)),
            new SlipReceiptRenderer,
        ),
    );
    withSession(['kiosk.customer' => printSuiteKioskSession()]);

    $review = printSuitePreview();

    printSuitePrint($review)
        ->assertStatus(502)
        ->assertJsonPath('error.code', 'BAD_GATEWAY')
        ->assertJsonPath('error.details.printer_status', 'connection_failed')
        ->assertJsonPath('error.details.uncertain', false)
        ->assertJsonPath('error.details.retry_requires_new_preview', true);

    $failed = ActivityLog::query()->where('action', 'kiosk.slip_print_failed')->firstOrFail();

    expect(TransactionLog::query()->count())->toBe(0)
        ->and($failed->metadata['printer_result'])->toBe('connection_failed')
        ->and($failed->metadata)->not->toHaveKey('uncertain')
        ->and($failed->target_type)->toBeNull()
        ->and($failed->target_id)->toBeNull()
        ->and($connector->buffer)->toBe('')
        ->and(session('kiosk.customer.stage'))->toBe('transaction_selected');
});

// covers: AC-8
test('a printer timeout after a partial write is reported as uncertain', function () {
    travelTo(CarbonImmutable::parse('2026-12-14 10:00:00'));
    actingAsLobbyDevice();
    config()->set('bpr.kiosk.printer_ip', '192.168.10.234');
    $connector = new FakePrinterConnector(failAfterWrites: 2, timedOut: true);
    bindPrintSuitePrinter($connector);
    withSession(['kiosk.customer' => printSuiteKioskSession()]);

    $review = printSuitePreview();

    printSuitePrint($review)
        ->assertStatus(504)
        ->assertJsonPath('error.code', 'GATEWAY_TIMEOUT')
        ->assertJsonPath('error.details.uncertain', true);

    $failed = ActivityLog::query()->where('action', 'kiosk.slip_print_failed')->firstOrFail();

    expect(TransactionLog::query()->count())->toBe(0)
        ->and($failed->metadata['printer_result'])->toBe('timeout')
        ->and($failed->metadata['uncertain'])->toBeTrue()
        ->and($failed->target_type)->toBeNull()
        ->and(session('kiosk.customer.stage'))->toBe('transaction_selected');
});

// covers: AC-4
test('print fails closed when the bank recheck times out and writes nothing', function () {
    travelTo(CarbonImmutable::parse('2026-12-14 10:00:00'));
    actingAsLobbyDevice();
    config()->set('bpr.kiosk.printer_ip', '192.168.10.234');
    $connector = new FakePrinterConnector;
    bindPrintSuitePrinter($connector);
    withSession(['kiosk.customer' => printSuiteKioskSession()]);

    $review = printSuitePreview();

    $client = Mockery::mock(MasterDataClientInterface::class);
    $client->shouldReceive('findByCif')
        ->andThrow(new MasterDataTimeoutException);

    app()->instance(MasterDataClientInterface::class, $client);

    printSuitePrint($review)
        ->assertStatus(504)
        ->assertJsonPath('error.code', 'GATEWAY_TIMEOUT');

    expect(TransactionLog::query()->count())->toBe(0)
        ->and($connector->buffer)->toBe('');
});

// covers: AC-2, AC-3
test('print request validation rejects a missing token, a malformed key, a zero amount, and a missing initiator phone', function () {
    actingAsLobbyDevice();
    withSession(['kiosk.customer' => printSuiteKioskSession()]);

    $review = printSuitePreview();

    $missingToken = [
        'idempotency_key' => $review['idempotency_key'],
        'account_number' => $review['account_number'],
        'amount' => $review['amount'],
    ];

    postJson(route('bff.kiosk.slips.print'), $missingToken)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR')
        ->assertJsonStructure(['error' => ['details' => ['preview_token']]]);

    printSuitePrint($review, ['idempotency_key' => 'bukan-uuid'])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['details' => ['idempotency_key']]]);

    printSuitePrint($review, ['amount' => 0])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['details' => ['amount']]]);

    printSuitePrint($review, ['initiator_phone_number' => null])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['details' => ['initiator_phone_number']]]);

    postJson(route('bff.kiosk.slips.print'), [
        'idempotency_key' => $review['idempotency_key'],
        'preview_token' => $review['preview_token'],
        'account_number' => $review['account_number'],
        'amount' => $review['amount'],
    ])->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR')
        ->assertJsonStructure(['error' => ['details' => ['initiator_phone_number']]]);

    expect(TransactionLog::query()->count())->toBe(0);
});

// covers: AC-9
test('slip print is unauthenticated for guests and forbidden for staff roles', function () {
    postJson(route('bff.kiosk.slips.print'), [
        'idempotency_key' => '11111111-1111-4111-8111-111111111111',
        'preview_token' => 'token',
        'amount' => 500000,
    ])->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');

    $admin = User::factory()->admin()->create();

    actingAs($admin)
        ->postJson(route('bff.kiosk.slips.print'), [
            'idempotency_key' => '11111111-1111-4111-8111-111111111111',
            'preview_token' => 'token',
            'amount' => 500000,
        ])->assertForbidden();

    expect(TransactionLog::query()->count())->toBe(0);
});
