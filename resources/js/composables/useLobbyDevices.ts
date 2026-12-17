import { computed, reactive, ref, watch } from 'vue';
import { apiRequest } from '@/lib/apiClient';
import { generateTemporaryPassword } from '@/lib/temporaryPassword';
import { destroy, index, store, update } from '@/routes/bff/lobby-devices';
import { resetPassword as resetUserPassword } from '@/routes/bff/users';
import type {
    ApiFailureResult,
    LobbyDeviceData,
    LobbyDeviceDeletedData,
    LobbyDevicesData,
    ResetUserPasswordRequest,
    UserSummaryData,
} from '@/types/api';

export const CREATE_DEVICE_FIELDS = [
    'device_code',
    'device_name',
    'location',
    'printer_ip',
    'is_active',
    'email',
    'password',
] as const;

export const EDIT_DEVICE_FIELDS = [
    'device_code',
    'device_name',
    'location',
    'printer_ip',
    'is_active',
] as const;

export type CreateDeviceField = (typeof CREATE_DEVICE_FIELDS)[number];
export type EditDeviceField = (typeof EDIT_DEVICE_FIELDS)[number];

export interface CreateLobbyDeviceForm {
    device_code: string;
    device_name: string;
    location: string;
    printer_ip: string;
    is_active: boolean;
    email: string;
    password: string;
}

export interface EditLobbyDeviceForm {
    device_code: string;
    device_name: string;
    location: string;
    printer_ip: string;
    is_active: boolean;
}

function blankCreateForm(): CreateLobbyDeviceForm {
    return {
        device_code: '',
        device_name: '',
        location: '',
        printer_ip: '',
        is_active: true,
        email: '',
        password: '',
    };
}

function blankEditForm(): EditLobbyDeviceForm {
    return {
        device_code: '',
        device_name: '',
        location: '',
        printer_ip: '',
        is_active: true,
    };
}

