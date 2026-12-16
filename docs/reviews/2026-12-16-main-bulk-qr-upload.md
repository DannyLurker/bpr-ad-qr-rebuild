# Review, main, 2026-12-16

**Reviewed by**: DeepSeek V4.1 Flash 1214 Free (author model not supplied by the spawning session)
**Scope**: 44 files, main vs `859cebb`
**Verdict**: Approved

## Summary

The change adds the bulk QR slice: a newline `.txt` CIF parser, `POST /bff/qr-tokens/bulk/validate`, `POST /bff/qr-tokens/bulk/pdf` with reuse-or-mint token logic, an in-memory multi page DomPDF grid, a `BulkQrGenerator` page, a `Satuan`/`Massal` switch, `apiBlobRequest()`, OpenAPI schemas, and a broad Pest/Vitest suite. The server side is the strongest part: guards, fail-closed asset checks before writes, audit metadata discipline, and boundary tests are genuinely good.

The blocking problem is paper output. The new bulk sheet template never renders the fixed bank header it defines CSS for, so `tests/Feature/BulkQrPdfTest.php` (`bulk pdf prints the fixed bank header on every page`) fails today (verified: 0 occurrences of the bank name) and spec 0012 AC-6 is unmet. The same range also silently strips the header, logo, cut guide, and instruction line from the existing single QR sheet, and the test that proved it was deleted, which is a spec 0007 contract break that the re-ticked verify record now hides.

## Resolution (fix pass, 2026-12-16)

All findings below are fixed and the verdict is now Approved. Paper identity was removed by owner decision instead of restored: spec 0012 AC-5 and AC-6 plus spec 0007 AC-6 no longer require a bank header, logo, instruction line, or footer on either sheet, the dead header and footer CSS and view data are deleted, the bulk QR image is 50 by 50 mm in a grid anchored 6.5 mm from the left edge as specced, and both sheets are locked by tests asserting zero bank identity text (single sheet also proves a missing logo no longer blocks download). `apiBlobRequest` now shares the request builder and failure pipeline with `apiRequest` and rejects non PDF success bodies as `INVALID_RESPONSE`, with tests on both entry points. `formatFileSizeId` docblocks sit on the right functions and byte counts under 1 KB render as plain digits. The bulk upload file is read once in the form request and consumed by the controller, the unreachable missing file branch is gone, the bulk alias type is used in `BulkQrParseResult`, the request id is resolved once, blob URLs revoke after a 1000 ms delay, and the page uses one Wayfinder route helper style for both bulk calls. Five mounted page tests now execute select, validate, error routing, and download through jsdom (added as a dev dependency). Records were aligned: the bulk CHANGELOG entry is no longer listed as proposed only, the single sheet changelog line matches the amended spec 0007, stale verify sentences were updated, and `vite.config.ts` quote churn was reverted. Gates rerun green: `pnpm run build`, `pnpm run check`, `vue-tsc`, PHPStan level 7, Pint, 392 Pest tests, and 133 Vitest tests via `composer ci:check` with exit 0. One nit is kept by decision: the short notes appended to scope features 13 and 14 stay, because they sit in their own feature sections and record owner input for later specs.

## Blockers

### 🔴 Bulk sheet prints no bank header or logo, and the new header test is red, `resources/views/pdf/qr-sheet-bulk.blade.php:30`

**Problem**: `.header`, `.header-logo`, and `.header-name` are declared at lines 30-46 but `<body>` (line 101) contains only `<main>` and the per-chunk tables. No `<header>` markup exists, and neither `$logoDataUri`, `$bankName`, nor `$footerText` (all passed from `QrSheetPdfRenderer::renderBulk()`, `app/Services/Qr/QrSheetPdfRenderer.php:48`) is referenced anywhere in the view. `php artisan test --compact tests/Feature/BulkQrPdfTest.php` fails only on `bulk pdf prints the fixed bank header on every page` (0 matches, expected >= 2). `php artisan test --compact tests/Feature/BulkQrValidationTest.php tests/Unit/BulkQrLineParserTest.php tests/Feature/SingleQrGeneratorTest.php` passes (27/27), so this is the single red test in the tree.

