# 0003. API Contract and Response Envelope

**Date**: 2026-12-04
**Status**: Accepted

## Summary

This spec defines one shared response contract for every JSON endpoint in `routes/web.php` so the backend and Vue frontend always agree on the shape of data and errors. It sets up a single source OpenAPI 3.1 document (a machine readable API blueprint), a shared Laravel `ApiResponse` trait, uniform JSON error handling that leaves Inertia page visits untouched, and a typed frontend `fetch` client paired with generated TypeScript types. An authenticated contract probe endpoint (`/bff/contract-ping`) proves the whole pipeline end to end before bank master data and kiosk endpoints are built.

## Requirements

**User stories**:

- As a frontend developer, I want TypeScript types generated directly from the OpenAPI contract and a typed `fetch` helper so that every BFF request and response is checked at compile time without manual interface drift.
- As a backend developer, I want a shared `ApiResponse` trait and uniform exception normalization so that success payloads, pagination metadata, validation errors, and unexpected failures follow one envelope on every `web.php` JSON endpoint.
- As a security reviewer or kiosk operator, I want JSON errors to return safe Indonesian user messages and stable machine error codes (`error.code`) with `Cache-Control: no-store` and `X-Request-Id` correlation while never leaking stack traces or breaking Inertia redirects.

**Acceptance criteria**:

- **AC-1**: `openapi/openapi.yaml` defines a valid OpenAPI 3.1.0 specification using JSON Schema type arrays (for example `type: ["string", "null"]`) with shared envelope component schemas (`ApiSuccessEnvelope`, `ApiErrorEnvelope`, `PaginationMeta`, `ApiErrorObject`, `ApiErrorCode`) and the authenticated `GET /bff/contract-ping` contract, `pnpm run api:types` generates `resources/js/types/open-api.d.ts` cleanly via `openapi-typescript`, `resources/js/types/open-api.d.ts` is excluded from `vp check` lint and format patterns in `vite.config.ts`, `pnpm run api:check` verifies zero drift against `openapi/openapi.yaml` across Windows and Linux (wired into `composer ci:check`), and `pnpm run types:check` (`vue-tsc --noEmit`) passes.
- **AC-2**: `App\Http\Concerns\ApiResponse` (wired onto `App\Http\Controllers\Controller` and backed by shared `App\Http\Responses\ApiEnvelope`) and `App\Enums\ApiErrorCode` emit one discriminated JSON envelope for every BFF endpoint: success responses always include `{"success": true, "message": <string|null>, "data": <mixed>, "meta": {"request_id": <string>, ...}}` (HTTP `200`, or `201` via `apiCreated()`), and paginated list responses via `apiPaginated()` populate `meta.pagination` with the four integer keys (`current_page`, `per_page`, `total`, `last_page`) from Laravel's `LengthAwarePaginator` while keeping `data` as the flat item array.
- **AC-3**: Error responses via `apiError()` and `App\Http\Responses\ApiExceptionRenderer` (registered in `bootstrap/app.php`) return `{"success": false, "message": <Indonesian string>, "error": {"code": <ApiErrorCode>, "details": <object|null>}, "meta": {"request_id": <string>}}` when `$request->is('bff/*') && ! $request->header('X-Inertia')`, matching Laravel 13's prepared exceptions (`ValidationException` preserving `$e->status` such as `429` lockouts, `AuthenticationException` `401`, `AccessDeniedHttpException` `403`, `NotFoundHttpException` `404`, `HttpExceptionInterface` statuses `400`, `409`, `413`, `419`, `423`, `429`, `502`, `503`, `504`, `MethodNotAllowedHttpException` `405`, and unhandled `Throwable` `500`, while returning `null` for `HttpResponseException`), merging `$e->getHeaders()` (`Retry-After`, `Allow`, `X-RateLimit-*`), applying fixed Indonesian default messages for framework exceptions, and omitting exception classes, file paths, and traces from `error.details` whenever `config('app.debug')` is `false`.
- **AC-4**: Standard Inertia page visits and form submissions carrying the `X-Inertia` header, as well as starter kit vendor JSON routes outside `/bff/*` (such as Fortify two factor `useHttp` and `.well-known/passkey-endpoints`), keep standard Laravel, Inertia, and vendor responses unchanged without being converted into BFF error envelopes.
- **AC-5**: `AssignRequestId` middleware (prepended to `web` in `bootstrap/app.php`) resolves and stores `request_id` on the request attributes (reusing an incoming `X-Request-Id` header matching `\A[A-Za-z0-9._-]{8,64}\z`, or generating a new UUID) and shares `['request_id' => $id]` with Laravel `Log::shareContext()` so `500` logs correlate with responses, while `ApiEnvelope` sets `Cache-Control: no-store, private` and `X-Request-Id` matching `meta.request_id` on every BFF JSON response.
- **AC-6**: `resources/js/lib/apiClient.ts` exports `apiRequest<T>(route, options)` (accepting Wayfinder `RouteDefinition<HttpMethod>`, never `.form()` `RouteFormDefinition`) plus global `setUnauthorizedHandler(handler)`, sends `Accept: application/json`, `X-Requested-With: XMLHttpRequest`, `credentials: 'same-origin'`, `Content-Type: application/json` only when `body` is not `FormData`, and `X-XSRF-TOKEN` sliced after `XSRF-TOKEN=` (guarded for SSR when `typeof document === 'undefined'`), returns a discriminated `ApiResult<T>` (`ok: true` with `status`, `message`, `data`, `meta`, or `ok: false` with `status`, Indonesian `message`, `error`, `meta`), normalizes `AbortError` and network failures (`NETWORK_ERROR`, `status: 0`, `meta: null`) plus non envelope or empty `204` responses (`INVALID_RESPONSE`), and invokes the `401` and `419` unauthorized hook cleanly.
- **AC-7**: Authenticated `GET /bff/contract-ping` (named `bff.contract-ping`, handled by `App\Http\Controllers\Bff\ContractPingController::__invoke`, protected by `['auth', 'throttle:60,1']` middleware in `routes/web.php`) returns HTTP `200` with `message: 'Layanan BFF aktif.'` and `data` (`status: "ok"`, `timezone`, `request_id`, `timestamp` in `+07:00` WIB) matching `openapi/openapi.yaml`, returns HTTP `401` (`UNAUTHENTICATED`) for unauthenticated callers under `/bff/*`, and passes automated Pest OpenAPI conformance tests alongside `composer test` and `pnpm run check`.

