import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import {
    apiBlobRequest,
    apiRequest,
    readXsrfToken,
    setUnauthorizedHandler,
} from '@/lib/apiClient';
import { showErrorToast } from '@/lib/errorToast';

vi.mock('@/lib/errorToast', () => ({
    showErrorToast: vi.fn(),
}));

describe('readXsrfToken', () => {
    const originalDocument = globalThis.document;

    afterEach(() => {
        if (originalDocument === undefined) {
            Reflect.deleteProperty(globalThis, 'document');
        } else {
            Object.defineProperty(globalThis, 'document', {
                value: originalDocument,
                configurable: true,
                writable: true,
            });
        }
    });

    it('returns null when document is undefined during SSR', () => {
        Reflect.deleteProperty(globalThis, 'document');

        expect(readXsrfToken()).toBeNull();
    });

    it('returns null when XSRF-TOKEN is missing or empty', () => {
        Object.defineProperty(globalThis, 'document', {
            value: { cookie: 'other=1; XSRF-TOKEN=' },
            configurable: true,
            writable: true,
        });

        expect(readXsrfToken()).toBeNull();
    });

    it('decodes XSRF-TOKEN while preserving base64 padding', () => {
        Object.defineProperty(globalThis, 'document', {
            value: { cookie: 'theme=dark; XSRF-TOKEN=abc%3D%3Dxyz%3D' },
            configurable: true,
            writable: true,
        });

        expect(readXsrfToken()).toBe('abc==xyz=');
    });

    it('falls back to raw cookie value when percent decoding fails', () => {
        Object.defineProperty(globalThis, 'document', {
            value: { cookie: 'XSRF-TOKEN=%E0%A4%A' },
            configurable: true,
            writable: true,
        });

        expect(readXsrfToken()).toBe('%E0%A4%A');
    });
});

