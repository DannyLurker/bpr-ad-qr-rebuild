<script setup lang="ts">
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardAction,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AlertError from '@/components/AlertError.vue';
import { formatTimeWib } from '@/lib/formatters';
import type {
    DiagnosticsDeviceOption,
    DiagnosticsPrinterData,
} from '@/types/api';
import DiagnosticStatusBadge from './DiagnosticStatusBadge.vue';
import {
    printerReachabilityLabel,
    printerStateLabel,
    printerStateTone,
} from '../diagnosticsPresentation';

const props = defineProps<{
    printer: DiagnosticsPrinterData | null;
    devices: DiagnosticsDeviceOption[];
    selectedDeviceId: number | null;
    isChecking: boolean;
    isTestPrinting: boolean;
    testPrintError: string | null;
    testPrintErrorRequestId: string | null;
    isTestPrintUncertain: boolean;
    testPrintSuccess: string | null;
}>();

const emit = defineEmits<{
    selectDevice: [deviceId: number];
    recheck: [];
    printTestSlip: [];
}>();

const selectedDevice = computed(
    () =>
        props.devices.find((device) => device.id === props.selectedDeviceId) ??
        null,
);

const printerMatchesSelection = computed(() =>
    props.selectedDeviceId === null
        ? (props.printer?.device ?? null) === null
        : props.printer?.device?.id === props.selectedDeviceId,
);

const displayedState = computed(() =>
    printerMatchesSelection.value ? (props.printer?.state ?? null) : null,
);

const printerAddress = computed(() => {
    if (!selectedDevice.value?.has_printer_ip) {
        return '—';
    }

    if (printerMatchesSelection.value) {
        return props.printer?.printer_address ?? '—';
    }

    return `${selectedDevice.value.printer_ip}:9100`;
});

function handleDeviceChange(value: unknown): void {
    if (typeof value !== 'string' && typeof value !== 'number') {
        return;
    }

    const deviceId = Number(value);

    if (Number.isInteger(deviceId) && deviceId > 0) {
        emit('selectDevice', deviceId);
    }
}
</script>

