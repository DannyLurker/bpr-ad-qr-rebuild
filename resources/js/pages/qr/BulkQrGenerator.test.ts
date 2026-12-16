// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { createApp, nextTick, type App } from 'vue';
import NavMain from '@/components/NavMain.vue?raw';
import QrModeSwitch from '@/components/QrModeSwitch.vue?raw';
import BulkQrGenerator from './BulkQrGenerator.vue?raw';
import QrGenerator from './QrGenerator.vue?raw';
import BulkQrGeneratorPage from './BulkQrGenerator.vue';

const apiMocks = vi.hoisted(() => ({
    apiRequest: vi.fn(),
    apiBlobRequest: vi.fn(),
}));

vi.mock('@/lib/apiClient', () => ({
    apiRequest: apiMocks.apiRequest,
    apiBlobRequest: apiMocks.apiBlobRequest,
}));

vi.mock('@inertiajs/vue3', async () => {
    const { defineComponent, h } = await import('vue');

    return {
        Head: defineComponent({
            name: 'Head',
            props: { title: { type: String, default: '' } },
            setup() {
                return () => null;
            },
        }),
        Link: defineComponent({
            name: 'Link',
            props: { href: { type: [String, Object], required: true } },
            setup(props, { attrs, slots }) {
                const hrefObject = props.href as Record<string, unknown>;
                const href =
                    typeof props.href === 'string'
                        ? props.href
                        : typeof hrefObject.url === 'string'
                          ? hrefObject.url
                          : '#';

                return () => h('a', { ...attrs, href }, slots.default?.());
            },
        }),
    };
});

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

