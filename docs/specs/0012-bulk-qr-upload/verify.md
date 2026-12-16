# Verify: Bulk QR upload validation slice · spec 0012 · updated 2026-12-15

_Steps derived from spec 0012 acceptance criteria AC-2, AC-3, AC-4, AC-7, and AC-8 for build plan step 1. `/check verify` runs these steps; `/test` can lock the durable ones. Build plan steps 2 to 6 add their own steps later._

## Commands

- [x] `php artisan route:list --path=bff/qr-tokens --except-vendor` → shows `POST bff/qr-tokens/bulk/validate` named `bff.qr-tokens.bulk.validate` next to the single QR routes → AC-2
- [x] `php artisan test --compact tests/Unit/BulkQrLineParserTest.php` → all parser tests pass, including BOM handling, mixed line breaks, blank lines, invisible space trimming, duplicates, exact 1000 line and 200 CIF boundaries, and invalid rows listed before valid rows → AC-3, AC-4
- [x] `php artisan test --compact tests/Feature/BulkQrValidationTest.php` → all endpoint tests pass: staff success with sanitized `file_name` and counts, `0` valid CIFs still returns `200`, and each rejection returns `422` with the pinned Indonesian `file` message for missing file, wrong extension, oversized file, null bytes, invalid UTF-8, empty file, blank only file, over 1000 non blank lines, and over 200 unique valid CIFs → AC-2, AC-3, AC-4, AC-7
- [x] In the same feature test run, confirm the happy path writes zero `token_cifs` rows, calls no master data method, and writes exactly one `qr_token.bulk_validated` row with `target_type` `qr_batch`, null `target_id`, and only counts plus `request_id` and description in metadata → AC-4, AC-8
- [x] In the same feature test run, confirm a forced audit failure returns `500` with no validation data, and every `422` case writes no audit row → AC-7, AC-8
- [x] In the same feature test run, confirm a guest receives `401` with code `UNAUTHENTICATED` and a lobby device receives `403` with code `FORBIDDEN`, both with `Cache-Control: no-store, private` on the envelope → AC-7
- [x] `composer ci:check` → `vp check`, `api:check`, `vue-tsc`, Vitest, Pint, PHPStan, and the full Pest suite all pass → AC-7
- [x] `pnpm run api:types` followed by `pnpm run api:check` → generated definitions stay current, and the OpenAPI conformance tests find both bulk paths, the three bulk schemas, the multipart upload body, and the binary PDF response → AC-10
- [x] `php artisan test --compact tests/Feature/BulkQrValidationTest.php --filter="bulk QR page"` → the bulk page route sits in the staff group, guests redirect to login, lobby devices receive `403`, Admin and Super Admin render `qr/BulkQrGenerator`, both QR pages mount the mode switch, and the sidebar uses parent prefix matching → AC-1
- [x] `pnpm exec vp test run resources/js/pages/qr/BulkQrGenerator.test.ts resources/js/lib/apiClient.test.ts resources/js/lib/formatters.test.ts` → pinned Indonesian copy, client type and size pre checks, reset on select or clear, `role="status"` busy announcements, disabled download at zero valid CIFs, scrollable results table classes, and `apiBlobRequest()` sending JSON with `X-XSRF-TOKEN` all hold → AC-9
- [x] `pnpm run build` → the `BulkQrGenerator` chunk builds with no console errors, and both QR pages plus the sidebar render at desktop and mobile widths with no horizontal overflow → AC-1, AC-9
- [x] `php artisan test --compact tests/Feature/BulkQrPdfTest.php` → mint and reuse counts, ordered audit rows with counts only, `422` for empty, associative, non string, duplicate, malformed, and over 200 `cifs` payloads, fail closed `500` with zero inserts on broken `APP_URL`, `500` with no PDF body on audit failure, and page counts of 1, 1, 2, and 17 for 1, 12, 13, and 200 CIFs → AC-5, AC-6, AC-7, AC-8

## Manual

- [x] Sign in as Admin, open a scratch `.txt` file with one valid CIF, one repeated CIF, one blank line, and one short line, then submit it from a scratch client to `POST /bff/qr-tokens/bulk/validate` with the session cookie → expect `200`, message `Daftar CIF berhasil divalidasi.`, invalid row first with reason `Harus tepat 6 digit angka.`, then the unique valid row → AC-3, AC-4
- [x] Query `activity_logs` for the latest `qr_token.bulk_validated` row → expect counts only, with no file name, no CIF list, and no token code anywhere in metadata → AC-8

## Acceptance criteria coverage

- AC-2 covered by the route check and the rejection cases in the feature tests.
- AC-3 covered by the parser unit tests and the over limit endpoint cases.
- AC-4 covered by the happy path, zero valid case, file name case, and no write plus no master call assertions.
- AC-7 covered by the guest, lobby, validation, and audit failure cases plus the full gate.
- AC-8 covered by the audit row shape assertions and the forced audit failure case.
- AC-10 covered by the OpenAPI conformance tests for the validate and bulk pdf paths, the regenerated definitions, the handwritten `api.ts` exports, and the Wayfinder helpers for both bulk routes.
- AC-5 covered by the bulk pdf route, validation, fail closed, and audit failure tests.
- AC-6 covered by the attachment filename, no bank identity text, MediaBox, CIF number printed above each 50 by 50 mm QR with zero token code text, and 1, 1, 2, and 17 page count assertions for 1, 12, 13, and 200 CIFs.
- AC-1 covered by the bulk page route test, the mode switch presence on both QR pages, and the sidebar prefix matching assertion.
- AC-9 covered by the page contract tests, the blob helper tests, the file size formatter tests, and the production build. The download button was exercised against the real server and in mounted page tests, including the payload handed to `apiBlobRequest()`.