**Why it matters**: Spec 0012 AC-6 requires "a fixed header (logo and bank name) on every page". A batch of cut QR cards leaves the lobby with no bank identity on the paper, which is exactly the artifact staff hand to customers. Separately, the logo is still read and validated (and 500s the whole download when missing) for a document that never shows it, so the fail-closed check now protects nothing.

**Suggested fix**: change the specification. Remove every a fixed header, leave the pdf with no bank identity. We don't need it. Either it header, footer or anything

## Major

### 🟠 Single QR sheet lost its header, cut guide, and instruction, and the proving assertion was deleted, `resources/views/pdf/qr-sheet.blade.php:67`

**Problem**: The diff removes the `<header>` block (monochrome logo at 12 mm plus the bank name), the `.qr-cut-guide` wrapper, and the instruction line `Pindai kode QR ini pada mesin slip transaksi di lobi.` from the single sheet. In the same commit range `tests/Feature/SingleQrGeneratorTest.php:482` drops the assertion for the instruction line, and `docs/specs/0007-single-qr-generator/verify.md:16` is re-ticked `[x]` for a step that explicitly checks "the bank header ... the Indonesian instruction line". `QrSheetPdfRenderer::render()` still passes `bankName` and `logoDataUri` (`app/Services/Qr/QrSheetPdfRenderer.php:25`), so both are dead view data. The remaining `toContain('BPR Agra Dhana')` assertion still passes only because the footer carries the bank name, so nothing in the suite proves the header exists.

**Why it matters**: Spec 0007 AC-6 pins that layout, and an accepted feature's printed output changed without amending the spec. `CHANGELOG.md:26` describes the simplification as a working-tree change rather than a decided scope change, so it is unclear whether this is intended. Either way the repo is now self-contradictory: code, spec 0007 `index.md`, and a freshly ticked `verify.md` cannot all be right.

**Suggested fix**: Change the specification. Remove all of it, we don't need it

### 🟠 `apiBlobRequest` is a ~150 line copy of `apiRequest`'s request and error pipeline, `resources/js/lib/apiClient.ts:206`

**Problem**: `apiBlobRequest()` re-implements request construction (FormData detection, `Content-Type`, XSRF, `X-Requested-With`), the network-error path, the 204 path, the JSON-parse-failure path, the error-envelope mapping, toast notification, and unauthorized dispatch, all already present in `apiRequest()` (`resources/js/lib/apiClient.ts:77-204`). Only the success branch (blob plus `Content-Disposition` parsing) is new, and `apiClient.test.ts` duplicates the 401/422/network cases for both functions.

**Why it matters**: `apiClient.ts` is the single choke point for every `/bff/*` call. Any future change to toast policy, retry, timeout, or envelope handling has to be made twice, and the two copies will drift silently. The duplicated tests make the drift invisible because each function's suite still passes.

**Suggested fix**: Extract the shared request builder and the failure mapping into private helpers used by both exported functions, leaving only the success branch different (JSON envelope vs blob plus filename). Reuse the existing failure-path tests across both entry points.

## Minor

### 🟡 `formatFileSizeId` sits under `formatTimeWib`'s docblock, `resources/js/lib/formatters.ts:177`

**Problem**: The new function was inserted between `formatTimeWib`'s docblock and `formatTimeWib` itself, so lines 177-179 document a time formatter directly above `formatFileSizeId`, and `formatTimeWib` (`resources/js/lib/formatters.ts:204`) now has no docblock.
**Why it matters**: The comment states the wrong contract for the function below it, which is worse than no comment.
**Suggested fix**: Move the `15:41 WIB` docblock back onto `formatTimeWib` and keep only the byte-count docblock above `formatFileSizeId`.

### 🟡 Byte counts render as `1.023 B`, `resources/js/lib/formatters.ts:197`

