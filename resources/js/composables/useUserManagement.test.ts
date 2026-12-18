import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { effectScope, nextTick, type EffectScope } from 'vue';
import type {
    LobbyDeviceData,
    PaginationMeta,
    UserSummaryData,
} from '@/types/api';
import { useUserManagement } from '@/composables/useUserManagement';

const mocks = vi.hoisted(() => ({
    apiRequest: vi.fn(),
    generateTemporaryPassword: vi.fn(() => 'TempPass!2026#9'),
    indexUsers: vi.fn(
        (options?: { query?: Record<string, string | number | boolean> }) => ({
            url: '/bff/users',
            method: 'get',
            query: options?.query,
        }),
    ),
    storeUser: vi.fn(() => ({ url: '/bff/users', method: 'post' })),
    updateUser: vi.fn((params: { user: number }) => ({
        url: `/bff/users/${params.user}`,
        method: 'patch',
    })),
    destroyUser: vi.fn((params: { user: number }) => ({
        url: `/bff/users/${params.user}`,
        method: 'delete',
    })),
    resetUserPassword: vi.fn((params: { user: number }) => ({
        url: `/bff/users/${params.user}/reset-password`,
        method: 'post',
    })),
    indexLobbyDevices: vi.fn(() => ({
        url: '/bff/lobby-devices',
        method: 'get',
    })),
    updateLobbyDevice: vi.fn((params: { lobbyDevice: number }) => ({
        url: `/bff/lobby-devices/${params.lobbyDevice}`,
        method: 'patch',
    })),
}));

vi.mock('@/lib/apiClient', () => ({ apiRequest: mocks.apiRequest }));
vi.mock('@/lib/temporaryPassword', () => ({
    generateTemporaryPassword: mocks.generateTemporaryPassword,
}));
vi.mock('@/composables/useLobbyDevices', () => ({
    EDIT_DEVICE_FIELDS: [
        'device_code',
        'device_name',
        'location',
        'printer_ip',
        'is_active',
    ] as const,
}));
vi.mock('@/routes/bff/users', () => ({
    index: mocks.indexUsers,
    store: mocks.storeUser,
    update: mocks.updateUser,
    destroy: mocks.destroyUser,
    resetPassword: mocks.resetUserPassword,
}));
vi.mock('@/routes/bff/lobby-devices', () => ({
    index: mocks.indexLobbyDevices,
    update: mocks.updateLobbyDevice,
}));

function makeUser(overrides: Partial<UserSummaryData> = {}): UserSummaryData {
    return {
        id: 10,
        name: 'Siti Teller',
        email: 'siti@bpragradhana.test',
        role: { code: 'admin', label: 'Admin' },
        is_active: true,
        must_change_password: false,
        has_active_session: false,
        last_login_ip: '10.0.0.21',
        last_login_at: '2026-12-17T08:00:00+07:00',
        created_at: '2026-12-16T08:00:00+07:00',
        created_by_name: 'Super Admin',
        device_code: null,
        device_name: null,
        ...overrides,
    };
}

function makeDevice(overrides: Partial<LobbyDeviceData> = {}): LobbyDeviceData {
    return {
        id: 4,
        user_id: 22,
        device_code: 'KIOS-04',
        device_name: 'Kios Lobi Barat',
        location: null,
        printer_ip: null,
        is_active: true,
        has_active_session: false,
        last_ip_address: '10.0.0.44',
        last_seen_at: '2026-12-17T09:00:00+07:00',
        user_email: 'kios04@bpragradhana.test',
        created_at: '2026-12-16T08:00:00+07:00',
        ...overrides,
    };
}

function makePagination(
    overrides: Partial<PaginationMeta> = {},
): PaginationMeta {
    return {
        current_page: 1,
        last_page: 1,
        per_page: 15,
        total: 1,
        ...overrides,
    };
}

function okResponse<T>(
    data: T,
    meta: Record<string, unknown> = {},
    message = 'Berhasil.',
) {
    return { ok: true as const, data, message, meta };
}

function failResponse(
    message = 'Terjadi kesalahan.',
    details: Record<string, string[]> | unknown[] | null = null,
    requestId: string | null = 'req-123',
) {
    return {
        ok: false as const,
        message,
        error: { code: 'VALIDATION_ERROR', details },
        meta: { request_id: requestId },
    };
}

function createDeferred<T>() {
    let resolve!: (value: T) => void;
    const promise = new Promise<T>((res) => {
        resolve = res;
    });

    return { promise, resolve };
}

let activeScope: EffectScope | null = null;

