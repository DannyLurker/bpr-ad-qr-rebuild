<?php

namespace App\Services\MasterData\Support;

/**
 * Single source for master data base URL normalization, validation,
 * the production HTTPS rule, and host display derivation (spec 0017).
 */
final class MasterDataBaseUrl
{
    public static function normalized(mixed $value): string
    {
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return '';
        }

        return trim((string) $value);
    }

    public static function isValid(string $baseUrl): bool
    {
        $scheme = parse_url($baseUrl, PHP_URL_SCHEME);

        return filter_var($baseUrl, FILTER_VALIDATE_URL) !== false
            && is_string($scheme)
            && in_array(strtolower($scheme), ['http', 'https'], true);
    }

    public static function isRejectedInProduction(string $baseUrl): bool
    {
        $scheme = parse_url($baseUrl, PHP_URL_SCHEME);

        return app()->isProduction()
            && (! is_string($scheme) || strtolower($scheme) !== 'https');
    }

    public static function hostDisplay(mixed $value): ?string
    {
        $baseUrl = self::normalized($value);

        if ($baseUrl === '' || ! self::isValid($baseUrl)) {
            return null;
        }

        $parts = parse_url($baseUrl);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return strtolower($parts['scheme']).'://'.$parts['host'].$port;
    }
}
