<?php

namespace App\Services\Qr;

use InvalidArgumentException;

class QrPayloadBuilder
{
    /**
     * Build the public QR payload from the configured application URL and token code.
     */
    public function build(string $code): string
    {
        $this->assertValidBaseUrl();

        return rtrim((string) config('app.url'), '/').'/q/'.$code;
    }

    /**
     * Fail fast when the configured application URL cannot build payloads.
     */
    public function assertValidBaseUrl(): void
    {
        $baseUrl = config('app.url');

        if (! is_string($baseUrl) || ! $this->isAbsoluteHttpUrl($baseUrl)) {
            throw new InvalidArgumentException(
                'APP_URL must be a non empty absolute HTTP or HTTPS URL.'
            );
        }
    }

    private function isAbsoluteHttpUrl(string $url): bool
    {
        if (trim($url) === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);

        return is_string($scheme)
            && in_array(strtolower($scheme), ['http', 'https'], true);
    }
}
