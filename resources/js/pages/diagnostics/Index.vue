<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, onMounted } from 'vue';
import AlertError from '@/components/AlertError.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { index } from '@/routes/diagnostics';
import { useDiagnostics } from '@/composables/useDiagnostics';
import DiagnosticsPageSkeleton from './components/DiagnosticsPageSkeleton.vue';
import DiagnosticsSummaryCards from './components/DiagnosticsSummaryCards.vue';
import MasterDiagnosticsCard from './components/MasterDiagnosticsCard.vue';
import PrinterDiagnosticsCard from './components/PrinterDiagnosticsCard.vue';
import RecentDiagnosticsCard from './components/RecentDiagnosticsCard.vue';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Diagnostik',
                href: index(),
            },
        ],
    },
});

const {
    master,
    printer,
    devices,
    recentChecks,
    selectedDeviceId,
    selectedDevice,
    isActionPending,
    hasLoaded,
    isInitialLoading,
    isMasterChecking,
    isPrinterChecking,
    isTestPrinting,
    pageError,
    pageErrorRequestId,
    testPrintError,
    testPrintErrorRequestId,
    isTestPrintUncertain,
    testPrintSuccess,
    load,
    recheckMaster,
    recheckPrinter,
    selectDevice,
    printTestSlip,
} = useDiagnostics();

const pageErrors = computed(() =>
    pageError.value === null ? [] : [pageError.value],
);

onMounted(() => {
    void load();
});
</script>

<template>
    <Head title="Diagnostik perangkat" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <header class="space-y-3 border-b border-border pb-5">
            <p
                class="font-label text-xs font-bold tracking-[0.15em] text-brand-red uppercase"
            >
                Operasional / Diagnostik
            </p>
            <div class="space-y-2">
                <h1 class="text-3xl font-bold tracking-tight text-black">
                    Diagnostik perangkat
                </h1>
                <p class="max-w-3xl text-base text-muted-foreground">
                    Periksa koneksi layanan bank dan kesiapan printer sebelum
                    operasional.
                </p>
            </div>
        </header>

        <DiagnosticsPageSkeleton v-if="isInitialLoading && !hasLoaded" />

        <template v-else-if="!hasLoaded">
            <AlertError :errors="pageErrors" :request-id="pageErrorRequestId" />
            <Card class="border-border bg-card">
                <CardHeader>
                    <CardTitle class="text-lg">
                        Status belum tersedia
                    </CardTitle>
                    <CardDescription>
                        Pemeriksaan belum dapat dimuat. Coba lagi untuk melihat
                        kondisi layanan bank dan printer.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <Button
                        type="button"
                        class="min-h-11"
                        :disabled="isInitialLoading"
                        @click="load"
                    >
                        Coba lagi
                    </Button>
                </CardContent>
            </Card>
        </template>

        <template v-else>
            <AlertError
                v-if="pageError !== null"
                :errors="pageErrors"
                :request-id="pageErrorRequestId"
            />

            <DiagnosticsSummaryCards
                :master="master"
                :printer="printer"
                :selected-device="selectedDevice"
            />

            <section
                class="grid gap-6 xl:grid-cols-2"
                aria-label="Detail pemeriksaan"
            >
                <MasterDiagnosticsCard
                    v-if="master !== null"
                    :master="master"
                    :is-checking="isMasterChecking"
                    :is-action-pending="isActionPending"
                    @recheck="recheckMaster"
                />
                <PrinterDiagnosticsCard
                    :printer="printer"
                    :devices="devices"
                    :selected-device-id="selectedDeviceId"
                    :is-checking="isPrinterChecking"
                    :is-action-pending="isActionPending"
                    :is-test-printing="isTestPrinting"
                    :test-print-error="testPrintError"
                    :test-print-error-request-id="testPrintErrorRequestId"
                    :is-test-print-uncertain="isTestPrintUncertain"
                    :test-print-success="testPrintSuccess"
                    @select-device="selectDevice"
                    @recheck="recheckPrinter"
                    @print-test-slip="printTestSlip"
                />
            </section>

            <RecentDiagnosticsCard :checks="recentChecks" />
        </template>
    </div>
</template>
