<?php

use App\Enums\KioskCustomerStage;
use App\Enums\KioskEntryMode;
use App\Enums\TransactionType;
use App\Models\ActivityLog;
use App\Models\TransactionLog;
use App\Services\Kiosk\Data\KioskCustomerState;
use App\Services\Kiosk\Printing\Exceptions\PrinterConnectionException;
use App\Services\Kiosk\Printing\Mike42ReceiptPrinter;
use App\Services\Kiosk\Printing\ReceiptPrinterInterface;
use App\Services\Kiosk\Printing\SlipReceiptRenderer;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Tests\Support\Printing\FakePrinterConnector;
use Tests\Support\Printing\FakePrinterConnectorFactory;

use function Pest\Laravel\postJson;
use function Pest\Laravel\travelTo;
use function Pest\Laravel\withSession;

/**
 * @return array{review: array<string, mixed>, secrets: list<string>}
 */
function auditSuitePreviewAndSecrets(): array
{
    $response = postJson(route('bff.kiosk.slips.preview'), [
        'account_number' => '1001000101',
        'amount' => 500000,
        'initiator_phone_number' => '081234567890',
        'source_of_funds' => 'Gaji bulanan',
        'remarks' => 'Setoran gaji',
    ])->assertOk();

    /** @var array<string, mixed> $review */
    $review = $response->json('data');

    return [
        'review' => $review,
        'secrets' => [
            'Budi Santoso',
            'BUDI SANTOSO',
            '081234567890',
            'Gaji bulanan',
            'Setoran gaji',
            '000101',
            '1001000101',
            '500000',
            (string) $review['preview_token'],
            (string) $review['idempotency_key'],
        ],
    ];
}

/**
 * @param  array<string, mixed>  $review
 */
function auditSuitePrint(array $review): TestResponse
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

/**
 * @param  list<string>  $secrets
 */
function expectActivityMetadataIsMinimal(array $secrets): void
{
    $activities = ActivityLog::query()->orderBy('id')->get();

    expect($activities)->not->toBeEmpty();

    foreach ($activities as $activity) {
        $serialized = (string) json_encode($activity->metadata);

        expect(array_keys($activity->metadata))
            ->toContain('request_id')
            ->toContain('printer_result')
            ->not->toContain('amount')
            ->not->toContain('cif')
            ->not->toContain('account_number');

        foreach ($secrets as $secret) {
            expect($serialized)->not->toContain($secret);
        }
    }
}

function auditSuiteSession(): array
{
    return [
        'cif' => '000101',
        'entry_mode' => 'qr',
        'stage' => 'transaction_selected',
        'masked_name' => 'Bu* Sa*',
        'account_count' => 1,
        'matched_account' => null,
        'transaction_type' => 'deposit',
        'last_activity_at' => now()->getTimestamp(),
    ];
}

// covers: AC-10
test('successful slip print audit rows carry attribution without customer data', function () {
    travelTo(CarbonImmutable::parse('2026-12-14 10:00:00'));
    $user = actingAsLobbyDevice();
    config()->set('bpr.kiosk.printer_ip', '192.168.10.234');
    app()->instance(
        ReceiptPrinterInterface::class,
        new Mike42ReceiptPrinter(new FakePrinterConnectorFactory(new FakePrinterConnector), new SlipReceiptRenderer),
    );
    withSession(['kiosk.customer' => auditSuiteSession()]);

    ['review' => $review, 'secrets' => $secrets] = auditSuitePreviewAndSecrets();

    auditSuitePrint($review)->assertOk();

    $transaction = TransactionLog::query()->firstOrFail();
    $device = $user->lobbyDevice()->firstOrFail();

    // The transaction row is the one place the bank sourced slip details live.
    expect($transaction->account_owner_name)->toBe('Budi Santoso')
        ->and($transaction->initiator_phone_number)->toBe('081234567890')
        ->and($transaction->cif)->toBe('000101')
        ->and($transaction->account_number)->toBe('1001000101');

    expectActivityMetadataIsMinimal($secrets);

    foreach (ActivityLog::query()->get() as $activity) {
        expect($activity->actor_user_id)->toBe($user->getKey())
            ->and($activity->lobby_device_id)->toBe($device->getKey())
            ->and($activity->target_type)->toBe('transaction_log')
            ->and($activity->target_id)->toBe((string) $transaction->getKey());
    }
});

// covers: AC-10
test('failed slip print audit rows keep the minimal metadata contract', function () {
    travelTo(CarbonImmutable::parse('2026-12-14 10:00:00'));
    actingAsLobbyDevice();
    config()->set('bpr.kiosk.printer_ip', '192.168.10.234');
    app()->instance(
        ReceiptPrinterInterface::class,
        new Mike42ReceiptPrinter(
            new FakePrinterConnectorFactory(new FakePrinterConnector, new PrinterConnectionException(false)),
            new SlipReceiptRenderer,
        ),
    );
    withSession(['kiosk.customer' => auditSuiteSession()]);

    ['review' => $review, 'secrets' => $secrets] = auditSuitePreviewAndSecrets();

    auditSuitePrint($review)->assertStatus(502);

    expect(TransactionLog::query()->count())->toBe(0);

    expectActivityMetadataIsMinimal($secrets);

    $failed = ActivityLog::query()->where('action', 'kiosk.slip_print_failed')->firstOrFail();

    expect(array_keys($failed->metadata))->toBe(['request_id', 'printer_result']);
});

// covers: AC-10
test('the customer session payload never stores slip fields after preview or print', function () {
    travelTo(CarbonImmutable::parse('2026-12-14 10:00:00'));
    actingAsLobbyDevice();
    config()->set('bpr.kiosk.printer_ip', '192.168.10.234');
    app()->instance(
        ReceiptPrinterInterface::class,
        new Mike42ReceiptPrinter(new FakePrinterConnectorFactory(new FakePrinterConnector), new SlipReceiptRenderer),
    );
    withSession(['kiosk.customer' => auditSuiteSession()]);

    ['review' => $review, 'secrets' => $secrets] = auditSuitePreviewAndSecrets();

    $expectedKeys = (new KioskCustomerState(
        cif: '000101',
        entryMode: KioskEntryMode::Qr,
        stage: KioskCustomerStage::TransactionSelected,
        maskedName: null,
        accountCount: null,
        matchedAccount: null,
        transactionType: TransactionType::Deposit,
        lastActivityAt: now()->getTimestamp(),
    ))->toArray();

    expect(array_keys(session('kiosk.customer')))->toBe(array_keys($expectedKeys));

    auditSuitePrint($review)->assertOk();

    $serializedSession = (string) json_encode(session('kiosk.customer'));

    expect(array_keys(session('kiosk.customer')))->toBe(array_keys($expectedKeys));

    // The session legitimately holds the CIF; every slip field stays out.
    foreach (array_diff($secrets, ['000101']) as $secret) {
        expect($serializedSession)->not->toContain($secret);
    }
});
