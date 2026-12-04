# Review, main, 2026-12-04

**Reviewed by**: senior reviewer subagent (independent model)
**Scope**: 22 files, uncommitted
**Verdict**: Approved (re-verified 2026-12-04 after fixes)

## Summary

This change establishes the shared BFF API contract and JSON response envelope across `openapi/openapi.yaml`, generated TypeScript definitions (`resources/js/types/open-api.d.ts`), Laravel controller helpers (`ApiResponse` and `ApiEnvelope`), `X-Inertia` safe exception normalization (`ApiExceptionRenderer`), `X-Request-Id` log correlation (`AssignRequestId`), the typed `fetch` client (`resources/js/lib/apiClient.ts`), and the authenticated `/bff/contract-ping` probe. Backend architecture, OpenAPI 3.1.0 schema alignment, and `composer test` / `pnpm run check` / `pnpm run api:check` / `pnpm run types:check` verification are clean and thorough. However, `resources/js/lib/apiClient.ts` has zero automated tests covering its branching error normalization and CSRF token parsing, and a few edge cases in error `details` serialization, maintenance mode `503` messaging, and late request aborts should be tightened before merge.

## Major

### 🟠 Frontend BFF client has zero automated tests, `resources/js/lib/apiClient.ts:44-266`

**Problem**: `resources/js/lib/apiClient.ts` implements 266 lines of runtime branching logic, error normalization (`NETWORK_ERROR`, `INVALID_RESPONSE`, `204` handling, `401` and `419` unauthorized hook invocation), `FormData` upload header handling, and security sensitive `XSRF-TOKEN` cookie parsing (`readXsrfToken()`), yet zero automated tests execute any of it. While `test-preferences.json` configures Pest only for PHP, Vite Plus (`vite-plus`) already provides `vp test` (Vitest) in `node_modules` without extra dependencies, and CI (`composer ci:check`) currently checks only types and lint on frontend files.

**Why it matters**: Type checking via `vue-tsc` cannot catch runtime regressions in cookie `=` padding slicing, `FormData` `Content-Type` header deletion, `AbortError` mapping, or `isErrorEnvelope` validation. Any future edit to `apiClient.ts` can silently break CSRF submission or session expiry handling across Features 5 through 17 while CI stays green.

**Suggested fix**: Add a unit test suite exercising `readXsrfToken` (SSR `document` undefined guard, prefix matching, `=` padding preservation, malformed percent decoding fallback) and `apiRequest` (`200`, `422`, `FormData`, `204`, `401` and `419` hooks on both JSON and non JSON failures, `AbortError`, network failures, and malformed envelopes) using `vp test` (or `node --test`), and wire it into `package.json` and `composer.json` `ci:check`.

## Minor

### 🟡 Empty array or list `details` in `ApiEnvelope::error()` breaks `apiClient.ts`, `app/Http/Responses/ApiEnvelope.php:106-134`

**Problem**: `ApiEnvelope::error()` accepts `mixed $details = null` and passes it straight into `response()->json()` without normalizing empty PHP arrays (`[]`) or indexed lists. Because PHP encodes `[]` as a JSON array `[]` while `openapi/openapi.yaml` constrains `ApiErrorObject.details` to `['object', 'null']` and `isErrorEnvelope()` in `resources/js/lib/apiClient.ts:259-265` checks `details === null || isRecord(details)` (where `isRecord([])` returns `false`), passing `details: []` (for instance from `ValidationException::withMessages([])` or an empty error array) produces an error payload that fails client validation.

**Why it matters**: Any BFF endpoint or custom validation failure emitting `details: []` or a list array causes `apiClient.ts` to discard the server HTTP message, `error.code`, and `error.details` and fall back to `INVALID_RESPONSE`.

**Suggested fix**: Restrict `$details` on `ApiResponse::apiError()` and `ApiEnvelope::error()` to an associative map or `null` (converting empty `[]` to `null` and normalizing non associative values before JSON encoding), and add a Pest test asserting empty `details` serializes as `null` or `{}`.

### 🟡 Maintenance mode `503` leaks English `'Service Unavailable'`, `app/Http/Responses/ApiExceptionRenderer.php:22,107-121`

**Problem**: `ApiExceptionRenderer::CUSTOM_MESSAGE_STATUSES` includes `503` and surfaces any non empty `$e->getMessage()` directly in the envelope `message`. In Laravel, `PreventRequestsDuringMaintenance` (`php artisan down`) throws `new HttpException(503, 'Service Unavailable', ...)` with a hardcoded English string, so `resolveHttpExceptionMessage()` emits `'Service Unavailable'` instead of `ApiErrorCode::ServiceUnavailable->defaultMessage()`. Similarly, any upstream HTTP client or framework `HttpException` carrying status `502` or `503` surfaces its raw exception string even when `config('app.debug')` is `false`.

