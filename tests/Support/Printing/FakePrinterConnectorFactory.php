<?php

namespace Tests\Support\Printing;

use App\Services\Kiosk\Printing\Contracts\PrinterConnectorFactoryInterface;
use App\Services\Kiosk\Printing\Contracts\PrinterConnectorInterface;
use App\Services\Kiosk\Printing\Data\PrinterAddress;
use App\Services\Kiosk\Printing\Exceptions\PrinterConnectionException;

/**
 * Supplies a fake connector or a chosen connection failure without a socket.
 */
final class FakePrinterConnectorFactory implements PrinterConnectorFactoryInterface
{
    public function __construct(
        public ?PrinterConnectorInterface $connector = null,
        public ?PrinterConnectionException $exception = null,
    ) {}

    public function connect(PrinterAddress $address): PrinterConnectorInterface
    {
        if ($this->exception instanceof PrinterConnectionException) {
            throw $this->exception;
        }

        if (! $this->connector instanceof PrinterConnectorInterface) {
            throw new PrinterConnectionException(false);
        }

        return $this->connector;
    }
}
