<?php

use App\Enums\PrinterResultCode;
use App\Enums\TransactionType;
use App\Models\LobbyDevice;
use App\Services\Kiosk\Printing\Data\PrinterAddress;
use App\Services\Kiosk\Printing\Data\SlipDocument;
use App\Services\Kiosk\Printing\Exceptions\PrinterConnectionException;
use App\Services\Kiosk\Printing\Exceptions\PrinterNotConfiguredException;
use App\Services\Kiosk\Printing\Mike42ReceiptPrinter;
use App\Services\Kiosk\Printing\PrinterAddressResolver;
use App\Services\Kiosk\Printing\ReceiptPrinterInterface;
use App\Services\Kiosk\Printing\SlipReceiptRenderer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Printing\FakePrinterConnector;
use Tests\Support\Printing\FakePrinterConnectorFactory;

/**
 * Build one validated slip document for the printer adapter tests.
 *
 * @param  array<string, mixed>  $overrides
 */
function slipDocumentForPrinting(array $overrides = []): SlipDocument
{
    $values = array_merge([
        'ownerName' => 'Siti Aminah',
        'accountNumber' => '0012345678',
        'accountType' => 'Tabungan',
        'transactionType' => TransactionType::Deposit,
        'transactionDate' => CarbonImmutable::create(2026, 12, 14, 9, 30, 0, 'Asia/Jakarta'),
        'amount' => 12_000_000,
        'terbilang' => 'Dua belas juta rupiah',
        'phoneNumber' => '081234567890',
        'sourceOfFunds' => 'Gaji',
        'remarks' => 'Setoran tunai',
    ], $overrides);

    return new SlipDocument(...$values);
}

/**
 * Return the failure reason raised by the address resolver.
 */
function printerConfigurationFailureReason(callable $resolve): string
{
    try {
        $resolve();
    } catch (PrinterNotConfiguredException $exception) {
        return $exception->reason;
    }

    throw new RuntimeException('Expected the printer configuration to fail closed.');
}

// covers: AC-7, AC-10
test('adds a nullable printer ip column to lobby devices', function () {
    expect(Schema::hasColumns('lobby_devices', ['printer_ip']))->toBeTrue();

    $device = LobbyDevice::factory()->create();

    expect($device->printer_ip)->toBeNull();
});

// covers: AC-3, AC-6
test('requires an initiator phone number on transaction logs', function () {
    $column = collect(Schema::getColumns('transaction_logs'))
        ->firstWhere('name', 'initiator_phone_number');

    expect($column)->not->toBeNull()
        ->and($column['nullable'])->toBeFalse();
});

// covers: AC-7
test('formats an IPv6 printer address for the TCP socket', function () {
    expect((new PrinterAddress('192.168.10.234'))->socketHost())->toBe('192.168.10.234')
        ->and((new PrinterAddress('2001:db8::10'))->socketHost())->toBe('[2001:db8::10]');
});

// covers: AC-7
test('resolves a valid device printer override before the configured fallback', function () {
    config()->set('bpr.kiosk.printer_ip', '192.168.10.234');
    $device = LobbyDevice::factory()->withPrinterIp('10.10.10.15')->create();

    $address = app(PrinterAddressResolver::class)->resolve($device);

    expect($address->ip)->toBe('10.10.10.15')
        ->and(PrinterAddress::PORT)->toBe(9100);
});

// covers: AC-7
test('falls back to the configured printer address when the device has no override', function () {
    config()->set('bpr.kiosk.printer_ip', ' 192.168.10.234 ');
    $device = LobbyDevice::factory()->create();

    $address = app(PrinterAddressResolver::class)->resolve($device);

    expect($address->ip)->toBe('192.168.10.234')
        ->and(PrinterAddress::PORT)->toBe(9100);
});

// covers: AC-7
test('fails closed when the device printer override is not a valid IP address', function () {
    config()->set('bpr.kiosk.printer_ip', '192.168.10.234');
    $device = LobbyDevice::factory()->withPrinterIp('printer-lobi')->create();

    $reason = printerConfigurationFailureReason(
        fn () => app(PrinterAddressResolver::class)->resolve($device),
    );

    expect($reason)->toBe(PrinterNotConfiguredException::REASON_DEVICE_INVALID);
});

// covers: AC-7
test('fails closed when the configured printer address is missing', function () {
    config()->set('bpr.kiosk.printer_ip', null);

    $reason = printerConfigurationFailureReason(
        fn () => app(PrinterAddressResolver::class)->resolve(null),
    );

    expect($reason)->toBe(PrinterNotConfiguredException::REASON_CONFIG_MISSING);
});