**Why it matters**: Violates the Indonesian user facing message requirement during maintenance windows and risks leaking raw technical upstream messages on `502` or `503` failures in production.

**Suggested fix**: Fall back to `$code->defaultMessage()` when `$e->getMessage()` equals framework defaults such as `'Service Unavailable'` (or require an explicit domain exception / opt in marker for custom `502` and `503` messages rather than trusting raw `HttpException` strings), and add a Pest test covering maintenance mode on `/bff/contract-ping`.

### 🟡 Late `AbortError` during `response.json()` and `Content-Type` on `GET` or `HEAD`, `resources/js/lib/apiClient.ts:80-84,137-144`

**Problem**: First, if `options.signal` aborts after response headers arrive while `await response.json()` is reading the body stream, the second `catch` block (`resources/js/lib/apiClient.ts:139-144`) maps the thrown `AbortError` to `INVALID_RESPONSE` with the HTTP status instead of `NETWORK_ERROR` (`status: 0, meta: null`). Second, lines 82 through 84 set `Content-Type: application/json` whenever `options.body` is provided even though lines 109 through 110 strip the body for `GET` and `HEAD` requests.

**Why it matters**: In flight aborted calls can intermittently surface invalid response copy instead of network cancellation handling, and `GET` or `HEAD` calls passed a residual `body` emit a bodyless `Content-Type` header.

**Suggested fix**: Inspect caught errors in the `response.json()` `catch` block for `AbortError` and return the `NETWORK_ERROR` failure object consistently, and guard `Content-Type: application/json` behind `method !== 'GET' && method !== 'HEAD'`.

### 🟡 Missing Pest paths for unrouted `/bff/*` `404`, omitted `X-Request-Id`, and HTTP `HttpResponseException`, `tests/Feature/ApiContractEnvelopeTest.php:182-294,327-354`

**Problem**: All `/bff/*` error assertions in `tests/Feature/ApiContractEnvelopeTest.php` hit registered `Route::middleware('web')` test routes (where `AssignRequestId` already ran before the exception), omitting an actual unrouted `GET /bff/unknown` `404` request (where `ApiExceptionRenderer` resolves `request_id` lazily without prior `web` middleware). The suite also tests `HttpResponseException` via direct static call (`ApiExceptionRenderer::render()`) rather than full HTTP dispatch, and never sends a request without `X-Request-Id` while explicitly asserting a generated UUID in the response header and `meta.request_id`.

**Why it matters**: Unrouted `404` paths and full middleware ordering (`shouldRenderJsonWhen` plus `render` callback) are only verified indirectly through synthetic routes.

**Suggested fix**: Add Pest assertions for an unrouted `GET /bff/unknown` `404` verifying generated UUID `X-Request-Id` and `meta.request_id`, an omitted header `GET /bff/contract-ping` UUID assertion, and an HTTP route throwing `HttpResponseException`.

## Nits

- ⚪ `resources/js/lib/apiClient.ts:55`, `readXsrfToken()` returns `''` instead of `null` when an `XSRF-TOKEN=` cookie is empty; returning `null` avoids sending an empty `X-XSRF-TOKEN` header.
- ⚪ `resources/js/types/api.ts:42-44,60-62`, `ApiErrorEnvelope.meta` and `ApiFailureResult.meta` narrow `meta` to `{ request_id: string }` rather than `ApiMeta` (`[key: string]: unknown`), diverging slightly from `openapi/openapi.yaml` and `ApiEnvelope::error()` when custom error metadata is attached.
- ⚪ `openapi/openapi.yaml:66`, `sessionCookie` documents `name: laravel_session`, while `config/session.php` builds `${slug(APP_NAME)}-session` dynamically.
- ⚪ `docs/specs/0003-api-contract-envelope/rationale.md:13,56,58`, mentions `resources/js/types/api.d.ts` instead of the implemented `resources/js/types/open-api.d.ts`.

## Strengths

