import { describe, expect, it } from 'vite-plus/test';
import entryPanelSource from '@/components/kiosk/KioskEntryPanel.vue?raw';
import scannerSource from '@/components/kiosk/KioskQrScanner.vue?raw';
import receiptGeneratorSource from '@/pages/kiosk/ReceiptGenerator.vue?raw';

describe('kiosk QR camera contract', () => {
    it('uses the front camera and stops on the first detection', () => {
        expect(scannerSource).toContain("facingMode: { ideal: 'user' }");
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
        expect(entryPanelSource).toContain('<KioskQrScanner');
        expect(entryPanelSource).toContain(
            '@detected="emit(\'scanned\', $event)"',
        );
        expect(entryPanelSource).toContain('id="qr-value"');
        expect(entryPanelSource).toContain('id="entry-panel-account"');
    });

    it('stops the camera whenever the QR tab is not active', () => {
        expect(entryPanelSource).toContain(':active="entryTab === \'qr\'"');
        expect(receiptGeneratorSource).toContain('v-if="step === \'idle\'"');
    });
});
