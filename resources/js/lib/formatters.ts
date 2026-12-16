const JAKARTA_TIME_ZONE = 'Asia/Jakarta';
const DATE_ONLY_PATTERN = /^(\d{4})-(\d{2})-(\d{2})$/;
const ISO_TIMESTAMP_PATTERN =
    /^(\d{4})-(\d{2})-(\d{2})[Tt](\d{2}):(\d{2})(?::(\d{2})(?:\.\d{1,9})?)?(?:[Zz]|([+-])(\d{2})(?::?(\d{2}))?)?$/;

function normalizeSpaces(value: string): string {
    return value
        .replace(/[\u00a0\u202f]/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

function isLeapYear(year: number): boolean {
    return (year % 4 === 0 && year % 100 !== 0) || year % 400 === 0;
}

function daysInMonth(year: number, month: number): number {
    if (month === 2) {
        return isLeapYear(year) ? 29 : 28;
    }

    return [4, 6, 9, 11].includes(month) ? 30 : 31;
}

function isValidCalendarDate(
    year: number,
    month: number,
    day: number,
): boolean {
    return (
        month >= 1 && month <= 12 && day >= 1 && day <= daysInMonth(year, month)
    );
}

function isValidClockTime(
    hour: number,
    minute: number,
    second: number,
): boolean {
    return (
        hour >= 0 &&
        hour <= 23 &&
        minute >= 0 &&
        minute <= 59 &&
        second >= 0 &&
        second <= 59
    );
}

function toDate(input: Date | string): Date {
    if (input instanceof Date) {
        if (Number.isNaN(input.getTime())) {
            throw new RangeError('Tanggal tidak valid.');
        }

        return new Date(input.getTime());
    }

    const dateOnlyMatch = DATE_ONLY_PATTERN.exec(input);

    if (dateOnlyMatch) {
        const [, yearPart = '', monthPart = '', dayPart = ''] = dateOnlyMatch;

        if (
            !isValidCalendarDate(
                Number(yearPart),
                Number(monthPart),
                Number(dayPart),
            )
        ) {
            throw new RangeError('Tanggal tidak valid.');
        }

        return new Date(`${input}T00:00:00+07:00`);
    }

    const timestampMatch = ISO_TIMESTAMP_PATTERN.exec(input);

    if (timestampMatch) {
        const [
            ,
            yearPart = '',
            monthPart = '',
            dayPart = '',
            hourPart = '',
            minutePart = '',
            secondPart = '0',
        ] = timestampMatch;

        if (
            !isValidCalendarDate(
                Number(yearPart),
                Number(monthPart),
                Number(dayPart),
            ) ||
            !isValidClockTime(
                Number(hourPart),
                Number(minutePart),
                Number(secondPart),
            )
        ) {
            throw new RangeError('Tanggal tidak valid.');
        }
    }

    const date = new Date(input);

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
 * Format a date as `7 Desember 2026` in Asia/Jakarta, matching the printed
 * slip date line.
 */
export function formatLongDateId(input: Date | string): string {
    const date = toDate(input);

    return normalizeSpaces(
        new Intl.DateTimeFormat('id-ID', {
            timeZone: JAKARTA_TIME_ZONE,
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        }).format(date),
    );
}

/**
 * Format a byte count with Indonesian decimal commas, capped at megabytes.
 * Byte counts under one kilobyte render as plain digits without grouping.
 */
export function formatFileSizeId(bytes: number): string {
    if (!Number.isFinite(bytes) || bytes < 0) {
        return '0 B';
    }

    const units = ['B', 'KB', 'MB'] as const;
    let value = bytes;
    let unitIndex = 0;

    while (value >= 1024 && unitIndex < units.length - 1) {
        value /= 1024;
        unitIndex += 1;
    }

    const formatted =
        unitIndex === 0
            ? String(Math.round(value))
            : new Intl.NumberFormat('id-ID', {
                  maximumFractionDigits: 1,
              }).format(value);

    return `${formatted} ${units[unitIndex]}`;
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
