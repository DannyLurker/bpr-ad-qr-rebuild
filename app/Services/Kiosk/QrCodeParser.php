<?php

namespace App\Services\Kiosk;

use Illuminate\Validation\ValidationException;

/**
 * Normalizes a scanned or manually typed QR value into a Crockford base32 token code.
 *
 * The parser never navigates to or fetches a scanned URL. It keeps only the last
 * non-empty path segment, uppercases it, and verifies the token alphabet.
 */
final class QrCodeParser
{
    public const MAX_LENGTH = 512;

    public const CODE_PATTERN = '/^[0-9A-HJKMNP-TV-Z]{12}$/';

    /**
     * Parse a QR value, returning the canonical token code or null when it fails the pattern.
     *
     * @throws ValidationException when the value is missing, is not a string, or is too long
     */
    public function parse(mixed $value): ?string
    {
        if ($value === null) {
            throw ValidationException::withMessages([
                'value' => ['Kode QR wajib diisi.'],
            ]);
        }

        if (! is_string($value)) {
            throw ValidationException::withMessages([
                'value' => ['Kode QR harus berupa teks.'],
            ]);
        }

        if (mb_strlen($value) > self::MAX_LENGTH) {
            throw ValidationException::withMessages([
                'value' => ['Kode QR terlalu panjang.'],
            ]);
        }

        $trimmed = trim($value);
        $path = parse_url($trimmed, PHP_URL_PATH);
        $candidate = is_string($path) ? $path : $trimmed;

        $segments = array_values(array_filter(
            explode('/', $candidate),
            static fn (string $segment): bool => $segment !== '',
        ));

        $code = strtoupper((string) end($segments));

        return preg_match(self::CODE_PATTERN, $code) === 1 ? $code : null;
    }
}
