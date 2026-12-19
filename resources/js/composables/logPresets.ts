export type LogDatePreset = 'today' | '7' | '30' | 'all' | 'custom';
export type LogSortOrder = 'asc' | 'desc';

export const LOG_DEBOUNCE_MS = 1000;

export const LOG_PRESET_OPTIONS: {
    value: Exclude<LogDatePreset, 'custom'>;
    label: string;
}[] = [
    { value: 'today', label: 'Hari ini' },
    { value: '7', label: '7 hari terakhir' },
    { value: '30', label: '30 hari terakhir' },
    { value: 'all', label: 'Semua waktu' },
];

export function todayInWib(): string {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Jakarta',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(new Date());
}

export function shiftYmd(ymd: string, days: number): string {
    const [year, month, day] = ymd.split('-').map(Number);
    const shifted = new Date(Date.UTC(year, month - 1, day + days));

    return shifted.toISOString().slice(0, 10);
}

export function presetRange(preset: Exclude<LogDatePreset, 'custom'>): {
    from: string;
    until: string;
} {
    if (preset === 'all') {
        return { from: '', until: '' };
    }

    const today = todayInWib();

    if (preset === 'today') {
        return { from: today, until: today };
    }

    const daysBack = preset === '7' ? 6 : 29;

    return { from: shiftYmd(today, -daysBack), until: today };
}
