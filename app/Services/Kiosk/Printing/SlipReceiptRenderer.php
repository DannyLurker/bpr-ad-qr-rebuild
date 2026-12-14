<?php

namespace App\Services\Kiosk\Printing;

use App\Enums\TransactionType;
use App\Services\Kiosk\Printing\Data\SlipDocument;
use Mike42\Escpos\EscposImage;
use Mike42\Escpos\Printer;
use Throwable;

/**
 * Renders one Indonesian slip for an 80 mm roll with a 75 mm content width.
 *
 * Matches the bank slip templates: the monochrome logo lockup header, the
 * transaction title, label and value fields with an aligned colon column,
 * and a bordered three cell signature table. Font A prints 48 characters
 * across the printable width, so every value wraps to that width before it
 * is written to the ESC/POS buffer.
 */
final class SlipReceiptRenderer
{
    public const LINE_WIDTH = 48;

    private const LABEL_WIDTH = 23;

    private const SIGNATURE_CELL_WIDTHS = [15, 15, 14];

    public function render(Printer $printer, SlipDocument $slip): void
    {
        $isDeposit = $slip->transactionType === TransactionType::Deposit;

        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $this->logo($printer);
        $printer->feed();

        $printer->setEmphasis(true);

        if ($isDeposit) {
            $printer->setUnderline(Printer::UNDERLINE_SINGLE);
        }

        $printer->text(mb_strtoupper($slip->transactionType->label())."\n");

        if ($isDeposit) {
            $printer->setUnderline(0);
        }

        $printer->setEmphasis(false);
        $printer->feed();

        $printer->setJustification(Printer::JUSTIFY_LEFT);

        $this->field($printer, 'Tanggal', $this->indonesianLongDate($slip));
        $this->field($printer, 'Nomor Rekening', $slip->accountNumber);
        $this->field($printer, 'Nama Pemilik Rekening', mb_strtoupper($slip->ownerName));
        $this->optionalField($printer, $isDeposit ? 'Nomor Telepon Penyetor' : 'Nomor Telepon', $slip->phoneNumber);
        $this->field($printer, 'Jenis Rekening', $slip->accountType);

        if ($isDeposit) {
            $this->optionalField($printer, 'Sumber Dana', $slip->sourceOfFunds);
        }

        $this->field($printer, $isDeposit ? 'Jumlah Setoran' : 'Jumlah Penarikan', 'Rp '.number_format($slip->amount, 0, ',', '.'));
        $this->field($printer, 'Terbilang', mb_convert_case($slip->terbilang, MB_CASE_TITLE));
        $this->optionalField($printer, 'Keterangan', $slip->remarks);

        $printer->feed();

        $this->signatureTable($printer, $isDeposit ? 'Penyetor' : 'Penarik');

        $printer->feed(5);

        $printer->cut();
    }

    private function indonesianLongDate(SlipDocument $slip): string
    {
        $months = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        $date = $slip->transactionDate->timezone('Asia/Jakarta');

        return $date->format('j').' '.$months[(int) $date->format('n')].' '.$date->format('Y');
    }

    private function logo(Printer $printer): void
    {
        $path = public_path('images/logo-ad-thermal.png');

        if (is_readable($path)) {
            try {
                $image = EscposImage::load($path, true, ['gd', 'native']);
                $printer->graphics($image);

                return;
            } catch (Throwable) {
                // Fall through to the text header below.
            }
        }

        $printer->setFont(Printer::FONT_B);
        $printer->text("BANK PEREKONOMIAN RAKYAT\n");
        $printer->setFont(Printer::FONT_A);
        $printer->setEmphasis(true);
        $printer->text("AGRA DHANA\n");
        $printer->setEmphasis(false);
    }

    private function field(Printer $printer, string $label, string $value): void
    {
        $prefix = str_pad($label, self::LABEL_WIDTH).': ';
        $valueWidth = self::LINE_WIDTH - mb_strlen($prefix);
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

    private function signatureTable(Printer $printer, string $firstLabel): void
    {
        $widths = self::SIGNATURE_CELL_WIDTHS;
        $border = '+'.implode('+', array_map(
            static fn (int $width): string => str_repeat('-', $width),
            $widths,
        )).'+';

        $labels = [$firstLabel, 'Teller', 'Supervisor'];
        $labelCells = array_map(
            fn (string $label, int $width): string => $this->centered($label, $width),
            $labels,
            $widths,
        );
        $blankRow = '|'.implode('|', array_map(
            static fn (int $width): string => str_repeat(' ', $width),
            $widths,
        )).'|';

        $printer->text($border."\n");
        $printer->text('|'.implode('|', $labelCells).'|'."\n");
        $printer->text($blankRow."\n");
        $printer->text($blankRow."\n");
        $printer->text($border."\n");
    }

    private function centered(string $text, int $width): string
    {
        $length = mb_strlen($text);

        if ($length >= $width) {
            return mb_substr($text, 0, $width);
        }

        $totalPadding = $width - $length;
        $leftPadding = intdiv($totalPadding, 2);

        return str_repeat(' ', $leftPadding).$text.str_repeat(' ', $totalPadding - $leftPadding);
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
