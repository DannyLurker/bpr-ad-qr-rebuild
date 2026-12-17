import { computed, onScopeDispose, reactive, ref, watch } from 'vue';
import { apiRequest } from '@/lib/apiClient';
import {
    EDIT_DEVICE_FIELDS,
    type EditLobbyDeviceForm,
} from '@/composables/useLobbyDevices';
import { generateTemporaryPassword } from '@/lib/temporaryPassword';
import {
    index as indexLobbyDevices,
    update as updateLobbyDevice,
} from '@/routes/bff/lobby-devices';
import {
    destroy,
    index,
    resetPassword as resetUserPassword,
    store,
    update,
} from '@/routes/bff/users';
import type {
    ApiFailureResult,
    LobbyDeviceData,
    LobbyDevicesData,
    PaginationMeta,
    ResetUserPasswordRequest,
    StoreUserRequest,
    UpdateUserRequest,
    UserDeletedData,
    UserRoleData,
    UserSummaryData,
} from '@/types/api';

type RoleFilter = 'all' | UserRoleData['code'];
type StatusFilter = 'all' | 'active' | 'inactive';
type PendingAction =
    | 'create'
    | 'update'
    | 'activate'
    | 'deactivate'
    | 'delete'
    | 'reset-password'
    | 'load-device'
    | 'update-device'
    | null;
type UserAction = 'deactivate' | 'delete';

interface UserForm {
    name: string;
    email: string;
    password: string;
    is_active: boolean;
}

const FORM_FIELDS = ['name', 'email', 'password', 'is_active'] as const;
const SEARCH_DEBOUNCE_MS = 300;

function blankForm(): UserForm {
    return {
        name: '',
        email: '',
        password: '',
        is_active: true,
    };
}

function fieldErrors(
    details: ApiFailureResult['error']['details'],
    fields: readonly string[],
): Record<string, string> {
    const errors: Record<string, string> = {};

    if (details === null || Array.isArray(details)) {
        return errors;
    }

    for (const field of fields) {
        const messages = (details as Record<string, unknown>)[field];

        if (Array.isArray(messages) && typeof messages[0] === 'string') {
            errors[field] = messages[0];
        }
    }

    return errors;
}

function clearRecord(record: Record<string, string>): void {
    for (const key of Object.keys(record)) {
        delete record[key];
    }
}

