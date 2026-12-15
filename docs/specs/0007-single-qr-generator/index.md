# 0007. Single QR Generator and PDF Sheet

**Date**: 2026-12-09
**Status**: Accepted

## Summary

Admins type a CIF, get a QR code, and download it as an A4 sheet for the lobby. The server does not check whether the CIF exists at the bank, so the code appears immediately even when master data is down. The QR carries only a short URL ending in a random token, never the CIF, and the token is reused for that CIF so reprints stay stable. Every new token and every download is recorded in the activity log.

## Requirements

**User stories**:

- As an Admin, I want to type a CIF and get a printable QR sheet in one step so that a customer can scan it at the lobby kiosk.
- As a Super Admin, I want the QR and the paper to contain no customer identifier so that a lost sheet exposes nothing.
- As a bank operator, I want a returning customer's reprint to reuse the same token, and I want every mint and download recorded so printed sheets can be traced.

**Acceptance criteria**:

- **AC-1**: A new migration creates `token_cifs` with `id` (`bigint unsigned` primary key, auto increment), `code` (`varchar(12)`, required, unique), `customer_cif` (`varchar(6)`, required, unique, exactly six digits), `created_by` (`bigint unsigned`, nullable, FK `users.id` `SET NULL`), and `created_at` (`timestamp`, required, `useCurrent`), with no `updated_at` column and no foreign key on `customer_cif`; the migration runs on both MySQL 8.4 and SQLite; `App\Models\TokenCif` uses `#[Fillable(['code', 'customer_cif', 'created_by'])]`, `const UPDATED_AT = null`, a `datetime` cast on `created_at`, and a `belongsTo(User::class, 'created_by')` relation; `Database\Factories\TokenCifFactory` produces a valid unique `code` and a numeric `customer_cif`.
- **AC-2**: `GET /qr-generator` (`qr-generator`) sits inside the existing `['auth', 'active', 'password.changed', 'role:super_admin,admin']` group and renders the Inertia page `QrGenerator`; a guest is redirected to `/login`, a `lobby_device` receives `403`, and the sidebar shows `QR Nasabah` between `Beranda` and `Pengaturan` for both staff roles.
- **AC-3**: `POST /bff/qr-tokens` (`bff.qr-tokens.store`) is registered inside the existing `bff` prefix and name group plus an added `role:super_admin,admin` guard, validates `cif` (required string, `prepareForValidation()` trims strings only and leaves other types untouched so numbers, arrays, and booleans fall through to `422`, exactly six digits `digits:6`), and never calls `MasterDataClientInterface`, `MasterDataLookupService`, or any HTTP client; it returns `201` with `message: 'Kode QR berhasil dibuat.'` and `200` with `message: 'Kode QR sudah tersedia.'`, both wrapping `data: { code, cif, qr_payload, qr_png_data_url, created_at }` in the standard envelope with `Cache-Control: no-store, private`; when `config('app.url')` is empty or not an absolute `http` or `https` URL, the request fails with a logged `500 INTERNAL_ERROR` and no token is minted.
- **AC-4**: `code` is exactly 12 uppercase characters from the Crockford base32 alphabet `0123456789ABCDEFGHJKMNPQRSTVWXYZ` (no `I`, `L`, `O`, or `U`); `qr_payload` is exactly `rtrim(config('app.url'), '/').'/q/'.$code` and contains no CIF, name, account number, balance, or other customer value; `qr_png_data_url` starts with `data:image/png;base64,`, decodes to a 512 by 512 pixel PNG of the same payload with a 4 module quiet zone, error correction level M, and black modules on white.
- **AC-5**: The first generate for a CIF returns `201` and inserts one row; any later generate for the same CIF returns `200` with the same `code`, `qr_payload`, and `created_at`, inserts no row, and writes no `qr_token.created` audit row; `created_at` is serialized identically on both paths as `YYYY-MM-DDTHH:MM:SS+07:00` from the stored row, so a `201` followed by a `200` yields byte identical strings; two concurrent submits for one CIF end with exactly one row, the unique index on `customer_cif` is the final guard, and the losing request reads the row again and returns `200`; `code` generation is attempted at most 5 times, a `code` collision retries, a `customer_cif` conflict resolves to the reuse path, and exhaustion returns a logged `500` with no partial row.
- **AC-6**: `GET /bff/qr-tokens/{code}/pdf` (`bff.qr-tokens.pdf`) binds `code` through `TokenCif::getRouteKeyName()` and constrains the path segment to `[0-9A-HJKMNP-TV-Z]{12}`, so any other form returns `404`; it returns `application/pdf` as a streamed attachment named `lembar-qr-nasabah-{code}.pdf` with `Cache-Control: no-store, private`; the sheet is one A4 portrait page with 15 mm margins, the bank header (monochrome logo at 12 mm plus `BPR Agra Dhana`), the QR image in a 60 by 60 mm box, the instruction `Pindai kode QR ini pada mesin slip transaksi di lobi.`, and the footer `BPR Agra Dhana · Terminal layanan nasabah`, set in DejaVu Sans; it contains no CIF, no customer name, and no token in text, and writes no customer value into PDF metadata; the document renders fully in memory before any response is sent; when `public/images/logo-ad-monochrome.png` is missing or unreadable the request fails with a logged `500` and no PDF is sent; nothing is written to `public/` or `storage/`.
- **AC-7**: Errors follow the shared envelope: an unknown or malformed `code` returns `404 NOT_FOUND`, invalid or missing `cif` including non string JSON values returns `422 VALIDATION_ERROR` with a field error, a `lobby_device` returns `403 FORBIDDEN` on both BFF routes, a guest returns `401 UNAUTHENTICATED` on BFF routes and a redirect on the page, the route throttle returns `429 RATE_LIMITED`, and an unexpected QR, audit, or PDF failure returns `500 INTERNAL_ERROR` with the internal cause written to the log and never to the response.
- **AC-8**: Audit rows follow a fixed order. On a `201` create, the token row and one `activity_logs` row are written in one transaction with `action: 'qr_token.created'`, `target_type: 'customer'`, `target_id` set to the CIF exactly as stored, the actor user and role, client IP, truncated `512` character user agent, and `metadata: { request_id, description: 'Membuat kode QR nasabah.' }`; if the audit write fails, the token insert rolls back and the request returns `500`. On every PDF request the document renders fully first, then one `activity_logs` row is written with `action: 'qr_token.pdf_downloaded'`, the same actor fields, `target_id` set to the CIF, and `metadata: { request_id, description: 'Mengunduh lembar QR nasabah.' }`, and only then is the PDF streamed; if the audit write fails, no PDF is sent. A download row records successful issuance, not confirmed receipt, so a prefetch or an aborted stream can leave a row. Failed requests write nothing. No name, balance, `code`, QR payload, or `token_cifs.id` ever appears in metadata.
- **AC-9**: The page follows `public/images/QR Generator Screen.png` with `design.md` tokens and Indonesian copy: eyebrow `Operasional`, title `Buat QR Nasabah`, subtitle `Masukkan CIF, periksa kode QR, lalu unduh lembar PDF.`, card titles `Data nasabah` and `Pratinjau QR`, field label `NOMOR CIF`, helper `Kode QR tidak memuat CIF dalam bentuk teks terbuka.`, primary button `Buat QR`, preview sub copy `Token acak · tanpa data pribadi`, badge `Siap diunduh`, line `Dibuat {formatDateId} · {formatTimeWib}`, button `Unduh PDF`, and the bottom note `Pembuatan dan unduhan QR dicatat di log aktivitas. Berkas PDF hanya tersedia melalui unduhan terautentikasi.`; before generating, the preview shows `Pratinjau QR muncul setelah kode dibuat.` with a disabled download button; while submitting, the button is disabled and a busy state is announced; a validation error renders under the field, any other error renders in an alert and keeps the previous preview; once a mint succeeds, editing the CIF so the trimmed value differs from the minted CIF clears the preview and disables download; the download button fetches the PDF as a blob, disables itself and announces a busy state while in flight, saves it as `lembar-qr-nasabah-{code}.pdf`, and on any error keeps the page and shows the envelope message in the alert; reloading the page clears the preview and fetches no token; the layout is two columns on large screens and one column below, every control is at least 44 px, and the page is light mode only.
- **AC-10**: `openapi/openapi.yaml` documents both BFF paths with `QrTokenRequest`, `QrTokenData`, the success envelope, the `[0-9A-HJKMNP-TV-Z]{12}` code pattern, examples for both the `201` and the `200`, and the `401`, `403`, `404`, `422`, `429`, and `500` responses; `resources/js/types/api.ts` exports matching handwritten types; `pnpm run api:types` regenerates `resources/js/types/open-api.d.ts`; Wayfinder generates helpers under `resources/js/routes/bff/qr-tokens/`; `pnpm run api:check`, `pnpm run check`, `pnpm run types:check`, and `composer ci:check` pass.