function firstFieldErrors(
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

function clearErrors(errors: Record<string, string>): void {
    for (const key of Object.keys(errors)) {
        delete errors[key];
    }
}

export function useLobbyDevices() {
    const devices = ref<LobbyDeviceData[]>([]);
    const currentDeviceCount = ref(0);
    const maxLobbyDevices = ref(0);
    const isLoading = ref(false);
    const pageError = ref<string | null>(null);
    const pageErrorRequestId = ref<string | null>(null);
    const successMessage = ref<string | null>(null);
    const pendingAction = ref<
        'create' | 'update' | 'delete' | 'reset-password' | null
    >(null);
    const mutationError = ref<string | null>(null);
    const capacityError = ref<string | null>(null);

    const isCreateDialogOpen = ref(false);
    const isEditDialogOpen = ref(false);
    const isDeleteDialogOpen = ref(false);
    const isResetPasswordDialogOpen = ref(false);
    const editingDevice = ref<LobbyDeviceData | null>(null);
    const deletingDevice = ref<LobbyDeviceData | null>(null);
    const resettingDevice = ref<LobbyDeviceData | null>(null);

    const createForm = reactive<CreateLobbyDeviceForm>(blankCreateForm());
    const editForm = reactive<EditLobbyDeviceForm>(blankEditForm());
    const resetPasswordForm = reactive<ResetUserPasswordRequest>({
        password: '',
    });
    const createErrors = reactive<Record<string, string>>({});
    const editErrors = reactive<Record<string, string>>({});
    const resetPasswordFieldError = ref<string | null>(null);
    const resetPasswordError = ref<string | null>(null);
    const isResetPasswordVisible = ref(false);

    const isBusy = computed(
        () => isLoading.value || pendingAction.value !== null,
    );
    const isAtCapacity = computed(
        () =>
            maxLobbyDevices.value > 0 &&
            currentDeviceCount.value >= maxLobbyDevices.value,
    );

    watch(isResetPasswordDialogOpen, (isOpen) => {
        if (!isOpen) {
            resettingDevice.value = null;
            resetPasswordForm.password = '';
            resetPasswordError.value = null;
            resetPasswordFieldError.value = null;
            isResetPasswordVisible.value = false;
        }
    });

    function applyList(data: LobbyDevicesData): void {
        devices.value = data.devices;
        currentDeviceCount.value = data.current_device_count;
        maxLobbyDevices.value = data.max_lobby_devices;
    }

    async function load(): Promise<void> {
        if (isLoading.value || pendingAction.value !== null) {
            return;
        }

        pageError.value = null;
        pageErrorRequestId.value = null;
        isLoading.value = true;

        try {
            const result = await apiRequest<LobbyDevicesData>(index(), {
                suppressErrorToast: true,
            });

            if (!result.ok) {
                pageError.value = result.message;
                pageErrorRequestId.value = result.meta?.request_id ?? null;

                return;
            }

            applyList(result.data);
        } finally {
            isLoading.value = false;
        }
    }

    function openCreateDialog(): void {
        Object.assign(createForm, blankCreateForm());
        clearErrors(createErrors);
        capacityError.value = null;
        mutationError.value = null;
        isCreateDialogOpen.value = true;
    }

    function openEditDialog(device: LobbyDeviceData): void {
        editingDevice.value = device;
        Object.assign(editForm, {
            device_code: device.device_code,
            device_name: device.device_name,
            location: device.location ?? '',
            printer_ip: device.printer_ip ?? '',
            is_active: device.is_active,
        });
        clearErrors(editErrors);
        mutationError.value = null;
        isEditDialogOpen.value = true;
    }

    function openDeleteDialog(device: LobbyDeviceData): void {
        deletingDevice.value = device;
        mutationError.value = null;
        isDeleteDialogOpen.value = true;
    }

    function openResetPasswordDialog(device: LobbyDeviceData): void {
        resettingDevice.value = device;
        resetPasswordForm.password = '';
        resetPasswordError.value = null;
        resetPasswordFieldError.value = null;
        isResetPasswordVisible.value = false;
        isResetPasswordDialogOpen.value = true;
    }

    function generateResetPassword(): void {
        resetPasswordForm.password = generateTemporaryPassword();
        resetPasswordError.value = null;
        resetPasswordFieldError.value = null;
    }

    async function submitCreate(): Promise<boolean> {
        if (pendingAction.value !== null) {
            return false;
        }

        clearErrors(createErrors);
        capacityError.value = null;
        mutationError.value = null;
        pendingAction.value = 'create';

        try {
            const result = await apiRequest<LobbyDeviceData>(store(), {
                body: { ...createForm },
                suppressErrorToast: true,
            });

            if (!result.ok) {
                if (result.error.code === 'MAX_LOBBY_DEVICES_REACHED') {
                    capacityError.value = result.message;
                } else {
                    const errors = firstFieldErrors(
                        result.error.details,
                        CREATE_DEVICE_FIELDS,
                    );
                    Object.assign(createErrors, errors);

                    if (Object.keys(errors).length === 0) {
                        mutationError.value = result.message;
                    }
                }

                return false;
            }

            isCreateDialogOpen.value = false;
            pendingAction.value = null;
            await load();
            successMessage.value =
                result.message ?? 'Perangkat kios berhasil dibuat.';

            return true;
        } finally {
            pendingAction.value = null;
        }
    }

    async function submitEdit(): Promise<boolean> {
        if (pendingAction.value !== null || editingDevice.value === null) {
            return false;
        }

        const deviceId = editingDevice.value.id;
        clearErrors(editErrors);
        mutationError.value = null;
        pendingAction.value = 'update';

        try {
            const result = await apiRequest<LobbyDeviceData>(
                update({ lobbyDevice: deviceId }),
                {
                    body: { ...editForm },
                    suppressErrorToast: true,
                },
            );

            if (!result.ok) {
                const errors = firstFieldErrors(
                    result.error.details,
                    EDIT_DEVICE_FIELDS,
                );
                Object.assign(editErrors, errors);

                if (Object.keys(errors).length === 0) {
                    mutationError.value = result.message;
                }

                return false;
            }

            isEditDialogOpen.value = false;
            editingDevice.value = null;
            pendingAction.value = null;
            await load();
            successMessage.value =
                result.message ?? 'Perangkat kios berhasil diperbarui.';

            return true;
        } finally {
            pendingAction.value = null;
        }
    }

    async function confirmDelete(): Promise<boolean> {
        if (pendingAction.value !== null || deletingDevice.value === null) {
            return false;
        }

        const deviceId = deletingDevice.value.id;
        mutationError.value = null;
        pendingAction.value = 'delete';

        try {
            const result = await apiRequest<LobbyDeviceDeletedData>(
                destroy({ lobbyDevice: deviceId }),
                { suppressErrorToast: true },
            );

            if (!result.ok) {
                mutationError.value = result.message;

                return false;
            }

            isDeleteDialogOpen.value = false;
            deletingDevice.value = null;
            pendingAction.value = null;
            await load();
            successMessage.value =
                result.message ?? 'Perangkat kios berhasil dihapus.';

            return true;
        } finally {
            pendingAction.value = null;
        }
    }

    async function submitResetPassword(): Promise<boolean> {
        if (pendingAction.value !== null || resettingDevice.value === null) {
            return false;
        }

        const device = resettingDevice.value;
        resetPasswordError.value = null;
        resetPasswordFieldError.value = null;
        pendingAction.value = 'reset-password';

        try {
            const result = await apiRequest<UserSummaryData>(
                resetUserPassword({ user: device.user_id }),
                {
                    body: { ...resetPasswordForm },
                    suppressErrorToast: true,
                },
            );

            if (!result.ok) {
                const errors = firstFieldErrors(result.error.details, [
                    'password',
                ]);
                resetPasswordFieldError.value = errors.password ?? null;
                resetPasswordError.value =
                    resetPasswordFieldError.value === null
                        ? result.message
                        : null;

                return false;
            }

            isResetPasswordDialogOpen.value = false;
            pendingAction.value = null;
            await load();
            successMessage.value =
                result.message ?? 'Kata sandi sementara berhasil ditetapkan.';

            return true;
        } finally {
            pendingAction.value = null;
        }
    }

    return {
        devices,
        currentDeviceCount,
        maxLobbyDevices,
        isLoading,
        pageError,
        pageErrorRequestId,
        successMessage,
        pendingAction,
        mutationError,
        capacityError,
        isCreateDialogOpen,
        isEditDialogOpen,
        isDeleteDialogOpen,
        isResetPasswordDialogOpen,
        editingDevice,
        deletingDevice,
        resettingDevice,
        createForm,
        editForm,
        resetPasswordForm,
        createErrors,
        editErrors,
        resetPasswordFieldError,
        resetPasswordError,
        isResetPasswordVisible,
        isBusy,
        isAtCapacity,
        load,
        openCreateDialog,
        openEditDialog,
        openDeleteDialog,
        openResetPasswordDialog,
        generateResetPassword,
        submitCreate,
        submitEdit,
        confirmDelete,
        submitResetPassword,
    };
}