// covers: AC-7
test('fails closed when the configured printer address is invalid', function () {
    config()->set('bpr.kiosk.printer_ip', '192.168.10');

    $reason = printerConfigurationFailureReason(
        fn () => app(PrinterAddressResolver::class)->resolve(null),
    );

    expect($reason)->toBe(PrinterNotConfiguredException::REASON_CONFIG_INVALID);
});

// covers: AC-7
test('binds the Mike42 printer adapter behind the receipt printer interface', function () {
    expect(app(ReceiptPrinterInterface::class))->toBeInstanceOf(Mike42ReceiptPrinter::class);
});

// covers: AC-7, AC-8
test('writes the complete slip payload and reports a socket acceptance', function () {
    $connector = new FakePrinterConnector;
    $printer = new Mike42ReceiptPrinter(
        new FakePrinterConnectorFactory($connector),
        new SlipReceiptRenderer,
    );

    $result = $printer->print(new PrinterAddress('192.168.10.234'), slipDocumentForPrinting());

    expect($result->code)->toBe(PrinterResultCode::WriteAccepted)
        ->and($result->isAccepted())->toBeTrue()
        ->and($result->uncertain)->toBeFalse()
        ->and($result->bytesWritten)->toBeGreaterThan(0)
        ->and($connector->finalized)->toBeTrue()
        ->and($connector->buffer)->toContain('SLIP SETORAN')
        ->and($connector->buffer)->toContain('Tanggal')
        ->and($connector->buffer)->toContain(': 14 Desember 2026')
        ->and($connector->buffer)->toContain('Nama Pemilik Rekening')
        ->and($connector->buffer)->toContain(': SITI AMINAH')
        ->and($connector->buffer)->toContain('Nomor Rekening')
        ->and($connector->buffer)->toContain(': 0012345678')
        ->and($connector->buffer)->toContain(': Tabungan')
        ->and($connector->buffer)->toContain('Jumlah Setoran')
        ->and($connector->buffer)->toContain(': Rp 12.000.000')
        ->and($connector->buffer)->toContain(': Dua Belas Juta Rupiah')
        ->and($connector->buffer)->toContain('Nomor Telepon Penyetor')
        ->and($connector->buffer)->toContain(': 081234567890')
        ->and($connector->buffer)->toContain('Sumber Dana')
        ->and($connector->buffer)->toContain(': Gaji')
        ->and($connector->buffer)->toContain(': Setoran tunai')
        ->and($connector->buffer)->toContain('+---------------+---------------+--------------+')
        ->and($connector->buffer)->toContain('Penyetor')
        ->and($connector->buffer)->toContain('Teller')
        ->and($connector->buffer)->toContain('Supervisor');
});

// covers: AC-5, AC-7
test('feeds five lines and cuts the paper after the signature table', function () {
    $connector = new FakePrinterConnector;
    $printer = new Mike42ReceiptPrinter(
        new FakePrinterConnectorFactory($connector),
        new SlipReceiptRenderer,
    );

    $printer->print(new PrinterAddress('192.168.10.234'), slipDocumentForPrinting());

    // ESC d 5 feeds five lines, then GS V A 3 is the full cut command.
    expect($connector->buffer)->toEndWith("\x1bd\x05\x1dVA\x03");
});

// covers: AC-7
test('prints the withdrawal label for a withdrawal slip', function () {
    $connector = new FakePrinterConnector;
    $printer = new Mike42ReceiptPrinter(
        new FakePrinterConnectorFactory($connector),
        new SlipReceiptRenderer,
    );

    $result = $printer->print(
        new PrinterAddress('192.168.10.234'),
        slipDocumentForPrinting(['transactionType' => TransactionType::Withdrawal]),
    );

    expect($result->isAccepted())->toBeTrue()
        ->and($connector->buffer)->toContain('SLIP PENARIKAN')
        ->and($connector->buffer)->toContain('Jumlah Penarikan')
        ->and($connector->buffer)->toContain('Nomor Telepon')
        ->and($connector->buffer)->not->toContain('Nomor Telepon Penyetor')
        ->and($connector->buffer)->not->toContain('Sumber Dana')
        ->and($connector->buffer)->toContain('Penarik');
});

// covers: AC-5, AC-7
test('omits optional slip fields when the customer left them empty but always prints the required phone', function () {
    $connector = new FakePrinterConnector;
    $printer = new Mike42ReceiptPrinter(
        new FakePrinterConnectorFactory($connector),
        new SlipReceiptRenderer,
    );

    $printer->print(
        new PrinterAddress('192.168.10.234'),
        slipDocumentForPrinting([
            'sourceOfFunds' => null,
            'remarks' => null,
        ]),
    );

    expect($connector->buffer)->toContain('Nomor Telepon Penyetor')
        ->and($connector->buffer)->toContain(': 081234567890')
        ->and($connector->buffer)->not->toContain('Sumber Dana')
        ->and($connector->buffer)->not->toContain('Keterangan');
});

