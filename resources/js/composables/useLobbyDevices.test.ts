import { describe, expect, it, vi } from 'vite-plus/test';
import { apiRequest } from '@/lib/apiClient';
import type {
    ApiFailureResult,
    ApiSuccessResult,
    LobbyDeviceData,
    LobbyDevicesData,
} from '@/types/api';

vi.mock('@/lib/apiClient', () => ({
    apiRequest: vi.fn(),
}));

vi.mock('@/routes/bff/lobby-devices', () => ({
    index: () => ({ method: 'get', url: '/bff/lobby-devices' }),
    store: () => ({ method: 'post', url: '/bff/lobby-devices' }),
    update: (args: { lobbyDevice: number }) => ({
        method: 'patch',
        url: `/bff/lobby-devices/${args.lobbyDevice}`,
    }),
    destroy: (args: { lobbyDevice: number }) => ({
        method: 'delete',
        url: `/bff/lobby-devices/${args.lobbyDevice}`,
    }),
}));

import { useLobbyDevices } from '@/composables/useLobbyDevices';

const mockedApiRequest = vi.mocked(apiRequest);

function deviceData(overrides: Partial<LobbyDeviceData> = {}): LobbyDeviceData {
    return {
        id: 1,
        user_id: 3,
        device_code: 'LOBBY-01',
        device_name: 'Kios Lobi Utama',
        location: 'Lobi Utama',
        printer_ip: '192.168.1.50',
        is_active: true,
        has_active_session: false,
        last_ip_address: null,
        last_seen_at: null,
        user_email: 'lobby-01@bprad.local',
        created_at: '2026-12-16T10:15:00+07:00',
        ...overrides,
    };
}

function listData(overrides: Partial<LobbyDevicesData> = {}): LobbyDevicesData {
    return {
        current_device_count: 1,
        max_lobby_devices: 10,
        devices: [deviceData()],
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
        meta: { request_id: 'devices-test' },
    };
}

function failureResult(
    code: ApiFailureResult['error']['code'],
    message: string,
    details: ApiFailureResult['error']['details'] = null,
): ApiFailureResult {
    return {
        ok: false,
        status: 422,
        message,
        error: { code, details },
        meta: { request_id: 'devices-test' },
    };
}

