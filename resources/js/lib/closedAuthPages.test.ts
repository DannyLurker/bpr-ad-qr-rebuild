import { describe, expect, it } from 'vite-plus/test';
import forcePasswordChangeSource from '@/pages/auth/ForcePasswordChange.vue?raw';
import loginSource from '@/pages/auth/Login.vue?raw';
import receiptGeneratorSource from '@/pages/kiosk/ReceiptGenerator.vue?raw';

describe('closed authentication page contracts', () => {
    it('keeps signup and password reset links out of the login page', () => {
        expect(loginSource).not.toMatch(
            /register|forgot-password|reset-password|sign[\s-]?up|create an account/i,
        );
    });

    it('renders the forced password change page in Indonesian', () => {
        expect(forcePasswordChangeSource).toContain('Ganti Kata Sandi Wajib');
        expect(forcePasswordChangeSource).toContain('Kata Sandi Baru');
        expect(forcePasswordChangeSource).toContain(
            'Konfirmasi Kata Sandi Baru',
        );
        expect(forcePasswordChangeSource).toContain('Keluar dari akun ini');
    });

    it('does not import the back-office AppLayout into the kiosk page', () => {
        expect(receiptGeneratorSource).not.toContain('AppLayout');
        expect(receiptGeneratorSource).toContain('Kios Layanan Slip Transaksi');
    });
});
