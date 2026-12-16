import { describe, expect, it, vi } from 'vite-plus/test';

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => ({ url: '/qr-generator' }),
}));

import { useCurrentUrl } from '@/composables/useCurrentUrl';

describe('useCurrentUrl', () => {
    it('matches the QR parent prefix on the bulk page (AC-1)', () => {
        const { isCurrentOrParentUrl, isCurrentUrl } = useCurrentUrl();

        expect(
            isCurrentOrParentUrl('/qr-generator', '/qr-generator/bulk'),
        ).toBe(true);
        expect(isCurrentOrParentUrl('/qr-generator', '/qr-generator')).toBe(
            true,
        );
        expect(
            isCurrentOrParentUrl('/qr-generator/bulk', '/qr-generator'),
        ).toBe(false);
        expect(isCurrentOrParentUrl('/dashboard', '/qr-generator/bulk')).toBe(
            false,
        );
        expect(isCurrentUrl('/qr-generator', '/qr-generator/bulk')).toBe(false);
    });
});
