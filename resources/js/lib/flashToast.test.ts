import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { toast } from 'vue-sonner';
import { ERROR_TOAST_MESSAGE } from '@/lib/errorToast';
import { initializeFlashToast } from '@/lib/flashToast';

const handlers = vi.hoisted(() => new Map<string, (event: unknown) => void>());

vi.mock('vue-sonner', () => ({
    toast: {
        success: vi.fn(),
        info: vi.fn(),
        warning: vi.fn(),
        error: vi.fn(),
    },
}));

vi.mock('@inertiajs/vue3', () => ({
    router: {
        on: vi.fn((event: string, handler: (event: unknown) => void) => {
            handlers.set(event, handler);
        }),
    },
}));

describe('initializeFlashToast', () => {
    beforeEach(() => {
        handlers.clear();
        vi.mocked(toast.error).mockClear();
        vi.mocked(toast.success).mockClear();
    });

    it('shows server flash toasts with their type and message', () => {
        initializeFlashToast();

        handlers.get('flash')?.({
            detail: {
                flash: {
                    toast: { type: 'success', message: 'Berhasil disimpan.' },
                },
            },
        });

        expect(toast.success).toHaveBeenCalledWith('Berhasil disimpan.');
    });

    it('shows the generic error toast on Inertia error events', () => {
        initializeFlashToast();

        handlers.get('error')?.({ detail: { errors: {} } });
        handlers.get('httpException')?.({ detail: {} });
        handlers.get('networkError')?.({ detail: {} });

        expect(toast.error).toHaveBeenCalledTimes(3);
        expect(toast.error).toHaveBeenCalledWith(ERROR_TOAST_MESSAGE, {
            id: 'app-error-toast',
        });
    });
});
