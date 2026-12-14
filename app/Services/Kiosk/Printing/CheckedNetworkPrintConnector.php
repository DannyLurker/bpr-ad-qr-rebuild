<?php

namespace App\Services\Kiosk\Printing;

use App\Services\Kiosk\Printing\Contracts\PrinterConnectorInterface;
use App\Services\Kiosk\Printing\Data\PrinterAddress;
use App\Services\Kiosk\Printing\Exceptions\PrinterConnectionException;
use App\Services\Kiosk\Printing\Exceptions\PrinterWriteException;
use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;

/**
 * Mike42 TCP connector that proves the complete payload reached the socket.
 *
 * The library connector ignores partial writes, so this subclass writes in a
 * loop, counts accepted bytes, and raises a typed result when a write fails or
 * the stream times out.
 */
final class CheckedNetworkPrintConnector extends NetworkPrintConnector implements PrinterConnectorInterface
{
    private int $bytesWritten = 0;

    public function __construct(PrinterAddress $address)
    {
        parent::__construct($address->socketHost(), PrinterAddress::PORT, PrinterAddress::CONNECT_TIMEOUT_SECONDS);

        if (! is_resource($this->fp)) {
            throw new PrinterConnectionException(false);
        }

        @stream_set_timeout($this->fp, PrinterAddress::CONNECT_TIMEOUT_SECONDS);
    }

    public function write(string $data): void
    {
        if (! is_resource($this->fp)) {
            throw new PrinterWriteException(false);
        }

        $length = strlen($data);
        $offset = 0;

        while ($offset < $length) {
            $written = @fwrite($this->fp, substr($data, $offset));

            if ($written === false || $written === 0) {
                throw new PrinterWriteException($this->hasTimedOut());
            }

            $offset += $written;
            $this->bytesWritten += $written;
        }
    }

    public function bytesWritten(): int
    {
        return $this->bytesWritten;
    }

    private function hasTimedOut(): bool
    {
        if (! is_resource($this->fp)) {
            return false;
        }

        $metadata = stream_get_meta_data($this->fp);

        return $metadata['timed_out'];
    }
}
