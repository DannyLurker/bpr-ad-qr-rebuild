<?php

namespace App\Services\Kiosk\Printing\Data;

use App\Enums\PrinterResultCode;

/**
 * The outcome of one synchronous ESC/POS socket write.
 *
 * A timeout or write failure after at least one byte is uncertain because the
 * printer may already have produced paper from a partial payload.
 */
final readonly class PrinterResult
{
    private function __construct(
        public PrinterResultCode $code,
        public bool $uncertain,
        public int $bytesWritten,
    ) {}

    public static function accepted(int $bytesWritten): self
    {
        return new self(PrinterResultCode::WriteAccepted, false, $bytesWritten);
    }

    public static function connectionFailed(): self
    {
        return new self(PrinterResultCode::ConnectionFailed, false, 0);
    }

    public static function writeFailed(int $bytesWritten): self
    {
        return new self(PrinterResultCode::WriteFailed, $bytesWritten > 0, $bytesWritten);
    }

    public static function timeout(int $bytesWritten): self
    {
        return new self(PrinterResultCode::Timeout, $bytesWritten > 0, $bytesWritten);
    }

    public function isAccepted(): bool
    {
        return $this->code->isAccepted();
    }
}