<template>
    <Card class="border-border bg-card">
        <CardHeader class="border-b border-border pb-4">
            <CardTitle class="text-lg">Printer termal</CardTitle>
            <CardDescription>
                Periksa jaringan printer sebelum mencetak slip.
            </CardDescription>
            <CardAction>
                <DiagnosticStatusBadge
                    :label="
                        isChecking
                            ? 'Memeriksa'
                            : printerStateLabel(displayedState)
                    "
                    :tone="
                        isChecking ? 'info' : printerStateTone(displayedState)
                    "
                />
            </CardAction>
        </CardHeader>

        <CardContent class="space-y-5 pt-5">
            <div
                v-if="devices.length === 0"
                class="rounded-md border border-dashed border-border bg-muted px-4 py-5"
                role="status"
            >
                <p class="font-medium text-foreground">
                    Tidak ada perangkat aktif untuk dipilih.
                </p>
                <p class="mt-1 text-sm text-muted-foreground">
                    Tambahkan atau aktifkan perangkat kios untuk memeriksa
                    printer.
                </p>
            </div>

            <div v-else class="grid gap-2">
                <Label for="diagnostics-device" class="text-sm font-medium">
                    Perangkat kios
                </Label>
                <Select
                    :model-value="selectedDeviceId?.toString() ?? ''"
                    :disabled="isChecking || isTestPrinting"
                    @update:model-value="handleDeviceChange"
                >
                    <SelectTrigger
                        id="diagnostics-device"
                        class="min-h-11 w-full sm:max-w-xl"
                    >
                        <SelectValue placeholder="Pilih perangkat" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="device in devices"
                            :key="device.id"
                            :value="String(device.id)"
                            class="min-h-11"
                        >
                            <span class="font-medium">{{
                                device.device_name
                            }}</span>
                            <span class="text-muted-foreground">
                                · {{ device.device_code }}
                            </span>
                            <span
                                v-if="!device.has_printer_ip"
                                class="text-foreground"
                            >
                                · IP belum diatur
                            </span>
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>

            <div
                v-if="selectedDevice !== null"
                class="flex flex-wrap items-start justify-between gap-3 rounded-md bg-muted px-4 py-3"
            >
                <div class="min-w-0">
                    <p class="truncate font-semibold text-foreground">
                        {{ selectedDevice.device_name }}
                    </p>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ selectedDevice.device_code }}
                    </p>
                </div>
                <p class="text-right text-sm text-muted-foreground">
                    <span class="block">Pemeriksaan terakhir</span>
                    <time
                        v-if="printerMatchesSelection && printer !== null"
                        class="font-medium text-foreground tabular-nums"
                        :datetime="printer.checked_at"
                    >
                        {{ formatTimeWib(printer.checked_at) }}
                    </time>
                    <span
                        v-else-if="isChecking"
                        class="font-medium text-foreground"
                    >
                        Memeriksa…
                    </span>
                    <span v-else class="font-medium text-foreground">—</span>
                </p>
            </div>

            <dl class="divide-y divide-border rounded-md border border-border">
                <div
                    class="grid gap-1 px-4 py-3 sm:grid-cols-[minmax(9rem,1fr)_2fr] sm:gap-4"
                >
                    <dt class="text-sm text-muted-foreground">
                        Alamat printer
                    </dt>
                    <dd
                        class="text-sm font-medium break-all text-foreground tabular-nums"
                    >
                        {{ printerAddress }}
                    </dd>
                </div>
                <div
                    class="grid gap-1 px-4 py-3 sm:grid-cols-[minmax(9rem,1fr)_2fr] sm:gap-4"
                >
                    <dt class="text-sm text-muted-foreground">
                        Jangkauan jaringan
                    </dt>
                    <dd class="text-sm font-medium text-foreground">
                        {{ printerReachabilityLabel(displayedState) }}
                    </dd>
                </div>
            </dl>

            <p
                v-if="selectedDevice !== null && !selectedDevice.has_printer_ip"
                class="rounded-md border border-warning/30 bg-warning/5 px-3 py-2 text-sm text-foreground"
            >
                Alamat IP printer belum diatur untuk perangkat ini.
            </p>

            <AlertError
                v-if="testPrintError !== null"
                :errors="[testPrintError]"
                :request-id="testPrintErrorRequestId"
            />

            <p
                v-if="isTestPrintUncertain"
                class="rounded-md border border-warning/30 bg-warning/5 px-3 py-2 text-sm text-foreground"
                role="alert"
            >
                Kertas mungkin sudah tercetak sebagian. Periksa printer sebelum
                mencoba lagi.
            </p>

            <p
                v-if="testPrintSuccess !== null"
                class="rounded-md border border-success/30 bg-success/5 px-3 py-2 text-sm font-medium text-success"
                role="status"
                aria-live="polite"
            >
                {{ testPrintSuccess }}
            </p>

            <p class="text-sm text-muted-foreground">
                Slip uji tidak menggunakan data nasabah.
            </p>
        </CardContent>

        <CardFooter
            v-if="devices.length > 0"
            class="flex flex-col gap-3 border-t border-border pt-4 sm:flex-row sm:justify-end"
        >
            <Button
                type="button"
                variant="outline"
                class="min-h-11 w-full sm:w-auto"
                :disabled="
                    selectedDevice === null ||
                    !selectedDevice.has_printer_ip ||
                    isChecking ||
                    isTestPrinting
                "
                @click="emit('recheck')"
            >
                {{ isChecking ? 'Memeriksa printer…' : 'Periksa printer' }}
            </Button>
            <Button
                type="button"
                class="min-h-11 w-full sm:w-auto"
                :disabled="
                    selectedDevice === null ||
                    !selectedDevice.has_printer_ip ||
                    isChecking ||
                    isTestPrinting
                "
                @click="emit('printTestSlip')"
            >
                {{ isTestPrinting ? 'Mengirim slip…' : 'Cetak slip uji' }}
            </Button>
        </CardFooter>
    </Card>
</template>
