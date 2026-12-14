<?php

namespace App\Services\Kiosk\Printing;

use App\Services\Kiosk\Printing\Contracts\PrinterConnectorFactoryInterface;
use App\Services\Kiosk\Printing\Contracts\PrinterConnectorInterface;
use App\Services\Kiosk\Printing\Data\PrinterAddress;
use App\Services\Kiosk\Printing\Exceptions\PrinterConnectionException;
use Throwable;

/**
 * Opens the Mike42 network connector over the fixed LAN printer port.
 */
final class NetworkPrinterConnectorFactory implements PrinterConnectorFactoryInterface
{
    public function connect(PrinterAddress $address): PrinterConnectorInterface
    {
        $startedAt = microtime(true);

        try {
            return new CheckedNetworkPrintConnector($address);
        } catch (PrinterConnectionException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new PrinterConnectionException(
                $this->timedOut($exception, microtime(true) - $startedAt),
                $exception,
            );
        }
    }

    private function timedOut(Throwable $exception, float $elapsedSeconds): bool
    {
        $message = strtolower($exception->getMessage());

        if (str_contains($message, 'timed out') || str_contains($message, 'timeout')) {
            return true;
        }

        return $elapsedSeconds >= PrinterAddress::CONNECT_TIMEOUT_SECONDS - 0.5;
    }
}
