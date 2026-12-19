import { effectScope, nextTick } from 'vue';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { apiRequest } from '@/lib/apiClient';
import { index } from '@/routes/bff/transaction-logs';
import type {
    ApiFailureResult,
    ApiSuccessResult,
    TransactionLogData,
} from '@/types/api';

vi.mock('@/lib/apiClient', () => ({
    apiRequest: vi.fn(),
}));

vi.mock('@/routes/bff/transaction-logs', () => ({
    index: vi.fn((options?: { query?: Record<string, string | number> }) => ({
        method: 'get',
        url: `/bff/transaction-logs?${new URLSearchParams(options?.query as Record<string, string> | undefined)}`,
    })),
}));

import { useTransactionLogs } from '@/composables/useTransactionLogs';

const mockedApiRequest = vi.mocked(apiRequest);
const mockedIndex = vi.mocked(index);

function successResult<T>(data: T): ApiSuccessResult<T> {
    return {
        ok: true,
        status: 200,
        message: null,
        data,
        meta: {
            request_id: 'transaction-test',
            pagination: {
                current_page: 1,
                per_page: 15,
                total: 0,
                last_page: 1,
            },
        },
    };
}

function failureResult(): ApiFailureResult {
    return {
        ok: false,
        status: 500,
        message: 'Transaksi belum dapat dimuat.',
        error: { code: 'INTERNAL_ERROR', details: null },
        meta: { request_id: 'transaction-failure' },
    };
}

function createLogs() {
    const scope = effectScope();
    const logs = scope.run(() => useTransactionLogs());

    if (!logs) {
        throw new Error(
            'Expected the transaction log composable to initialise.',
        );
    }

    return { logs, scope };
}

describe('useTransactionLogs', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-12-18T05:00:00.000Z'));
        mockedApiRequest.mockReset();
        mockedIndex.mockClear();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('maps transaction filters and sort into the request', async () => {
        mockedApiRequest.mockResolvedValueOnce(successResult([]));
        const { logs, scope } = createLogs();
        logs.typeFilter.value = 'withdrawal';
        logs.searchText.value = ' Budi ';
        logs.cifText.value = ' 000655 ';
        logs.deviceFilter.value = '4';
        logs.emailFilter.value = 'kiosk@bprad.local';
        logs.ipText.value = ' 192.168.1.90 ';
        logs.sortOrder.value = 'asc';

        await logs.load(3);

        expect(mockedIndex).toHaveBeenCalledWith({
            query: {
                page: 3,
                from: '2026-11-19',
                until: '2026-12-18',
                type: 'withdrawal',
                search: 'Budi',
                cif: '000655',
                lobby_device_id: 4,
                lobby_device_email: 'kiosk@bprad.local',
                ip_address: '192.168.1.90',
                sort: 'asc',
            },
        });
        scope.stop();
    });

    it('resets pagination when a transaction filter changes', async () => {
        mockedApiRequest.mockResolvedValueOnce(successResult([]));
        const { logs, scope } = createLogs();

        logs.applyPreset('today');
        await nextTick();

        expect(mockedIndex).toHaveBeenCalledWith({
            query: { page: 1, from: '2026-12-18', until: '2026-12-18' },
        });
        scope.stop();
    });

    it('applies the last seven days preset in WIB', async () => {
        mockedApiRequest.mockResolvedValueOnce(successResult([]));
        const { logs, scope } = createLogs();

        logs.applyPreset('7');
        await nextTick();

        expect(logs.activePreset.value).toBe('7');
        expect(mockedIndex).toHaveBeenCalledWith({
            query: { page: 1, from: '2026-12-12', until: '2026-12-18' },
        });
        scope.stop();
    });

    it('debounces account searches and returns all time without date bounds', async () => {
        mockedApiRequest
            .mockResolvedValueOnce(successResult([]))
            .mockResolvedValueOnce(successResult([]));
        const { logs, scope } = createLogs();

        logs.searchText.value = '081234567890';
        await nextTick();
        await vi.advanceTimersByTimeAsync(999);
        expect(mockedApiRequest).not.toHaveBeenCalled();
        await vi.advanceTimersByTimeAsync(1);
        await nextTick();

        expect(mockedIndex).toHaveBeenCalledWith({
            query: {
                page: 1,
                from: '2026-11-19',
                until: '2026-12-18',
                search: '081234567890',
            },
        });

        logs.applyPreset('all');
        await nextTick();

        expect(mockedIndex).toHaveBeenLastCalledWith({
            query: { page: 1, search: '081234567890' },
        });
        scope.stop();
    });

    it('keeps the last loaded transactions when a request fails', async () => {
        const previousRows = [{ id: 12 }] as TransactionLogData[];
        mockedApiRequest
            .mockResolvedValueOnce(successResult(previousRows))
            .mockResolvedValueOnce(failureResult());
        const { logs, scope } = createLogs();

        await logs.load(1);
        logs.applyFilters();
        await nextTick();
        await Promise.resolve();

        expect(logs.pageError.value).toBe('Transaksi belum dapat dimuat.');
        expect(logs.pageErrorRequestId.value).toBe('transaction-failure');
        expect(logs.rows.value).toEqual(previousRows);
        scope.stop();
    });

    it('cancels a pending debounced load when the scope is disposed', async () => {
        mockedApiRequest.mockResolvedValue(successResult([]));
        const { logs, scope } = createLogs();

        logs.searchText.value = '081234567890';
        await nextTick();
        scope.stop();
        await vi.advanceTimersByTimeAsync(1000);

        expect(mockedApiRequest).not.toHaveBeenCalled();
    });
});
