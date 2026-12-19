import { computed, ref } from 'vue';
import { apiRequest } from '@/lib/apiClient';
import {
    index as diagnosticsIndex,
    testPrint as diagnosticsTestPrint,
} from '@/routes/bff/diagnostics';
import type {
    DiagnosticsData,
    DiagnosticsDeviceOption,
    DiagnosticsMasterData,
    DiagnosticsPrinterData,
    DiagnosticsRecentCheck,
    DiagnosticsTestPrintData,
} from '@/types/api';

type ProbeScope = 'all' | 'master' | 'printer';

export function useDiagnostics() {
    const master = ref<DiagnosticsMasterData | null>(null);
    const printer = ref<DiagnosticsPrinterData | null>(null);
    const devices = ref<DiagnosticsDeviceOption[]>([]);
    const recentChecks = ref<DiagnosticsRecentCheck[]>([]);
    const selectedDeviceId = ref<number | null>(null);
    const hasLoaded = ref(false);
    const isInitialLoading = ref(false);
    const isMasterChecking = ref(false);
    const isPrinterChecking = ref(false);
    const isTestPrinting = ref(false);
    const pageError = ref<string | null>(null);
    const pageErrorRequestId = ref<string | null>(null);
    const testPrintError = ref<string | null>(null);
    const testPrintErrorRequestId = ref<string | null>(null);
    const isTestPrintUncertain = ref(false);
    const testPrintSuccess = ref<string | null>(null);

    const selectedDevice = computed(
        () =>
            devices.value.find(
                (device) => device.id === selectedDeviceId.value,
            ) ?? null,
    );
    const isActionPending = computed(
        () =>
            isMasterChecking.value ||
            isPrinterChecking.value ||
            isTestPrinting.value,
    );

    async function fetchStatus(
        probe: ProbeScope,
        lobbyDeviceId?: number,
    ): Promise<boolean> {
        const firstLoad = !hasLoaded.value && probe === 'all';
        pageError.value = null;
        pageErrorRequestId.value = null;
        isInitialLoading.value = firstLoad;

        try {
            const query: Record<string, string | number> = { probe };

            if (lobbyDeviceId !== undefined) {
                query.lobby_device_id = lobbyDeviceId;
            }

            const result = await apiRequest<DiagnosticsData>(
                diagnosticsIndex({ query }),
                { suppressErrorToast: true },
            );

            if (!result.ok) {
                pageError.value = result.message;
                pageErrorRequestId.value = result.meta?.request_id ?? null;

                return false;
            }

            if (result.data.master !== null) {
                master.value = result.data.master;
            }

            if (result.data.printer !== null) {
                printer.value = result.data.printer;
                selectedDeviceId.value = result.data.printer.device?.id ?? null;
            }

            devices.value = result.data.devices;
            recentChecks.value = result.data.recent_checks;
            hasLoaded.value = true;

            return true;
        } finally {
            isInitialLoading.value = false;
        }
    }

    async function load(): Promise<void> {
        await fetchStatus('all');
    }

    async function recheckMaster(): Promise<void> {
        if (
            isMasterChecking.value ||
            isPrinterChecking.value ||
            isTestPrinting.value
        ) {
            return;
        }

        isMasterChecking.value = true;

        try {
            await fetchStatus('master');
        } finally {
            isMasterChecking.value = false;
        }
    }

    async function recheckPrinter(): Promise<void> {
        if (
            selectedDeviceId.value === null ||
            isMasterChecking.value ||
            isPrinterChecking.value ||
            isTestPrinting.value
        ) {
            return;
        }

        isPrinterChecking.value = true;

        try {
            await fetchStatus('printer', selectedDeviceId.value);
        } finally {
            isPrinterChecking.value = false;
        }
    }

    async function selectDevice(deviceId: number): Promise<void> {
        if (
            isMasterChecking.value ||
            isPrinterChecking.value ||
            isTestPrinting.value
        ) {
            return;
        }

        const previousDeviceId = selectedDeviceId.value;
        selectedDeviceId.value = deviceId;
        testPrintError.value = null;
        testPrintErrorRequestId.value = null;
        isTestPrintUncertain.value = false;
        testPrintSuccess.value = null;
        isPrinterChecking.value = true;

        try {
            const loaded = await fetchStatus('printer', deviceId);

            if (!loaded) {
                selectedDeviceId.value = previousDeviceId;
            }
        } finally {
            isPrinterChecking.value = false;
        }
    }

    async function printTestSlip(): Promise<void> {
        const deviceId = selectedDeviceId.value;

        if (
            deviceId === null ||
            !selectedDevice.value?.has_printer_ip ||
            isMasterChecking.value ||
            isPrinterChecking.value ||
            isTestPrinting.value
        ) {
            return;
        }

        pageError.value = null;
        pageErrorRequestId.value = null;
        testPrintError.value = null;
        testPrintErrorRequestId.value = null;
        isTestPrintUncertain.value = false;
        testPrintSuccess.value = null;
        isTestPrinting.value = true;

        try {
            const result = await apiRequest<DiagnosticsTestPrintData>(
                diagnosticsTestPrint.post(),
                {
                    body: { lobby_device_id: deviceId },
                    suppressErrorToast: true,
                },
            );

            if (!result.ok) {
                testPrintError.value = result.message;
                testPrintErrorRequestId.value = result.meta?.request_id ?? null;
                isTestPrintUncertain.value = result.meta?.uncertain === true;
            } else {
                testPrintSuccess.value = `Slip uji terkirim ke printer ${result.data.device_code}.`;
            }
        } finally {
            isTestPrinting.value = false;
        }

        await fetchStatus('all', deviceId);
    }

    return {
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
    };
}
