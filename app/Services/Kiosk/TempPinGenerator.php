<?php

namespace App\Services\Kiosk;

/**
 * Derives the first use temporary PIN from the canonical customer CIF.
 *
 * The PIN is the last six CIF digits, with every non digit stripped and the
 * result left padded with zeros. A CIF with no digits produces no PIN.
 */
final class TempPinGenerator
{
    public const PIN_LENGTH = 6;

    public function generate(string $cif): ?string
    {
        $digits = preg_replace('/\D/', '', $cif);

        if (! is_string($digits) || $digits === '') {
            return null;
        }

        return str_pad(
            substr($digits, -self::PIN_LENGTH),
            self::PIN_LENGTH,
            '0',
            STR_PAD_LEFT,
        );
    }
}
