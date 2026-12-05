<?php

namespace App\Services\MasterData\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Base HTTP exception for master data bridge failures.
 *
 * Always passes an empty message ('') to HttpException so ApiExceptionRenderer
 * emits fixed Indonesian defaults without leaking upstream hostnames or secrets.
 */
abstract class MasterDataException extends HttpException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct(static::statusCode(), '', $previous);
    }

    abstract protected static function statusCode(): int;
}
