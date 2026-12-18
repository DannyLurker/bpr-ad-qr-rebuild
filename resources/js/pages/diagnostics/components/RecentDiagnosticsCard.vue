<script setup lang="ts">
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { formatDateId, formatTimeWib } from '@/lib/formatters';
import type { DiagnosticsRecentCheck } from '@/types/api';
import DiagnosticStatusBadge from './DiagnosticStatusBadge.vue';
import {
    recentCheckResultLabel,
    recentCheckResultTone,
} from '../diagnosticsPresentation';

defineProps<{
    checks: DiagnosticsRecentCheck[];
}>();
</script>

<template>
    <Card class="border-border bg-card">
        <CardHeader class="border-b border-border pb-4">
            <CardTitle class="text-lg">Pemeriksaan terbaru</CardTitle>
            <CardDescription>
                Pemeriksaan yang dicatat oleh Super Admin.
            </CardDescription>
        </CardHeader>

        <CardContent class="pt-2">
            <p
                v-if="checks.length === 0"
                class="py-6 text-sm text-muted-foreground"
            >
                Belum ada pemeriksaan tercatat.
            </p>
            <ol v-else class="divide-y divide-border">
                <li
                    v-for="(check, index) in checks"
                    :key="`${check.kind}-${check.created_at}-${index}`"
                    class="flex flex-col gap-3 py-4 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="min-w-0 space-y-1">
                        <p class="font-medium text-foreground">
                            {{ check.label }}
                        </p>
                        <p class="text-sm text-muted-foreground tabular-nums">
                            <time :datetime="check.created_at">
                                {{ formatDateId(check.created_at) }} ·
                                {{ formatTimeWib(check.created_at) }}
                            </time>
                            <span v-if="check.device_code !== null">
                                · {{ check.device_code }}
                            </span>
                        </p>
                    </div>
                    <DiagnosticStatusBadge
                        :label="recentCheckResultLabel(check.result)"
                        :tone="recentCheckResultTone(check.result)"
                    />
                </li>
            </ol>
        </CardContent>
    </Card>
</template>
