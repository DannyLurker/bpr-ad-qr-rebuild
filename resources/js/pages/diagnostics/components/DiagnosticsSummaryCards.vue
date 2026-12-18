<script setup lang="ts">
import { computed } from 'vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type {
    DiagnosticsDeviceOption,
    DiagnosticsMasterData,
    DiagnosticsPrinterData,
} from '@/types/api';
import DiagnosticStatusBadge from './DiagnosticStatusBadge.vue';
import {
    formatLatency,
    masterSummaryStateLabel,
    masterStateTone,
    printerStateLabel,
    printerStateTone,
} from '../diagnosticsPresentation';

const props = defineProps<{
    master: DiagnosticsMasterData | null;
    printer: DiagnosticsPrinterData | null;
    selectedDevice: DiagnosticsDeviceOption | null;
}>();

const masterConnectionDetails = computed(() => {
    if (props.master === null) {
        return 'Status belum tersedia.';
    }

    const duration = `Durasi ${formatLatency(props.master.latency_ms)}`;

    return props.master.http_status === null
        ? duration
        : `${duration} · HTTP ${props.master.http_status}`;
});

const printerTitle = computed(
    () =>
        props.selectedDevice?.device_name ??
        props.printer?.device?.device_name ??
        'Belum ada perangkat',
);
</script>

<template>
    <section
        aria-label="Ringkasan status diagnostik"
        class="grid gap-4 md:grid-cols-2 xl:grid-cols-3"
    >
        <Card class="border-t-2 border-border border-t-brand-red bg-card">
            <CardHeader class="pb-2">
                <CardTitle class="text-sm font-medium text-muted-foreground">
                    Mode data bank
                </CardTitle>
            </CardHeader>
            <CardContent class="space-y-2">
                <p class="text-2xl font-semibold text-foreground">
                    {{ master?.mode === 'mock' ? 'Mock' : 'Server bank' }}
                </p>
                <p class="text-sm text-muted-foreground">
                    {{
                        master?.mode === 'mock'
                            ? 'Lingkungan pengujian'
                            : (master?.host_display ??
                              'Alamat server belum diatur')
                    }}
                </p>
            </CardContent>
        </Card>

        <Card class="border-border bg-card">
            <CardHeader class="pb-2">
                <CardTitle class="text-sm font-medium text-muted-foreground">
                    Koneksi master API
                </CardTitle>
            </CardHeader>
            <CardContent class="space-y-2">
                <DiagnosticStatusBadge
                    :label="masterSummaryStateLabel(master?.state ?? null)"
                    :tone="masterStateTone(master?.state ?? null)"
                />
                <p class="text-sm text-muted-foreground tabular-nums">
                    {{ masterConnectionDetails }}
                </p>
            </CardContent>
        </Card>

        <Card class="border-border bg-card md:col-span-2 xl:col-span-1">
            <CardHeader class="pb-2">
                <CardTitle class="text-sm font-medium text-muted-foreground">
                    Printer termal
                </CardTitle>
            </CardHeader>
            <CardContent class="space-y-2">
                <p class="truncate text-lg font-semibold text-foreground">
                    {{ printerTitle }}
                </p>
                <div class="flex flex-wrap items-center gap-2">
                    <DiagnosticStatusBadge
                        :label="printerStateLabel(printer?.state ?? null)"
                        :tone="printerStateTone(printer?.state ?? null)"
                    />
                    <span class="text-sm text-muted-foreground tabular-nums">
                        Port 9100
                    </span>
                </div>
            </CardContent>
        </Card>
    </section>
</template>
