import { onBeforeUnmount, onMounted, ref } from 'vue';
import type { Ref } from 'vue';

export type UseKioskFullscreenReturn = {
    isFullscreen: Ref<boolean>;
    isSupported: Ref<boolean>;
    activationError: Ref<string | null>;
    enterFullscreen: () => Promise<void>;
};

export function useKioskFullscreen(): UseKioskFullscreenReturn {
    const isFullscreen = ref(false);
    const isSupported = ref(false);
    const activationError = ref<string | null>(null);

    const updateFullscreenState = (): void => {
        isFullscreen.value = document.fullscreenElement !== null;
    };

    const enterFullscreen = async (): Promise<void> => {
        activationError.value = null;

        if (!isSupported.value) {
            return;
        }

        try {
            await document.documentElement.requestFullscreen();
        } catch {
            activationError.value =
                'Layar penuh tidak dapat diaktifkan. Silakan coba kembali.';
        }
    };

    onMounted(() => {
        isSupported.value =
            document.fullscreenEnabled &&
            typeof document.documentElement.requestFullscreen === 'function';
        updateFullscreenState();
        document.addEventListener('fullscreenchange', updateFullscreenState);
    });

    onBeforeUnmount(() => {
        document.removeEventListener('fullscreenchange', updateFullscreenState);
    });

    return {
        isFullscreen,
        isSupported,
        activationError,
        enterFullscreen,
    };
}
