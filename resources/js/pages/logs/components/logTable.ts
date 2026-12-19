import { formatDateId, formatTimeWib } from '@/lib/formatters';

export const thClass =
    'px-4 py-3 font-label text-xs font-bold tracking-[0.15em] text-white uppercase';
export const tdClass = 'px-4 py-3';

export function formatTimestamp(value: string | null): string {
    if (value === null) {
        return '-';
    }

    return `${formatDateId(value)}, ${formatTimeWib(value)}`;
}
