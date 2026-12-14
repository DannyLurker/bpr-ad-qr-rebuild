<?php

namespace App\Services\Kiosk\Printing\Contracts;

use App\Services\Kiosk\Printing\Data\PrinterAddress;
use App\Services\Kiosk\Printing\Exceptions\PrinterConnectionException;

/**
 * Opens the network connection used by the ESC/POS printer adapter.
 */
interface PrinterConnectorFactoryInterface
{
    /**
     * @throws PrinterConnectionException
     */
    public function connect(PrinterAddress $address): PrinterConnectorInterface;
}
