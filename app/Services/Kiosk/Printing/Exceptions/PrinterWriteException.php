<?php

namespace App\Services\Kiosk\Printing\Exceptions;

use RuntimeException;

/**
 * Raised when the printer socket rejects or times out during a write.
 */
final class PrinterWriteException extends RuntimeException
{
    public function __construct(public readonly bool $timedOut)
    {
        parent::__construct('The printer payload could not be written.');
    }
}