## Decision

**Chosen option**: Option 2: A persisted short random token, encoded as a short URL, rendered once on the server as a PNG and reused by both the preview and the DomPDF sheet.

Store one `TokenCif` row per CIF with a 12 character random code, build the QR payload from `APP_URL` plus `/q/{code}`, render the PNG with `endroid/qr-code`, stream the PDF from `dompdf/dompdf`, and skip every master data check.

**Implementation skills**: `laravel-best-practices` (`laravel/boost`, `.agents/skills/laravel-best-practices/`) · `testing-best-practices` (`laravel/boost`, `.agents/skills/testing-best-practices/`) · `wayfinder-development` (`laravel/boost`, `.agents/skills/wayfinder-development/`) · `inertia-vue-development` (`laravel/boost`, `.agents/skills/inertia-vue-development/`) · `tailwindcss-development` (`laravel/boost`, `.agents/skills/tailwindcss-development/`)

## Rationale

Reasoning and options: see [rationale.md](rationale.md).

## Feature design

**Data model sketch**:

`token_cifs` (`App\Models\TokenCif`):

| Column         | Type                       | Rules                                                                                          |
| -------------- | -------------------------- | ---------------------------------------------------------------------------------------------- |
| `id`           | `bigint unsigned` PK       | Auto increment. Internal only, never returned to the browser, encoded, printed, or logged      |
| `code`         | `varchar(12)`              | Required, unique. Holds 12 Crockford base32 characters today. The public token                 |
| `customer_cif` | `varchar(6)`               | Required, unique, exactly six digits. Plain string so leading zeros survive. One token per CIF |
| `created_by`   | `bigint unsigned` nullable | FK `users.id` on delete `SET NULL`                                                             |
| `created_at`   | `timestamp`                | Required, `useCurrent`. No `updated_at`, rows are written once                                 |