describe('useLobbyDevices', () => {
    it('loads the device list and quota counts', async () => {
        mockedApiRequest.mockResolvedValueOnce(
            successResult(listData({ current_device_count: 10 })),
        );
        const composable = useLobbyDevices();

        await composable.load();

        expect(composable.devices.value).toHaveLength(1);
        expect(composable.currentDeviceCount.value).toBe(10);
        expect(composable.maxLobbyDevices.value).toBe(10);
        expect(composable.isAtCapacity.value).toBe(true);
        expect(composable.pageError.value).toBeNull();
    });

    it('shows a page error with request id when loading fails', async () => {
        mockedApiRequest.mockResolvedValueOnce(
            failureResult('INTERNAL_ERROR', 'Terjadi kesalahan pada sistem.'),
        );
        const composable = useLobbyDevices();

        await composable.load();

        expect(composable.pageError.value).toBe(
            'Terjadi kesalahan pada sistem.',
        );
        expect(composable.pageErrorRequestId.value).toBe('devices-test');
        expect(composable.devices.value).toHaveLength(0);
    });

    it('creates a device, closes the dialog, and reloads the list', async () => {
        mockedApiRequest
            .mockResolvedValueOnce(successResult(listData()))
            .mockResolvedValueOnce(
                successResult(deviceData(), 'Perangkat kios berhasil dibuat.'),
            )
            .mockResolvedValueOnce(
                successResult(listData({ current_device_count: 2 })),
            );
        const composable = useLobbyDevices();

        await composable.load();
        composable.openCreateDialog();
        composable.createForm.device_code = 'LOBBY-02';
        const created = await composable.submitCreate();

        expect(created).toBe(true);
        expect(composable.isCreateDialogOpen.value).toBe(false);
        expect(composable.currentDeviceCount.value).toBe(2);
        expect(composable.successMessage.value).toBe(
            'Perangkat kios berhasil dibuat.',
        );
        expect(composable.pendingAction.value).toBeNull();
    });

    it('keeps the create dialog open with a capacity error at quota', async () => {
        mockedApiRequest
            .mockResolvedValueOnce(successResult(listData()))
            .mockResolvedValueOnce(
                failureResult(
                    'MAX_LOBBY_DEVICES_REACHED',
                    'Jumlah perangkat kios telah mencapai batas maksimum.',
                ),
            );
        const composable = useLobbyDevices();

        await composable.load();
        composable.openCreateDialog();
        const created = await composable.submitCreate();

        expect(created).toBe(false);
        expect(composable.isCreateDialogOpen.value).toBe(true);
        expect(composable.capacityError.value).toBe(
            'Jumlah perangkat kios telah mencapai batas maksimum.',
        );
        expect(composable.createErrors.device_code).toBeUndefined();
    });

    it('maps create validation details to field errors', async () => {
        mockedApiRequest
            .mockResolvedValueOnce(successResult(listData()))
            .mockResolvedValueOnce(
                failureResult(
                    'VALIDATION_ERROR',
                    'Data yang dikirim tidak valid.',
                    {
                        device_code: ['Kode perangkat sudah digunakan.'],
                    },
                ),
            );
        const composable = useLobbyDevices();

        await composable.load();
        composable.openCreateDialog();
        await composable.submitCreate();

        expect(composable.createErrors.device_code).toBe(
            'Kode perangkat sudah digunakan.',
        );
        expect(composable.mutationError.value).toBeNull();
    });

    it('fills the edit form from the selected device and saves', async () => {
        mockedApiRequest
            .mockResolvedValueOnce(successResult(listData()))
            .mockResolvedValueOnce(
                successResult(
                    deviceData({ device_name: 'Nama Baru' }),
                    'Perangkat kios berhasil diperbarui.',
                ),
            )
            .mockResolvedValueOnce(successResult(listData()));
        const composable = useLobbyDevices();

        await composable.load();
        composable.openEditDialog(deviceData());

        expect(composable.editForm.device_code).toBe('LOBBY-01');
        expect(composable.editForm.is_active).toBe(true);

        composable.editForm.device_name = 'Nama Baru';
        const saved = await composable.submitEdit();

        expect(saved).toBe(true);
        expect(mockedApiRequest).toHaveBeenCalledWith(
            { method: 'patch', url: '/bff/lobby-devices/1' },
            expect.objectContaining({
                body: expect.objectContaining({ device_name: 'Nama Baru' }),
            }),
        );
        expect(composable.isEditDialogOpen.value).toBe(false);
        expect(composable.editingDevice.value).toBeNull();
    });

    it('deletes the selected device and reloads the list', async () => {
        mockedApiRequest
            .mockResolvedValueOnce(successResult(listData()))
            .mockResolvedValueOnce(
                successResult(
                    { deleted: true },
                    'Perangkat kios berhasil dihapus.',
                ),
            )
            .mockResolvedValueOnce(
                successResult(
                    listData({ current_device_count: 0, devices: [] }),
                ),
            );
        const composable = useLobbyDevices();

        await composable.load();
        composable.openDeleteDialog(deviceData());
        const deleted = await composable.confirmDelete();

        expect(deleted).toBe(true);
        expect(mockedApiRequest).toHaveBeenCalledWith(
            { method: 'delete', url: '/bff/lobby-devices/1' },
            expect.objectContaining({ suppressErrorToast: true }),
        );
        expect(composable.isDeleteDialogOpen.value).toBe(false);
        expect(composable.devices.value).toHaveLength(0);
        expect(composable.successMessage.value).toBe(
            'Perangkat kios berhasil dihapus.',
        );
    });
});
