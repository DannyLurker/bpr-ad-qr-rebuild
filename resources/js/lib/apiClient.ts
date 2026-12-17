import type {
    ApiBlobResult,
    ApiErrorCode,
    ApiErrorDetails,
    ApiFailureResult,
    ApiMeta,
    ApiRequestOptions,
    ApiResult,
    UnauthorizedHandler,
    WayfinderRoute,
} from '@/types/api';
import { showErrorToast } from '@/lib/errorToast';

const NETWORK_ERROR_MESSAGE =
    'Tidak dapat terhubung ke server. Periksa koneksi jaringan Anda.';

const INVALID_RESPONSE_MESSAGE =
    'Respons server tidak valid atau tidak dapat diproses.';

const MUTATING_METHODS = new Set(['POST', 'PUT', 'PATCH', 'DELETE']);

const VALID_SERVER_ERROR_CODES: ReadonlySet<string> = new Set<ApiErrorCode>([
    'BAD_REQUEST',
    'UNAUTHENTICATED',
    'FORBIDDEN',
    'NOT_FOUND',
    'METHOD_NOT_ALLOWED',
    'CONFLICT',
    'KIOSK_SESSION_EXPIRED',
    'PAYLOAD_TOO_LARGE',
    'CSRF_MISMATCH',
    'VALIDATION_ERROR',
    'LOCKED',
    'RATE_LIMITED',
    'INTERNAL_ERROR',
    'BAD_GATEWAY',
    'SERVICE_UNAVAILABLE',
    'GATEWAY_TIMEOUT',
    'MAX_LOBBY_DEVICES_REACHED',
    'SESSION_ALREADY_ENDED',
]);

let globalUnauthorizedHandler: UnauthorizedHandler | undefined;

export function setUnauthorizedHandler(handler?: UnauthorizedHandler): void {
    globalUnauthorizedHandler = handler;
}

export function readXsrfToken(): string | null {
    if (typeof document === 'undefined' || !document.cookie) {
        return null;
    }

    const prefix = 'XSRF-TOKEN=';

    for (const entry of document.cookie.split(';')) {
        const trimmed = entry.trim();

        if (trimmed.startsWith(prefix)) {
            const raw = trimmed.slice(prefix.length);

            if (raw === '') {
                return null;
            }

            try {
                const decoded = decodeURIComponent(raw);

                return decoded === '' ? null : decoded;
            } catch {
                return raw;
            }
        }
    }

    return null;
}

export async function apiRequest<T>(
    route: WayfinderRoute,
    options: ApiRequestOptions = {},
): Promise<ApiResult<T>> {
    const fetched = await fetchResponse(route, options, 'application/json');

    if (fetched.failure) {
        return fetched.failure;
    }

    const response = fetched.response;
    const fallbackMeta = fallbackMetaOf(response);

    if (response.status === 204) {
        return notifyFailure(
            buildInvalidResponse(response.status, fallbackMeta),
            options,
        );
    }

    const parsed = await parseJsonPayload(response, options, fallbackMeta);

    if (parsed.failure) {
        return parsed.failure;
    }

    const payload = parsed.payload;

    if (response.ok && isSuccessEnvelope<T>(payload)) {
        return {
            ok: true,
            status: response.status,
            message: payload.message,
            data: payload.data,
            meta: payload.meta,
        };
    }

    if (!response.ok && isErrorEnvelope(payload)) {
        return envelopeFailure(response, payload, options);
    }

    return notifyFailure(
        buildInvalidResponse(response.status, fallbackMeta),
        options,
    );
}

