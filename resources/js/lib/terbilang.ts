const UNITS = [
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
] as const;

const GROUPS: Array<[number, string]> = [
    [1_000_000_000_000_000_000, 'kuintiliun'],
    [1_000_000_000_000_000, 'kuadriliun'],
    [1_000_000_000_000, 'triliun'],
    [1_000_000_000, 'miliar'],
    [1_000_000, 'juta'],
    [1_000, 'ribu'],
];

function withRemainder(head: string, remainder: number): string {
    return remainder === 0 ? head : `${head} ${spell(remainder)}`;
}

function tens(number: number, divisor: number, unit: string): string {
    const head = `${UNITS[Math.floor(number / divisor)]} ${unit}`;

    return withRemainder(head, number % divisor);
}

function grouped(number: number): string {
    for (const [divisor, label] of GROUPS) {
        if (number < divisor) {
            continue;
        }

        const head = `${spell(Math.floor(number / divisor))} ${label}`;

        return withRemainder(head, number % divisor);
    }

    throw new RangeError('Jumlah uang tidak valid.');
}

function spell(number: number): string {
    if (number === 0) {
        return 'nol';
    }

    if (number < 10) {
        return UNITS[number] ?? '';
    }

    if (number === 10) {
        return 'sepuluh';
    }

    if (number === 11) {
        return 'sebelas';
    }

    if (number < 20) {
        return `${UNITS[number - 10]} belas`;
    }

    if (number < 100) {
        return tens(number, 10, 'puluh');
    }

    if (number === 100) {
        return 'seratus';
    }

    if (number < 200) {
        return withRemainder('seratus', number - 100);
    }

    if (number < 1_000) {
        return tens(number, 100, 'ratus');
    }

    if (number === 1_000) {
        return 'seribu';
    }

    if (number < 2_000) {
        return withRemainder('seribu', number - 1_000);
    }

    return grouped(number);
}

/**
 * Spell a whole rupiah amount in Indonesian words, mirroring the server
 * converter so the live form preview matches the printed slip terbilang.
 */
export function terbilangRupiah(amount: number): string {
    if (!Number.isInteger(amount) || amount < 0) {
        throw new RangeError('Jumlah uang tidak valid.');
    }

    return `${spell(amount)} rupiah`;
}
