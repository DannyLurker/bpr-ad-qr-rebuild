import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { showErrorToast } from '@/lib/errorToast';
import type { FlashToast } from '@/types/ui';

export function initializeFlashToast(): void {
    router.on('flash', (event) => {
        const flash = (event as CustomEvent).detail?.flash;
        const data = flash?.toast as FlashToast | undefined;

        if (!data) {
            return;
        }

        toast[data.type](data.message);
    });

    router.on('error', () => {
        showErrorToast();
    });

    router.on('httpException', () => {
        showErrorToast();
    });

    router.on('networkError', () => {
        showErrorToast();
    });
}
