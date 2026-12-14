<?php

namespace App\Services\Kiosk\Printing\Contracts;

use Mike42\Escpos\PrintConnectors\PrintConnector;

/**
 * A Mike42 print connector that also reports how many bytes reached the socket.
 */
interface PrinterConnectorInterface extends PrintConnector
{
    /**
     * Count the bytes accepted by the socket during this connection.
     */
    public function bytesWritten(): int;
}
