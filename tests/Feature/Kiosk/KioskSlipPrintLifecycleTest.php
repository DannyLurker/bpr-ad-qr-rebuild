<?php

use App\Models\ActivityLog;
use App\Models\TransactionLog;
use App\Services\Kiosk\Printing\Mike42ReceiptPrinter;
use App\Services\Kiosk\Printing\ReceiptPrinterInterface;
use App\Services\Kiosk\Printing\SlipReceiptRenderer;
use App\Services\MasterData\Contracts\MasterDataClientInterface;
use App\Services\MasterData\Data\MasterDataAccount;
use App\Services\MasterData\Data\MasterDataCustomer;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Printing\FakePrinterConnector;
use Tests\Support\Printing\FakePrinterConnectorFactory;

use function Pest\Laravel\get;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travelTo;
use function Pest\Laravel\withSession;

/**
 * Build a kiosk customer session payload for the slip lifecycle tests.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function lifecycleSlipKioskSession(array $overrides = []): array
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
 * Preview one slip through the BFF and return the review payload.
 *
 * @return array<string, mixed>
 */
function previewSlipForLifecycle(): array
{
    $response = postJson(route('bff.kiosk.slips.preview'), [
        'account_number' => '1001000101',
        'initiator_phone_number' => '081234567890',
        'amount' => 500000,
    ])->assertOk();

    /** @var array<string, mixed> $data */
    $data = $response->json('data');

    return $data;
}

/**
 * Print one reviewed slip through the BFF with the reviewed values.
 *
 * @param  array<string, mixed>  $review
 */
function printReviewedSlip(array $review): TestResponse
{
    return postJson(route('bff.kiosk.slips.print'), [
        'idempotency_key' => $review['idempotency_key'],
        'preview_token' => $review['preview_token'],
        'account_number' => $review['account_number'],
        'amount' => $review['amount'],
        'initiator_phone_number' => $review['phone_number'],
        'source_of_funds' => $review['source_of_funds'],
        'remarks' => $review['remarks'],
    ]);
}

// covers: AC-8, AC-9
test('a printer not configured failure keeps the customer stage and touches the idle window', function () {
    travelTo(CarbonImmutable::parse('2026-12-14 10:00:00'));
    $user = actingAsLobbyDevice();
    $user->lobbyDevice()->firstOrFail()->forceFill(['printer_ip' => 'printer-lobi'])->save();
    config()->set('bpr.kiosk.printer_ip', '192.168.10.234');
    withSession(['kiosk.customer' => lifecycleSlipKioskSession()]);

    $review = previewSlipForLifecycle();

    travelTo(CarbonImmutable::parse('2026-12-14 10:00:30'));

    printReviewedSlip($review)
        ->assertStatus(503)
        ->assertJsonPath('error.code', 'SERVICE_UNAVAILABLE')
        ->assertJsonPath('error.details.printer_status', 'not_configured')
        ->assertJsonPath('error.details.uncertain', false)
        ->assertJsonPath('error.details.retry_requires_new_preview', true);

    expect(session('kiosk.customer.stage'))->toBe('transaction_selected')
        ->and(session('kiosk.customer.last_activity_at'))->toBe(now()->getTimestamp())
        ->and(TransactionLog::query()->count())->toBe(0)
        ->and(ActivityLog::query()->where('action', 'kiosk.slip_print_failed')->exists())->toBeTrue();
});

// covers: AC-7, AC-9
test('a successful typed deposit print restores only the success screen after reload', function () {
    travelTo(CarbonImmutable::parse('2026-12-14 10:00:00'));
    actingAsLobbyDevice();
    config()->set('bpr.kiosk.printer_ip', '192.168.10.234');

    $connector = new FakePrinterConnector;
    app()->instance(
        ReceiptPrinterInterface::class,
        new Mike42ReceiptPrinter(new FakePrinterConnectorFactory($connector), new SlipReceiptRenderer),
    );

    withSession(['kiosk.customer' => lifecycleSlipKioskSession([
        'entry_mode' => 'account_number',
        'stage' => 'identified_deposit',
        'matched_account' => '1001000101',
        'transaction_type' => null,
    ])]);

    $review = previewSlipForLifecycle();

    printReviewedSlip($review)
        ->assertOk()
        ->assertJsonPath('data.step', 'slip_printed')
        ->assertJsonPath('data.printer_status', 'write_accepted');

    $stored = session('kiosk.customer');

    expect($stored)->toBeArray()
        ->and(array_keys($stored))->toBe([
            'cif',
            'entry_mode',
            'stage',
            'masked_name',
            'account_count',
            'matched_account',
            'transaction_type',
            'last_activity_at',
        ])
        ->and($stored['stage'])->toBe('slip_printed')
        ->and($connector->buffer)->toContain('SLIP SETORAN');

    get(route('kiosk.receipt-generator'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('kiosk/ReceiptGenerator')
            ->where('kiosk_state.step', 'slip_printed')
            ->where('kiosk_state.entry_mode', 'account_number')
            ->where('kiosk_state.matched_account', '1001000101')
            ->etc());
});

// covers: AC-3, AC-4, AC-6
test('a withdrawal print rechecks the balance and rejects when it dropped below the reviewed amount', function () {
    travelTo(CarbonImmutable::parse('2026-12-14 10:00:00'));
    actingAsLobbyDevice();
    config()->set('bpr.kiosk.printer_ip', '192.168.10.234');

    $connector = new FakePrinterConnector;
    app()->instance(
        ReceiptPrinterInterface::class,
        new Mike42ReceiptPrinter(new FakePrinterConnectorFactory($connector), new SlipReceiptRenderer),
    );

    withSession(['kiosk.customer' => lifecycleSlipKioskSession([
        'transaction_type' => 'withdrawal',
    ])]);

    $review = previewSlipForLifecycle();

    $client = Mockery::mock(MasterDataClientInterface::class);
    $client->shouldReceive('findByCif')
        ->andReturn(new MasterDataCustomer('000101', 'Budi Santoso', [
            new MasterDataAccount(
                kdunit: '100',
                produk: 'T',
                produkLabel: 'Tabungan',
                norek: '1001000101',
                cif: '000101',
                namaCif: 'Budi Santoso',
                namaRek: 'Budi Santoso',
                namaRekening: 'Budi Santoso',
                tanggalBuka: '2020-03-15',
                saldo: '400000.00',
            ),
        ]));

    app()->instance(MasterDataClientInterface::class, $client);

    printReviewedSlip($review)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_ERROR')
        ->assertJsonPath('error.details.amount.0', 'Jumlah penarikan melebihi saldo rekening.');

    expect(TransactionLog::query()->count())->toBe(0)
        ->and($connector->buffer)->toBe('');
});
