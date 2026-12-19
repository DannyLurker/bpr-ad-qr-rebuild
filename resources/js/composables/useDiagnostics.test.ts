import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { apiRequest } from '@/lib/apiClient';
import {
    index as diagnosticsIndex,
    testPrint as diagnosticsTestPrint,
} from '@/routes/bff/diagnostics';
import type {
    ApiFailureResult,
    ApiMeta,
    ApiResult,
    ApiSuccessResult,
    DiagnosticsData,
    DiagnosticsDeviceOption,
    DiagnosticsMasterData,
    DiagnosticsPrinterData,
    DiagnosticsRecentCheck,
    DiagnosticsTestPrintData,
} from '@/types/api';

vi.mock('@/lib/apiClient', () => ({
    apiRequest: vi.fn(),
}));

import { useDiagnostics } from '@/composables/useDiagnostics';

const mockedApiRequest = vi.mocked(apiRequest);

const masterData = (
    overrides: Partial<DiagnosticsMasterData> = {},
): DiagnosticsMasterData => ({
    mode: 'mock',
    driver_label: 'MockMasterDataClient',
    state: 'simulation',
    http_status: null,
    latency_ms: null,
    host_display: null,
    checked_at: '2026-12-18T10:00:00+07:00',
    ...overrides,
});

const device = (
    id: number,
    overrides: Partial<DiagnosticsDeviceOption> = {},
): DiagnosticsDeviceOption => ({
    id,
    device_code: `KIOS-${id}`,
    device_name: `Kios ${id}`,
    printer_ip: `192.168.10.${id}`,
    has_printer_ip: true,
    ...overrides,
});

const printerData = (
    selectedDevice: DiagnosticsDeviceOption | null = device(1),
    overrides: Partial<DiagnosticsPrinterData> = {},
): DiagnosticsPrinterData => ({
    device:
        selectedDevice === null
            ? null
            : {
                  id: selectedDevice.id,
                  device_code: selectedDevice.device_code,
                  device_name: selectedDevice.device_name,
              },
    state: selectedDevice === null ? 'no_device' : 'reachable',
    printer_address:
        selectedDevice === null ? null : `${selectedDevice.printer_ip}:9100`,
    port: 9100,
    latency_ms: selectedDevice === null ? null : 12,
    checked_at: '2026-12-18T10:00:00+07:00',
    ...overrides,
});

const recentCheck = (
    overrides: Partial<DiagnosticsRecentCheck> = {},
): DiagnosticsRecentCheck => ({
    kind: 'printer_check',
    label: 'Super Admin memeriksa koneksi printer perangkat KIOS-1.',
    result: 'success',
    device_code: 'KIOS-1',
    created_at: '2026-12-18T10:00:00+07:00',
    ...overrides,
});

function diagnosticsData(
    overrides: Partial<DiagnosticsData> = {},
): DiagnosticsData {
    const firstDevice = device(1);

    return {
        master:
            overrides.master === undefined ? masterData() : overrides.master,
        printer:
            overrides.printer === undefined
                ? printerData(firstDevice)
                : overrides.printer,
        devices: overrides.devices ?? [firstDevice],
        recent_checks: overrides.recent_checks ?? [],
    };
}

function successResult<T>(data: T): ApiSuccessResult<T> {
    return {
        ok: true,
        status: 200,
        message: null,
        data,
        meta: { request_id: 'diagnostics-test' },
    };
}

function failureResult(
    message: string,
    overrides: Partial<ApiMeta> = {},
): ApiFailureResult {
    return {
        ok: false,
        status: 502,
        message,
        error: { code: 'BAD_GATEWAY', details: null },
        meta: { request_id: 'diagnostics-failure', ...overrides },
    };
}