## Decision

**Chosen option**: Option 1: Hand authored OpenAPI 3.1 YAML (`openapi/openapi.yaml`) with `openapi-typescript` codegen, `ApiResponse` trait plus `X-Inertia` safe exception normalization, and a typed native `fetch` client.

Keep `openapi/openapi.yaml` as the explicit single source of truth, generate TypeScript contract definitions into `resources/js/types/open-api.d.ts` with `openapi-typescript`, standardize all `web.php` JSON responses and exceptions through `App\Http\Concerns\ApiResponse` and `App\Enums\ApiErrorCode`, and consume endpoints through `resources/js/lib/apiClient.ts` verified by Pest contract assertions and `vue-tsc`.

**Implementation skills**: `laravel-best-practices` (`laravel/boost`, `.agents/skills/laravel-best-practices/`) · `testing-best-practices` (`laravel/boost`, `.agents/skills/testing-best-practices/`) · `wayfinder-development` (`laravel/boost`, `.agents/skills/wayfinder-development/`)

## Rationale

Reasoning and options: see [rationale.md](rationale.md).

## Feature design

**Data model sketch**:

This feature introduces no database tables or migrations (persistent domain tables live in spec `0002`). Its contract defines in memory HTTP envelope schemas shared across OpenAPI, PHP, and TypeScript:

1. **`ApiSuccessEnvelope<T>`** (OpenAPI component + `App\Http\Responses\ApiEnvelope` + `App\Http\Concerns\ApiResponse` + `resources/js/types/api.ts`):
    - `success`: `true` (`boolean`, required)
    - `message`: `string|null` (Indonesian status message, always present; `null` when omitted)
    - `data`: `T` (required; object, array, or `null`)
    - `meta`: object (`request_id: string` required; `pagination` included only on `apiPaginated()` as `{ current_page: int, per_page: int, total: int, last_page: int }`, omitting `links`/`from`/`to`; caller `$meta` cannot overwrite `request_id` or `pagination`)