describe('apiRequest', () => {
    const originalDocument = globalThis.document;
    const originalFetch = globalThis.fetch;

    beforeEach(() => {
        vi.mocked(showErrorToast).mockClear();
        Object.defineProperty(globalThis, 'document', {
            value: { cookie: 'XSRF-TOKEN=token%3D%3D' },
            configurable: true,
            writable: true,
        });
        setUnauthorizedHandler(undefined);
    });

    afterEach(() => {
        setUnauthorizedHandler(undefined);
        globalThis.fetch = originalFetch;

        if (originalDocument === undefined) {
            Reflect.deleteProperty(globalThis, 'document');
        } else {
            Object.defineProperty(globalThis, 'document', {
                value: originalDocument,
                configurable: true,
                writable: true,
            });
        }
    });

    it('sends standard BFF headers on GET and omits body and Content-Type even if body is passed', async () => {
        const fetchMock = vi.fn<typeof fetch>().mockResolvedValue(
            new Response(
                JSON.stringify({
                    success: true,
                    message: 'Layanan BFF aktif.',
                    data: { status: 'ok' },
                    meta: { request_id: 'req-get-001' },
                }),
                {
                    status: 200,
                    headers: { 'Content-Type': 'application/json' },
                },
            ),
        );
        globalThis.fetch = fetchMock;

        const result = await apiRequest<{ status: string }>(
            { url: '/bff/contract-ping', method: 'get' },
            { body: { ignored: true } },
        );

        expect(result).toEqual({
            ok: true,
            status: 200,
            message: 'Layanan BFF aktif.',
            data: { status: 'ok' },
            meta: { request_id: 'req-get-001' },
        });

        const [, init] = fetchMock.mock.calls[0];
        const headers = new Headers(init?.headers);

        expect(init?.credentials).toBe('same-origin');
        expect(init?.body).toBeUndefined();
        expect(headers.get('Accept')).toBe('application/json');
        expect(headers.get('X-Requested-With')).toBe('XMLHttpRequest');
        expect(headers.has('Content-Type')).toBe(false);
        expect(headers.has('X-XSRF-TOKEN')).toBe(false);
    });

    it('attaches JSON Content-Type and decoded X-XSRF-TOKEN on mutating JSON calls', async () => {
        const fetchMock = vi.fn<typeof fetch>().mockResolvedValue(
            new Response(
                JSON.stringify({
                    success: true,
                    message: null,
                    data: { saved: true },
                    meta: { request_id: 'req-post-001' },
                }),
                { status: 201 },
            ),
        );
        globalThis.fetch = fetchMock;

        const result = await apiRequest<{ saved: boolean }>(
            { url: '/bff/items', method: 'post' },
            { body: { name: 'Kios 1' } },
        );

        expect(result.ok).toBe(true);
        expect(result.status).toBe(201);

        const [, init] = fetchMock.mock.calls[0];
        const headers = new Headers(init?.headers);

        expect(init?.body).toBe(JSON.stringify({ name: 'Kios 1' }));
        expect(headers.get('Content-Type')).toBe('application/json');
        expect(headers.get('X-XSRF-TOKEN')).toBe('token==');
    });

    it('deletes Content-Type on FormData uploads and forwards X-XSRF-TOKEN', async () => {
        const fetchMock = vi.fn<typeof fetch>().mockResolvedValue(
            new Response(
                JSON.stringify({
                    success: true,
                    message: 'Berkas diterima.',
                    data: { count: 3 },
                    meta: { request_id: 'req-upload-001' },
                }),
                { status: 200 },
            ),
        );
        globalThis.fetch = fetchMock;

        const formData = new FormData();
        formData.append('batch', 'qris');

        const result = await apiRequest<{ count: number }>(
            { url: '/bff/upload', method: 'post' },
            {
                body: formData,
                headers: { 'Content-Type': 'application/json' },
            },
        );

        expect(result.ok).toBe(true);

        const [, init] = fetchMock.mock.calls[0];
        const headers = new Headers(init?.headers);

        expect(init?.body).toBe(formData);
        expect(headers.has('Content-Type')).toBe(false);
        expect(headers.get('X-XSRF-TOKEN')).toBe('token==');
    });

    it('preserves error details, custom meta keys, and triggers unauthorized handlers on 401 and 419', async () => {
        const globalHook = vi.fn(() => {
            throw new Error('Hook failure must not throw');
        });
        const overrideHook = vi.fn();
        setUnauthorizedHandler(globalHook);

        globalThis.fetch = vi
            .fn<typeof fetch>()
            .mockResolvedValueOnce(
                new Response(
                    JSON.stringify({
                        success: false,
                        message: 'Sesi Anda telah berakhir.',
                        error: {
                            code: 'UNAUTHENTICATED',
                            details: null,
                        },
                        meta: {
                            request_id: 'req-401-001',
                            source: 'auth',
                        },
                    }),
                    { status: 401 },
                ),
            )
            .mockResolvedValueOnce(
                new Response('<html>CSRF expired</html>', {
                    status: 419,
                    headers: { 'X-Request-Id': 'req-419-001' },
                }),
            );

        const unauthResult = await apiRequest({
            url: '/bff/contract-ping',
            method: 'get',
        });

        expect(unauthResult).toEqual({
            ok: false,
            status: 401,
            message: 'Sesi Anda telah berakhir.',
            error: {
                code: 'UNAUTHENTICATED',
                details: null,
            },
            meta: {
                request_id: 'req-401-001',
                source: 'auth',
            },
        });
        expect(globalHook).toHaveBeenCalledTimes(1);

        const csrfResult = await apiRequest(
            { url: '/bff/submit', method: 'post' },
            { onUnauthorized: overrideHook },
        );

        expect(csrfResult).toEqual({
            ok: false,
            status: 419,
            message: 'Respons server tidak valid atau tidak dapat diproses.',
            error: {
                code: 'INVALID_RESPONSE',
                details: null,
            },
            meta: {
                request_id: 'req-419-001',
            },
        });
        expect(overrideHook).toHaveBeenCalledTimes(1);
    });

    it('normalizes 204 and non-envelope payloads to INVALID_RESPONSE', async () => {
        globalThis.fetch = vi
            .fn<typeof fetch>()
            .mockResolvedValueOnce(
                new Response(null, {
                    status: 204,
                    headers: { 'X-Request-Id': 'req-204-001' },
                }),
            )
            .mockResolvedValueOnce(
                new Response(
                    JSON.stringify({
                        success: false,
                        message: 'Data tidak valid.',
                        error: {
                            code: 'VALIDATION_ERROR',
                            details: [],
                        },
                        meta: { request_id: 'req-bad-details' },
                    }),
                    { status: 422 },
                ),
            );

        const emptyResult = await apiRequest({
            url: '/bff/empty',
            method: 'delete',
        });
        expect(emptyResult.ok).toBe(false);
        if (!emptyResult.ok) {
            expect(emptyResult.error.code).toBe('INVALID_RESPONSE');
            expect(emptyResult.meta).toEqual({ request_id: 'req-204-001' });
        }

        const listDetailsResult = await apiRequest({
            url: '/bff/invalid-details',
            method: 'post',
        });
        expect(listDetailsResult.ok).toBe(false);
        if (!listDetailsResult.ok) {
            expect(listDetailsResult.error.code).toBe('INVALID_RESPONSE');
        }
    });

    it('maps initial AbortError, network failures, and late AbortError during body parsing to NETWORK_ERROR', async () => {
        const controller = new AbortController();
        const unauthorizedHook = vi.fn();
        setUnauthorizedHandler(unauthorizedHook);

        globalThis.fetch = vi
            .fn<typeof fetch>()
            .mockRejectedValueOnce(new DOMException('Aborted', 'AbortError'))
            .mockResolvedValueOnce({
                ok: false,
                status: 401,
                headers: new Headers(),
                json: async () => {
                    controller.abort();
                    throw new DOMException('Aborted mid body', 'AbortError');
                },
            } as unknown as Response);

        const initialAbort = await apiRequest({
            url: '/bff/contract-ping',
            method: 'get',
        });

        expect(initialAbort).toEqual({
            ok: false,
            status: 0,
            message:
                'Tidak dapat terhubung ke server. Periksa koneksi jaringan Anda.',
            error: {
                code: 'NETWORK_ERROR',
                details: null,
            },
            meta: null,
        });

        const lateAbort = await apiRequest(
            { url: '/bff/contract-ping', method: 'get' },
            { signal: controller.signal },
        );

        expect(lateAbort).toEqual({
            ok: false,
            status: 0,
            message:
                'Tidak dapat terhubung ke server. Periksa koneksi jaringan Anda.',
            error: {
                code: 'NETWORK_ERROR',
                details: null,
            },
            meta: null,
        });
        expect(unauthorizedHook).not.toHaveBeenCalled();
    });

    it('shows the generic error toast on failure but not on success, when suppressed, or on 401', async () => {
        globalThis.fetch = vi
            .fn<typeof fetch>()
            .mockResolvedValueOnce(
                new Response(
                    JSON.stringify({
                        success: false,
                        message: 'Data belum valid.',
                        error: {
                            code: 'VALIDATION_ERROR',
                            details: { amount: ['Nominal tidak valid.'] },
                        },
                        meta: { request_id: 'req-422-001' },
                    }),
                    { status: 422 },
                ),
            )
            .mockResolvedValueOnce(
                new Response(
                    JSON.stringify({
                        success: false,
                        message: 'Data belum valid.',
                        error: {
                            code: 'VALIDATION_ERROR',
                            details: { amount: ['Nominal tidak valid.'] },
                        },
                        meta: { request_id: 'req-422-002' },
                    }),
                    { status: 422 },
                ),
            )
            .mockResolvedValueOnce(
                new Response(
                    JSON.stringify({
                        success: false,
                        message: 'Sesi Anda telah berakhir.',
                        error: {
                            code: 'UNAUTHENTICATED',
                            details: null,
                        },
                        meta: { request_id: 'req-401-002' },
                    }),
                    { status: 401 },
                ),
            )
            .mockResolvedValueOnce(
                new Response(
                    JSON.stringify({
                        success: true,
                        message: null,
                        data: { status: 'ok' },
                        meta: { request_id: 'req-200-001' },
                    }),
                    { status: 200 },
                ),
            );

        await apiRequest({ url: '/bff/items', method: 'post' });
        expect(showErrorToast).toHaveBeenCalledTimes(1);

        await apiRequest(
            { url: '/bff/items', method: 'post' },
            { suppressErrorToast: true },
        );
        expect(showErrorToast).toHaveBeenCalledTimes(1);

        await apiRequest({ url: '/bff/items', method: 'get' });
        expect(showErrorToast).toHaveBeenCalledTimes(1);

        await apiRequest({ url: '/bff/contract-ping', method: 'get' });
        expect(showErrorToast).toHaveBeenCalledTimes(1);
    });
});

