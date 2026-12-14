<?php

namespace Tests\Support\Printing;

use App\Services\Kiosk\Printing\Contracts\PrinterConnectorInterface;
use App\Services\Kiosk\Printing\Exceptions\PrinterWriteException;

/**
 * Records the ESC/POS bytes a test printer would have received.
 */
final class FakePrinterConnector implements PrinterConnectorInterface
{
    public string $buffer = '';

    public int $writeCount = 0;

    public bool $finalized = false;

    public function __construct(
        private readonly ?int $failAfterWrites = null,
        private readonly bool $timedOut = false,
    ) {}

    public function write(string $data): void
    {
        if ($this->failAfterWrites !== null && $this->writeCount >= $this->failAfterWrites) {
            throw new PrinterWriteException($this->timedOut);
        }

        $this->buffer .= $data;
        $this->writeCount++;
    }

    public function read(int $len): bool|string
    {
        return false;
    }

    public function finalize(): void
    {
        $this->finalized = true;
    }

    public function __destruct() {}

    public function bytesWritten(): int
    {
        return strlen($this->buffer);
    }
}