export async function apiBlobRequest(
    route: WayfinderRoute,
    options: ApiRequestOptions = {},
): Promise<ApiBlobResult> {
    const fetched = await fetchResponse(route, options, 'application/pdf');

    if (fetched.failure) {
        return fetched.failure;
    }

    const response = fetched.response;
    const fallbackMeta = fallbackMetaOf(response);

    if (response.status === 204) {
        return notifyFailure(
            buildInvalidResponse(response.status, fallbackMeta),
            options,
        );
    }

    if (response.ok) {
        if (!isPdfResponse(response)) {
            return notifyFailure(
                buildInvalidResponse(response.status, fallbackMeta),
                options,
            );
        }

        return {
            ok: true,
            status: response.status,
            blob: await response.blob(),
            fileName: parseContentDispositionFileName(
                response.headers.get('Content-Disposition'),
            ),
        };
    }

    const parsed = await parseJsonPayload(response, options, fallbackMeta);

    if (parsed.failure) {
        return parsed.failure;
    }

    const payload = parsed.payload;

    if (isErrorEnvelope(payload)) {
        return envelopeFailure(response, payload, options);
    }

    return notifyFailure(
        buildInvalidResponse(response.status, fallbackMeta),
        options,
    );
}

type FetchedResponse =
    | { response: Response; failure: null }
    | { response: null; failure: ApiFailureResult };

type ParsedPayload =
    | { payload: unknown; failure: null }
    | { payload: null; failure: ApiFailureResult };

type ErrorEnvelope = {
    success: false;
    message: string;
    error: { code: ApiErrorCode; details: ApiErrorDetails };
    meta: ApiMeta;
};

function buildRequestInit(
    route: WayfinderRoute,
    options: ApiRequestOptions,
    accept: string,
): { method: string; headers: Headers; body: BodyInit | undefined } {
    const method = route.method.toUpperCase();
    const allowsBody = method !== 'GET' && method !== 'HEAD';
    const headers = new Headers(options.headers);
    const isFormData =
        allowsBody &&
        typeof FormData !== 'undefined' &&
        options.body instanceof FormData;

    headers.set('Accept', accept);
    headers.set('X-Requested-With', 'XMLHttpRequest');

    if (isFormData) {
        headers.delete('Content-Type');
    } else if (
        allowsBody &&
        options.body !== undefined &&
        options.body !== null
    ) {
        headers.set('Content-Type', 'application/json');
    }

    if (MUTATING_METHODS.has(method)) {
        const xsrfToken = readXsrfToken();

        if (xsrfToken !== null) {
            headers.set('X-XSRF-TOKEN', xsrfToken);
        }
    }

    let body: BodyInit | undefined;

    if (isFormData) {
        body = options.body as FormData;
    } else if (
        allowsBody &&
        options.body !== undefined &&
        options.body !== null
    ) {
        body = JSON.stringify(options.body);
    }

    return { method, headers, body };
}

async function fetchResponse(
    route: WayfinderRoute,
    options: ApiRequestOptions,
    accept: string,
): Promise<FetchedResponse> {
    const init = buildRequestInit(route, options, accept);

    try {
        return {
            response: await fetch(route.url, {
                method: init.method,
                headers: init.headers,
                credentials: 'same-origin',
                body: init.body,
                signal: options.signal,
            }),
            failure: null,
        };
    } catch (error) {
        const failure = buildNetworkError();

        if (!options.signal?.aborted && !isAbortError(error)) {
            notifyErrorToast(failure, options);
        }

        return { response: null, failure };
    }
}

async function parseJsonPayload(
    response: Response,
    options: ApiRequestOptions,
    fallbackMeta: ApiMeta | null,
): Promise<ParsedPayload> {
    try {
        return { payload: await response.json(), failure: null };
    } catch (error) {
        if (options.signal?.aborted || isAbortError(error)) {
            return { payload: null, failure: buildNetworkError() };
        }

        return {
            payload: null,
            failure: notifyFailure(
                buildInvalidResponse(response.status, fallbackMeta),
                options,
            ),
        };
    }
}

function envelopeFailure(
    response: Response,
    payload: ErrorEnvelope,
    options: ApiRequestOptions,
): ApiFailureResult {
    const failure: ApiFailureResult = {
        ok: false,
        status: response.status,
        message: payload.message,
        error: {
            code: payload.error.code,
            details: payload.error.details,
        },
        meta: payload.meta,
    };

    return notifyFailure(failure, options);
}