describe('apiBlobRequest', () => {
    const originalDocument = globalThis.document;
    const originalFetch = globalThis.fetch;

    beforeEach(() => {
        vi.mocked(showErrorToast).mockClear();
        Object.defineProperty(globalThis, 'document', {
            value: { cookie: 'XSRF-TOKEN=token%3D%3D' },
            configurable: true,
            writable: true,
        });
        setUnauthorizedHandler(undefined);
    });

    afterEach(() => {
        setUnauthorizedHandler(undefined);
        globalThis.fetch = originalFetch;

        if (originalDocument === undefined) {
            Reflect.deleteProperty(globalThis, 'document');
        } else {
            Object.defineProperty(globalThis, 'document', {
                value: originalDocument,
                configurable: true,
                writable: true,
            });
        }
    });

    it('posts JSON with XSRF and returns the PDF blob plus the attachment file name', async () => {
        const fetchMock = vi.fn<typeof fetch>().mockResolvedValue(
            new Response(new Uint8Array([37, 80, 68, 70]), {
                status: 200,
                headers: {
                    'Content-Type': 'application/pdf',
                    'Content-Disposition':
                        'attachment; filename="lembar-qr-nasabah-massal-20261215-120000.pdf"',
                },
            }),
        );
        globalThis.fetch = fetchMock;

        const result = await apiBlobRequest(
            { url: '/bff/qr-tokens/bulk/pdf', method: 'post' },
            { body: { cifs: ['000001', '000002'] } },
        );

        expect(result.ok).toBe(true);

        if (result.ok) {
            expect(result.status).toBe(200);
            expect(result.blob.size).toBe(4);
            expect(result.fileName).toBe(
                'lembar-qr-nasabah-massal-20261215-120000.pdf',
            );
        }

        const [, init] = fetchMock.mock.calls[0];
        const headers = new Headers(init?.headers);

        expect(init?.method).toBe('POST');
        expect(init?.body).toBe(JSON.stringify({ cifs: ['000001', '000002'] }));
        expect(headers.get('Content-Type')).toBe('application/json');
        expect(headers.get('Accept')).toBe('application/pdf');
        expect(headers.get('X-XSRF-TOKEN')).toBe('token==');
        expect(showErrorToast).not.toHaveBeenCalled();
    });

    it('maps error envelopes to failures with the server message and request id', async () => {
        globalThis.fetch = vi.fn<typeof fetch>().mockResolvedValue(
            new Response(
                JSON.stringify({
                    success: false,
                    message: 'Data tidak valid.',
                    error: {
                        code: 'VALIDATION_ERROR',
                        details: { cifs: ['Pilih minimal satu CIF.'] },
                    },
                    meta: { request_id: 'req-blob-422' },
                }),
                { status: 422 },
            ),
        );

        const result = await apiBlobRequest(
            { url: '/bff/qr-tokens/bulk/pdf', method: 'post' },
            { body: { cifs: [] } },
        );

        expect(result).toEqual({
            ok: false,
            status: 422,
            message: 'Data tidak valid.',
            error: {
                code: 'VALIDATION_ERROR',
                details: { cifs: ['Pilih minimal satu CIF.'] },
            },
            meta: { request_id: 'req-blob-422' },
        });
        expect(showErrorToast).toHaveBeenCalledTimes(1);
    });

    it('maps network failures to NETWORK_ERROR', async () => {
        globalThis.fetch = vi
            .fn<typeof fetch>()
            .mockRejectedValue(new TypeError('network down'));

        const result = await apiBlobRequest(
            { url: '/bff/qr-tokens/bulk/pdf', method: 'post' },
            { body: { cifs: ['000001'] } },
        );

        expect(result.ok).toBe(false);

        if (!result.ok) {
            expect(result.error.code).toBe('NETWORK_ERROR');
            expect(result.message).toBe(
                'Tidak dapat terhubung ke server. Periksa koneksi jaringan Anda.',
            );
        }
    });

    it('triggers the unauthorized handler on 401 without an error toast', async () => {
        const unauthorizedHook = vi.fn();
        setUnauthorizedHandler(unauthorizedHook);

        globalThis.fetch = vi.fn<typeof fetch>().mockResolvedValue(
            new Response(
                JSON.stringify({
                    success: false,
                    message: 'Sesi Anda telah berakhir.',
                    error: {
                        code: 'UNAUTHENTICATED',
                        details: null,
                    },
                    meta: { request_id: 'req-blob-401' },
                }),
                { status: 401 },
            ),
        );

        const result = await apiBlobRequest(
            { url: '/bff/qr-tokens/bulk/pdf', method: 'post' },
            { body: { cifs: ['000001'] } },
        );

        expect(result.ok).toBe(false);

        if (!result.ok) {
            expect(result.status).toBe(401);
            expect(result.error.code).toBe('UNAUTHENTICATED');
        }

        expect(unauthorizedHook).toHaveBeenCalledTimes(1);
        expect(showErrorToast).not.toHaveBeenCalled();
    });

    it('decodes RFC 5987 extended file names from the disposition header', async () => {
        globalThis.fetch = vi.fn<typeof fetch>().mockResolvedValue(
            new Response(new Uint8Array([37, 80, 68, 70]), {
                status: 200,
                headers: {
                    'Content-Type': 'application/pdf',
                    'Content-Disposition':
                        "attachment; filename*=UTF-8''lembar%20qr%20massal.pdf",
                },
            }),
        );

        const result = await apiBlobRequest(
            { url: '/bff/qr-tokens/bulk/pdf', method: 'post' },
            { body: { cifs: ['000001'] } },
        );

        expect(result.ok).toBe(true);

        if (result.ok) {
            expect(result.fileName).toBe('lembar qr massal.pdf');
        }
    });

    it('returns a null file name when the disposition header is missing', async () => {
        globalThis.fetch = vi.fn<typeof fetch>().mockResolvedValue(
            new Response(new Uint8Array([37, 80, 68, 70]), {
                status: 200,
                headers: { 'Content-Type': 'application/pdf' },
            }),
        );

        const result = await apiBlobRequest(
            { url: '/bff/qr-tokens/bulk/pdf', method: 'post' },
            { body: { cifs: ['000001'] } },
        );

        expect(result.ok).toBe(true);

        if (result.ok) {
            expect(result.fileName).toBeNull();
        }
    });

    it('maps a 204 response to INVALID_RESPONSE', async () => {
        globalThis.fetch = vi
            .fn<typeof fetch>()
            .mockResolvedValue(new Response(null, { status: 204 }));

        const result = await apiBlobRequest(
            { url: '/bff/qr-tokens/bulk/pdf', method: 'post' },
            { body: { cifs: ['000001'] } },
        );

        expect(result.ok).toBe(false);

        if (!result.ok) {
            expect(result.status).toBe(204);
            expect(result.error.code).toBe('INVALID_RESPONSE');
            expect(result.meta).toBeNull();
        }
    });

    it('treats a non PDF success body as INVALID_RESPONSE', async () => {
        globalThis.fetch = vi.fn<typeof fetch>().mockResolvedValue(
            new Response('<html>login</html>', {
                status: 200,
                headers: { 'Content-Type': 'text/html' },
            }),
        );

        const result = await apiBlobRequest(
            { url: '/bff/qr-tokens/bulk/pdf', method: 'post' },
            { body: { cifs: ['000001'] } },
        );

        expect(result.ok).toBe(false);

        if (!result.ok) {
            expect(result.status).toBe(200);
            expect(result.error.code).toBe('INVALID_RESPONSE');
        }
    });
});