**Problem**: `Intl.NumberFormat('id-ID')` applies the Indonesian thousands separator to the byte unit, so `formatFileSizeId(1023)` returns `1.023 B` (pinned by `resources/js/lib/formatters.test.ts:544`), which reads as one thousand twenty three bytes or as ~1 KB depending on the reader's habit.
**Why it matters**: The file card is the only feedback staff get on the selected upload; an ambiguous size under a `.txt · maksimal 5 MB` hint invites a wrong read at the exact moment the limit matters.
**Suggested fix**: Skip grouping for the `B` unit (or cap the unit at KB) so sub-kilobyte sizes read as plain digits, and update the test expectation.

### 🟡 Uploaded file content helper is duplicated and the file is read three times, `app/Http/Requests/Bff/ValidateBulkQrRequest.php:76`

**Problem**: `uploadedFileContent()` exists twice with identical bodies (`app/Http/Controllers/Bff/ValidateBulkQrController.php:59`), and a single validate request reads the temp file in the request's `withValidator` (`ValidateBulkQrRequest.php:62`) and again in the controller (`ValidateBulkQrController.php:30`).
**Why it matters**: Two copies of a null/`false` fallback that must stay identical, and a redundant 5 MB read per request on a LAN box.
**Suggested fix**: Keep one private helper (request or a small shared class) and have the controller consume the already-read string, or accept the double read and delete the duplicate helper.

### 🟡 Blob object URL is revoked synchronously after the click, `resources/js/pages/qr/BulkQrGenerator.vue:259`

**Problem**: `URL.revokeObjectURL(objectUrl)` runs immediately after `link.click()`, before the browser has committed the save in every engine.
**Why it matters**: Safari and older Firefox can cancel the download, leaving staff with a button that appears to work and no file, right before a lobby queue.
**Suggested fix**: Revoke on the next macrotask (or after a short timeout) instead of synchronously.

### 🟡 `apiBlobRequest` accepts any 2xx body as a PDF, `resources/js/lib/apiClient.ts:444`

**Problem**: The success branch returns `await response.blob()` without checking `Content-Type` against `application/pdf`.
**Why it matters**: A proxy or login interstitial that answers `200 text/html` would be saved as `lembar-qr-nasabah-massal-*.pdf`, and staff would only find out when the file will not open.
**Suggested fix**: Treat a non-`application/pdf` 2xx body as `INVALID_RESPONSE` (or at least surface it) before building the object URL.

### 🟡 Bulk grid is anchored 6.5 mm from the left, leaving a 29.5 mm right gutter, `resources/views/pdf/qr-sheet-bulk.blade.php:52`

**Problem**: `@page` margin is `0mm` and `.sheet` is `width: 174mm; margin: 0 6.5mm 0 6.5mm`, so the grid occupies 6.5 mm to 180.5 mm of a 210 mm page. The card cells and spacers total 168 mm, so `table-layout: fixed` has 6 mm of slack to distribute as well.
**Why it matters**: The printed sheet is visibly off-centre and the cut guides will not land where the follow-up physical print check expects; spec 0012's own metric line is internally inconsistent (174 + 6.5 + 6.5 ≠ 210).
**Suggested fix**: Don't change anything about it, if there's a specification drift, adjust it to current changes i made. makesure the qr size still 5cm times 5cm

### 🟡 Verification and release records claim gates that do not pass, `docs/scope/scope.md:245`

**Problem**: `docs/scope/scope.md:245` ticks "`pnpm run build`, `pnpm run check`, and `composer ci:check`" and `docs/specs/0012-bulk-qr-upload/verify.md:13` ticks "the full Pest suite all pass" while `BulkQrPdfTest` fails. `CHANGELOG.md:20` still lists spec 0012 as "proposed only, no built behaviour yet", and `verify.md:35` still says the download button "stays inert against the real server until the bulk pdf route lands in build plan step 4".
**Why it matters**: The ticked records are the only evidence a future reviewer or maintainer has; a green tick over a red suite teaches everyone to distrust the checkboxes.
**Suggested fix**: After the header blocker is fixed, re-run `composer ci:check` and re-tick honestly. Move the bulk entry out of the "proposed only" CHANGELOG line as part of `/document`, and drop the stale step-4 sentence.

