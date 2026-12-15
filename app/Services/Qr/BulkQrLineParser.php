<?php

namespace App\Services\Qr;

use App\Services\Qr\Data\BulkQrParseResult;
use Illuminate\Validation\ValidationException;

/**
 * Parse a plain text CIF list with one customer number per line.
 *
 * Validation checks the six digit format only. It never writes tokens and
 * never calls the bank master data service, so staff can prepare sheets
 * while the bank server is offline.
 */
final class BulkQrLineParser
{
    public const MAX_NON_BLANK_LINES = 1000;

    public const MAX_UNIQUE_VALID_CIFS = 200;

    public const CIF_PATTERN = '/^\d{6}$/';

    public const INVALID_REASON = 'Harus tepat 6 digit angka.';

    private const TRIM_PATTERN = '/^[\x09\x0A\x0B\x0C\x0D\x20\x{00A0}\x{200B}\x{FEFF}]+|[\x09\x0A\x0B\x0C\x0D\x20\x{00A0}\x{200B}\x{FEFF}]+$/u';

    /**
     * Parse uploaded text into deduplicated valid CIFs and display rows.
     *
     * @throws ValidationException when the file has no data lines, exceeds
     *                             1.000 non blank lines, or exceeds 200 unique valid CIFs
     */
    public function parse(string $content): BulkQrParseResult
    {
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }

        $lines = preg_split('/\r\n|\n|\r/', $content);

        if ($lines === false) {
            $lines = [];
        }

        $nonBlankCount = 0;
        $duplicateCount = 0;
        /** @var array<string, true> $seen */
        $seen = [];
        /** @var list<string> $validCifs */
        $validCifs = [];
        /** @var list<array{line_number: int, value: string, status: string, reason: string|null}> $validRows */
        $validRows = [];
        /** @var list<array{line_number: int, value: string, status: string, reason: string|null}> $invalidRows */
        $invalidRows = [];

        foreach ($lines as $index => $rawLine) {
            $lineNumber = $index + 1;
            $trimmed = $this->trimLine($rawLine);

            if ($trimmed === '') {
                continue;
            }

            $nonBlankCount++;

            if ($nonBlankCount > self::MAX_NON_BLANK_LINES) {
                throw ValidationException::withMessages([
                    'file' => ['Maksimal 1.000 baris data per unggahan.'],
                ]);
            }

            if (preg_match(self::CIF_PATTERN, $trimmed) === 1) {
                if (isset($seen[$trimmed])) {
                    $duplicateCount++;

                    continue;
                }

                $seen[$trimmed] = true;
                $validCifs[] = $trimmed;
                $validRows[] = [
                    'line_number' => $lineNumber,
                    'value' => $trimmed,
                    'status' => 'valid',
                    'reason' => null,
                ];

                continue;
            }

            $invalidRows[] = [
                'line_number' => $lineNumber,
                'value' => mb_strimwidth($trimmed, 0, 32, '...', 'UTF-8'),
                'status' => 'invalid',
                'reason' => self::INVALID_REASON,
            ];
        }

        if ($nonBlankCount === 0) {
            throw ValidationException::withMessages([
                'file' => ['Berkas tidak berisi data CIF.'],
            ]);
        }

        if (count($validCifs) > self::MAX_UNIQUE_VALID_CIFS) {
            throw ValidationException::withMessages([
                'file' => ['Maksimal 200 CIF unik valid per unggahan.'],
            ]);
        }

        return new BulkQrParseResult(
            totalLines: count($validCifs) + count($invalidRows) + $duplicateCount,
            validCount: count($validCifs),
            invalidCount: count($invalidRows),
            duplicateCount: $duplicateCount,
            validCifs: $validCifs,
            results: [...$invalidRows, ...$validRows],
        );
    }

    private function trimLine(string $line): string
    {
        $trimmed = preg_replace(self::TRIM_PATTERN, '', $line);

        return $trimmed ?? trim($line);
    }
}
