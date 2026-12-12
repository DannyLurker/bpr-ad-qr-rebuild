<?php

namespace App\Exceptions;

use DomainException;

/**
 * The customer PIN row cannot be used for the PIN gate.
 *
 * The QR path fails closed with a 409 conflict, while the deposit only account
 * path ignores this and continues without the PIN.
 */
final class CustomerPinUnavailableException extends DomainException
{
    public const MESSAGE = 'PIN nasabah belum dapat digunakan. Silakan hubungi petugas.';

    public function __construct()
    {
        parent::__construct(self::MESSAGE);
    }
}