Relationships:

- `TokenCif belongsTo User` through `created_by`.
- `customer_cif` has no foreign key. The value is what staff typed, because no master data check runs.

**State transitions**:

None. A row is inserted once and never updated or deleted by this slice.

**API surface**:

| Endpoint                    | Method | Key inputs                                   | Key outputs                                                                                 | Auth                                       | Key errors                        |
| --------------------------- | ------ | -------------------------------------------- | ------------------------------------------------------------------------------------------- | ------------------------------------------ | --------------------------------- |
| `/qr-generator`             | `GET`  | none                                         | Inertia `QrGenerator` page                                                                  | `auth`, `active`, `password.changed`, role | `302` login, `403`                |
| `/bff/qr-tokens`            | `POST` | `cif: string` (required, exactly six digits) | `code`, `cif`, `qr_payload`, `qr_png_data_url`, `created_at`; `201` on mint, `200` on reuse | `auth`, `active`, `password.changed`, role | `401`, `403`, `422`, `429`, `500` |
| `/bff/qr-tokens/{code}/pdf` | `GET`  | `code` (path, `[0-9A-HJKMNP-TV-Z]{12}`)      | `application/pdf` attachment                                                                | `auth`, `active`, `password.changed`, role | `401`, `403`, `404`, `429`, `500` |

**Value sourcing**:

