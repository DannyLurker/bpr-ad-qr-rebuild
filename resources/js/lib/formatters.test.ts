import { describe, expect, it } from 'vite-plus/test';
import {
    formatDateId,
    formatFileSizeId,
    formatLongDateId,
    formatRupiah,
    formatTimeWib,
} from '@/lib/formatters';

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

    it('rejects impossible calendar dates instead of rolling them over', () => {
        expect(() => formatDateId('2026-02-30')).toThrow(RangeError);
        expect(() => formatDateId('2027-02-29')).toThrow(RangeError);
        expect(() => formatDateId('1900-02-29')).toThrow(RangeError);
        expect(() => formatDateId('2026-04-31')).toThrow(RangeError);
        expect(() => formatDateId('2026-13-01')).toThrow(RangeError);
        expect(() => formatDateId('2026-12-32')).toThrow(RangeError);
        expect(() => formatDateId('2026-02-30T00:00:00Z')).toThrow(RangeError);
        expect(() => formatDateId('2026-12-07T12:60:00Z')).toThrow(RangeError);
    });

    it('accepts a real leap day', () => {
        expect(formatDateId('2000-02-29')).toBe('29 Feb 2000');
        expect(formatDateId('2028-02-29')).toBe('29 Feb 2028');
    });
});

describe('formatLongDateId', () => {
    it('formats the long slip date line in Asia/Jakarta', () => {
        expect(formatLongDateId('2026-12-01')).toBe('1 Desember 2026');
        expect(formatLongDateId('2026-12-03')).toBe('3 Desember 2026');
        expect(formatLongDateId('2026-12-06T17:00:00Z')).toBe(
            '7 Desember 2026',
        );
    });
});

describe('formatFileSizeId', () => {
    it('formats bytes and kilobytes with Indonesian decimal commas', () => {
        expect(formatFileSizeId(0)).toBe('0 B');
        expect(formatFileSizeId(512)).toBe('512 B');
        expect(formatFileSizeId(1023)).toBe('1.023 B');
        expect(formatFileSizeId(1024)).toBe('1 KB');
        expect(formatFileSizeId(2560)).toBe('2,5 KB');
        expect(formatFileSizeId((3 * 1024 * 1024) / 2)).toBe('1,5 MB');
        expect(formatFileSizeId(5 * 1024 * 1024)).toBe('5 MB');
    });

    it('falls back to 0 B for negative and non finite values', () => {
        expect(formatFileSizeId(-1)).toBe('0 B');
        expect(formatFileSizeId(Number.NaN)).toBe('0 B');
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

    it('rejects impossible calendar dates instead of rolling them over', () => {
        expect(() => formatTimeWib('2026-02-30')).toThrow(RangeError);
        expect(() => formatTimeWib('2027-02-29')).toThrow(RangeError);
        expect(() => formatTimeWib('1900-02-29')).toThrow(RangeError);
        expect(() => formatTimeWib('2026-04-31')).toThrow(RangeError);
        expect(() => formatTimeWib('2026-13-01')).toThrow(RangeError);
        expect(() => formatTimeWib('2026-12-32')).toThrow(RangeError);
        expect(() => formatTimeWib('2026-02-30T00:00:00Z')).toThrow(RangeError);
        expect(() => formatTimeWib('2026-12-07T12:60:00Z')).toThrow(RangeError);
    });

    it('accepts a real leap day at Jakarta midnight', () => {
        expect(formatTimeWib('2028-02-29')).toBe('00:00 WIB');
    });
});
