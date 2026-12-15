import { onBeforeUnmount, onMounted, ref } from 'vue';
import type { Ref } from 'vue';
import { heartbeat } from '@/routes/bff/lobby-device';
import { apiRequest } from '@/lib/apiClient';
import type { KioskHeartbeatData } from '@/types/api';

export type UseKioskHeartbeatReturn = {
    sessionEnded: Ref<boolean>;
};

export function useKioskHeartbeat(
    intervalSeconds: number,
): UseKioskHeartbeatReturn {
    const sessionEnded = ref(false);
    let intervalId: ReturnType<typeof setInterval> | undefined;
    let activeRequest: AbortController | undefined;
    let requestInProgress = false;

    const stopPolling = (): void => {
        if (intervalId !== undefined) {
            clearInterval(intervalId);
            intervalId = undefined;
        }
    };

    const sendHeartbeat = async (): Promise<void> => {
        if (sessionEnded.value || requestInProgress) {
            return;
        }

        requestInProgress = true;
        activeRequest = new AbortController();

        try {
            const result = await apiRequest<KioskHeartbeatData>(heartbeat(), {
                signal: activeRequest.signal,
                suppressErrorToast: true,
            });

            if (!result.ok && result.error.code === 'UNAUTHENTICATED') {
                sessionEnded.value = true;
                stopPolling();
            }
        } finally {
            requestInProgress = false;
            activeRequest = undefined;
        }
    };

    onMounted(() => {
        void sendHeartbeat();
        intervalId = setInterval(() => {
            void sendHeartbeat();
        }, intervalSeconds * 1000);
    });

    onBeforeUnmount(() => {
        stopPolling();
        activeRequest?.abort();
    });

    return { sessionEnded };
}