| Action                         | Value produced / displayed                   | Source                                                                                                                                                                 |
| ------------------------------ | -------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Create token                   | `code`                                       | Random draw over `0123456789ABCDEFGHJKMNPQRSTVWXYZ`, inserted into `token_cifs.code`, retried on collision                                                             |
| Create token                   | `cif`                                        | Trimmed `cif` input after `StoreQrTokenRequest` validation                                                                                                             |
| Create token                   | `qr_payload`                                 | `rtrim(config('app.url'), '/')` plus `/q/` plus `code`                                                                                                                 |
| Create token, PDF              | QR modules                                   | `endroid/qr-code` renderer over `qr_payload`, error correction M, quiet zone, black on white                                                                           |
| Create token                   | `qr_png_data_url`                            | Base64 PNG data URI from the same renderer that feeds the PDF                                                                                                          |
| Create token                   | `created_at`                                 | `token_cifs.created_at`, serialized as `YYYY-MM-DDTHH:MM:SS+07:00` from the stored row on both the `201` and the `200`                                                 |
| Preview card                   | `Dibuat 08 Des 2026 · 10.42 WIB`             | `formatDateId()` and `formatTimeWib()` from `resources/js/lib/formatters.ts` over `created_at`                                                                         |
| Preview card                   | `Siap diunduh`, empty state, error text      | Pinned copy in AC-9, or the envelope `message` from the failed response                                                                                                |
| PDF                            | Filename, route constraint, and page metrics | `code` from the route binding, `[0-9A-HJKMNP-TV-Z]{12}`, and the pinned A4, 15 mm, 60 by 60 mm, 12 mm values in AC-6                                                   |
| PDF                            | Header bank name                             | `config('app.name')`, seeded as `BPR Agra Dhana` in `.env.example` and `.env.docker.example`                                                                           |
| PDF                            | Logo                                         | `public/images/logo-ad-monochrome.png`, embedded from the local file path and checked before render                                                                    |
| PDF                            | Header title, instruction, footer, font      | Pinned copy and `DejaVu Sans` in AC-6                                                                                                                                  |
| Create and download audit rows | `activity_logs` fields                       | `$request->user()`, `$request->ip()`, `Str::limit((string) $request->userAgent(), 512, '')`, `AssignRequestId::resolve($request)`, and the pinned descriptions in AC-8 |
| Both BFF routes                | Error `message` and `error.code`             | `ApiErrorCode` defaults via `ApiExceptionRenderer` in `app/Http/Responses/`                                                                                            |

**Key invariants**:

- At most one `token_cifs` row per `customer_cif` and at most one row per `code`, enforced by unique indexes.
- The token row and its `qr_token.created` row commit in one transaction, or neither does. The PDF audit row is written after a successful render and before the first byte of the PDF leaves.
- CIFs are exactly six digits and match exactly as strings, with no zero stripping or padding anywhere in this feature; any other length is rejected with `422` before storage.
- `token_cifs.id` never appears in a response body, QR payload, PDF, or log metadata. `code` is the only public identifier.
- The CIF never appears in the QR payload, the PNG, the PDF, or the preview card. Staff see it only in their own input field.
- A `code` is a bearer value. It appears in the QR and in the PDF download URL, so it is expected in access logs, and it is never treated as a secret from an authenticated operator.
- Creating or downloading a token performs no master data call and no network request.
- Token rows are immutable in this slice. No update path, no delete path, no expiry check.
- Neither endpoint writes a file to `public/` or `storage/`.
- The QR host comes from `config('app.url')` only, and that value must be an absolute `http` or `https` URL. A broken value fails closed instead of printing a broken sheet.

**Security model**:

- **Roles**: `super_admin` and `admin` only, on the page and on both BFF routes. `lobby_device` gets `403` and can never mint a token for an arbitrary CIF. Users with a missing or unknown role are denied by the existing role middleware.
- **Token strength**: 12 characters over a 32 character alphabet is about 50 bits, which is not guessable by hand and costs a few characters in the QR. The alphabet drops look alike characters so a keyboard wedge reader and staff can retype a URL.
- **No PII in the artifact**: the QR encodes a token URL only, and the paper shows no CIF, name, or account number. A lost sheet reveals a token, not a customer identity.
- **Token is not authentication**: a printed token only starts the kiosk flow. Feature 10 still requires the customer's 6 digit PIN before any balance or withdrawal access.
- **Audit**: every mint and every successful issuance leaves an append only `activity_logs` row with the CIF as `target_id`, the actor, and the client IP, written before the response is sent or not sent at all. Metadata never holds the `code`, a name, a balance, or the payload. A row proves issuance, not receipt.
- **Transport and abuse**: the BFF routes inherit the session, CSRF, `active`, and `throttle:60,1` protections from the existing group.
- **Log exposure**: the `code` is part of the PDF download path, so Nginx access logs contain it. Operators with log access already have database access, and the same value is printed on the paper, so this is accepted and not redacted.
- **Exact identifiers**: CIFs are exactly six digits and compared as exact strings with no zero stripping or padding, matching spec 0002, and feature 10 must use the same rule.
- **No revocation**: a leaked token stays valid until an operator deletes the row. This is an accepted tradeoff for stable reprints, recorded in Consequences.
- **At rest**: `customer_cif` is plaintext in a LAN only database, matching `customer_pins.cif` in spec 0002.