export function useUserManagement() {
    const users = ref<UserSummaryData[]>([]);
    const pagination = ref<PaginationMeta | null>(null);
    const superAdminCount = ref<number | null>(null);
    const currentPage = ref(1);
    const searchText = ref('');
    const roleFilter = ref<RoleFilter>('all');
    const statusFilter = ref<StatusFilter>('all');

    const isLoading = ref(false);
    const pageError = ref<string | null>(null);
    const pageErrorRequestId = ref<string | null>(null);
    const successMessage = ref<string | null>(null);
    const pendingAction = ref<PendingAction>(null);
    const mutationError = ref<string | null>(null);

    const isUserFormDialogOpen = ref(false);
    const editingUser = ref<UserSummaryData | null>(null);
    const userForm = reactive<UserForm>(blankForm());
    const userFormErrors = reactive<Record<string, string>>({});
    const isPasswordVisible = ref(false);

    const actionTarget = ref<UserSummaryData | null>(null);
    const userAction = ref<UserAction | null>(null);
    const isUserActionDialogOpen = ref(false);

    const resettingUser = ref<UserSummaryData | null>(null);
    const resetPasswordForm = reactive<ResetUserPasswordRequest>({
        password: '',
    });
    const resetPasswordError = ref<string | null>(null);
    const resetPasswordFieldError = ref<string | null>(null);
    const isResetPasswordVisible = ref(false);
    const isResetPasswordDialogOpen = ref(false);
    const isLobbyDeviceDialogOpen = ref(false);
    const editingLobbyDevice = ref<LobbyDeviceData | null>(null);
    const lobbyDeviceForm = reactive<EditLobbyDeviceForm>({
        device_code: '',
        device_name: '',
        location: '',
        printer_ip: '',
        is_active: true,
    });
    const lobbyDeviceErrors = reactive<Record<string, string>>({});

    const isBusy = computed(
        () => isLoading.value || pendingAction.value !== null,
    );

    let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null;
    let latestLoadId = 0;
    let appliedFilterKey = '';

    function buildFilterKey(): string {
        return `${searchText.value.trim()}\0${String(roleFilter.value)}\0${statusFilter.value}`;
    }

    function clearSearchDebounce(): void {
        if (searchDebounceTimer !== null) {
            clearTimeout(searchDebounceTimer);
            searchDebounceTimer = null;
        }
    }

    onScopeDispose(() => {
        clearSearchDebounce();
    });

    watch(searchText, () => {
        clearSearchDebounce();

        if (buildFilterKey() === appliedFilterKey) {
            return;
        }

        searchDebounceTimer = setTimeout(() => {
            searchDebounceTimer = null;
            void load(1);
        }, SEARCH_DEBOUNCE_MS);
    });

    watch([roleFilter, statusFilter], () => {
        clearSearchDebounce();

        if (buildFilterKey() === appliedFilterKey) {
            return;
        }

        void load(1);
    });

    watch(isUserFormDialogOpen, (isOpen) => {
        if (!isOpen) {
            userForm.password = '';
            isPasswordVisible.value = false;
        }
    });

    watch(isResetPasswordDialogOpen, (isOpen) => {
        if (!isOpen) {
            resetPasswordForm.password = '';
            resetPasswordError.value = null;
            resetPasswordFieldError.value = null;
            isResetPasswordVisible.value = false;
            resettingUser.value = null;
        }
    });

    watch(isLobbyDeviceDialogOpen, (isOpen) => {
        if (!isOpen) {
            editingLobbyDevice.value = null;
            clearRecord(lobbyDeviceErrors);
        }
    });

    function setUsersFromResult(
        data: UserSummaryData[],
        meta: Record<string, unknown>,
    ): void {
        users.value = data;
        pagination.value =
            (meta.pagination as PaginationMeta | undefined) ?? null;
        superAdminCount.value =
            typeof meta.super_admin_count === 'number'
                ? meta.super_admin_count
                : null;
        currentPage.value = pagination.value?.current_page ?? 1;
    }

    async function load(page = currentPage.value): Promise<void> {
        if (pendingAction.value !== null) {
            return;
        }

        const requestId = ++latestLoadId;
        appliedFilterKey = buildFilterKey();
        pageError.value = null;
        pageErrorRequestId.value = null;
        isLoading.value = true;

        const query: Record<string, string | number | boolean> = { page };
        const trimmedSearch = searchText.value.trim();

        if (trimmedSearch !== '') {
            query.search = trimmedSearch;
        }

        if (roleFilter.value !== 'all') {
            query.role = roleFilter.value;
        }

        if (statusFilter.value !== 'all') {
            query.is_active = statusFilter.value === 'active';
        }

        try {
            const result = await apiRequest<UserSummaryData[]>(
                index({ query }),
                { suppressErrorToast: true },
            );

            if (requestId !== latestLoadId) {
                return;
            }

            if (!result.ok) {
                pageError.value = result.message;
                pageErrorRequestId.value = result.meta?.request_id ?? null;

                return;
            }

            setUsersFromResult(result.data, result.meta);
        } finally {
            if (requestId === latestLoadId) {
                isLoading.value = false;
            }
        }
    }

    function applyFilters(): void {
        clearSearchDebounce();
        void load(1);
    }

    function clearFilters(): void {
        clearSearchDebounce();
        searchText.value = '';
        roleFilter.value = 'all';
        statusFilter.value = 'all';
        void load(1);
    }

    function openCreateDialog(): void {
        editingUser.value = null;
        Object.assign(userForm, blankForm());
        clearRecord(userFormErrors);
        mutationError.value = null;
        isPasswordVisible.value = false;
        isUserFormDialogOpen.value = true;
    }

    function openEditDialog(user: UserSummaryData): void {
        editingUser.value = user;
        Object.assign(userForm, {
            name: user.name,
            email: user.email,
            password: '',
            is_active: user.is_active,
        });
        clearRecord(userFormErrors);
        mutationError.value = null;
        isPasswordVisible.value = false;
        isUserFormDialogOpen.value = true;
    }

    function generateFormPassword(): void {
        userForm.password = generateTemporaryPassword();
        clearRecord(userFormErrors);
    }

    function generateResetPassword(): void {
        resetPasswordForm.password = generateTemporaryPassword();
        resetPasswordFieldError.value = null;
        resetPasswordError.value = null;
    }

    async function submitUserForm(): Promise<boolean> {
        if (pendingAction.value !== null) {
            return false;
        }

        clearRecord(userFormErrors);
        mutationError.value = null;
        const isEditing = editingUser.value !== null;
        pendingAction.value = isEditing ? 'update' : 'create';

        try {
            const result = isEditing
                ? await apiRequest<UserSummaryData>(
                      update({ user: editingUser.value!.id }),
                      {
                          body: {
                              name: userForm.name,
                              email: userForm.email,
                              is_active: userForm.is_active,
                          } satisfies UpdateUserRequest,
                          suppressErrorToast: true,
                      },
                  )
                : await apiRequest<UserSummaryData>(store(), {
                      body: {
                          name: userForm.name,
                          email: userForm.email,
                          password: userForm.password,
                          is_active: userForm.is_active,
                      } satisfies StoreUserRequest,
                      suppressErrorToast: true,
                  });

            if (!result.ok) {
                const errors = fieldErrors(result.error.details, FORM_FIELDS);
                Object.assign(userFormErrors, errors);

                if (Object.keys(errors).length === 0) {
                    mutationError.value = result.message;
                }

                return false;
            }

            successMessage.value =
                result.message ?? 'Pengguna berhasil disimpan.';
            isUserFormDialogOpen.value = false;
            pendingAction.value = null;
            await load(currentPage.value);

            return true;
        } finally {
            pendingAction.value = null;
        }
    }

    function openUserActionDialog(
        user: UserSummaryData,
        action: UserAction,
    ): void {
        actionTarget.value = user;
        userAction.value = action;
        mutationError.value = null;
        isUserActionDialogOpen.value = true;
    }

    async function confirmUserAction(): Promise<boolean> {
        const user = actionTarget.value;
        const action = userAction.value;

        if (pendingAction.value !== null || user === null || action === null) {
            return false;
        }

        mutationError.value = null;
        pendingAction.value = action;

        try {
            const result =
                action === 'delete'
                    ? await apiRequest<UserDeletedData>(
                          destroy({ user: user.id }),
                          { suppressErrorToast: true },
                      )
                    : await apiRequest<UserSummaryData>(
                          update({ user: user.id }),
                          {
                              body: {
                                  name: user.name,
                                  email: user.email,
                                  is_active: false,
                              },
                              suppressErrorToast: true,
                          },
                      );

            if (!result.ok) {
                mutationError.value = result.message;

                return false;
            }

            successMessage.value =
                result.message ??
                (action === 'delete'
                    ? 'Pengguna berhasil dihapus.'
                    : 'Pengguna berhasil dinonaktifkan.');
            isUserActionDialogOpen.value = false;
            actionTarget.value = null;
            userAction.value = null;
            pendingAction.value = null;
            await load(currentPage.value);

            return true;
        } finally {
            pendingAction.value = null;
        }
    }

    async function activateUser(user: UserSummaryData): Promise<boolean> {
        if (pendingAction.value !== null) {
            return false;
        }

        pendingAction.value = 'activate';
        mutationError.value = null;

        try {
            const result = await apiRequest<UserSummaryData>(
                update({ user: user.id }),
                {
                    body: {
                        name: user.name,
                        email: user.email,
                        is_active: true,
                    },
                    suppressErrorToast: true,
                },
            );

            if (!result.ok) {
                mutationError.value = result.message;

                return false;
            }

            successMessage.value =
                result.message ?? 'Pengguna berhasil diaktifkan.';
            pendingAction.value = null;
            await load(currentPage.value);

            return true;
        } finally {
            pendingAction.value = null;
        }
    }

    function openResetPasswordDialog(user: UserSummaryData): void {
        resettingUser.value = user;
        resetPasswordForm.password = '';
        resetPasswordError.value = null;
        resetPasswordFieldError.value = null;
        isResetPasswordVisible.value = false;
        isResetPasswordDialogOpen.value = true;
    }

    async function openLobbyDeviceEditDialog(
        user: UserSummaryData,
    ): Promise<void> {
        if (pendingAction.value !== null) {
            return;
        }

        mutationError.value = null;
        pendingAction.value = 'load-device';

        try {
            const result = await apiRequest<LobbyDevicesData>(
                indexLobbyDevices(),
                { suppressErrorToast: true },
            );

            if (!result.ok) {
                mutationError.value = result.message;

                return;
            }

            const device = result.data.devices.find(
                (candidate) => candidate.user_id === user.id,
            );

            if (device === undefined) {
                mutationError.value =
                    'Data perangkat kios tidak ditemukan. Muat ulang daftar akun lalu coba lagi.';

                return;
            }

            editingLobbyDevice.value = device;
            Object.assign(lobbyDeviceForm, {
                device_code: device.device_code,
                device_name: device.device_name,
                location: device.location ?? '',
                printer_ip: device.printer_ip ?? '',
                is_active: device.is_active,
            });
            clearRecord(lobbyDeviceErrors);
            isLobbyDeviceDialogOpen.value = true;
        } finally {
            pendingAction.value = null;
        }
    }

    async function submitLobbyDeviceEdit(): Promise<boolean> {
        const device = editingLobbyDevice.value;

        if (pendingAction.value !== null || device === null) {
            return false;
        }

        clearRecord(lobbyDeviceErrors);
        mutationError.value = null;
        pendingAction.value = 'update-device';

        try {
            const result = await apiRequest<LobbyDeviceData>(
                updateLobbyDevice({ lobbyDevice: device.id }),
                {
                    body: lobbyDeviceForm,
                    suppressErrorToast: true,
                },
            );

            if (!result.ok) {
                Object.assign(
                    lobbyDeviceErrors,
                    fieldErrors(result.error.details, EDIT_DEVICE_FIELDS),
                );

                if (Object.keys(lobbyDeviceErrors).length === 0) {
                    mutationError.value = result.message;
                }

                return false;
            }

            successMessage.value =
                result.message ?? 'Perangkat kios berhasil diperbarui.';
            isLobbyDeviceDialogOpen.value = false;
            pendingAction.value = null;
            await load(currentPage.value);

            return true;
        } finally {
            pendingAction.value = null;
        }
    }

    async function submitResetPassword(): Promise<boolean> {
        const user = resettingUser.value;

        if (pendingAction.value !== null || user === null) {
            return false;
        }

        resetPasswordError.value = null;
        resetPasswordFieldError.value = null;
        pendingAction.value = 'reset-password';

        try {
            const result = await apiRequest<UserSummaryData>(
                resetUserPassword({ user: user.id }),
                {
                    body: resetPasswordForm satisfies ResetUserPasswordRequest,
                    suppressErrorToast: true,
                },
            );

            if (!result.ok) {
                const errors = fieldErrors(result.error.details, ['password']);
                resetPasswordFieldError.value = errors.password ?? null;
                resetPasswordError.value =
                    resetPasswordFieldError.value === null
                        ? result.message
                        : null;

                return false;
            }

            successMessage.value =
                result.message ?? 'Kata sandi sementara berhasil ditetapkan.';
            isResetPasswordDialogOpen.value = false;
            resettingUser.value = null;
            pendingAction.value = null;
            await load(currentPage.value);

            return true;
        } finally {
            pendingAction.value = null;
        }
    }

    return {
        users,
        pagination,
        superAdminCount,
        currentPage,
        searchText,
        roleFilter,
        statusFilter,
        isLoading,
        pageError,
        pageErrorRequestId,
        successMessage,
        pendingAction,
        mutationError,
        isUserFormDialogOpen,
        editingUser,
        userForm,
        userFormErrors,
        isPasswordVisible,
        actionTarget,
        userAction,
        isUserActionDialogOpen,
        resettingUser,
        resetPasswordForm,
        resetPasswordError,
        resetPasswordFieldError,
        isResetPasswordVisible,
        isResetPasswordDialogOpen,
        isLobbyDeviceDialogOpen,
        editingLobbyDevice,
        lobbyDeviceForm,
        lobbyDeviceErrors,
        isBusy,
        load,
        applyFilters,
        clearFilters,
        openCreateDialog,
        openEditDialog,
        generateFormPassword,
        generateResetPassword,
        submitUserForm,
        openUserActionDialog,
        confirmUserAction,
        activateUser,
        openResetPasswordDialog,
        openLobbyDeviceEditDialog,
        submitLobbyDeviceEdit,
        submitResetPassword,
    };
}
