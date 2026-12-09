<?php

final class QrPayloadBuilder
{
    public function build(string $token): string
    {
        $baseUrl = rtrim(config('app.url', 'http://127.0.0.1:8000'), '/');

        return $baseUrl . '/receipt-generator?token=' . $token;
    }
}
