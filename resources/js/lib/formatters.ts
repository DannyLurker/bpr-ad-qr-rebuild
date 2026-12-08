const JAKARTA_TIME_ZONE = 'Asia/Jakarta';
const DATE_ONLY_PATTERN = /^\d{4}-\d{2}-\d{2}$/;

function normalizeSpaces(value: string): string {
    return value
        .replace(/[\u00a0\u202f]/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

function toDate(input: Date | string): Date {
    let date: Date;

    if (input instanceof Date) {
        date = new Date(input.getTime());
    } else if (DATE_ONLY_PATTERN.test(input)) {
        date = new Date(`${input}T00:00:00+07:00`);
    } else {
        date = new Date(input);
    }

    if (Number.isNaN(date.getTime())) {
        throw new RangeError('Tanggal tidak valid.');
    }

    return date;
}

/**
 * Format a rupiah amount as whole rupiah without a fractional part.
 *
 * The runtime can emit a non breaking space between `Rp` and the amount, so
 * the output is normalized to `Rp 1.500.000` style spacing.
 */
export function formatRupiah(amount: number): string {
    if (!Number.isFinite(amount)) {
        throw new RangeError('Jumlah uang tidak valid.');
    }

    const rounded = Math.round(amount);
    const normalizedAmount = Object.is(rounded, -0) ? 0 : rounded;

    const raw = new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(normalizedAmount);

    const normalized = normalizeSpaces(raw);

    return normalized.replace(/^Rp -/, '-Rp ');
}

/**
 * Format a date as `07 Des 2026` in Asia/Jakarta.
 *
 * Date only strings are treated as Jakarta calendar dates. Timestamp strings
 * with `Z` or an offset are converted to Asia/Jakarta before formatting.
 */
export function formatDateId(input: Date | string): string {
    const date = toDate(input);

    return normalizeSpaces(
        new Intl.DateTimeFormat('id-ID', {
            timeZone: JAKARTA_TIME_ZONE,
            day: '2-digit',
            month: 'short',
            year: 'numeric',
        }).format(date),
    );
}

/**
 * Format a time as `15:41 WIB` in Asia/Jakarta with a 24 hour clock.
 */
export function formatTimeWib(input: Date | string): string {
    const date = toDate(input);

    const parts = new Intl.DateTimeFormat('id-ID', {
        timeZone: JAKARTA_TIME_ZONE,
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(date);

    const hour = parts.find((part) => part.type === 'hour')?.value ?? '00';
    const minute = parts.find((part) => part.type === 'minute')?.value ?? '00';

    return `${hour}:${minute} WIB`;
}
