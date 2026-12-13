import { describe, expect, it } from 'vite-plus/test';
import scannerSource from '@/components/kiosk/KioskQrScanner.vue?raw';
import receiptGeneratorSource from '@/pages/kiosk/ReceiptGenerator.vue?raw';

describe('kiosk QR camera contract', () => {
    it('uses the rear camera and stops on the first detection', () => {
        expect(scannerSource).toContain("facingMode: { ideal: 'environment' }");
        expect(scannerSource).toContain('detectionControls?.stop()');
        expect(scannerSource).toContain('onUnmounted');
        expect(scannerSource).toContain("emit('detected', value)");
    });

    it('never navigates to or requests the scanned value', () => {
        expect(scannerSource).not.toMatch(
            /window\.location|window\.open|router\.|fetch\(|apiRequest/,
        );
    });

    it('keeps the manual field and account tab beside the camera', () => {
        expect(receiptGeneratorSource).toContain('<KioskQrScanner');
        expect(receiptGeneratorSource).toContain('@detected="handleScannedQr"');
        expect(receiptGeneratorSource).toContain('id="qr-value"');
        expect(receiptGeneratorSource).toContain('id="entry-panel-account"');
    });

    it('stops the camera whenever the QR tab or entry step is not active', () => {
        expect(receiptGeneratorSource).toContain(
            ":active=\"step === 'idle' && entryTab === 'qr'\"",
        );
    });
});
