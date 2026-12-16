import { describe, expect, it } from 'vite-plus/test';
import NavMain from '@/components/NavMain.vue?raw';
import QrModeSwitch from '@/components/QrModeSwitch.vue?raw';
import BulkQrGenerator from './BulkQrGenerator.vue?raw';
import QrGenerator from './QrGenerator.vue?raw';

const normalize = (source: string): string =>
    source.replace(/\s+/g, ' ').trim();

describe('BulkQrGenerator page contract', () => {
    const page = normalize(BulkQrGenerator);

    it('carries the pinned Indonesian copy for the upload and result cards', () => {
        const expectedCopy = [
            'OPERASIONAL / QR NASABAH',
            'Impor QR massal',
            'Unggah daftar CIF untuk memvalidasi dan menyiapkan lembar QR PDF.',
            'Daftar CIF',
            'Gunakan berkas .txt berisi satu CIF per baris.',
            'Pilih atau letakkan berkas di sini',
            'Pilih berkas',
            '.txt · maksimal 5 MB',
            'Siap divalidasi',
            'Hapus',
            'Validasi daftar CIF',
            'Hasil validasi',
            'Unggah dan validasi berkas .txt untuk melihat hasil.',
            'CIF valid',
            'Tidak valid',
            'Hasil validasi muncul setelah daftar CIF diperiksa.',
            'Format 6 digit diperiksa secara lokal',
            'duplikat dilewati',
            'BARIS',
            'KETERANGAN',
            'STATUS',
            'QR valid',
            'CIF tidak valid dikecualikan. Aktivitas impor dan unduhan akan tercatat.',
        ];

        for (const copy of expectedCopy) {
            expect(page).toContain(copy);
        }

        const darkVariantPrefix = ['da', 'rk:'].join('');

        expect(page).not.toContain(darkVariantPrefix);
    });

    it('pre checks file type and size and resets prior results on selection or clear', () => {
        const expectedSnippets = [
            "endsWith('.txt')",
            'Berkas harus berformat .txt.',
            'Ukuran berkas maksimal 5 MB.',
            'MAX_FILE_BYTES',
            'validation.value = null',
            'selectedFile.value = null',
            'details.file',
            '<AlertError',
            'role="status"',
            'min-h-11',
            'max-h-96 overflow-y-auto',
        ];

        for (const snippet of expectedSnippets) {
            expect(page).toContain(snippet);
        }
    });

    it('keeps the download disabled until at least one valid CIF exists', () => {
        expect(page).toContain('validation.value.valid_count > 0');
        expect(page).toContain('v-if="validation === null"');
    });

    it('sends validation as FormData and the PDF download through apiBlobRequest', () => {
        expect(page).toContain('body.append');
        expect(page).toContain('apiBlobRequest');
        expect(page).toContain('@/routes/bff/qr-tokens/bulk');
        expect(page).toContain('bulkQrPdfRoute()');
        expect(page).toContain('valid_cifs');
    });

    it('mounts the mode switch below the header on both QR pages', () => {
        expect(page).toContain('<QrModeSwitch current="bulk"');

        const single = normalize(QrGenerator);

        expect(single).toContain('<QrModeSwitch current="single"');
        expect(single).toContain('Operasional');

        const switchSource = normalize(QrModeSwitch);

        expect(switchSource).toContain('Satuan');
        expect(switchSource).toContain('Massal');
        expect(switchSource).toContain('aria-current');
        expect(switchSource).toContain('min-h-11');
    });

    it('declares the bulk breadcrumbs and mounts the mode switch below the header', () => {
        expect(page).toContain("title: 'QR Nasabah'");
        expect(page).toContain('qrGenerator()');
        expect(page).toContain("title: 'Impor Massal'");
        expect(page).toContain('qrGeneratorBulk()');
        expect(page.indexOf('<QrModeSwitch current="bulk"')).toBeGreaterThan(
            page.indexOf('</header>'),
        );
    });

    it('keeps the QR Nasabah sidebar entry highlighted on the bulk page', () => {
        expect(NavMain).toContain('isCurrentOrParentUrl(item.href)');
    });
});
