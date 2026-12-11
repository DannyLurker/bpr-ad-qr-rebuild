import { describe, expect, it } from 'vite-plus/test';
import forcePasswordChangeSource from '@/pages/auth/ForcePasswordChange.vue?raw';
import loginSource from '@/pages/auth/Login.vue?raw';
import receiptGeneratorSource from '@/pages/kiosk/ReceiptGenerator.vue?raw';
import kioskLayoutSource from '@/layouts/KioskLayout.vue?raw';

describe('closed authentication page contracts', () => {
    it('keeps signup and password reset links out of the login page', () => {
        expect(loginSource).not.toMatch(
            /register|forgot-password|reset-password|sign[\s-]?up|create an account/i,
        );
    });

    it('keeps login fields in DOM order without positive tabindex values', () => {
        expect(loginSource).not.toMatch(/:tabindex=/);
    });

    it('renders the forced password change page in Indonesian', () => {
        expect(forcePasswordChangeSource).toContain('Ganti Kata Sandi Wajib');
        expect(forcePasswordChangeSource).toContain('Kata Sandi Baru');
        expect(forcePasswordChangeSource).toContain(
            'Konfirmasi Kata Sandi Baru',
        );
        expect(forcePasswordChangeSource).toContain('Keluar dari akun ini');
    });

    it('renders kiosk content without wrapping itself in a shell', () => {
        expect(receiptGeneratorSource).not.toContain('AppLayout');
        expect(receiptGeneratorSource).not.toContain('AppSidebar');
        expect(receiptGeneratorSource).not.toContain('KioskLayout');
        expect(receiptGeneratorSource).toContain('Kios Layanan Slip Transaksi');
    });

    it('owns kiosk chrome only in KioskLayout', () => {
        expect(kioskLayoutSource).toContain('KioskFullscreenGate');
        expect(kioskLayoutSource).toContain('KioskSessionEndedOverlay');
        expect(kioskLayoutSource).toContain('KioskExitHotspot');
        expect(kioskLayoutSource).toContain('KioskExitDialog');
        expect(kioskLayoutSource).toContain('useKioskHeartbeat');
        expect(kioskLayoutSource).toContain(
            ':inert="!isFullscreen || sessionEnded"',
        );
        expect(kioskLayoutSource).toContain('id="status"');
        expect(kioskLayoutSource).toContain('pointer-events-none');
        expect(kioskLayoutSource).not.toContain('kiosk-logout-button');
        expect(kioskLayoutSource).not.toContain('AppLayout');
        expect(kioskLayoutSource).not.toContain('AppSidebar');
        expect(kioskLayoutSource).not.toContain('UserMenuContent');
    });

    it('keeps kiosk logout out of the kiosk page content', () => {
        expect(receiptGeneratorSource).not.toContain('kiosk-logout-button');
        expect(receiptGeneratorSource).not.toContain('logout');
    });
});
