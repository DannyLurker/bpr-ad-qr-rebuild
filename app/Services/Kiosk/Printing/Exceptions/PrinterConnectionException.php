<?php

namespace App\Services\Kiosk\Printing\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Raised when the printer socket cannot be opened.
 */
final class PrinterConnectionException extends RuntimeException
{
    public function __construct(
        public readonly bool $timedOut,
        ?Throwable $previous = null,
    ) {
        parent::__construct('The printer connection could not be opened.', 0, $previous);
    }
}
