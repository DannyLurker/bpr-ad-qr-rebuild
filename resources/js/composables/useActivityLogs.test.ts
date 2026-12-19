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
import { index } from '@/routes/bff/activity-logs';
import type {
    ActivityLogData,
    ApiFailureResult,
    ApiSuccessResult,
} from '@/types/api';

vi.mock('@/lib/apiClient', () => ({
    apiRequest: vi.fn(),
}));

vi.mock('@/routes/bff/activity-logs', () => ({
    index: vi.fn((options?: { query?: Record<string, string | number> }) => ({
        method: 'get',
        url: `/bff/activity-logs?${new URLSearchParams(options?.query as Record<string, string> | undefined)}`,
    })),
}));

import { useActivityLogs } from '@/composables/useActivityLogs';

const mockedApiRequest = vi.mocked(apiRequest);
const mockedIndex = vi.mocked(index);

function successResult<T>(data: T): ApiSuccessResult<T> {
    return {
        ok: true,
        status: 200,
        message: null,
        data,
        meta: {
            request_id: 'activity-test',
            pagination: {
                current_page: 1,
                per_page: 15,
                total: 16,
                last_page: 2,
            },
        },
    };
}

function failureResult(): ApiFailureResult {
    return {
        ok: false,
        status: 500,
        message: 'Log belum dapat dimuat.',
        error: { code: 'INTERNAL_ERROR', details: null },
        meta: { request_id: 'activity-failure' },
    };
}

function createLogs() {
    const scope = effectScope();
    const logs = scope.run(() => useActivityLogs());

    if (!logs) {
        throw new Error('Expected the activity log composable to initialise.');
    }

    return { logs, scope };
}

describe('useActivityLogs', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-12-18T05:00:00.000Z'));
        mockedApiRequest.mockReset();
        mockedIndex.mockClear();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('loads the default 30 day WIB range and pagination', async () => {
        mockedApiRequest.mockResolvedValueOnce(successResult([]));
        const { logs, scope } = createLogs();

        await logs.load(1);

        expect(mockedIndex).toHaveBeenCalledWith({
            query: { page: 1, from: '2026-11-19', until: '2026-12-18' },
        });
        expect(logs.pagination.value?.total).toBe(16);
        expect(logs.currentPage.value).toBe(1);
        expect(logs.lastPage.value).toBe(2);
        scope.stop();
    });

    it('maps the activity filters and sort order into the request', async () => {
        mockedApiRequest.mockResolvedValueOnce(successResult([]));
        const { logs, scope } = createLogs();
        logs.actorFilter.value = 'system';
        logs.actionGroupFilter.value = 'customer_pin';
        logs.cifText.value = ' 000655 ';
        logs.deviceFilter.value = '4';
        logs.emailFilter.value = 'kiosk@bprad.local';
        logs.ipText.value = ' 192.168.1.80 ';
        logs.sortOrder.value = 'asc';

        await logs.load(1);

        expect(mockedIndex).toHaveBeenCalledWith({
            query: {
                page: 1,
                from: '2026-11-19',
                until: '2026-12-18',
                actor: 'system',
                action_group: 'customer_pin',
                cif: '000655',
                lobby_device_id: 4,
                lobby_device_email: 'kiosk@bprad.local',
                ip_address: '192.168.1.80',
                sort: 'asc',
            },
        });
        scope.stop();
    });

    it('applies the all time preset and restarts from page one', async () => {
        mockedApiRequest.mockResolvedValueOnce(successResult([]));
        const { logs, scope } = createLogs();

        logs.applyPreset('all');
        await nextTick();

        expect(logs.activePreset.value).toBe('all');
        expect(mockedIndex).toHaveBeenCalledWith({ query: { page: 1 } });
        scope.stop();
    });

    it('applies the last seven days preset in WIB and restarts from page one', async () => {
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

    it('debounces CIF and IP text changes and preserves rows when a fetch fails', async () => {
        const existingRow = { id: 9 } as ActivityLogData;
        mockedApiRequest
            .mockResolvedValueOnce(successResult([existingRow]))
            .mockResolvedValueOnce(failureResult());
        const { logs, scope } = createLogs();

        await logs.load(1);
        logs.cifText.value = '000777';
        await nextTick();
        await vi.advanceTimersByTimeAsync(299);
        expect(mockedApiRequest).toHaveBeenCalledTimes(1);
        await vi.advanceTimersByTimeAsync(1);
        await nextTick();

        expect(mockedApiRequest).toHaveBeenCalledTimes(2);
        expect(logs.pageError.value).toBe('Log belum dapat dimuat.');
        expect(logs.pageErrorRequestId.value).toBe('activity-failure');
        expect(logs.rows.value).toEqual([existingRow]);
        scope.stop();
    });

    it('cancels a pending debounced load when the scope is disposed', async () => {
        mockedApiRequest.mockResolvedValue(successResult([]));
        const { logs, scope } = createLogs();

        logs.cifText.value = '000777';
        await nextTick();
        scope.stop();
        await vi.advanceTimersByTimeAsync(1000);

        expect(mockedApiRequest).not.toHaveBeenCalled();
    });
});