2. **`ApiErrorEnvelope`** (OpenAPI component + `App\Http\Responses\ApiEnvelope` + `App\Http\Responses\ApiExceptionRenderer`):
    - `success`: `false` (`boolean`, required)
    - `message`: `string` (required, Indonesian user facing error message)
    - `error`: `{ code: ApiErrorCode, details: Record<string, string[]> | Record<string, unknown> | null }` (always includes `details`, set to `null` when absent; when `config('app.debug')` is `true` on `500`, `details` includes `exception`, `message`, `file`, `line`, and trace frames with `args` stripped)
    - `meta`: `{ request_id: string }` (required)
3. **`ApiErrorCode`** (`App\Enums\ApiErrorCode` TitleCase backed string enum with `defaultStatus(): int` and `defaultMessage(): string`, plus OpenAPI enum schema):
    - `BadRequest` = `'BAD_REQUEST'` (`400`, `'Permintaan tidak valid.'`)
    - `Unauthenticated` = `'UNAUTHENTICATED'` (`401`, `'Sesi Anda telah berakhir atau Anda belum masuk. Silakan masuk kembali.'`)
    - `Forbidden` = `'FORBIDDEN'` (`403`, `'Anda tidak memiliki izin untuk melakukan tindakan ini.'`)
    - `NotFound` = `'NOT_FOUND'` (`404`, `'Data atau layanan yang diminta tidak ditemukan.'`)
    - `MethodNotAllowed` = `'METHOD_NOT_ALLOWED'` (`405`, `'Metode permintaan tidak diizinkan.'`)
    - `Conflict` = `'CONFLICT'` (`409`, `'Permintaan tidak dapat diproses karena konflik status data.'`)
    - `PayloadTooLarge` = `'PAYLOAD_TOO_LARGE'` (`413`, `'Ukuran data atau berkas melebihi batas yang diizinkan.'`)
    - `CsrfMismatch` = `'CSRF_MISMATCH'` (`419`, `'Sesi keamanan halaman telah kedaluwarsa. Silakan muat ulang dan coba lagi.'`)
    - `ValidationError` = `'VALIDATION_ERROR'` (`422`, `'Data yang dikirim tidak valid.'`)
    - `Locked` = `'LOCKED'` (`423`, `'Akses sementara terkunci. Silakan coba lagi beberapa saat lagi.'`)
    - `RateLimited` = `'RATE_LIMITED'` (`429`, `'Terlalu banyak permintaan. Silakan tunggu beberapa saat sebelum mencoba lagi.'`)
    - `InternalError` = `'INTERNAL_ERROR'` (`500`, `'Terjadi kesalahan pada sistem. Silakan hubungi administrator.'`)
    - `BadGateway` = `'BAD_GATEWAY'` (`502`, `'Layanan eksternal sedang mengalami gangguan. Silakan coba lagi.'`)
    - `ServiceUnavailable` = `'SERVICE_UNAVAILABLE'` (`503`, `'Layanan sedang tidak tersedia sementara waktu. Silakan coba lagi.'`)
    - `GatewayTimeout` = `'GATEWAY_TIMEOUT'` (`504`, `'Waktu tunggu layanan eksternal habis. Silakan coba lagi.'`)
    - Plus client only transport codes in `resources/js/types/api.ts`: `NETWORK_ERROR` (`'Tidak dapat terhubung ke server. Periksa koneksi jaringan Anda.'`) and `INVALID_RESPONSE` (`'Respons server tidak valid atau tidak dapat diproses.'`).

**PHP trait and TypeScript client contract**:

