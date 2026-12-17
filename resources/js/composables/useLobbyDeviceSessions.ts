import { computed, ref } from 'vue';
import { apiRequest } from '@/lib/apiClient';
import { index, terminate } from '@/routes/bff/lobby-device-sessions';
import type {
    LobbyDeviceSessionData,
    LobbyDeviceSessionsData,
    PaginationMeta,
} from '@/types/api';

export function truncateUserAgent(userAgent: string | null): string {
    if (userAgent === null || userAgent.trim() === '') {
        return '-';
    }

    const trimmed = userAgent.trim();

    return trimmed.length <= 48 ? trimmed : `${trimmed.slice(0, 47)}…`;
}

export function useLobbyDeviceSessions() {
    const activeSessions = ref<LobbyDeviceSessionData[]>([]);
    const recentSessions = ref<LobbyDeviceSessionData[]>([]);
    const pagination = ref<PaginationMeta | null>(null);
    const isLoading = ref(false);
    const pageError = ref<string | null>(null);
    const pageErrorRequestId = ref<string | null>(null);
    const successMessage = ref<string | null>(null);

    const isTerminateDialogOpen = ref(false);
    const terminatingSession = ref<LobbyDeviceSessionData | null>(null);
    const terminateError = ref<string | null>(null);
    const terminatingId = ref<number | null>(null);

    const isBusy = computed(
        () => isLoading.value || terminatingId.value !== null,
    );
    const currentPage = computed(() => pagination.value?.current_page ?? 1);
    const lastPage = computed(() => pagination.value?.last_page ?? 1);

    async function load(page: number = currentPage.value): Promise<void> {
        if (isLoading.value || terminatingId.value !== null) {
            return;
        }

        pageError.value = null;
        pageErrorRequestId.value = null;
        isLoading.value = true;

        try {
            const result = await apiRequest<LobbyDeviceSessionsData>(
                index({ query: { page } }),
                { suppressErrorToast: true },
            );

            if (!result.ok) {
                pageError.value = result.message;
                pageErrorRequestId.value = result.meta?.request_id ?? null;
                pagination.value = {
                    current_page: page,
                    per_page: 15,
                    total: pagination.value?.total ?? 0,
                    last_page: pagination.value?.last_page ?? page,
                };

                return;
            }

            activeSessions.value = result.data.active_sessions;
            recentSessions.value = result.data.recent_sessions;
            pagination.value = result.meta.pagination ?? {
                current_page: page,
                per_page: 15,
                total: result.data.recent_sessions.length,
                last_page: page,
            };
        } finally {
            isLoading.value = false;
        }
    }

    function openTerminateDialog(session: LobbyDeviceSessionData): void {
        terminatingSession.value = session;
        terminateError.value = null;
        isTerminateDialogOpen.value = true;
    }

    async function confirmTerminate(): Promise<boolean> {
        if (terminatingId.value !== null || terminatingSession.value === null) {
            return false;
        }

        const target = terminatingSession.value;
        terminateError.value = null;
        terminatingId.value = target.id;

        try {
            const result = await apiRequest<LobbyDeviceSessionData>(
                terminate({ lobbyDeviceSession: target.id }),
                { suppressErrorToast: true },
            );

            if (!result.ok) {
                terminateError.value =
                    result.error.code === 'SESSION_ALREADY_ENDED'
                        ? 'Sesi kios sudah berakhir.'
                        : result.message;

                return false;
            }

            isTerminateDialogOpen.value = false;
            terminatingSession.value = null;
            terminatingId.value = null;
            await load(currentPage.value);
            successMessage.value =
                result.message ?? 'Sesi kios berhasil diakhiri.';

            return true;
        } finally {
            terminatingId.value = null;
        }
    }

    function goToPage(page: number): void {
        if (page < 1 || page > lastPage.value || isBusy.value) {
            return;
        }

        void load(page);
    }

    return {
        activeSessions,
        recentSessions,
        pagination,
        isLoading,
        pageError,
        pageErrorRequestId,
        successMessage,
        isTerminateDialogOpen,
        terminatingSession,
        terminateError,
        terminatingId,
        isBusy,
        currentPage,
        lastPage,
        load,
        openTerminateDialog,
        confirmTerminate,
        goToPage,
    };
}
