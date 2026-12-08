import { describe, expect, it } from 'vite-plus/test';
import { formatDateId, formatRupiah, formatTimeWib } from '@/lib/formatters';

describe('formatRupiah', () => {
    it('formats whole rupiah amounts with regular spaces', () => {
        expect(formatRupiah(1_500_000)).toBe('Rp 1.500.000');
        expect(formatRupiah(0)).toBe('Rp 0');
        expect(formatRupiah(-1_500_000)).toBe('-Rp 1.500.000');
    });

    it('rounds fractional amounts and normalizes negative zero', () => {
        expect(formatRupiah(1_500_000.6)).toBe('Rp 1.500.001');
        expect(formatRupiah(999.5)).toBe('Rp 1.000');
        expect(formatRupiah(-999.5)).toBe('-Rp 999');
        expect(formatRupiah(-0)).toBe('Rp 0');
    });

    it('formats large amounts without scientific notation', () => {
        expect(formatRupiah(1_000_000_000)).toBe('Rp 1.000.000.000');
    });

    it('throws RangeError for non finite amounts', () => {
        expect(() => formatRupiah(Number.NaN)).toThrow(RangeError);
        expect(() => formatRupiah(Number.POSITIVE_INFINITY)).toThrow(
            RangeError,
        );
        expect(() => formatRupiah(Number.NEGATIVE_INFINITY)).toThrow(
            RangeError,
        );
    });
});

describe('formatDateId', () => {
    it('formats date only strings as Jakarta calendar dates', () => {
        expect(formatDateId('2026-12-07')).toBe('07 Des 2026');
    });

    it('converts UTC and offset timestamps to Jakarta dates', () => {
        expect(formatDateId('2026-12-06T17:00:00Z')).toBe('07 Des 2026');
        expect(formatDateId('2026-12-06T16:59:59Z')).toBe('06 Des 2026');
        expect(formatDateId('2026-12-07T00:00:00+07:00')).toBe('07 Des 2026');
        expect(formatDateId(new Date('2026-12-07T00:00:00+07:00'))).toBe(
            '07 Des 2026',
        );
    });

    it('formats negative epoch dates in Jakarta', () => {
        expect(formatDateId(new Date(0))).toBe('01 Jan 1970');
        expect(formatDateId(new Date(-1))).toBe('01 Jan 1970');
    });

    it('throws RangeError for invalid dates', () => {
        expect(() => formatDateId('not-a-date')).toThrow(RangeError);
        expect(() => formatDateId(new Date(Number.NaN))).toThrow(RangeError);
    });
});

describe('formatTimeWib', () => {
    it('formats Jakarta times with a 24 hour clock and WIB suffix', () => {
        expect(formatTimeWib('2026-12-07T15:41:00+07:00')).toBe('15:41 WIB');
        expect(formatTimeWib('2026-12-07T00:00:00+07:00')).toBe('00:00 WIB');
    });

    it('converts UTC timestamps across Jakarta midnight', () => {
        expect(formatTimeWib('2026-12-06T17:05:00Z')).toBe('00:05 WIB');
        expect(formatTimeWib(new Date(0))).toBe('07:00 WIB');
        expect(formatTimeWib(new Date(-1))).toBe('06:59 WIB');
    });

    it('treats date only strings as Jakarta midnight', () => {
        expect(formatTimeWib('2026-12-07')).toBe('00:00 WIB');
    });

    it('throws RangeError for invalid dates', () => {
        expect(() => formatTimeWib('2027-02-30T25:00:00Z')).toThrow(RangeError);
        expect(() => formatTimeWib(new Date(Number.NaN))).toThrow(RangeError);
    });
});
