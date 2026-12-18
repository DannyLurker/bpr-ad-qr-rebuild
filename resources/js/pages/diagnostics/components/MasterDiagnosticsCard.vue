<script setup lang="ts">
import {
    Card,
    CardAction,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import type { DiagnosticsMasterData } from '@/types/api';
import { formatTimeWib } from '@/lib/formatters';
import DiagnosticStatusBadge from './DiagnosticStatusBadge.vue';
import {
    formatLatency,
    masterStateLabel,
    masterStateTone,
} from '../diagnosticsPresentation';

defineProps<{
    master: DiagnosticsMasterData;
    isChecking: boolean;
    isTestPrinting: boolean;
}>();

const emit = defineEmits<{
    recheck: [];
}>();
</script>

<template>
    <Card class="border-border bg-card">
        <CardHeader class="border-b border-border pb-4">
            <CardTitle class="text-lg">Layanan bank</CardTitle>
            <CardDescription>
                Status koneksi ke layanan master data.
            </CardDescription>
            <CardAction class="flex items-center gap-2">
                <Badge variant="outline">
                    {{ master.mode === 'mock' ? 'Mock' : 'HTTP' }}
                </Badge>
                <DiagnosticStatusBadge
                    :label="masterStateLabel(master.state)"
                    :tone="masterStateTone(master.state)"
                />
            </CardAction>
        </CardHeader>

        <CardContent class="space-y-5 pt-5">
            <div
                class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1"
            >
                <p class="text-sm text-muted-foreground">
                    Pemeriksaan terakhir
                </p>
                <time
                    v-if="master.checked_at !== null"
                    class="text-sm font-medium text-foreground tabular-nums"
                    :datetime="master.checked_at"
                >
                    {{ formatTimeWib(master.checked_at) }}
                </time>
                <span v-else class="text-sm text-muted-foreground">—</span>
            </div>

            <dl class="divide-y divide-border rounded-md border border-border">
                <div
                    class="grid gap-1 px-4 py-3 sm:grid-cols-[minmax(8rem,1fr)_2fr] sm:gap-4"
                >
                    <dt class="text-sm text-muted-foreground">Driver data</dt>
                    <dd class="text-sm font-medium break-all text-foreground">
                        {{ master.driver_label }}
                    </dd>
                </div>
                <div
                    class="grid gap-1 px-4 py-3 sm:grid-cols-[minmax(8rem,1fr)_2fr] sm:gap-4"
                >
                    <dt class="text-sm text-muted-foreground">Cek koneksi</dt>
                    <dd class="text-sm font-medium text-foreground">
                        {{ masterStateLabel(master.state) }}
                    </dd>
                </div>
                <div
                    class="grid gap-1 px-4 py-3 sm:grid-cols-[minmax(8rem,1fr)_2fr] sm:gap-4"
                >
                    <dt class="text-sm text-muted-foreground">
                        Durasi respons
                    </dt>
                    <dd
                        class="text-sm font-medium text-foreground tabular-nums"
                    >
                        {{ formatLatency(master.latency_ms) }}
                    </dd>
                </div>
                <div
                    v-if="master.http_status !== null"
                    class="grid gap-1 px-4 py-3 sm:grid-cols-[minmax(8rem,1fr)_2fr] sm:gap-4"
                >
                    <dt class="text-sm text-muted-foreground">Status HTTP</dt>
                    <dd
                        class="text-sm font-medium text-foreground tabular-nums"
                    >
                        {{ master.http_status }}
                    </dd>
                </div>
            </dl>

            <p
                class="rounded-md border-l-2 border-l-brand-gold bg-muted px-3 py-2 text-sm text-muted-foreground"
            >
                Tidak ada data nasabah yang diminta dalam pemeriksaan ini.
            </p>
        </CardContent>

        <CardFooter class="border-t border-border pt-4">
            <Button
                type="button"
                variant="outline"
                class="min-h-11 w-full sm:w-auto"
                :disabled="isChecking || isTestPrinting"
                @click="emit('recheck')"
            >
                {{ isChecking ? 'Memeriksa koneksi…' : 'Uji koneksi ulang' }}
            </Button>
        </CardFooter>
    </Card>
</template>
