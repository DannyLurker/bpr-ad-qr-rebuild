<?php

namespace App\Services\Qr\Data;

final readonly class QrTokenResult
{
    public function __construct(
        public bool $created,
        public string $code,
        public string $cif,
        public string $qrPayload,
        public string $qrPngDataUrl,
        public string $createdAt,
    ) {}
}
