import { describe, expect, it } from 'vite-plus/test';
import slipFormSource from '@/components/kiosk/KioskSlipForm.vue?raw';
import slipPreviewSource from '@/components/kiosk/KioskSlipPreview.vue?raw';
import successScreenSource from '@/components/kiosk/KioskSuccessScreen.vue?raw';
import receiptGeneratorSource from '@/pages/kiosk/ReceiptGenerator.vue?raw';

describe('kiosk slip retry and success screen contract', () => {
    it('warns about duplicate paper and gates the new preview on confirmation', () => {
        expect(slipFormSource).toContain('showDuplicateWarning');
        expect(slipFormSource).toContain('Periksa printer terlebih dahulu');
        expect(slipFormSource).toContain(
            'Slip sebelumnya mungkin sudah tercetak.',
        );
        expect(slipFormSource).toContain('menghasilkan cetakan ganda');
        expect(slipFormSource).toContain('v-model="duplicateRiskAcknowledged"');
        expect(slipFormSource).toContain(
            'Saya sudah memeriksa printer dan memahami slip baru dapat',
        );
        expect(slipFormSource).toContain('id="slip-duplicate-hint"');
    });

    it('renders the slip form to the deposit and withdrawal form references', () => {
        expect(slipFormSource).toContain('Validasi Transaksi');
        expect(slipFormSource).toContain('Pilih Rekening');
        expect(slipFormSource).toContain('Nominal (Rupiah)');
        expect(slipFormSource).toContain('Hanya angka bulat');
        expect(slipFormSource).toContain('Terbilang');
        expect(slipFormSource).toContain('Masukkan nominal transaksi.');
        expect(slipFormSource).toContain('Nomor Telepon Inisiator');
        expect(slipFormSource).toContain('required');
        expect(slipFormSource).toContain('Sumber Dana');
        expect(slipFormSource).toContain('Tunai');
        expect(slipFormSource).toContain('Non Tunai');
        expect(slipFormSource).toContain('Keterangan (Opsional)');
        expect(slipFormSource).toContain('Contoh: Setoran modal usaha');
        expect(slipFormSource).toContain('Saldo Setelah Transaksi (Perkiraan)');
        expect(slipFormSource).toContain('Petugas');
        expect(slipFormSource).toContain(
            'PIN terverifikasi untuk transaksi ini',
        );
        expect(slipFormSource).toContain('Validasi Penarikan');
        expect(slipFormSource).toContain('Validasi Setoran');
        expect(slipFormSource).toContain('Kembali');
        expect(slipFormSource).toContain('switchTransaction');
        expect(slipFormSource).toContain('addAmount');
    });

    it('has no early verified customer summary screen in the page flow', () => {
        expect(receiptGeneratorSource).not.toContain('KioskVerifiedSummary');
        expect(receiptGeneratorSource).not.toContain('Ringkasan nasabah');
        expect(receiptGeneratorSource).toContain('openTransactionDialog');
    });

    it('renders the slip preview as the printed slip sheet with working actions', () => {
        expect(slipPreviewSource).toContain('logo-ad-monochrome.png');
        expect(slipPreviewSource).toContain('SLIP SETORAN');
        expect(slipPreviewSource).toContain('SLIP PENARIKAN');
        expect(slipPreviewSource).toContain('Nama Pemilik Rekening');
        expect(slipPreviewSource).toContain('Nomor Rekening');
        expect(slipPreviewSource).toContain('Jumlah Setoran');
        expect(slipPreviewSource).toContain('Jumlah Penarikan');
        expect(slipPreviewSource).toContain('Nomor Telepon Penyetor');
        expect(slipPreviewSource).toContain('Terbilang');
        expect(slipPreviewSource).toContain('Penyetor');
        expect(slipPreviewSource).toContain('Penarik');
        expect(slipPreviewSource).toContain('Teller');
        expect(slipPreviewSource).toContain('Supervisor');
        expect(slipPreviewSource).toContain('formatLongDateId');

        expect(slipPreviewSource).toContain('@click="emit(\'back\')"');
        expect(slipPreviewSource).toContain('@click="emit(\'cancel\')"');
        expect(slipPreviewSource).toContain('@click="emit(\'print\')"');
        expect(slipPreviewSource).toContain('Ubah data');
        expect(slipPreviewSource).toContain('Batal');
        expect(slipPreviewSource).toContain('Cetak slip');
    });

    it('wires the preview and success steps in the page orchestrator', () => {
        expect(receiptGeneratorSource).toContain('<KioskSlipPreview');
        expect(receiptGeneratorSource).toContain('@print="submitSlipPrint"');
        expect(receiptGeneratorSource).toContain('<KioskSuccessScreen');
        expect(receiptGeneratorSource).toContain('@finish="finishCustomer"');
    });

    it('keeps the success screen honest without claiming physical paper output', () => {
        expect(successScreenSource).toContain('Slip dikirim ke printer');
        expect(successScreenSource).toContain(
            'Pengiriman slip diterima printer.',
        );
        expect(successScreenSource).toContain('@click="emit(\'finish\')"');
        expect(successScreenSource).toContain('Selesai');
    });
});
