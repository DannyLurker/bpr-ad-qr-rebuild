import { createInertiaApp } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import { initializeAuthGuard } from '@/lib/authGuard';
import { initializeFlashToast } from '@/lib/flashToast';
import { resolveLayout } from '@/lib/layoutResolver';

const appName = import.meta.env.VITE_APP_NAME || 'BPR Agra Dhana';

// Enforce forced password change navigation guards before initial Inertia boot...
initializeAuthGuard();

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: resolveLayout,
    withApp: (app) => {
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: '#C8000A',
    },
});

// The application is light only; this also strips any stale .dark class.
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();
