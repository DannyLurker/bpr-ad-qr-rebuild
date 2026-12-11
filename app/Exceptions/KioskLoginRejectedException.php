<?php

declare(strict_types=1);

namespace App\Exceptions;

use DomainException;

final class KioskLoginRejectedException extends DomainException
{
    public function __construct(
        string $message,
        public readonly string $reason,
    ) {
        parent::__construct($message);
    }

    public static function deviceInactive(): self
    {
        return new self(
            message: 'Perangkat kios tidak terdaftar atau tidak aktif.',
            reason: 'device_inactive',
        );
    }

    public static function deviceLocked(): self
    {
        return new self(
            message: 'Perangkat kios sedang digunakan pada sesi lain.',
            reason: 'device_locked',
        );
    }
}
