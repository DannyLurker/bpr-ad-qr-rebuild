<?php

namespace App\Services\Qr\Data;

final readonly class BulkQrPdfResult
{
    public function __construct(
        public string $pdfBinary,
        public int $totalCount,
        public int $createdCount,
        public int $reusedCount,
    ) {}
}