- `App\Http\Concerns\ApiResponse` methods:
    - `apiSuccess(mixed $data = null, ?string $message = null, int $status = 200, array $meta = [], array $headers = []): JsonResponse`
    - `apiCreated(mixed $data = null, ?string $message = null, array $meta = [], array $headers = []): JsonResponse`
    - `apiPaginated(LengthAwarePaginator $paginator, ?callable $transformer = null, ?string $message = null, array $meta = [], array $headers = []): JsonResponse`
    - `apiError(ApiErrorCode $code, ?string $message = null, ?int $status = null, mixed $details = null, array $meta = [], array $headers = []): JsonResponse` (defaulting `$status` to `$code->defaultStatus()` and `$message` to `$code->defaultMessage()`)
- `resources/js/lib/apiClient.ts` exports:
    - `apiRequest<T>(route: RouteDefinition<HttpMethod>, options?: ApiRequestOptions): Promise<ApiResult<T>>` (plus `setUnauthorizedHandler(handler?: UnauthorizedHandler): void`)
    - `ApiResult<T>` discriminated union: `{ ok: true; status: number; message: string | null; data: T; meta: ApiMeta } | { ok: false; status: number; message: string; error: { code: ClientErrorCode; details: Record<string, string[]> | Record<string, unknown> | null }; meta: { request_id: string } | null }`

**API surface**:

| Endpoint             | Method | Key inputs                     | Key outputs                                                                                         | Auth                              | Key errors                                                          |
| -------------------- | ------ | ------------------------------ | --------------------------------------------------------------------------------------------------- | --------------------------------- | ------------------------------------------------------------------- |
| `/bff/contract-ping` | `GET`  | Optional `X-Request-Id` header | `ApiSuccessEnvelope<{ status, timezone, request_id, timestamp }>` (`message: 'Layanan BFF aktif.'`) | Session (`auth`, `throttle:60,1`) | `401 UNAUTHENTICATED`, `405 METHOD_NOT_ALLOWED`, `429 RATE_LIMITED` |

**Value sourcing**:

| Action                                    | Value produced / displayed                  | Source                                                                                                                                                                                                                                                                               |
| ----------------------------------------- | ------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Every `ApiResponse` / JSON error response | `meta.request_id` and `X-Request-Id` header | Request attribute populated by `AssignRequestId` middleware from incoming `X-Request-Id` header matching `\A[A-Za-z0-9._-]{8,64}\z`, else generated `(string) Str::uuid()` (also shared with `Log::shareContext()`)                                                                  |
| Every `ApiResponse` / JSON error response | `Cache-Control` response header             | Constant `'no-store, private'` applied by `ApiEnvelope` across `ApiResponse` and `ApiExceptionRenderer`                                                                                                                                                                              |
| `GET /bff/contract-ping`                  | `message`                                   | Constant `'Layanan BFF aktif.'`                                                                                                                                                                                                                                                      |
| `GET /bff/contract-ping`                  | `data.status`                               | Constant `'ok'`                                                                                                                                                                                                                                                                      |
| `GET /bff/contract-ping`                  | `data.timezone`                             | `config('app.timezone')` (`Asia/Jakarta`, set in spec `0002`)                                                                                                                                                                                                                        |
| `GET /bff/contract-ping`                  | `data.request_id`                           | Same resolved request ID stored on the current request and echoed in `meta.request_id`                                                                                                                                                                                               |
| `GET /bff/contract-ping`                  | `data.timestamp`                            | `now()->toIso8601String()` in `Asia/Jakarta` (`+07:00`)                                                                                                                                                                                                                              |
| `apiPaginated()`                          | `meta.pagination.*`                         | Derived directly from `LengthAwarePaginator` (`currentPage()`, `perPage()`, `total()`, `lastPage()`) cast to `int`                                                                                                                                                                   |
| Normalized exception `message`            | Indonesian error message                    | Fixed Indonesian `ApiErrorCode::defaultMessage()` for framework exceptions (validation field messages preserved under `error.details`; custom non empty Indonesian messages allowed for explicit HTTP `409`/`423`/`502`/`503` exceptions; `500` masked when `! config('app.debug')`) |
| Frontend `apiClient.ts` CSRF header       | `X-XSRF-TOKEN` header                       | Decoded `XSRF-TOKEN` cookie sliced after `XSRF-TOKEN=` (preserving base64 `=` padding; skipped when `typeof document === 'undefined'`) on `POST`, `PUT`, `PATCH`, and `DELETE` requests                                                                                              |