### 🟡 Page tests assert source strings, not behavior, `resources/js/pages/qr/BulkQrGenerator.test.ts:1`

**Problem**: Every case reads `BulkQrGenerator.vue?raw` and greps for copy, class names, or expressions (`'validation.value.valid_count > 0'`, `"endsWith('.txt')"`, `'body.append'`). None mounts the component, so a broken `canDownload`, a mis-wired `apiBlobRequest` call, or a `selectFile` that never resets would still pass.
**Why it matters**: The tests named "keeps the download disabled until at least one valid CIF exists" and "resets prior results on selection or clear" verify the existence of a string, not the state machine they describe, which is the one part of the page that can silently regress.
**Suggested fix**: Keep the copy assertions, but add at least one mounted test that selects a file, validates, and asserts the download button state and the payload handed to `apiBlobRequest`.

## Nits

- ⚪ `app/Http/Controllers/Bff/ValidateBulkQrController.php:25`, the missing-file branch is unreachable because `ValidateBulkQrRequest` already requires `file`, and it re-declares the same Indonesian message.
- ⚪ `app/Services/Qr/Data/BulkQrParseResult.php:6`, the `@phpstan-type BulkQrValidationRow` alias is declared but the constructor still uses the inline array shape.
- ⚪ `app/Http/Controllers/Bff/DownloadBulkQrPdfController.php:39`, `AssignRequestId::resolve($request)` is computed twice in one request.
- ⚪ `app/Services/Qr/QrSheetPdfRenderer.php:25`, `render()` still passes `bankName` and `logoDataUri` to a view that no longer uses them.
- ⚪ `resources/views/pdf/qr-sheet-bulk.blade.php:137` and `resources/views/pdf/qr-sheet.blade.php:79`, both files now end without a trailing newline.
- ⚪ `resources/js/pages/qr/BulkQrGenerator.vue:12`, the page mixes a Wayfinder controller helper for validate with a named-route helper for the PDF; pick one style.
- ⚪ `docs/scope/scope.md:93` and `docs/scope/scope.md:102`, unrelated prose was appended to scope items 13 and 14 inside a bulk QR change.
- ⚪ `vite.config.ts:1`, the file only changed quote style; unrelated to the feature and it inflates the diff.

## Strengths

- `BulkQrLineParser` is a small, pure, well-bounded unit with tests for BOM, mixed line endings, invisible Unicode whitespace, exactly 1000 lines, exactly 200 CIFs, and leading zeros; the 1-based physical `line_number` behaviour is proven rather than assumed.
- `BulkQrPdfService` checks `APP_URL` and the logo before the first insert and mints each missing CIF through `QrTokenService::generate()` rather than an outer transaction, so the fail-closed tests (`zero rows` on broken `APP_URL`, missing logo, and forced audit failure) actually hold.
- Audit metadata stays minimal by construction: counts and `request_id` only, with explicit assertions that no CIF list, `file_name`, or token code reaches `activity_logs` or the PDF bytes.
- The page-count assertion (`ceil(N / 12)`) plus the 1/12/13/200 pagination test is exactly the guard a DomPDF grid needs.

## Test coverage

Backend coverage is strong: parser boundaries, endpoint rejections with pinned Indonesian messages, role isolation on both BFF routes and the page, fail-closed asset checks, audit ordering, and page counts for 1/12/13/200. Two real gaps remain. First, the header test added for AC-6 fails and is the reason this review is blocked; it must stay red until the template is fixed. Second, the single-sheet regression is untested because the instruction assertion was deleted and the surviving `BPR Agra Dhana` assertion is satisfied by the footer, so nothing guards spec 0007 AC-6. On the frontend, `apiBlobRequest` is well covered (XSRF, 422 envelope, 401 hook, RFC 5987 filename, 204, network), but `BulkQrGenerator.vue` has only source-string assertions and no mounted test of the select/validate/download state machine.
