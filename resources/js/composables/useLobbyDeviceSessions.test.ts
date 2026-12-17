import { describe, expect, it, vi } from 'vite-plus/test';
import { apiRequest } from '@/lib/apiClient';
import type {
    ApiFailureResult,
    ApiSuccessResult,
    LobbyDeviceSessionData,
    LobbyDeviceSessionsData,
} from '@/types/api';

vi.mock('@/lib/apiClient', () => ({
    apiRequest: vi.fn(),
}));

vi.mock('@/routes/bff/lobby-device-sessions', () => ({
    index: (options?: { query?: { page: number } }) => ({
        method: 'get',
        url: `/bff/lobby-device-sessions?page=${options?.query?.page ?? 1}`,
    }),
    terminate: (args: { lobbyDeviceSession: number }) => ({
        method: 'post',
        url: `/bff/lobby-device-sessions/${args.lobbyDeviceSession}/terminate`,
    }),
}));

import {
    truncateUserAgent,
    useLobbyDeviceSessions,
} from '@/composables/useLobbyDeviceSessions';

const mockedApiRequest = vi.mocked(apiRequest);

function sessionData(
    overrides: Partial<LobbyDeviceSessionData> = {},
): LobbyDeviceSessionData {
    return {
        id: 2,
        lobby_device_id: 1,
        device_code: 'LOBBY-01',
        device_name: 'Kios Lobi Utama',
        location: 'Lobi Utama',
        account_email: 'lobby-01@bprad.local',
        ip_address: '192.168.1.50',
        user_agent: 'Mozilla/5.0 (Kios Uji)',
        started_at: '2026-12-16T10:00:00+07:00',
        last_activity_at: '2026-12-16T10:14:00+07:00',
        ended_at: null,
        termination_reason: null,
        termination_reason_label: null,
        terminated_by_name: null,
        ...overrides,
    };
}

function listData(
    overrides: Partial<LobbyDeviceSessionsData> = {},
): LobbyDeviceSessionsData {
    return {
        active_sessions: [sessionData()],
        recent_sessions: [],
        ...overrides,
    };
}

function successResult<T>(
    data: T,
    message: string | null = null,
    meta: ApiSuccessResult<T>['meta'] = { request_id: 'sessions-test' },
): ApiSuccessResult<T> {
    return {
        ok: true,
        status: 200,
        message,
        data,
        meta,
    };
}

function listSuccess(page: number): ApiSuccessResult<LobbyDeviceSessionsData> {
    return successResult(listData(), null, {
        request_id: 'sessions-test',
        pagination: {
            current_page: page,
            per_page: 15,
            total: 16,
            last_page: 2,
        },
    });
}

function failureResult(
    code: ApiFailureResult['error']['code'],
    message: string,
): ApiFailureResult {
    return {
        ok: false,
        status: 409,
        message,
        error: { code, details: null },
        meta: { request_id: 'sessions-test' },
    };
}

describe('truncateUserAgent', () => {
    it('handles empty and short values', () => {
        expect(truncateUserAgent(null)).toBe('-');
        expect(truncateUserAgent('  ')).toBe('-');
        expect(truncateUserAgent('Mozilla/5.0')).toBe('Mozilla/5.0');
    });

    it('truncates long values with an ellipsis', () => {
        const long = 'x'.repeat(60);
        const result = truncateUserAgent(long);

        expect(result).toHaveLength(48);
        expect(result.endsWith('…')).toBe(true);
    });
});

describe('useLobbyDeviceSessions', () => {
    it('loads active sessions, recent history, and pagination', async () => {
        mockedApiRequest.mockResolvedValueOnce(listSuccess(1));
        const composable = useLobbyDeviceSessions();

        await composable.load(1);

        expect(mockedApiRequest).toHaveBeenCalledWith(
            { method: 'get', url: '/bff/lobby-device-sessions?page=1' },
            expect.objectContaining({ suppressErrorToast: true }),
        );
        expect(composable.activeSessions.value[0]?.ip_address).toBe(
            '192.168.1.50',
        );
        expect(composable.pagination.value?.total).toBe(16);
        expect(composable.currentPage.value).toBe(1);
        expect(composable.lastPage.value).toBe(2);
    });

    it('shows a page error when loading fails', async () => {
        mockedApiRequest.mockResolvedValueOnce(
            failureResult('INTERNAL_ERROR', 'Terjadi kesalahan pada sistem.'),
        );
        const composable = useLobbyDeviceSessions();

        await composable.load(1);

        expect(composable.pageError.value).toBe(
            'Terjadi kesalahan pada sistem.',
        );
        expect(composable.pageErrorRequestId.value).toBe('sessions-test');
        expect(composable.activeSessions.value).toHaveLength(0);
    });

    it('terminates a session, closes the dialog, and reloads', async () => {
        mockedApiRequest
            .mockResolvedValueOnce(listSuccess(1))
            .mockResolvedValueOnce(
                successResult(
                    sessionData({
                        ended_at: '2026-12-16T10:15:00+07:00',
                        termination_reason: 'remote_admin',
                        termination_reason_label: 'Dihentikan Admin',
                        terminated_by_name: 'Admin Cabang',
                    }),
                    'Sesi kios berhasil diakhiri.',
                ),
            )
            .mockResolvedValueOnce(
                successResult(listData({ active_sessions: [] }), null, {
                    request_id: 'sessions-test',
                    pagination: {
                        current_page: 1,
                        per_page: 15,
                        total: 17,
                        last_page: 2,
                    },
                }),
            );
        const composable = useLobbyDeviceSessions();

        await composable.load(1);
        composable.openTerminateDialog(sessionData());
        const terminated = await composable.confirmTerminate();

        expect(terminated).toBe(true);
        expect(mockedApiRequest).toHaveBeenCalledWith(
            {
                method: 'post',
                url: '/bff/lobby-device-sessions/2/terminate',
            },
            expect.objectContaining({ suppressErrorToast: true }),
        );
        expect(composable.isTerminateDialogOpen.value).toBe(false);
        expect(composable.activeSessions.value).toHaveLength(0);
        expect(composable.successMessage.value).toBe(
            'Sesi kios berhasil diakhiri.',
        );
        expect(composable.terminatingId.value).toBeNull();
    });

    it('keeps the dialog open with a clear message when already ended', async () => {
        mockedApiRequest
            .mockResolvedValueOnce(listSuccess(1))
            .mockResolvedValueOnce(
                failureResult(
                    'SESSION_ALREADY_ENDED',
                    'Sesi kios sudah berakhir.',
                ),
            );
        const composable = useLobbyDeviceSessions();

        await composable.load(1);
        composable.openTerminateDialog(sessionData());
        const terminated = await composable.confirmTerminate();

        expect(terminated).toBe(false);
        expect(composable.isTerminateDialogOpen.value).toBe(true);
        expect(composable.terminateError.value).toBe(
            'Sesi kios sudah berakhir.',
        );
    });

    it('ignores out of range page navigation', async () => {
        mockedApiRequest.mockResolvedValueOnce(listSuccess(1));
        const composable = useLobbyDeviceSessions();

        await composable.load(1);
        const callsAfterLoad = mockedApiRequest.mock.calls.length;

        composable.goToPage(0);
        composable.goToPage(3);

        expect(mockedApiRequest.mock.calls).toHaveLength(callsAfterLoad);
    });
});
