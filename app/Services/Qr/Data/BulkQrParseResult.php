<?php

namespace App\Services\Qr\Data;

/**
 * @phpstan-type BulkQrValidationRow array{line_number: int, value: string, status: string, reason: string|null}
 */
final readonly class BulkQrParseResult
{
    /**
     * @param  list<string>  $validCifs
     * @param  list<array{line_number: int, value: string, status: string, reason: string|null}>  $results
     */
    public function __construct(
        public int $totalLines,
        public int $validCount,
        public int $invalidCount,
        public int $duplicateCount,
        public array $validCifs,
        public array $results,
    ) {}
}
