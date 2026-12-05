<?php

namespace App\Services\MasterData\Exceptions;

/**
 * Raised when a customer or account cannot be found on the master data source (HTTP 404).
 */
final class MasterDataNotFoundException extends MasterDataException
{
    protected static function statusCode(): int
    {
        return 404;
    }
}