describe('useDiagnostics', () => {
    beforeEach(() => {
        mockedApiRequest.mockReset();
    });

    it('loads all status data and selects the resolved printer during the initial request', async () => {
        const data = diagnosticsData({ recent_checks: [recentCheck()] });
        mockedApiRequest.mockResolvedValueOnce(successResult(data));
        const diagnostics = useDiagnostics();

        const load = diagnostics.load();

        expect(diagnostics.isInitialLoading.value).toBe(true);
        await load;

        expect(mockedApiRequest).toHaveBeenCalledWith(
            diagnosticsIndex({ query: { probe: 'all' } }),
            { suppressErrorToast: true },
        );
        expect(diagnostics.master.value).toEqual(data.master);
        expect(diagnostics.printer.value).toEqual(data.printer);
        expect(diagnostics.selectedDeviceId.value).toBe(1);
        expect(diagnostics.selectedDevice.value).toEqual(data.devices[0]);
        expect(diagnostics.recentChecks.value).toEqual(data.recent_checks);
        expect(diagnostics.hasLoaded.value).toBe(true);
        expect(diagnostics.isInitialLoading.value).toBe(false);
    });

    it('rechecks scoped sections and retains the section omitted from each response', async () => {
        const firstDevice = device(1);
        const secondDevice = device(2);
        const initialData = diagnosticsData({
            devices: [firstDevice, secondDevice],
        });
        const updatedMaster = masterData({
            mode: 'http',
            driver_label: 'HttpMasterDataClient',
            state: 'reachable',
            http_status: 404,
            latency_ms: 34,
            host_display: '10.0.0.8',
        });
        const updatedPrinter = printerData(secondDevice, {
            latency_ms: 18,
        });
        const recheckedPrinter = printerData(secondDevice, {
            state: 'unreachable',
            latency_ms: 2000,
        });
        mockedApiRequest
            .mockResolvedValueOnce(successResult(initialData))
            .mockResolvedValueOnce(
                successResult(
                    diagnosticsData({
                        master: updatedMaster,
                        printer: null,
                        devices: [firstDevice, secondDevice],
                        recent_checks: [
                            recentCheck({
                                kind: 'master_check',
                                result: 'success',
                            }),
                        ],
                    }),
                ),
            )
            .mockResolvedValueOnce(
                successResult(
                    diagnosticsData({
                        master: null,
                        printer: updatedPrinter,
                        devices: [firstDevice, secondDevice],
                        recent_checks: [
                            recentCheck({
                                device_code: 'KIOS-2',
                                label: 'Super Admin memeriksa printer KIOS-2.',
                            }),
                        ],
                    }),
                ),
            )
            .mockResolvedValueOnce(
                successResult(
                    diagnosticsData({
                        master: null,
                        printer: recheckedPrinter,
                        devices: [firstDevice, secondDevice],
                        recent_checks: [
                            recentCheck({
                                result: 'failed',
                                device_code: 'KIOS-2',
                            }),
                        ],
                    }),
                ),
            );
        const diagnostics = useDiagnostics();

        await diagnostics.load();
        const originalPrinter = diagnostics.printer.value;
        await diagnostics.recheckMaster();

        expect(mockedApiRequest).toHaveBeenNthCalledWith(
            2,
            diagnosticsIndex({ query: { probe: 'master' } }),
            { suppressErrorToast: true },
        );
        expect(diagnostics.master.value).toEqual(updatedMaster);
        expect(diagnostics.printer.value).toBe(originalPrinter);

        await diagnostics.selectDevice(2);

        expect(mockedApiRequest).toHaveBeenNthCalledWith(
            3,
            diagnosticsIndex({
                query: { probe: 'printer', lobby_device_id: 2 },
            }),
            { suppressErrorToast: true },
        );
        expect(diagnostics.master.value).toEqual(updatedMaster);
        expect(diagnostics.printer.value).toEqual(updatedPrinter);
        expect(diagnostics.selectedDeviceId.value).toBe(2);
        expect(diagnostics.isPrinterChecking.value).toBe(false);

        await diagnostics.recheckPrinter();

        expect(mockedApiRequest).toHaveBeenNthCalledWith(
            4,
            diagnosticsIndex({
                query: { probe: 'printer', lobby_device_id: 2 },
            }),
            { suppressErrorToast: true },
        );
        expect(diagnostics.printer.value).toEqual(recheckedPrinter);
    });

    it('restores the previous device selection when a printer recheck fails', async () => {
        const firstDevice = device(1);
        const secondDevice = device(2);
        mockedApiRequest
            .mockResolvedValueOnce(
                successResult(
                    diagnosticsData({ devices: [firstDevice, secondDevice] }),
                ),
            )
            .mockResolvedValueOnce(
                failureResult('Status printer gagal dimuat.'),
            );
        const diagnostics = useDiagnostics();

        await diagnostics.load();
        const previousPrinter = diagnostics.printer.value;
        await diagnostics.selectDevice(2);

        expect(mockedApiRequest).toHaveBeenNthCalledWith(
            2,
            diagnosticsIndex({
                query: { probe: 'printer', lobby_device_id: 2 },
            }),
            { suppressErrorToast: true },
        );
        expect(diagnostics.selectedDeviceId.value).toBe(1);
        expect(diagnostics.printer.value).toBe(previousPrinter);
        expect(diagnostics.pageError.value).toBe(
            'Status printer gagal dimuat.',
        );
        expect(diagnostics.pageErrorRequestId.value).toBe(
            'diagnostics-failure',
        );
        expect(diagnostics.isPrinterChecking.value).toBe(false);
    });

    it('sends one test print for the selected device and refreshes recent checks after completion', async () => {
        const selectedDevice = device(1);
        const printData: DiagnosticsTestPrintData = {
            printed: true,
            code: 'write_accepted',
            bytes_written: 512,
            latency_ms: 24,
            device_code: selectedDevice.device_code,
            printer_address: '192.168.10.1:9100',
            checked_at: '2026-12-18T10:01:00+07:00',
        };
        const refreshedCheck = recentCheck({
            kind: 'test_print',
            label: 'Super Admin mengirim slip uji ke printer KIOS-1.',
            created_at: '2026-12-18T10:01:00+07:00',
        });
        let resolvePrint: (value: unknown) => void = () => {};
        mockedApiRequest
            .mockResolvedValueOnce(successResult(diagnosticsData()))
            .mockImplementationOnce(
                () =>
                    new Promise((resolve) => {
                        resolvePrint = (value) =>
                            resolve(value as ApiResult<unknown>);
                    }),
            )
            .mockResolvedValueOnce(
                successResult(
                    diagnosticsData({ recent_checks: [refreshedCheck] }),
                ),
            );
        const diagnostics = useDiagnostics();

        await diagnostics.load();
        const print = diagnostics.printTestSlip();

        expect(diagnostics.isTestPrinting.value).toBe(true);
        await diagnostics.printTestSlip();
        expect(mockedApiRequest).toHaveBeenCalledTimes(2);
        expect(mockedApiRequest).toHaveBeenNthCalledWith(
            2,
            diagnosticsTestPrint.post(),
            {
                body: { lobby_device_id: selectedDevice.id },
                suppressErrorToast: true,
            },
        );

        resolvePrint(successResult(printData));
        await print;

        expect(diagnostics.testPrintSuccess.value).toBe(
            'Slip uji terkirim ke printer KIOS-1.',
        );
        expect(diagnostics.recentChecks.value).toEqual([refreshedCheck]);
        expect(diagnostics.isTestPrinting.value).toBe(false);
    });

    it('shows an uncertain print failure while refreshing its audit history', async () => {
        const latestCheck = recentCheck({
            kind: 'test_print',
            label: 'Super Admin gagal mengirim slip uji ke printer KIOS-1.',
            result: 'failed',
        });
        mockedApiRequest
            .mockResolvedValueOnce(successResult(diagnosticsData()))
            .mockResolvedValueOnce(
                failureResult(
                    'Kertas mungkin sudah tercetak sebagian. Periksa printer sebelum mencoba lagi.',
                    {
                        code: 'write_failed',
                        uncertain: true,
                        bytes_written: 128,
                        latency_ms: 31,
                    },
                ),
            )
            .mockResolvedValueOnce(
                successResult(
                    diagnosticsData({ recent_checks: [latestCheck] }),
                ),
            );
        const diagnostics = useDiagnostics();

        await diagnostics.load();
        await diagnostics.printTestSlip();

        expect(diagnostics.testPrintError.value).toBe(
            'Kertas mungkin sudah tercetak sebagian. Periksa printer sebelum mencoba lagi.',
        );
        expect(diagnostics.testPrintErrorRequestId.value).toBe(
            'diagnostics-failure',
        );
        expect(diagnostics.isTestPrintUncertain.value).toBe(true);
        expect(diagnostics.testPrintSuccess.value).toBeNull();
        expect(diagnostics.recentChecks.value).toEqual([latestCheck]);
        expect(diagnostics.isTestPrinting.value).toBe(false);
    });

    it('retains loaded values and surfaces the shared error when a status recheck fails', async () => {
        mockedApiRequest
            .mockResolvedValueOnce(successResult(diagnosticsData()))
            .mockResolvedValueOnce(
                failureResult('Layanan bank belum dapat diperiksa.'),
            );
        const diagnostics = useDiagnostics();

        await diagnostics.load();
        const previousMaster = diagnostics.master.value;
        const previousPrinter = diagnostics.printer.value;
        await diagnostics.recheckMaster();

        expect(diagnostics.master.value).toBe(previousMaster);
        expect(diagnostics.printer.value).toBe(previousPrinter);
        expect(diagnostics.pageError.value).toBe(
            'Layanan bank belum dapat diperiksa.',
        );
        expect(diagnostics.pageErrorRequestId.value).toBe(
            'diagnostics-failure',
        );
        expect(diagnostics.isMasterChecking.value).toBe(false);
    });

    it('flags only the running master recheck while it is pending', async () => {
        let resolveRecheck: (value: unknown) => void = () => {};
        mockedApiRequest
            .mockResolvedValueOnce(successResult(diagnosticsData()))
            .mockImplementationOnce(
                () =>
                    new Promise((resolve) => {
                        resolveRecheck = (value) =>
                            resolve(value as ApiResult<unknown>);
                    }),
            );
        const diagnostics = useDiagnostics();

        await diagnostics.load();
        const recheck = diagnostics.recheckMaster();

        expect(diagnostics.isMasterChecking.value).toBe(true);
        expect(diagnostics.isPrinterChecking.value).toBe(false);
        expect(diagnostics.isTestPrinting.value).toBe(false);

        resolveRecheck(successResult(diagnosticsData()));
        await recheck;

        expect(diagnostics.isMasterChecking.value).toBe(false);
    });

    it('flags only the running printer recheck while it is pending', async () => {
        let resolveRecheck: (value: unknown) => void = () => {};
        mockedApiRequest
            .mockResolvedValueOnce(successResult(diagnosticsData()))
            .mockImplementationOnce(
                () =>
                    new Promise((resolve) => {
                        resolveRecheck = (value) =>
                            resolve(value as ApiResult<unknown>);
                    }),
            );
        const diagnostics = useDiagnostics();

        await diagnostics.load();
        const recheck = diagnostics.recheckPrinter();

        expect(diagnostics.isPrinterChecking.value).toBe(true);
        expect(diagnostics.isMasterChecking.value).toBe(false);
        expect(diagnostics.isTestPrinting.value).toBe(false);

        resolveRecheck(successResult(diagnosticsData()));
        await recheck;

        expect(diagnostics.isPrinterChecking.value).toBe(false);
    });

    it('keeps a null selection and refuses a test print when no device exists', async () => {
        mockedApiRequest.mockResolvedValueOnce(
            successResult(
                diagnosticsData({
                    printer: printerData(null),
                    devices: [],
                }),
            ),
        );
        const diagnostics = useDiagnostics();

        await diagnostics.load();
        await diagnostics.printTestSlip();

        expect(diagnostics.selectedDeviceId.value).toBeNull();
        expect(diagnostics.selectedDevice.value).toBeNull();
        expect(diagnostics.printer.value?.state).toBe('no_device');
        expect(mockedApiRequest).toHaveBeenCalledTimes(1);
    });

    it('ignores printer and test print actions while a master recheck is pending', async () => {
        let resolveRecheck: (value: unknown) => void = () => {};
        mockedApiRequest
            .mockResolvedValueOnce(successResult(diagnosticsData()))
            .mockImplementationOnce(
                () =>
                    new Promise((resolve) => {
                        resolveRecheck = (value) =>
                            resolve(value as ApiResult<unknown>);
                    }),
            );
        const diagnostics = useDiagnostics();

        await diagnostics.load();
        const recheck = diagnostics.recheckMaster();
        await diagnostics.recheckPrinter();
        await diagnostics.printTestSlip();
        await diagnostics.selectDevice(1);

        expect(mockedApiRequest).toHaveBeenCalledTimes(2);

        resolveRecheck(successResult(diagnosticsData()));
        await recheck;
    });

    it('ignores a master recheck while a printer recheck is pending', async () => {
        let resolveRecheck: (value: unknown) => void = () => {};
        mockedApiRequest
            .mockResolvedValueOnce(successResult(diagnosticsData()))
            .mockImplementationOnce(
                () =>
                    new Promise((resolve) => {
                        resolveRecheck = (value) =>
                            resolve(value as ApiResult<unknown>);
                    }),
            );
        const diagnostics = useDiagnostics();

        await diagnostics.load();
        const recheck = diagnostics.recheckPrinter();
        await diagnostics.recheckMaster();

        expect(mockedApiRequest).toHaveBeenCalledTimes(2);

        resolveRecheck(successResult(diagnosticsData()));
        await recheck;
    });

    it('surfaces an initial load failure without loaded values', async () => {
        mockedApiRequest.mockResolvedValueOnce(
            failureResult('Diagnostik belum dapat dimuat.'),
        );
        const diagnostics = useDiagnostics();

        await diagnostics.load();

        expect(diagnostics.hasLoaded.value).toBe(false);
        expect(diagnostics.isInitialLoading.value).toBe(false);
        expect(diagnostics.master.value).toBeNull();
        expect(diagnostics.printer.value).toBeNull();
        expect(diagnostics.pageError.value).toBe(
            'Diagnostik belum dapat dimuat.',
        );
        expect(diagnostics.pageErrorRequestId.value).toBe(
            'diagnostics-failure',
        );
    });
});
