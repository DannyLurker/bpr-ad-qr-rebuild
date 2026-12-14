<?php

namespace App\Services\Kiosk\Printing;

use App\Services\Kiosk\Printing\Contracts\PrinterConnectorFactoryInterface;
use App\Services\Kiosk\Printing\Contracts\PrinterConnectorInterface;
use App\Services\Kiosk\Printing\Data\PrinterAddress;
use App\Services\Kiosk\Printing\Data\PrinterResult;
use App\Services\Kiosk\Printing\Data\SlipDocument;
use App\Services\Kiosk\Printing\Exceptions\PrinterConnectionException;
use App\Services\Kiosk\Printing\Exceptions\PrinterWriteException;
use Mike42\Escpos\CapabilityProfile;
use Mike42\Escpos\Printer;
use Throwable;

/**
 * Mike42 ESC/POS adapter writing a slip through a TCP 9100 network connector.
 *
 * Success is reported only after every payload byte reached the socket. A
 * timeout or failure after a partial write is returned as uncertain because
 * the printer may already have produced paper.
 */
final class Mike42ReceiptPrinter implements ReceiptPrinterInterface
{
    private const DEFAULT_CAPABILITY_PROFILE = 'default';

    public function __construct(
        private readonly PrinterConnectorFactoryInterface $connectorFactory,
        private readonly SlipReceiptRenderer $renderer,
    ) {}

    public function print(PrinterAddress $address, SlipDocument $document): PrinterResult
    {
        try {
            $connector = $this->connectorFactory->connect($address);
        } catch (PrinterConnectionException $exception) {
            return $exception->timedOut
                ? PrinterResult::timeout(0)
                : PrinterResult::connectionFailed();
        } catch (Throwable) {
            return PrinterResult::connectionFailed();
        }

        $printer = null;

        try {
            $printer = new Printer($connector, CapabilityProfile::load($this->capabilityProfile()));
            $this->renderer->render($printer, $document);
            $printer->close();

            return PrinterResult::accepted($connector->bytesWritten());
        } catch (PrinterWriteException $exception) {
            $this->closeQuietly($printer, $connector);

            return $exception->timedOut
                ? PrinterResult::timeout($connector->bytesWritten())
                : PrinterResult::writeFailed($connector->bytesWritten());
        } catch (Throwable) {
            $this->closeQuietly($printer, $connector);

            return PrinterResult::writeFailed($connector->bytesWritten());
        }
    }

    private function capabilityProfile(): string
    {
        $configured = config('bpr.kiosk.printer_capability_profile');

        return is_string($configured) && trim($configured) !== ''
            ? trim($configured)
            : self::DEFAULT_CAPABILITY_PROFILE;
    }

    private function closeQuietly(?Printer $printer, PrinterConnectorInterface $connector): void
    {
        if ($printer instanceof Printer) {
            try {
                $printer->close();

                return;
            } catch (Throwable) {
                // Fall through to a direct connector close below.
            }
        }

        try {
            $connector->finalize();
        } catch (Throwable) {
            // The write already failed; a second close must not mask the result.
        }
    }
}