**Configuration required**:

- `APP_URL`: the single source of the QR host and scheme. It must be the LAN address reachable from the lobby, for example `https://bpr-ad.local`. No new environment variable is introduced. An empty or non absolute value makes both the create and the PDF request fail closed with a logged `500`, rather than minting or printing a broken payload.

**Critical test scenarios**:

- Happy path create and download: `POST /bff/qr-tokens` with `000655` returns `201`, a 12 character code, `qr_payload` equal to `APP_URL /q/ CODE`, and a 512 by 512 PNG data URL with a 4 module quiet zone that decodes to the payload and contains no CIF; `GET /bff/qr-tokens/{code}/pdf` returns `application/pdf`, the attachment filename, and a one page body built from the same payload with no CIF, verifies **AC-3**, **AC-4**, **AC-6**.
- Repeat, timestamps, and concurrency: a second create for `000655` returns `200` with the same `code` and a byte identical `created_at` and inserts nothing; two parallel creates for one CIF leave exactly one row; a forced `code` collision retries, an exhausted retry returns `500` with no row, and a lowercase or excluded letter in the code path returns `404`, verifies **AC-5**, **AC-7**.
- Audit trail: one `qr_token.created` row commits with the token on the first create and none on the repeat; one `qr_token.pdf_downloaded` row is written before a successful stream; no metadata field contains the code, a name, a balance, or the token id; a forced audit failure rolls back the insert and sends no PDF; a `404` download writes nothing, verifies **AC-8**.
- Failure and authorization: a non numeric, non string, empty, or not exactly six digit CIF returns `422`; a broken `APP_URL` and a missing logo return `500` with no payload or PDF; a `lobby_device` gets `403` on the page and both routes; a guest gets a redirect on the page and `401` on BFF; a simulated renderer failure returns `500` without internal text, verifies **AC-2**, **AC-7**.
- UI and contract: the page renders the empty preview, disables download, shows a busy state, renders a `422` under the field and a generic error in an alert, keeps the preview after a later failure, and clears it when the CIF changes; the blob download shows the alert on a `404` and never leaves the page; `pnpm run api:check`, `pnpm run types:check`, `pnpm build`, `composer ci:check`, and the Docker MySQL smoke pass, verifies **AC-1**, **AC-9**, **AC-10**.

## Build plan

Following **Tracer Bullet**, stand up one thin thread first (migration, model, create endpoint, contract, page) and only then thicken it with the PDF, audit rows, and the full test wall.