function setup() {
    activeScope = effectScope();
    const state = activeScope.run(() => useUserManagement());

    if (state === undefined) {
        throw new Error(
            'Failed to initialize useUserManagement inside effectScope.',
        );
    }

    return state;
}

describe('useUserManagement', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        mocks.apiRequest.mockResolvedValue(
            okResponse([makeUser()], {
                pagination: makePagination(),
                super_admin_count: 1,
            }),
        );
    });

    afterEach(() => {
        activeScope?.stop();
        activeScope = null;
        vi.useRealTimers();
    });

    it('loads paginated users and omits default filter params', async () => {
        const user = makeUser({ id: 7 });
        const pagination = makePagination({
            current_page: 2,
            last_page: 3,
            total: 35,
        });
        mocks.apiRequest.mockResolvedValueOnce(
            okResponse([user], { pagination, super_admin_count: 1 }),
        );

        const vm = setup();
        await vm.load(2);

        expect(mocks.indexUsers).toHaveBeenCalledWith({ query: { page: 2 } });
        expect(vm.users.value).toEqual([user]);
        expect(vm.pagination.value).toEqual(pagination);
        expect(vm.superAdminCount.value).toBe(1);
        expect(vm.currentPage.value).toBe(2);
        expect(vm.isLoading.value).toBe(false);
    });

    it('sends trimmed search, role, and boolean is_active filters', async () => {
        const vm = setup();
        await vm.load(1);

        mocks.indexUsers.mockClear();
        vm.searchText.value = '  andi  ';
        vm.roleFilter.value = 'admin';
        vm.statusFilter.value = 'inactive';
        vm.applyFilters();
        await vi.waitFor(() => expect(vm.isLoading.value).toBe(false));

        expect(mocks.indexUsers).toHaveBeenCalledTimes(1);
        expect(mocks.indexUsers).toHaveBeenCalledWith({
            query: {
                page: 1,
                search: 'andi',
                role: 'admin',
                is_active: false,
            },
        });
    });

    it('stores pageError and request_id when load fails', async () => {
        mocks.apiRequest.mockResolvedValueOnce(
            failResponse('Gagal memuat pengguna.', null, 'req-500'),
        );

        const vm = setup();
        await vm.load(1);

        expect(vm.pageError.value).toBe('Gagal memuat pengguna.');
        expect(vm.pageErrorRequestId.value).toBe('req-500');
        expect(vm.isLoading.value).toBe(false);
    });

    it('skips loading while a mutation action is pending', async () => {
        const pendingDelete =
            createDeferred<
                ReturnType<typeof okResponse<{ deleted: boolean }>>
            >();
        const vm = setup();
        vm.openUserActionDialog(makeUser({ id: 12 }), 'delete');
        mocks.apiRequest.mockReturnValueOnce(pendingDelete.promise);

        const deletePromise = vm.confirmUserAction();
        await vm.load(1);

        expect(mocks.indexUsers).not.toHaveBeenCalled();

        mocks.apiRequest.mockResolvedValueOnce(
            okResponse([], {
                pagination: makePagination({ total: 0 }),
                super_admin_count: 1,
            }),
        );
        pendingDelete.resolve(
            okResponse({ deleted: true }, {}, 'Pengguna dihapus.'),
        );
        await deletePromise;

        expect(mocks.indexUsers).toHaveBeenCalledTimes(1);
    });

    it('ignores stale load responses when a newer request resolves first', async () => {
        const first =
            createDeferred<ReturnType<typeof okResponse<UserSummaryData[]>>>();
        const second =
            createDeferred<ReturnType<typeof okResponse<UserSummaryData[]>>>();
        const staleUser = makeUser({ id: 1, name: 'Stale' });
        const freshUser = makeUser({ id: 2, name: 'Fresh' });

        mocks.apiRequest
            .mockReturnValueOnce(first.promise)
            .mockReturnValueOnce(second.promise);

        const vm = setup();
        const firstLoad = vm.load(1);
        vm.roleFilter.value = 'admin';
        await nextTick();

        second.resolve(
            okResponse([freshUser], {
                pagination: makePagination(),
                super_admin_count: 1,
            }),
        );
        await vi.waitFor(() => expect(vm.isLoading.value).toBe(false));

        expect(vm.users.value).toEqual([freshUser]);

        first.resolve(
            okResponse([staleUser], {
                pagination: makePagination(),
                super_admin_count: 1,
            }),
        );
        await firstLoad;

        expect(vm.users.value).toEqual([freshUser]);
        expect(vm.isLoading.value).toBe(false);
    });

    it('debounces search input and resets timers on rapid typing', async () => {
        vi.useFakeTimers();
        const vm = setup();
        await vm.load(1);
        mocks.indexUsers.mockClear();

        vm.searchText.value = 'an';
        await nextTick();
        await vi.advanceTimersByTimeAsync(200);

        vm.searchText.value = 'andi';
        await nextTick();
        await vi.advanceTimersByTimeAsync(299);
        expect(mocks.indexUsers).not.toHaveBeenCalled();

        await vi.advanceTimersByTimeAsync(1);
        expect(mocks.indexUsers).toHaveBeenCalledTimes(1);
        expect(mocks.indexUsers).toHaveBeenCalledWith({
            query: { page: 1, search: 'andi' },
        });
    });

    it('cancels pending search debounce on applyFilters, dropdown change, and clearFilters', async () => {
        vi.useFakeTimers();
        const vm = setup();
        await vm.load(1);
        mocks.indexUsers.mockClear();

        vm.searchText.value = 'budi';
        await nextTick();
        vm.applyFilters();
        await vi.advanceTimersByTimeAsync(400);
        expect(mocks.indexUsers).toHaveBeenCalledTimes(1);

        mocks.indexUsers.mockClear();
        vm.searchText.value = 'citra';
        await nextTick();
        vm.statusFilter.value = 'active';
        await nextTick();
        await vi.advanceTimersByTimeAsync(400);
        expect(mocks.indexUsers).toHaveBeenCalledTimes(1);
        expect(mocks.indexUsers).toHaveBeenCalledWith({
            query: { page: 1, search: 'citra', is_active: true },
        });

        mocks.indexUsers.mockClear();
        vm.clearFilters();
        await nextTick();
        await vi.advanceTimersByTimeAsync(400);
        expect(mocks.indexUsers).toHaveBeenCalledTimes(1);
        expect(mocks.indexUsers).toHaveBeenCalledWith({ query: { page: 1 } });
    });

    it('creates an admin with generated password and clears sensitive form state on close', async () => {
        const vm = setup();
        vm.openCreateDialog();
        vm.userForm.name = 'Dina Admin';
        vm.userForm.email = 'dina@bpragradhana.test';
        vm.isPasswordVisible.value = true;
        vm.generateFormPassword();

        expect(vm.userForm.password).toBe('TempPass!2026#9');
        mocks.apiRequest
            .mockResolvedValueOnce(
                okResponse(makeUser(), {}, 'Pengguna berhasil dibuat.'),
            )
            .mockResolvedValueOnce(
                okResponse([makeUser()], {
                    pagination: makePagination(),
                    super_admin_count: 1,
                }),
            );

        const created = await vm.submitUserForm();
        await nextTick();

        expect(created).toBe(true);
        expect(mocks.apiRequest).toHaveBeenNthCalledWith(
            1,
            { url: '/bff/users', method: 'post' },
            {
                body: {
                    name: 'Dina Admin',
                    email: 'dina@bpragradhana.test',
                    password: 'TempPass!2026#9',
                    is_active: true,
                },
                suppressErrorToast: true,
            },
        );
        expect(vm.successMessage.value).toBe('Pengguna berhasil dibuat.');
        expect(vm.isUserFormDialogOpen.value).toBe(false);
        expect(vm.userForm.password).toBe('');
        expect(vm.isPasswordVisible.value).toBe(false);
    });

    it('edits an admin without sending password and maps field vs non-field errors', async () => {
        const target = makeUser({
            id: 15,
            name: 'Old Name',
            email: 'old@bpragradhana.test',
        });
        const vm = setup();
        vm.openEditDialog(target);
        vm.userForm.name = 'New Name';

        mocks.apiRequest.mockResolvedValueOnce(
            failResponse('Validasi gagal.', {
                email: ['Email sudah digunakan.'],
            }),
        );
        expect(await vm.submitUserForm()).toBe(false);
        expect(vm.userFormErrors.email).toBe('Email sudah digunakan.');
        expect(vm.mutationError.value).toBeNull();

        mocks.apiRequest.mockResolvedValueOnce(failResponse('Akses ditolak.'));
        expect(await vm.submitUserForm()).toBe(false);
        expect(vm.mutationError.value).toBe('Akses ditolak.');

        mocks.apiRequest
            .mockResolvedValueOnce(
                okResponse(target, {}, 'Pengguna diperbarui.'),
            )
            .mockResolvedValueOnce(
                okResponse([target], {
                    pagination: makePagination(),
                    super_admin_count: 1,
                }),
            );
        expect(await vm.submitUserForm()).toBe(true);
        expect(mocks.updateUser).toHaveBeenCalledWith({ user: 15 });
        expect(mocks.apiRequest.mock.calls[2]?.[1]).toEqual({
            body: {
                name: 'New Name',
                email: 'old@bpragradhana.test',
                is_active: true,
            },
            suppressErrorToast: true,
        });
    });

    it('deactivates, activates, and deletes an admin account', async () => {
        const target = makeUser({
            id: 20,
            name: 'Rina',
            email: 'rina@bpragradhana.test',
        });
        const vm = setup();

        vm.openUserActionDialog(target, 'deactivate');
        mocks.apiRequest.mockResolvedValueOnce(
            failResponse('Gagal menonaktifkan.'),
        );
        expect(await vm.confirmUserAction()).toBe(false);
        expect(vm.isUserActionDialogOpen.value).toBe(true);
        expect(vm.mutationError.value).toBe('Gagal menonaktifkan.');

        mocks.apiRequest
            .mockResolvedValueOnce(
                okResponse(
                    { ...target, is_active: false },
                    {},
                    'Dinonaktifkan.',
                ),
            )
            .mockResolvedValueOnce(
                okResponse([target], {
                    pagination: makePagination(),
                    super_admin_count: 1,
                }),
            );
        expect(await vm.confirmUserAction()).toBe(true);
        expect(vm.isUserActionDialogOpen.value).toBe(false);
        expect(mocks.apiRequest.mock.calls[1]?.[1].body).toEqual({
            name: 'Rina',
            email: 'rina@bpragradhana.test',
            is_active: false,
        });

        mocks.apiRequest
            .mockResolvedValueOnce(okResponse(target, {}, 'Diaktifkan.'))
            .mockResolvedValueOnce(
                okResponse([target], {
                    pagination: makePagination(),
                    super_admin_count: 1,
                }),
            );
        expect(await vm.activateUser(target)).toBe(true);
        expect(mocks.apiRequest.mock.calls[3]?.[1].body.is_active).toBe(true);

        vm.openUserActionDialog(target, 'delete');
        mocks.apiRequest
            .mockResolvedValueOnce(
                okResponse({ deleted: true }, {}, 'Dihapus.'),
            )
            .mockResolvedValueOnce(
                okResponse([], {
                    pagination: makePagination({ total: 0 }),
                    super_admin_count: 1,
                }),
            );
        expect(await vm.confirmUserAction()).toBe(true);
        expect(mocks.destroyUser).toHaveBeenCalledWith({ user: 20 });
        expect(vm.successMessage.value).toBe('Dihapus.');
    });

    it('resets password and separates field validation errors from general errors', async () => {
        const target = makeUser({ id: 30 });
        const vm = setup();
        vm.openResetPasswordDialog(target);
        vm.generateResetPassword();

        mocks.apiRequest.mockResolvedValueOnce(
            failResponse('Validasi gagal.', {
                password: ['Kata sandi terlalu pendek.'],
            }),
        );
        expect(await vm.submitResetPassword()).toBe(false);
        expect(vm.resetPasswordFieldError.value).toBe(
            'Kata sandi terlalu pendek.',
        );
        expect(vm.resetPasswordError.value).toBeNull();

        mocks.apiRequest.mockResolvedValueOnce(
            failResponse('Super Admin dilindungi.'),
        );
        expect(await vm.submitResetPassword()).toBe(false);
        expect(vm.resetPasswordError.value).toBe('Super Admin dilindungi.');

        mocks.apiRequest
            .mockResolvedValueOnce(
                okResponse(target, {}, 'Kata sandi direset.'),
            )
            .mockResolvedValueOnce(
                okResponse([target], {
                    pagination: makePagination(),
                    super_admin_count: 1,
                }),
            );
        expect(await vm.submitResetPassword()).toBe(true);
        await nextTick();
        expect(mocks.resetUserPassword).toHaveBeenCalledWith({ user: 30 });
        expect(vm.isResetPasswordDialogOpen.value).toBe(false);
        expect(vm.resetPasswordForm.password).toBe('');
        expect(vm.resettingUser.value).toBeNull();
    });

    it('loads, edits, and validates paired lobby device accounts from Pengguna', async () => {
        const deviceUser = makeUser({
            id: 22,
            role: { code: 'lobby_device', label: 'Perangkat Lobi' },
        });
        const device = makeDevice({
            id: 4,
            user_id: 22,
            location: null,
            printer_ip: null,
        });
        const vm = setup();

        mocks.apiRequest.mockResolvedValueOnce(
            failResponse('Gagal memuat perangkat.'),
        );
        await vm.openLobbyDeviceEditDialog(deviceUser);
        expect(vm.mutationError.value).toBe('Gagal memuat perangkat.');
        expect(vm.isLobbyDeviceDialogOpen.value).toBe(false);

        mocks.apiRequest.mockResolvedValueOnce(
            okResponse({
                current_device_count: 0,
                max_lobby_devices: 5,
                devices: [],
            }),
        );
        await vm.openLobbyDeviceEditDialog(deviceUser);
        expect(vm.mutationError.value).toBe(
            'Data perangkat kios tidak ditemukan. Muat ulang daftar akun lalu coba lagi.',
        );

        mocks.apiRequest.mockResolvedValueOnce(
            okResponse({
                current_device_count: 1,
                max_lobby_devices: 5,
                devices: [device],
            }),
        );
        await vm.openLobbyDeviceEditDialog(deviceUser);
        expect(vm.isLobbyDeviceDialogOpen.value).toBe(true);
        expect(vm.lobbyDeviceForm.location).toBe('');
        expect(vm.lobbyDeviceForm.printer_ip).toBe('');

        mocks.apiRequest.mockResolvedValueOnce(
            failResponse('Validasi gagal.', {
                printer_ip: ['Alamat IP tidak valid.'],
            }),
        );
        expect(await vm.submitLobbyDeviceEdit()).toBe(false);
        expect(vm.lobbyDeviceErrors.printer_ip).toBe('Alamat IP tidak valid.');

        mocks.apiRequest
            .mockResolvedValueOnce(
                okResponse(device, {}, 'Perangkat diperbarui.'),
            )
            .mockResolvedValueOnce(
                okResponse([deviceUser], {
                    pagination: makePagination(),
                    super_admin_count: 1,
                }),
            );
        expect(await vm.submitLobbyDeviceEdit()).toBe(true);
        await nextTick();
        expect(mocks.updateLobbyDevice).toHaveBeenCalledWith({
            lobbyDevice: 4,
        });
        expect(vm.isLobbyDeviceDialogOpen.value).toBe(false);
        expect(vm.editingLobbyDevice.value).toBeNull();
        expect(vm.lobbyDeviceErrors).toEqual({});
    });

    it('clearFilters resets search, role, and status refs to defaults', async () => {
        const vm = setup();
        await vm.load(1);

        vm.searchText.value = 'andi';
        vm.roleFilter.value = 'admin';
        vm.statusFilter.value = 'inactive';
        await nextTick();
        await vi.waitFor(() => expect(vm.isLoading.value).toBe(false));

        mocks.indexUsers.mockClear();
        vm.clearFilters();

        expect(vm.searchText.value).toBe('');
        expect(vm.roleFilter.value).toBe('all');
        expect(vm.statusFilter.value).toBe('all');

        await vi.waitFor(() => expect(vm.isLoading.value).toBe(false));
        expect(mocks.indexUsers).toHaveBeenCalledWith({
            query: { page: 1 },
        });
    });

    it('reopening create and reset dialogs clears stale errors and passwords', async () => {
        const target = makeUser({ id: 41 });
        const vm = setup();

        vm.openCreateDialog();
        vm.userForm.name = 'Gagal Buat';
        vm.userForm.email = 'gagal@bpragradhana.test';
        vm.userForm.password = 'TempPass!2026#9';
        vm.isPasswordVisible.value = true;
        mocks.apiRequest.mockResolvedValueOnce(
            failResponse('Validasi gagal.', {
                email: ['Email sudah digunakan.'],
            }),
        );
        expect(await vm.submitUserForm()).toBe(false);
        expect(vm.userFormErrors.email).toBe('Email sudah digunakan.');

        vm.openCreateDialog();
        expect(vm.userFormErrors).toEqual({});
        expect(vm.userForm.password).toBe('');
        expect(vm.isPasswordVisible.value).toBe(false);
        expect(vm.editingUser.value).toBeNull();
        expect(vm.mutationError.value).toBeNull();

        vm.openResetPasswordDialog(target);
        vm.resetPasswordForm.password = 'TempPass!2026#9';
        vm.isResetPasswordVisible.value = true;
        mocks.apiRequest.mockResolvedValueOnce(
            failResponse('Validasi gagal.', {
                password: ['Kata sandi terlalu pendek.'],
            }),
        );
        expect(await vm.submitResetPassword()).toBe(false);
        expect(vm.resetPasswordFieldError.value).toBe(
            'Kata sandi terlalu pendek.',
        );

        vm.openResetPasswordDialog(target);
        expect(vm.resetPasswordFieldError.value).toBeNull();
        expect(vm.resetPasswordError.value).toBeNull();
        expect(vm.resetPasswordForm.password).toBe('');
        expect(vm.isResetPasswordVisible.value).toBe(false);
    });
});
