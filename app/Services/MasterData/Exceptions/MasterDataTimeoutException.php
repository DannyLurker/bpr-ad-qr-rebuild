<?php

namespace App\Services\MasterData\Exceptions;

/**
 * Raised when the upstream bank master API times out (HTTP 504).
 */
final class MasterDataTimeoutException extends MasterDataException
{
    protected static function statusCode(): int
    {
        return 504;
    }
}