1. Create the `token_cifs` migration with the unique indexes, the `SET NULL` creator foreign key, and no `updated_at`, then add `App\Models\TokenCif` and `Database\Factories\TokenCifFactory`, satisfies **AC-1**.
2. Add `App\Services\Qr\QrTokenCodeGenerator` (Crockford base32 draw), `App\Services\Qr\QrPayloadBuilder` (validated absolute `APP_URL` plus `/q/` plus code), `App\Services\Qr\QrPngRenderer` (`endroid/qr-code`, 512 by 512, 4 module quiet zone, error correction M, data URI), and `App\Services\Qr\QrTokenService` (render before insert, create or reuse, 5 attempt bound, `UniqueConstraintViolationException` handling, `created_at` serialization), and add `endroid/qr-code` to `composer.json`, satisfies **AC-3**, **AC-4**, **AC-5**.
3. Add `App\Http\Requests\Bff\StoreQrTokenRequest` and `App\Http\Controllers\Bff\StoreQrTokenController`, register `POST /bff/qr-tokens` in `routes/web.php` under the `bff` prefix with the added staff role guard, and return `201` with `Kode QR berhasil dibuat.` on a mint and `200` with `Kode QR sudah tersedia.` on a reuse, satisfies **AC-3**, **AC-5**.
4. Add the OpenAPI paths and schemas with both examples and the code pattern, regenerate `resources/js/types/open-api.d.ts`, export the handwritten types in `resources/js/types/api.ts`, and regenerate Wayfinder helpers, satisfies **AC-10**.
5. Build `resources/js/pages/QrGenerator.vue` to the screenshot with every state from AC-9, add the `qr-generator` page route, and add the `QR Nasabah` sidebar entry, satisfies **AC-2**, **AC-9**. The thread now runs from MySQL to the browser.
6. Add `resources/views/pdf/qr-sheet.blade.php` styled to `design.md` section 7 with the pinned page metrics, `App\Services\Qr\QrSheetPdfRenderer` with `dompdf/dompdf` rendering fully in memory, a readable logo check that fails closed, `App\Http\Controllers\Bff\`DownloadQrTokenPdfController``with`getRouteKeyName()`and the route pattern, and`GET /bff/qr-tokens/{code}/pdf`, satisfies **AC-6**, **AC-7**.
7. Write `qr_token.created` in the same transaction as the insert and `qr_token.pdf_downloaded` after a successful render but before streaming, through one small audit helper in `App\Services\Qr`, keeping metadata to `request_id` and the pinned description, satisfies **AC-8**.
8. Add Pest feature tests for the schema, create and reuse, timestamp equality, concurrency, code format, route pattern, zero PII in the payload and PDF, audit ordering and rollback, role denials, non string validation, a broken `APP_URL`, a missing logo, and error envelopes, plus Vitest coverage for the page states and the blob download error, then run `pnpm run build`, `pnpm run check`, `composer ci:check`, the Docker MySQL smoke, and `/check verify`, satisfies **AC-1** through **AC-10**.

## Consequences

**Positive**:

- Staff can print a customer QR while master data is slow or unreachable, which is the whole point of dropping the lookup.
- A printed sheet carries no customer identity, so a sheet left on a counter leaks nothing.
- One server side renderer feeds both the on screen preview and the PDF, so the code the staff checks is the code the customer scans.
- The `token_cifs` rows and the `code` format are ready for the bulk upload in feature 12 without a schema change.

**Negative / tradeoffs**:

- A mistyped CIF mints a valid looking token that fails only when the customer scans it at the kiosk. That support cost is real, and the kiosk error path in feature 10 is the only place it shows.
- No expiry and no revocation means a leaked or lost sheet keeps working until an operator deletes the database row by hand.
- The code is a bearer value that appears in the PDF download URL, so it also lands in Nginx access logs. Anyone with operator log access can use a code until the row is deleted.
- The download audit row proves a sheet was rendered and issued, not that the customer received it, so a prefetch, a double click, or a dropped connection can leave an extra row.
- The token table stores the CIF in plaintext, adding one more place customer identifiers live.
- Every CIF that ever gets a QR keeps a row forever, since nothing archives them.
- DomPDF ignores parts of modern CSS, so the sheet design must stay inside what the renderer supports, as `design.md` already warns.

**Neutral**:

- `APP_URL` becomes load bearing for printed paper. It must hold the LAN host and scheme in every deployment. A wrong value fails closed at the endpoint, and an external camera would open the wrong address.
- CIFs are exactly six digits and matched as exact strings, and feature 10 must not normalize them either.
- The QR carries a URL that does not resolve to a route in this slice. Feature 10 owns parsing and any `/q/{code}` redirect.
- The `lobby_device_sessions.id` change to `uuid` currently sitting in `database.md` is unrelated to this spec and is not covered here.

## Follow-up

- [ ] Feature 10 (`Kiosk QR scan, account entry & PIN gate`) must add token resolution: parse `code` from the last URL segment or accept a bare code, load `TokenCif`, and feed the CIF into the existing `pre_pin` lookup with the same exact string matching. Decide there whether `/q/{code}` needs a real route, and treat an unknown or deleted code exactly like a CIF that is not found.
- [ ] Feature 12 (`Bulk QR upload & batch PDF export`) should reuse `TokenCif` and the same PDF renderer instead of introducing a second QR path.
- [ ] Remove the `fk_token_cifs_customer_cif_customers` reference from `database.md`. No `customers` table exists, and no foreign key is possible.
- [ ] Assign a retention owner for `token_cifs`. CIFs stay forever today, with no archive or purge path, and that owner should decide whether rows expire with their printed sheet.
- [ ] Consider a revocation or regenerate action in a later slice for a lost sheet, since this spec leaves tokens valid forever.
- [ ] Confirm `APP_URL` on the production Docker stack matches the LAN host the lobby uses before printing live sheets.