function notifyFailure(
    failure: ApiFailureResult,
    options: ApiRequestOptions,
): ApiFailureResult {
    notifyErrorToast(failure, options);
    notifyIfUnauthorized(failure, options.onUnauthorized);

    return failure;
}

function fallbackMetaOf(response: Response): ApiMeta | null {
    const fallbackRequestId = response.headers.get('X-Request-Id');

    return fallbackRequestId ? { request_id: fallbackRequestId } : null;
}

function isPdfResponse(response: Response): boolean {
    const contentType = response.headers.get('Content-Type');

    return (
        contentType?.split(';')[0]?.trim().toLowerCase() === 'application/pdf'
    );
}

function parseContentDispositionFileName(header: string | null): string | null {
    if (header === null) {
        return null;
    }

    const extended = /filename\*\s*=\s*UTF-8''([^;]+)/i.exec(header);

    if (extended?.[1]) {
        try {
            const decoded = decodeURIComponent(extended[1].trim());

            return decoded === '' ? null : decoded;
        } catch {
            return extended[1].trim();
        }
    }

    const plain = /filename\s*=\s*"?([^";]+)"?/i.exec(header);
    const fileName = plain?.[1]?.trim();

    return fileName ? fileName : null;
}

function notifyErrorToast(
    result: ApiFailureResult,
    options: ApiRequestOptions,
): void {
    if (
        options.suppressErrorToast ||
        result.status === 401 ||
        result.status === 419 ||
        result.error.code === 'KIOSK_SESSION_EXPIRED'
    ) {
        return;
    }

    showErrorToast();
}

function buildNetworkError(): ApiFailureResult {
    return {
        ok: false,
        status: 0,
        message: NETWORK_ERROR_MESSAGE,
        error: {
            code: 'NETWORK_ERROR',
            details: null,
        },
        meta: null,
    };
}

function isAbortError(error: unknown): boolean {
    return (
        typeof error === 'object' &&
        error !== null &&
        'name' in error &&
        error.name === 'AbortError'
    );
}

function buildInvalidResponse(
    status: number,
    meta: ApiMeta | null,
): ApiFailureResult {
    return {
        ok: false,
        status,
        message: INVALID_RESPONSE_MESSAGE,
        error: {
            code: 'INVALID_RESPONSE',
            details: null,
        },
        meta,
    };
}

function notifyIfUnauthorized(
    result: ApiFailureResult,
    overrideHandler?: UnauthorizedHandler,
): void {
    if (result.status !== 401 && result.status !== 419) {
        return;
    }

    const handler = overrideHandler ?? globalUnauthorizedHandler;

    if (!handler) {
        return;
    }

    try {
        void Promise.resolve(handler(result)).catch(() => {});
    } catch {
        // Keep apiRequest strictly non-throwing even if a caller hook throws.
    }
}

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function isValidMeta(value: unknown): value is ApiMeta {
    return (
        isRecord(value) &&
        typeof value.request_id === 'string' &&
        value.request_id.length > 0
    );
}

function isSuccessEnvelope<T>(value: unknown): value is {
    success: true;
    message: string | null;
    data: T;
    meta: ApiMeta;
} {
    return (
        isRecord(value) &&
        value.success === true &&
        (typeof value.message === 'string' || value.message === null) &&
        'data' in value &&
        isValidMeta(value.meta)
    );
}

function isErrorEnvelope(value: unknown): value is ErrorEnvelope {
    if (
        !isRecord(value) ||
        value.success !== false ||
        typeof value.message !== 'string' ||
        !isRecord(value.error) ||
        !isValidMeta(value.meta)
    ) {
        return false;
    }

    const { code, details } = value.error;

    return (
        typeof code === 'string' &&
        VALID_SERVER_ERROR_CODES.has(code) &&
        (details === null || isRecord(details))
    );
}