- `ApiExceptionRenderer` cleanly isolates `X-Inertia` page visits and vendor JSON endpoints (`.well-known/passkey-endpoints` and Fortify `useHttp`) while normalizing Laravel 13 prepared exceptions (`ValidationException` status preservation for `429` lockouts, `ModelNotFoundException`, `AuthorizationException`, `HttpExceptionInterface` headers, and production trace redaction with `args` stripped when `app.debug = true`).
- `AssignRequestId` strictly validates incoming `X-Request-Id` headers with `\A[A-Za-z0-9._-]{8,64}\z` against newline injection and shares `request_id` with `Log::shareContext()`, while `ApiEnvelope` protects `meta.request_id` and `meta.pagination` from caller overrides and enforces `Cache-Control: no-store, private`.
- `openapi/openapi.yaml`, `api:types`, cross platform CRLF/LF normalized `api:check` wired into `composer ci:check`, and `vite.config.ts` exclusion rules keep contract drift blocked in CI with zero new runtime dependencies.

## Test coverage

Backend coverage in `tests/Feature/ApiContractEnvelopeTest.php` is strong across `openapi/openapi.yaml` schema parity, `apiSuccess`/`apiCreated`/`apiPaginated`/`apiError`, all 15 `ApiErrorCode` statuses, `422` vs `429` `ValidationException`, `Retry-After` and `Allow` headers, debug trace stripping, `X-Inertia` and vendor passkey isolation, `X-Request-Id` boundary validation, `Log::shareContext()` correlation, and `/bff/contract-ping` WIB timestamp and throttling (`composer test`: 109 tests, 724 assertions passing alongside Pint and PHPStan level 7; `pnpm run check`, `pnpm run api:check`, and `pnpm run types:check` all pass). Backend gaps are limited to unrouted `/bff/*` `404` dispatch, omitted `X-Request-Id` UUID assertion, `503` maintenance mode, and HTTP dispatch of `HttpResponseException`. On the frontend, `resources/js/lib/apiClient.ts` currently has no automated test coverage and relies solely on `vue-tsc` and manual verification in `verify.md`.

## Resolution Update (2026-12-04)

All Major, Minor, and Nit findings from this review have been resolved and verified:

1. **Major (`apiClient.ts` automated tests)**: Added `resources/js/lib/apiClient.test.ts` (10 Vitest unit tests via `vp test run`) covering `readXsrfToken()` (SSR guard, empty cookies, base64 `=` padding preservation, malformed percent decoding fallback) and `apiRequest()` (`GET`/`HEAD` body & `Content-Type` omission, `POST` JSON + `X-XSRF-TOKEN`, `FormData` uploads, error `details`/custom `meta` preservation, `401`/`419` hooks, `204` & list `details` `INVALID_RESPONSE`, and initial/late `AbortError` `NETWORK_ERROR`). Added `"test": "vp test run"` in `package.json` and wired `"npm test"` into `composer.json` `ci:check`.
2. **Minor #1 (`ApiEnvelope::error()` `details` normalization)**: Added `ApiEnvelope::normalizeErrorDetails()` converting empty `[]` to `null` and wrapping list arrays as `['errors' => $details]` (and scalars as `['value' => $details]`) so `error.details` always serializes as a JSON object or `null`.
3. **Minor #2 (`503` maintenance mode English message leak)**: Updated `ApiExceptionRenderer::resolveHttpExceptionMessage()` to return `$code->defaultMessage()` when `app()->isDownForMaintenance()` on `503` or when the exception message equals Symfony `Response::$statusTexts[$status]`.
4. **Minor #3 (`apiClient.ts` late `AbortError` & `GET`/`HEAD` `Content-Type`)**: Extracted `buildNetworkError()` and `isAbortError()` so late aborts in `response.json()` return `NETWORK_ERROR` without firing unauthorized hooks, and gated `Content-Type: application/json` behind `method !== 'GET' && method !== 'HEAD'`.
5. **Minor #4 (Additional Pest paths)**: Extended `tests/Feature/ApiContractEnvelopeTest.php` with unrouted `GET /bff/completely-unrouted-endpoint` `404` UUID correlation, omitted `X-Request-Id` UUID assertion, HTTP-dispatched `HttpResponseException`, empty/list `details`, and `artisan('down')` maintenance mode `503` assertions.
6. **Nits 1 through 4**: Returning `null` on empty `XSRF-TOKEN=` in `apiClient.ts`, expanding `ApiErrorEnvelope.meta` and `ApiFailureResult.meta` to `ApiMeta` in `resources/js/types/api.ts`, updating `sessionCookie` docs in `openapi/openapi.yaml` (`laravel-session` / `${slug(APP_NAME)}-session`), and updating `api.d.ts` -> `open-api.d.ts` in `docs/specs/0003-api-contract-envelope/rationale.md`.
7. **Post fix verification**: `composer ci:check` passed (`vp check` 95 formatted / 65 linted, `npm run api:check`, `vue-tsc --noEmit`, `vp test run` 10 passed, Pint passed, PHPStan 0 errors, and Pest 110 passed / 750 assertions).
