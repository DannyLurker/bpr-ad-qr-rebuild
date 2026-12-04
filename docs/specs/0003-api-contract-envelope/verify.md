# Verify: API contract & response envelope · spec 0003 · updated 2026-12-04

_Steps derived from spec 0003 acceptance criteria (`AC-1` through `AC-7`). `/check verify` runs these; `/test` locks the durable ones._

## UI / manual

- [x] Inspect `openapi/openapi.yaml` and confirm `openapi: 3.1.0`, JSON Schema type arrays (such as `["string", "null"]`), shared schemas (`ApiSuccessEnvelope`, `ApiErrorEnvelope`, `PaginationMeta`, `ApiErrorObject`, `ApiErrorCode`), and `GET /bff/contract-ping` -> `AC-1`
- [x] Inspect `vite.config.ts` and confirm `resources/js/types/open-api.d.ts` appears in both `lint.ignorePatterns` and `fmt.ignorePatterns` -> `AC-1`
- [x] Call `GET /bff/contract-ping` while signed out -> expect `401 UNAUTHENTICATED` JSON envelope, `Cache-Control: no-store, private`, and matching `X-Request-Id` / `meta.request_id` -> `AC-5`, `AC-7`
- [x] Call `GET /bff/contract-ping` while signed in with valid `X-Request-Id` and again with invalid `X-Request-Id` -> expect `200`, `Layanan BFF aktif.`, `Asia/Jakarta` `+07:00` timestamp, valid ID echoed, invalid ID replaced by UUID -> `AC-5`, `AC-7`
- [x] Call `POST /bff/contract-ping` while signed in and `GET /bff/unknown` -> expect `405 METHOD_NOT_ALLOWED` with `Allow` header and `404 NOT_FOUND` -> `AC-3`, `AC-7`
- [x] Send `GET /bff/contract-ping` with `X-Inertia: true` and `GET /.well-known/passkey-endpoints` -> expect standard Inertia redirect and untouched vendor JSON -> `AC-4`
- [x] Exercise `apiPaginated()` and `ApiExceptionRenderer` (`ValidationException` `422`/`429`, `Retry-After`, redacted `500` when `APP_DEBUG=false`, `HttpResponseException` `null`) -> `AC-2`, `AC-3`
- [x] Exercise `resources/js/lib/apiClient.ts` (`readXsrfToken` SSR guard & `=` padding, `FormData` upload omitting `Content-Type`, `401`/`419` unauthorized hook, `204` `INVALID_RESPONSE`, `AbortError` `NETWORK_ERROR`) -> `AC-6`

## Commands

- [x] `pnpm run api:types` -> generates `resources/js/types/open-api.d.ts` cleanly from `openapi/openapi.yaml` -> `AC-1`
- [x] `pnpm run api:check` -> exits `0` with zero drift across CRLF/LF normalized comparison -> `AC-1`
- [x] `pnpm run check` -> passes formatting and lint across all checked files while ignoring `resources/js/types/open-api.d.ts` -> `AC-1`
- [x] `pnpm run types:check` -> `vue-tsc --noEmit` exits `0` -> `AC-1`
- [x] `composer ci:check` -> passes `check`, `api:check`, `types:check`, Pint, PHPStan, and Pest (`ApiContractEnvelopeTest`) -> `AC-1`, `AC-2`, `AC-3`, `AC-4`, `AC-5`, `AC-6`, `AC-7`

## Acceptance-criteria coverage

- `AC-1`..`AC-7` covered by [ApiContractEnvelopeTest.php](../../../tests/Feature/ApiContractEnvelopeTest.php), [package.json](../../../package.json), [vite.config.ts](../../../vite.config.ts), and live server/client verification.
