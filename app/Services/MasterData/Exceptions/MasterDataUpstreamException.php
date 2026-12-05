<?php

namespace App\Services\MasterData\Exceptions;

/**
 * Raised on upstream connectivity, protocol, configuration, or payload failures (HTTP 502).
 */
final class MasterDataUpstreamException extends MasterDataException
{
    protected static function statusCode(): int
    {
        return 502;
    }
}