// covers: AC-7
test('uses the configured capability profile and fails the write when the profile does not exist', function () {
    config()->set('bpr.kiosk.printer_capability_profile', 'profile-yang-tidak-ada');
    $connector = new FakePrinterConnector;
    $printer = new Mike42ReceiptPrinter(
        new FakePrinterConnectorFactory($connector),
        new SlipReceiptRenderer,
    );

    $result = $printer->print(new PrinterAddress('192.168.10.234'), slipDocumentForPrinting());

    expect($result->code)->toBe(PrinterResultCode::WriteFailed)
        ->and($result->uncertain)->toBeFalse()
        ->and($result->bytesWritten)->toBe(0)
        ->and($connector->buffer)->toBe('');
});

// covers: AC-3, AC-10
test('the phone required migration removes null and empty phone rows on a populated nullable database', function () {
    Schema::drop('transaction_logs');
    Schema::create('transaction_logs', function ($table) {
        $table->id();
        $table->string('initiator_phone_number', 50)->nullable();
    });

    DB::table('transaction_logs')->insert([
        ['id' => 1, 'initiator_phone_number' => null],
        ['id' => 2, 'initiator_phone_number' => '081234567890'],
        ['id' => 3, 'initiator_phone_number' => ''],
    ]);
    DB::table('activity_logs')->insert([
        'action' => 'kiosk.slip_print_accepted',
        'target_type' => 'transaction_log',
        'target_id' => '1',
    ]);

    $migration = require database_path('migrations/2026_12_14_183830_make_initiator_phone_number_required_on_transaction_logs_table.php');
    $migration->up();

    $column = collect(Schema::getColumns('transaction_logs'))
        ->firstWhere('name', 'initiator_phone_number');

    expect($column['nullable'])->toBeFalse()
        ->and(DB::table('transaction_logs')->pluck('id')->all())->toBe([2])
        ->and(DB::table('transaction_logs')->value('initiator_phone_number'))->toBe('081234567890')
        ->and(DB::table('activity_logs')->where('target_id', '1')->exists())->toBeFalse();
});

// covers: AC-8
test('reports a connection failure without writing any payload', function () {
    $printer = new Mike42ReceiptPrinter(
        new FakePrinterConnectorFactory(exception: new PrinterConnectionException(false)),
        new SlipReceiptRenderer,
    );

    $result = $printer->print(new PrinterAddress('192.168.10.234'), slipDocumentForPrinting());

    expect($result->code)->toBe(PrinterResultCode::ConnectionFailed)
        ->and($result->uncertain)->toBeFalse()
        ->and($result->bytesWritten)->toBe(0);
});

// covers: AC-8
test('reports a connection timeout without writing any payload', function () {
    $printer = new Mike42ReceiptPrinter(
        new FakePrinterConnectorFactory(exception: new PrinterConnectionException(true)),
        new SlipReceiptRenderer,
    );

    $result = $printer->print(new PrinterAddress('192.168.10.234'), slipDocumentForPrinting());

    expect($result->code)->toBe(PrinterResultCode::Timeout)
        ->and($result->uncertain)->toBeFalse()
        ->and($result->bytesWritten)->toBe(0);
});

// covers: AC-8
test('reports a write failure after partial output as uncertain', function () {
    $connector = new FakePrinterConnector(failAfterWrites: 2);
    $printer = new Mike42ReceiptPrinter(
        new FakePrinterConnectorFactory($connector),
        new SlipReceiptRenderer,
    );

    $result = $printer->print(new PrinterAddress('192.168.10.234'), slipDocumentForPrinting());

    expect($result->code)->toBe(PrinterResultCode::WriteFailed)
        ->and($result->uncertain)->toBeTrue()
        ->and($result->bytesWritten)->toBeGreaterThan(0)
        ->and($result->bytesWritten)->toBe(strlen($connector->buffer));
});

// covers: AC-8
test('reports a write timeout after partial output as uncertain', function () {
    $connector = new FakePrinterConnector(failAfterWrites: 2, timedOut: true);
    $printer = new Mike42ReceiptPrinter(
        new FakePrinterConnectorFactory($connector),
        new SlipReceiptRenderer,
    );

    $result = $printer->print(new PrinterAddress('192.168.10.234'), slipDocumentForPrinting());

    expect($result->code)->toBe(PrinterResultCode::Timeout)
        ->and($result->uncertain)->toBeTrue()
        ->and($result->bytesWritten)->toBeGreaterThan(0);
});