**Key invariants**:

- Every `/bff/*` JSON endpoint returns either `success: true` or `success: false` with `meta.request_id` matching the `X-Request-Id` header.
- Inertia requests (`X-Inertia: true`) and starter kit vendor routes outside `/bff/*` (Fortify auth, two factor `useHttp`, `.well-known/passkey-endpoints`) never pass through `ApiExceptionRenderer`, preserving Inertia form redirects, flash state, and vendor WebAuthn payloads.
- Custom BFF callers in Vue must use `apiClient.ts` rather than Inertia's `useHttp` (reserved for starter kit scaffolding until replaced) so `error.details` and `error.code` are handled uniformly.
- `resources/js/types/open-api.d.ts` is generated strictly from `openapi/openapi.yaml` via `pnpm run api:types`, never hand edited, and excluded from `vp check` lint and format rules in `vite.config.ts`.
- Production JSON `500` responses (`APP_DEBUG=false`) never expose exception class names, file paths, SQL queries, or stack traces.
- All user facing `message` values in `ApiResponse`, `ApiErrorCode`, and `apiClient.ts` fallbacks are written in Indonesian; `error.code`, OpenAPI schemas, PHP classes, and TypeScript types remain in English.

**Security model**:

- All BFF endpoints live inside `routes/web.php` under `/bff/*` with Laravel session + CSRF middleware (`web` middleware group); no stateless bearer tokens or public unauthenticated BFF endpoints are introduced.
- `/bff/contract-ping` requires `['auth', 'throttle:60,1']` middleware (`401 UNAUTHENTICATED` for anonymous JSON requests; role specific middleware is layered in Feature 6).
- Sensitive caching is blocked across LAN proxies and browser caches by `Cache-Control: no-store, private` on all BFF JSON responses.
- Incoming `X-Request-Id` headers are strictly validated (`\A[A-Za-z0-9._-]{8,64}\z`) before echoing to prevent header injection, newline splitting, or log forging.

**Critical test scenarios**:

- Happy path: authenticated request to `GET /bff/contract-ping` returns HTTP `200`, `Cache-Control: no-store, private`, matching `X-Request-Id` header and `meta.request_id`, `+07:00` timestamp, and validates against `openapi/openapi.yaml`, verifies **AC-1**, **AC-2**, **AC-5**, **AC-7**.
- Exception normalization and Inertia/vendor isolation: unauthenticated `/bff/contract-ping` returns `401 UNAUTHENTICATED`, prepared Laravel exceptions (`400`, `403`, `404`, `405` with `Allow` header, `409`, `413`, `419`, `422` vs Fortify `429` `ValidationException`, `423`, `429` with `Retry-After`, `502`, `503`, `504`, `500`) return `ApiErrorEnvelope` with redacted traces when `app.debug = false`, while `X-Inertia: true` and `.well-known/passkey-endpoints` keep standard Inertia/vendor behavior, verifies **AC-3**, **AC-4**, **AC-5**.
- Pagination and frontend client contract: `apiPaginated()` produces `meta.pagination` matching `ApiSuccessEnvelope`, `pnpm run api:check` confirms zero drift between `openapi/openapi.yaml` and `resources/js/types/open-api.d.ts`, and `apiClient` handles `200`, `422`, `FormData`, `XSRF-TOKEN` with `=` padding, `401`/`419` hook invocation, `AbortError` / network errors, and empty/non envelope responses cleanly, verifies **AC-1**, **AC-2**, **AC-6**.

## Build plan

Following the **Tracer Bullet** approach, stand up the OpenAPI contract, shared PHP envelope and exception normalizer, typed frontend client, and `/bff/contract-ping` end to end in vertical order so downstream slices (Features 5 through 17) build directly on one verified contract:

1. Author `openapi/openapi.yaml` (OpenAPI 3.1.0 shared envelope schemas using JSON Schema type arrays, `ApiErrorCode` enum, `PaginationMeta`, and `GET /bff/contract-ping`), install `openapi-typescript` as a devDependency, ignore `resources/js/types/open-api.d.ts` in `vite.config.ts`, add `api:types` plus a cross platform Node `api:check` script in `package.json` (wired into `composer ci:check`), and generate `resources/js/types/open-api.d.ts`, satisfies **AC-1**.
2. Create `App\Enums\ApiErrorCode` (with `defaultStatus()` and Indonesian `defaultMessage()`), `App\Http\Middleware\AssignRequestId` (prepended to `web` with `\A[A-Za-z0-9._-]{8,64}\z` validation and `Log::shareContext()`), `App\Http\Responses\ApiEnvelope`, and `App\Http\Concerns\ApiResponse` wired onto `App\Http\Controllers\Controller`, satisfies **AC-2**, **AC-5**.
3. Implement `App\Http\Responses\ApiExceptionRenderer` handling Laravel 13 prepared exceptions (`NotFoundHttpException`, `AccessDeniedHttpException`, `ValidationException` status preservation, `HttpExceptionInterface`, ignoring `HttpResponseException`, merging `$e->getHeaders()`), scoped to `$request->is('bff/*') && ! $request->header('X-Inertia')`, and update `bootstrap/app.php` `shouldRenderJsonWhen` to exclude `X-Inertia`, satisfies **AC-3**, **AC-4**, **AC-5**.
4. Create `App\Http\Controllers\Bff\ContractPingController::__invoke` and register `GET /bff/contract-ping` (`name('bff.contract-ping')`) under `['auth', 'throttle:60,1']` in `routes/web.php`, regenerate Wayfinder types, and verify schema alignment with `openapi/openapi.yaml`, satisfies **AC-1**, **AC-7**.
5. Build `resources/js/types/api.ts` and `resources/js/lib/apiClient.ts` (`apiRequest<T>` for Wayfinder `RouteDefinition`, `setUnauthorizedHandler`, `XSRF-TOKEN` `slice()` parsing with SSR guard, `FormData` support, `NETWORK_ERROR`/`INVALID_RESPONSE` normalization), satisfies **AC-6**.
6. Add Pest feature tests (validating `openapi/openapi.yaml` via `symfony/yaml`, `/bff/contract-ping` `200`/`401`/`405`/`429`, `apiPaginated()`, all mapped `ApiErrorCode` cases, `X-Inertia` and vendor route isolation, `X-Request-Id` log correlation, and `Cache-Control`), verify `pnpm run api:check`, and run `composer test`, `pnpm run check`, and `pnpm run types:check`, satisfies **AC-1**, **AC-2**, **AC-3**, **AC-4**, **AC-5**, **AC-6**, **AC-7**.

## Consequences

**Positive**:

- Gives Features 5 through 17 one verified JSON envelope, error code catalog, and generated TypeScript contract from day one.
- Keeps Axios removed per Inertia v3 while handling CSRF, non JSON proxy errors, and session expiry consistently.
- Preserves Inertia v3 page visits and redirects alongside `web.php` JSON BFF calls.

**Negative / tradeoffs**:

- Developers must keep `openapi/openapi.yaml` updated manually before or alongside adding BFF endpoints and run `pnpm run api:types` whenever schemas change.
- Introducing `openapi-typescript` adds one npm devDependency (though zero runtime npm packages ship to the browser bundle).

**Neutral**:

- Role specific middleware (`super_admin`, `admin`, `lobby_device`) and closed auth rules will layer onto `/bff/*` routes in Feature 6 (`RBAC, closed auth & session security`).
- `php artisan wayfinder:generate` remains part of the build pipeline when new BFF controllers are added.

## Follow-up

- [ ] Declined `openapi-typescript` / OpenAPI Agent Skills and MCP discovery during `/architect api contract`; record this decline in root `AGENTS.md` via `/sync` so later stages do not re-offer it.
- [ ] Add `pnpm run api:check` (or `api:types` freshness verification) to `.github/workflows/tests.yml` and `AGENTS.md` commands during `/develop` and `/sync` so OpenAPI drift fails CI automatically.
- [ ] Add a `frontend` unit/type test script or Vitest check if downstream Vue helpers need runtime browser/fetch mocking beyond `vue-tsc` (note `test-preferences.json` currently uses Pest only).
