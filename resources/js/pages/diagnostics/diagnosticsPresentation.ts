import type {
    DiagnosticsMasterData,
    DiagnosticsPrinterData,
    DiagnosticsRecentCheck,
} from '@/types/api';

export type DiagnosticTone =
    | 'success'
    | 'danger'
    | 'info'
    | 'warning'
    | 'neutral';

export function masterStateLabel(
    state: DiagnosticsMasterData['state'] | null,
): string {
    switch (state) {
        case 'simulation':
            return 'Mode simulasi';
        case 'reachable':
            return 'Berhasil';
        case 'unreachable':
            return 'Tidak terhubung';
        case 'not_configured':
            return 'Belum diatur';
        default:
            return 'Belum diperiksa';
    }
}

export function masterSummaryStateLabel(
    state: DiagnosticsMasterData['state'] | null,
): string {
    return state === 'reachable' ? 'Terhubung' : masterStateLabel(state);
}

export function masterStateTone(
    state: DiagnosticsMasterData['state'] | null,
): DiagnosticTone {
    switch (state) {
        case 'simulation':
            return 'info';
        case 'reachable':
            return 'success';
        case 'unreachable':
            return 'danger';
        case 'not_configured':
            return 'warning';
        default:
            return 'neutral';
    }
}

export function printerStateLabel(
    state: DiagnosticsPrinterData['state'] | null,
): string {
    switch (state) {
        case 'reachable':
            return 'Siap';
        case 'unreachable':
            return 'Tidak terjangkau';
        case 'not_configured':
            return 'Belum diatur';
        case 'no_device':
            return 'Belum ada perangkat';
        default:
            return 'Belum diperiksa';
    }
}

export function printerReachabilityLabel(
    state: DiagnosticsPrinterData['state'] | null,
): string {
    switch (state) {
        case 'reachable':
            return 'Tersedia';
        case 'unreachable':
            return 'Tidak tersedia';
        case 'not_configured':
        case 'no_device':
            return 'Belum diatur';
        default:
            return 'Belum diperiksa';
    }
}

export function printerStateTone(
    state: DiagnosticsPrinterData['state'] | null,
): DiagnosticTone {
    switch (state) {
        case 'reachable':
            return 'success';
        case 'unreachable':
            return 'danger';
        case 'not_configured':
            return 'warning';
        case 'no_device':
        default:
            return 'neutral';
    }
}

export function recentCheckResultLabel(
    result: DiagnosticsRecentCheck['result'],
): string {
    switch (result) {
        case 'success':
            return 'Berhasil';
        case 'failed':
            return 'Gagal';
        case 'simulation':
            return 'Mode simulasi';
        case 'not_configured':
            return 'Belum diatur';
    }
}

export function recentCheckResultTone(
    result: DiagnosticsRecentCheck['result'],
): DiagnosticTone {
    switch (result) {
        case 'success':
            return 'success';
        case 'failed':
            return 'danger';
        case 'simulation':
            return 'info';
        case 'not_configured':
            return 'warning';
    }
}

export function diagnosticToneClasses(tone: DiagnosticTone): string {
    switch (tone) {
        case 'success':
            return 'border-success/30 bg-success/5 text-success';
        case 'danger':
            return 'border-danger/30 bg-danger/5 text-danger';
        case 'info':
            return 'border-info/30 bg-info/5 text-info';
        case 'warning':
            return 'border-warning/30 bg-warning/5 text-foreground';
        case 'neutral':
            return 'border-border bg-muted text-foreground';
    }
}

export function formatLatency(latencyMs: number | null): string {
    return latencyMs === null ? '—' : `${latencyMs} ms`;
}
