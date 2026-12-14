<?php

namespace App\Services\Kiosk;

use InvalidArgumentException;
use LogicException;

/**
 * Converts a whole rupiah amount into Indonesian words.
 *
 * The kiosk prints the result on the slip, so the conversion always runs on
 * the server from the validated integer amount and never from client text.
 */
final class TerbilangConverter
{
    /**
     * @var list<string>
     */
    private const UNITS = [
        '',
        'satu',
        'dua',
        'tiga',
        'empat',
        'lima',
        'enam',
        'tujuh',
        'delapan',
        'sembilan',
    ];

    /**
     * Convert a whole rupiah amount into its Indonesian words.
     */
    public function toRupiah(int $amount): string
    {
        if ($amount < 0) {
            throw new InvalidArgumentException('The amount must not be negative.');
        }

        return $this->spell($amount).' rupiah';
    }

    private function spell(int $number): string
    {
        if ($number < 0) {
            throw new InvalidArgumentException('The amount must not be negative.');
        }

        if ($number === 0) {
            return 'nol';
        }

        if ($number < 10) {
            return self::UNITS[$number];
        }

        if ($number === 10) {
            return 'sepuluh';
        }

        if ($number === 11) {
            return 'sebelas';
        }

        if ($number < 20) {
            return self::UNITS[$number - 10].' belas';
        }

        if ($number < 100) {
            return $this->tens($number, 10, 'puluh');
        }

        if ($number === 100) {
            return 'seratus';
        }

        if ($number < 200) {
            return $this->withRemainder('seratus', $number - 100);
        }

        if ($number < 1_000) {
            return $this->tens($number, 100, 'ratus');
        }

        if ($number === 1_000) {
            return 'seribu';
        }

        if ($number < 2_000) {
            return $this->withRemainder('seribu', $number - 1_000);
        }

        return $this->grouped($number);
    }

    /**
     * Spell a number below one hundred with its tens unit.
     */
    private function tens(int $number, int $divisor, string $unit): string
    {
        $head = self::UNITS[intdiv($number, $divisor)].' '.$unit;

        return $this->withRemainder($head, $number % $divisor);
    }

    /**
     * Spell a number of one thousand or more by its largest group.
     */
    private function grouped(int $number): string
    {
        $groups = [
            [1_000_000_000_000_000_000, 'kuintiliun'],
            [1_000_000_000_000_000, 'kuadriliun'],
            [1_000_000_000_000, 'triliun'],
            [1_000_000_000, 'miliar'],
            [1_000_000, 'juta'],
            [1_000, 'ribu'],
        ];

        foreach ($groups as [$divisor, $label]) {
            if ($number < $divisor) {
                continue;
            }

            $head = $this->spell(intdiv($number, $divisor)).' '.$label;

            return $this->withRemainder($head, $number % $divisor);
        }

        throw new LogicException('The grouped amount could not be spelled.');
    }

    private function withRemainder(string $head, int $remainder): string
    {
        return $remainder === 0 ? $head : $head.' '.$this->spell($remainder);
    }
}
