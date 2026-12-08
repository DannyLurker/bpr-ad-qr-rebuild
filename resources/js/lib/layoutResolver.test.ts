import { describe, expect, it } from 'vite-plus/test';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { resolveLayout } from '@/lib/layoutResolver';

describe('resolveLayout', () => {
    it('keeps kiosk pages outside the back-office AppLayout', () => {
        expect(resolveLayout('kiosk/ReceiptGenerator')).toBeNull();
    });

    it('uses the auth, settings, and default layouts by page name', () => {
        expect(resolveLayout('auth/Login')).toBe(AuthLayout);
        expect(resolveLayout('settings/Profile')).toEqual([
            AppLayout,
            SettingsLayout,
        ]);
        expect(resolveLayout('Dashboard')).toBe(AppLayout);
    });
});
