import { describe, expect, it, vi } from 'vite-plus/test';
import { apiRequest } from '@/lib/apiClient';
import type {
    ApiFailureResult,
    ApiSuccessResult,
    SystemSettingsData,
} from '@/types/api';

vi.mock('@/lib/apiClient', () => ({
    apiRequest: vi.fn(),
}));

vi.mock('@/routes/bff/settings', () => ({
    show: () => ({ method: 'get', url: '/bff/settings' }),
    update: () => ({ method: 'put', url: '/bff/settings' }),
}));

import { useSystemSettings } from '@/composables/useSystemSettings';

const mockedApiRequest = vi.mocked(apiRequest);

function settingsData(
    overrides: Partial<SystemSettingsData> = {},
): SystemSettingsData {
    return {
        max_lobby_devices: 10,
        kiosk_idle_timeout_seconds: 120,
        pin_max_failed_attempts: 5,
        pin_lockout_minutes: 15,
        current_device_count: 3,
        updated_at: '2026-12-16T10:15:00+07:00',
        updated_by_name: 'Super Admin Cabang',
        ...overrides,
    };
}

function successResult<T>(
    data: T,
    message: string | null = null,
): ApiSuccessResult<T> {
    return {
        ok: true,
        status: 200,
        message,
        data,
        meta: { request_id: 'settings-test' },
    };
}

function failureResult(
    message: string,
    details: ApiFailureResult['error']['details'] = null,
): ApiFailureResult {
    return {
        ok: false,
        status: 422,
        message,
        error: { code: 'VALIDATION_ERROR', details },
        meta: { request_id: 'settings-test' },
    };
}

describe('useSystemSettings', () => {
    it('loads settings into the form', async () => {
        mockedApiRequest.mockResolvedValueOnce(successResult(settingsData()));
        const composable = useSystemSettings();

        await composable.load();

        expect(composable.settings.value?.current_device_count).toBe(3);
        expect(composable.form.max_lobby_devices).toBe(10);
        expect(composable.form.kiosk_idle_timeout_seconds).toBe(120);
        expect(composable.pageError.value).toBeNull();
        expect(composable.isLoading.value).toBe(false);
    });

    it('shows a page error when loading fails', async () => {
        mockedApiRequest.mockResolvedValueOnce(
            failureResult('Pengaturan sistem gagal dimuat.'),
        );
        const composable = useSystemSettings();

        await composable.load();

        expect(composable.settings.value).toBeNull();
        expect(composable.pageError.value).toBe(
            'Pengaturan sistem gagal dimuat.',
        );
        expect(composable.pageErrorRequestId.value).toBe('settings-test');
    });

    it('saves and applies the returned settings', async () => {
        mockedApiRequest
            .mockResolvedValueOnce(successResult(settingsData()))
            .mockResolvedValueOnce(
                successResult(
                    settingsData({ kiosk_idle_timeout_seconds: 180 }),
                    'Pengaturan sistem berhasil disimpan.',
                ),
            );
        const composable = useSystemSettings();

        await composable.load();
        composable.form.kiosk_idle_timeout_seconds = 180;
        await composable.save();

        expect(mockedApiRequest).toHaveBeenLastCalledWith(
            { method: 'put', url: '/bff/settings' },
            expect.objectContaining({
                body: expect.objectContaining({
                    kiosk_idle_timeout_seconds: 180,
                }),
            }),
        );
        expect(composable.settings.value?.kiosk_idle_timeout_seconds).toBe(180);
        expect(composable.successMessage.value).toBe(
            'Pengaturan sistem berhasil disimpan.',
        );
        expect(composable.isSaving.value).toBe(false);
    });

    it('maps validation details to the first field error', async () => {
        mockedApiRequest
            .mockResolvedValueOnce(successResult(settingsData()))
            .mockResolvedValueOnce(
                failureResult('Data yang dikirim tidak valid.', {
                    max_lobby_devices: [
                        'Jumlah maksimum perangkat kios tidak valid.',
                    ],
                }),
            );
        const composable = useSystemSettings();

        await composable.load();
        await composable.save();

        expect(composable.fieldErrors.max_lobby_devices).toBe(
            'Jumlah maksimum perangkat kios tidak valid.',
        );
        expect(composable.pageError.value).toBeNull();
    });

    it('shows a page error for a non validation save failure', async () => {
        mockedApiRequest
            .mockResolvedValueOnce(successResult(settingsData()))
            .mockResolvedValueOnce(
                failureResult('Terjadi kesalahan pada sistem.'),
            );
        const composable = useSystemSettings();

        await composable.load();
        await composable.save();

        expect(composable.pageError.value).toBe(
            'Terjadi kesalahan pada sistem.',
        );
        expect(composable.successMessage.value).toBeNull();
    });
});
