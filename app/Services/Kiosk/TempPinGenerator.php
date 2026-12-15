<?php

namespace App\Services\Kiosk;

/**
 * Derives the first use temporary PIN from the canonical customer CIF.
 *
 * A CIF is exactly six digits, so the temporary PIN is the CIF itself.
 * Any other value produces no PIN.
 */
final class TempPinGenerator
{
    public const PIN_LENGTH = 6;

    public function generate(string $cif): ?string
    {
        if (preg_match('/^\d{6}$/', $cif) !== 1) {
            return null;
        }

        return $cif;
    }
}