describe('BulkQrGenerator mounted page', () => {
    let host: HTMLDivElement | undefined;
    let app: App<Element> | undefined;

    const mountPage = (): HTMLDivElement => {
        host = document.createElement('div');
        document.body.append(host);
        app = createApp(BulkQrGeneratorPage);
        app.mount(host);

        return host;
    };

    const selectFile = async (
        container: HTMLDivElement,
        file: File,
    ): Promise<void> => {
        const input =
            container.querySelector<HTMLInputElement>('#bulk-cif-file');

        if (input === null) {
            throw new Error('file input not found');
        }

        Object.defineProperty(input, 'files', {
            configurable: true,
            value: [file],
        });
        input.dispatchEvent(new Event('change', { bubbles: true }));
        await nextTick();
    };

    const submitForm = async (container: HTMLDivElement): Promise<void> => {
        const form = container.querySelector('form');

        if (form === null) {
            throw new Error('form not found');
        }

        form.dispatchEvent(
            new Event('submit', { bubbles: true, cancelable: true }),
        );
        await Promise.resolve();
        await nextTick();
        await nextTick();
    };

    const mockValidationSuccess = (): void => {
        apiMocks.apiRequest.mockResolvedValue({
            ok: true,
            status: 200,
            data: {
                file_name: 'daftar.txt',
                total_lines: 4,
                valid_count: 2,
                invalid_count: 1,
                duplicate_count: 1,
                valid_cifs: ['000001', '000002'],
                results: [
                    {
                        line_number: 3,
                        value: '12345',
                        status: 'invalid',
                        reason: 'Harus tepat 6 digit angka.',
                    },
                    {
                        line_number: 1,
                        value: '000001',
                        status: 'valid',
                        reason: null,
                    },
                    {
                        line_number: 2,
                        value: '000002',
                        status: 'valid',
                        reason: null,
                    },
                ],
            },
            meta: { request_id: 'req-validate-1' },
        });
    };

    afterEach(() => {
        app?.unmount();
        host?.remove();
        app = undefined;
        host = undefined;
        vi.useRealTimers();
        apiMocks.apiRequest.mockReset();
        apiMocks.apiBlobRequest.mockReset();
    });

    it('rejects non txt and oversized files before any upload (AC-9)', async () => {
        const container = mountPage();

        await selectFile(
            container,
            new File(['000001'], 'daftar.csv', { type: 'text/csv' }),
        );

        expect(container.textContent).toContain('Berkas harus berformat .txt.');
        expect(apiMocks.apiRequest).not.toHaveBeenCalled();

        await selectFile(
            container,
            new File([new Uint8Array(5 * 1024 * 1024 + 1)], 'besar.txt', {
                type: 'text/plain',
            }),
        );

        expect(container.textContent).toContain('Ukuran berkas maksimal 5 MB.');
        expect(apiMocks.apiRequest).not.toHaveBeenCalled();
    });

    it('renders validated results in order and enables the PDF download (AC-9)', async () => {
        mockValidationSuccess();

        const container = mountPage();

        await selectFile(
            container,
            new File(['000001'], 'daftar.txt', { type: 'text/plain' }),
        );
        await submitForm(container);

        const text = container.textContent ?? '';

        expect(text).toContain('Format 6 digit diperiksa secara lokal');
        expect(text).toContain('1 duplikat dilewati');
        expect(text.indexOf('12345')).toBeLessThan(text.indexOf('000001'));
        expect(apiMocks.apiRequest).toHaveBeenCalledTimes(1);

        const [route] = apiMocks.apiRequest.mock.calls[0] as [
            { url: string; method: string },
        ];

        expect(route.url).toBe('/bff/qr-tokens/bulk/validate');
        expect(route.method).toBe('post');

        const downloadButton = [...container.querySelectorAll('button')].find(
            (button) => button.textContent?.includes('Unduh PDF'),
        );

        expect(downloadButton?.textContent).toContain('Unduh PDF · 2 QR valid');
        expect(
            (downloadButton as HTMLButtonElement | undefined)?.disabled,
        ).toBe(false);
    });

    it('shows a 422 file error under the upload control only (AC-9)', async () => {
        apiMocks.apiRequest.mockResolvedValue({
            ok: false,
            status: 422,
            message: 'Data yang dikirim tidak valid.',
            error: {
                code: 'VALIDATION_ERROR',
                details: {
                    file: ['Berkas harus berupa teks UTF-8 yang valid.'],
                },
            },
            meta: { request_id: 'req-422-1' },
        });

        const container = mountPage();

        await selectFile(
            container,
            new File(['000001'], 'daftar.txt', { type: 'text/plain' }),
        );
        await submitForm(container);

        expect(
            container.querySelector('#bulk-file-error')?.textContent,
        ).toContain('Berkas harus berupa teks UTF-8 yang valid.');
        expect(container.textContent).not.toContain('Terjadi kesalahan.');
    });

    it('shows a server error in AlertError with its request id (AC-9)', async () => {
        apiMocks.apiRequest.mockResolvedValue({
            ok: false,
            status: 500,
            message: 'Terjadi kesalahan pada server.',
            error: {
                code: 'INTERNAL_ERROR',
                details: null,
            },
            meta: { request_id: 'req-500-1' },
        });

        const container = mountPage();

        await selectFile(
            container,
            new File(['000001'], 'daftar.txt', { type: 'text/plain' }),
        );
        await submitForm(container);

        expect(container.textContent).toContain('Terjadi kesalahan.');
        expect(container.textContent).toContain(
            'Terjadi kesalahan pada server.',
        );
        expect(container.textContent).toContain('req-500-1');
        expect(
            container.querySelector('#bulk-file-error')?.textContent.trim(),
        ).toBe('');
    });

    it('downloads the PDF blob for the validated CIFs (AC-9)', async () => {
        mockValidationSuccess();
        apiMocks.apiBlobRequest.mockResolvedValue({
            ok: true,
            status: 200,
            blob: new Blob(['%PDF'], { type: 'application/pdf' }),
            fileName: 'lembar-qr-nasabah-massal-20261216-010000.pdf',
        });

        const createObjectURL = vi.fn(() => 'blob:bulk-pdf');
        const revokeObjectURL = vi.fn();
        globalThis.URL.createObjectURL = createObjectURL;
        globalThis.URL.revokeObjectURL = revokeObjectURL;

        const container = mountPage();

        await selectFile(
            container,
            new File(['000001'], 'daftar.txt', { type: 'text/plain' }),
        );
        await submitForm(container);

        const downloadButton = [...container.querySelectorAll('button')].find(
            (button) => button.textContent?.includes('Unduh PDF'),
        );

        vi.useFakeTimers();
        downloadButton?.click();
        await Promise.resolve();
        await nextTick();

        expect(apiMocks.apiBlobRequest).toHaveBeenCalledTimes(1);
        expect(createObjectURL).toHaveBeenCalledTimes(1);
        expect(revokeObjectURL).not.toHaveBeenCalled();

        vi.advanceTimersByTime(1000);

        expect(revokeObjectURL).toHaveBeenCalledTimes(1);

        const [route, options] = apiMocks.apiBlobRequest.mock.calls[0] as [
            { url: string; method: string },
            { body: { cifs: string[] } },
        ];

        expect(route.url).toBe('/bff/qr-tokens/bulk/pdf');
        expect(options.body.cifs).toEqual(['000001', '000002']);
    });
});
