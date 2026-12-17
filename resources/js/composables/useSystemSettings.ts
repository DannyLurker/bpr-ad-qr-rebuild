import { reactive, ref } from 'vue';
import { apiRequest } from '@/lib/apiClient';
import { show, update } from '@/routes/bff/settings';
import type { ApiFailureResult, SystemSettingsData } from '@/types/api';

export const SYSTEM_SETTING_FIELDS = [
    'max_lobby_devices',
    'kiosk_idle_timeout_seconds',
    'pin_max_failed_attempts',
    'pin_lockout_minutes',
] as const;

export type SystemSettingField = (typeof SYSTEM_SETTING_FIELDS)[number];

export type SystemSettingsForm = Record<SystemSettingField, number | undefined>;

function blankForm(): SystemSettingsForm {
    return {
        max_lobby_devices: undefined,
        kiosk_idle_timeout_seconds: undefined,
        pin_max_failed_attempts: undefined,
        pin_lockout_minutes: undefined,
    };
}

function firstFieldErrors(
    details: ApiFailureResult['error']['details'],
): Partial<Record<SystemSettingField, string>> {
    const errors: Partial<Record<SystemSettingField, string>> = {};

    if (details === null || Array.isArray(details)) {
        return errors;
    }

    for (const field of SYSTEM_SETTING_FIELDS) {
        const messages = (details as Record<string, unknown>)[field];

        if (Array.isArray(messages) && typeof messages[0] === 'string') {
            errors[field] = messages[0];
        }
    }

    return errors;
}

export function useSystemSettings() {
    const settings = ref<SystemSettingsData | null>(null);
    const form = reactive<SystemSettingsForm>(blankForm());
    const fieldErrors = reactive<Partial<Record<SystemSettingField, string>>>(
        {},
    );
    const pageError = ref<string | null>(null);
    const pageErrorRequestId = ref<string | null>(null);
    const successMessage = ref<string | null>(null);
    const isLoading = ref(false);
    const isSaving = ref(false);

    function apply(data: SystemSettingsData): void {
        settings.value = data;
        form.max_lobby_devices = data.max_lobby_devices;
        form.kiosk_idle_timeout_seconds = data.kiosk_idle_timeout_seconds;
        form.pin_max_failed_attempts = data.pin_max_failed_attempts;
        form.pin_lockout_minutes = data.pin_lockout_minutes;

        for (const field of SYSTEM_SETTING_FIELDS) {
            delete fieldErrors[field];
        }
    }

    async function load(): Promise<void> {
        if (isLoading.value || isSaving.value) {
            return;
        }

        pageError.value = null;
        pageErrorRequestId.value = null;
        successMessage.value = null;
        isLoading.value = true;

        try {
            const result = await apiRequest<SystemSettingsData>(show(), {
                suppressErrorToast: true,
            });

            if (!result.ok) {
                pageError.value = result.message;
                pageErrorRequestId.value = result.meta?.request_id ?? null;

                return;
            }

            apply(result.data);
        } finally {
            isLoading.value = false;
        }
    }

    async function save(): Promise<void> {
        if (isLoading.value || isSaving.value) {
            return;
        }

        pageError.value = null;
        pageErrorRequestId.value = null;
        successMessage.value = null;

        for (const field of SYSTEM_SETTING_FIELDS) {
            delete fieldErrors[field];
        }

        isSaving.value = true;

        try {
            const result = await apiRequest<SystemSettingsData>(update(), {
                body: {
                    max_lobby_devices: form.max_lobby_devices ?? null,
                    kiosk_idle_timeout_seconds:
                        form.kiosk_idle_timeout_seconds ?? null,
                    pin_max_failed_attempts:
                        form.pin_max_failed_attempts ?? null,
                    pin_lockout_minutes: form.pin_lockout_minutes ?? null,
                },
                suppressErrorToast: true,
            });

            if (!result.ok) {
                const errors = firstFieldErrors(result.error.details);
                Object.assign(fieldErrors, errors);

                if (Object.keys(errors).length === 0) {
                    pageError.value = result.message;
                    pageErrorRequestId.value = result.meta?.request_id ?? null;
                }

                return;
            }

            apply(result.data);
            successMessage.value =
                result.message ?? 'Pengaturan sistem berhasil disimpan.';
        } finally {
            isSaving.value = false;
        }
    }

    return {
        settings,
        form,
        fieldErrors,
        pageError,
        pageErrorRequestId,
        successMessage,
        isLoading,
        isSaving,
        load,
        save,
    };
}
