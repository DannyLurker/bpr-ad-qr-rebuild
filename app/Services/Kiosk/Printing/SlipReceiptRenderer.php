<?php

namespace App\Services\Kiosk\Printing;

use App\Services\Kiosk\Printing\Data\SlipDocument;
use Mike42\Escpos\Printer;

/**
 * Renders one Indonesian slip for an 80 mm roll with a 75 mm content width.
 *
 * Font A prints 48 characters across the printable width, so every value wraps
 * to that width before it is written to the ESC/POS buffer.
 */
final class SlipReceiptRenderer
{
    public const LINE_WIDTH = 48;

    private const SIGNATURE_LINE_WIDTH = 32;

    public function render(Printer $printer, SlipDocument $slip): void
    {
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->setEmphasis(true);
        $printer->text("BPR AGRA DHANA\n");
        $printer->text(mb_strtoupper($slip->transactionType->label())."\n");
        $printer->setEmphasis(false);
        $printer->feed();

        $printer->setJustification(Printer::JUSTIFY_LEFT);
        $printer->text($this->separator()."\n");

        $this->field($printer, 'Tanggal', $slip->transactionDate->timezone('Asia/Jakarta')->format('d/m/Y'));
        $this->field($printer, 'Nama', $slip->ownerName);
        $this->field($printer, 'No. Rekening', $slip->accountNumber);
        $this->field($printer, 'Jenis Rekening', $slip->accountType);
        $this->field($printer, 'Jumlah', 'Rp '.number_format($slip->amount, 0, ',', '.'));
        $this->field($printer, 'Terbilang', $slip->terbilang);
        $this->optionalField($printer, 'No. Telepon', $slip->phoneNumber);
        $this->optionalField($printer, 'Sumber Dana', $slip->sourceOfFunds);
        $this->optionalField($printer, 'Keterangan', $slip->remarks);

        $printer->text($this->separator()."\n");
        $printer->feed();

        $this->signature($printer, 'Tanda tangan nasabah:');
        $this->signature($printer, 'Tanda tangan petugas:');

        $printer->feed(3);
    }

    private function field(Printer $printer, string $label, string $value): void
    {
        $prefix = $label.': ';
        $valueWidth = max(8, self::LINE_WIDTH - mb_strlen($prefix));
        $lines = $this->wrap($value, $valueWidth);
        $firstLine = array_shift($lines) ?? '';

        $printer->text($prefix.$firstLine."\n");

        $indent = str_repeat(' ', mb_strlen($prefix));

        foreach ($lines as $line) {
            $printer->text($indent.$line."\n");
        }
    }

    private function optionalField(Printer $printer, string $label, ?string $value): void
    {
        if ($value === null || trim($value) === '') {
            return;
        }

        $this->field($printer, $label, $value);
    }

    private function signature(Printer $printer, string $label): void
    {
        $printer->text($label."\n");
        $printer->feed(2);
        $printer->text(str_repeat('_', self::SIGNATURE_LINE_WIDTH)."\n");
        $printer->feed(2);
    }

    private function separator(): string
    {
        return str_repeat('-', self::LINE_WIDTH);
    }

    /**
     * Wrap a value on word boundaries, splitting words that exceed the width.
     *
     * @return list<string>
     */
    private function wrap(string $value, int $width): array
    {
        $normalized = trim($value);
        $words = preg_split('/\s+/u', $normalized) ?: [];
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            $candidate = $current === '' ? $word : $current.' '.$word;

            if (mb_strlen($candidate) <= $width) {
                $current = $candidate;

                continue;
            }

            if ($current !== '') {
                $lines[] = $current;
            }

            while (mb_strlen($word) > $width) {
                $lines[] = mb_substr($word, 0, $width);
                $word = mb_substr($word, $width);
            }

            $current = $word;
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines === [] ? [''] : $lines;
    }
}
