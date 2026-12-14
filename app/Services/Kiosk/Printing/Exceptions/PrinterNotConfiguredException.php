<?php

namespace App\Services\Kiosk\Printing\Exceptions;

use RuntimeException;

/**
 * Raised when no valid thermal printer address can be resolved.
 *
 * The reason is a minimal operator code and never includes the configured
 * address, so it is safe to log.
 */
final class PrinterNotConfiguredException extends RuntimeException
{
    public const REASON_CONFIG_MISSING = 'config_missing';

    public const REASON_CONFIG_INVALID = 'config_invalid';

    public const REASON_DEVICE_INVALID = 'device_invalid';

    public function __construct(public readonly string $reason)
    {
        parent::__construct('The thermal printer address is not configured.');
    }
}
