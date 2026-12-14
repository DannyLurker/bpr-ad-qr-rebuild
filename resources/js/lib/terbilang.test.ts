import { describe, expect, it } from 'vite-plus/test';
import { terbilangRupiah } from './terbilang';

describe('terbilangRupiah', () => {
    it.each([
        [0, 'nol rupiah'],
        [1, 'satu rupiah'],
        [10, 'sepuluh rupiah'],
        [11, 'sebelas rupiah'],
        [12, 'dua belas rupiah'],
        [20, 'dua puluh rupiah'],
        [21, 'dua puluh satu rupiah'],
        [100, 'seratus rupiah'],
        [101, 'seratus satu rupiah'],
        [200, 'dua ratus rupiah'],
        [1000, 'seribu rupiah'],
        [1500, 'seribu lima ratus rupiah'],
        [2000, 'dua ribu rupiah'],
        [100000, 'seratus ribu rupiah'],
        [1000000, 'satu juta rupiah'],
        [1500000, 'satu juta lima ratus ribu rupiah'],
        [1000000000, 'satu miliar rupiah'],
        [1000000000000, 'satu triliun rupiah'],
        [500000, 'lima ratus ribu rupiah'],
        [10000000, 'sepuluh juta rupiah'],
    ])('spells %s as %s', (amount, expected) => {
        expect(terbilangRupiah(amount)).toBe(expected);
    });

    it('rejects negative and fractional amounts', () => {
        expect(() => terbilangRupiah(-1)).toThrow(RangeError);
        expect(() => terbilangRupiah(1.5)).toThrow(RangeError);
    });
});
