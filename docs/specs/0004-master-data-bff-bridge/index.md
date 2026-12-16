# 0004. Master Data BFF Bridge

**Date**: 2026-12-04
**Status**: Accepted

## Summary

This spec defines how the Laravel server fetches customer and account records from the bank master API on behalf of the Vue frontend without exposing bank server URLs, credentials, balances, or secret customer data before verification. It introduces a swappable client interface with a realistic dummy driver and a live HTTP driver ready for cutover, paired with two POST endpoints under Laravel web routes. CIF lookups strip balances and personal details until the customer passes the 6 digit PIN gate, while account number lookups work without a PIN for deposit transactions only and never reveal balances, secret customer details, or withdrawal access.

## Requirements

**User stories**:

- As a bank operator or kiosk station, I want all customer lookups by CIF (Customer Information File) or account number routed through Laravel web endpoints using a swappable mock and HTTP client so frontend pages work identically before and after bank API cutover.
- As a security reviewer, I want balances (`saldo`) and secret customer details hidden until a customer passes the 6 digit PIN gate on CIF lookup or a Super Admin authorizes a balance lookup, while Admin lookup requests disclose no bank data and account number lookups without a PIN expose no balances or secret data.
- As an engineer, I want normalized customer and account data objects (keeping `nama_cif`, `nama_rek`, and `nama_rekening` intact alongside Indonesian product labels) and projection types published in the shared OpenAPI 3.1 contract.

**Acceptance criteria**:

- **AC-1**: `App\Services\MasterData\Contracts\MasterDataClientInterface` exposes `findByCif(string $cif): MasterDataCustomer` and `findByAccountNumber(string $accountNumber): MasterDataCustomer`, bound lazily on every resolution via `$this->app->bind(...)` in `AppServiceProvider` using `config('bpr.master_data.driver')` (`'mock'` or `'http'`), failing loudly with `InvalidArgumentException` for unsupported driver names.
- **AC-2**: The `mock` driver (`App\Services\MasterData\MockMasterDataClient`) returns deterministic fixtures matching the `status` and `balasan` structure in `master-api-output-example.json` across single account Tabungan customer (`CIF '000101'`, account `'1001000101'`), multi account customer (`CIF '000655'`, accounts `'1000655001'` `"T"`, `'1000655002'` `"D"`, `'1000655003'` `"D"`), account number (`norek`) lookups resolving back to the owning CIF and its accounts, leading zero identifier preservation, missing customer `404`, and opt in non production failure triggers (`'999504'` -> `504`, `'999502'` -> `502` on both `findByCif` and `findByAccountNumber`, ignored whenever `app()->isProduction()` is `true`).
- **AC-3**: The `http` driver (`App\Services\MasterData\HttpMasterDataClient`) validates required config (`base_url`, `cif_path`, `account_path`, `auth_header`; omitting auth header when `auth_token` is blank), sends JSON `POST` requests (never appending CIF or account numbers to URLs and without sending `diterima` request payloads) with `8`s total timeout, `3`s connect timeout, `1` retry only on `ConnectionException` or `5xx` `RequestException` (never `4xx`), and TLS verification toggle (`verify_tls`), normalizing `balasan` accounts intact (keeping `nama_cif`, `nama_rek`, `nama_rekening` strings with `null` coerced to `''`, `kdunit`, `produk`, `norek`, `cif`, `tanggal_buka`, numeric/decimal `saldo` string, and Indonesian `produk_label`: `"T"` -> `"Tabungan"`, `"D"` -> `"Deposito"`, fallback raw code) while caching zero responses.
- **AC-4**: Upstream and missing customer domain exceptions (`MasterDataNotFoundException`, `MasterDataTimeoutException`, `MasterDataUpstreamException`) extend `Symfony\Component\HttpKernel\Exception\HttpException` (`404`, `504`, `502`) with empty message `''` so spec `0003` `ApiExceptionRenderer` emits fixed Indonesian defaults without leaking bank hostnames or secrets (internal diagnostics logged via `Log::warning`/`Log::error`): transport timeout (`ConnectionException` timeout) -> `504 GATEWAY_TIMEOUT`; HTTP `404`, upstream `status.code` in `['001', '004']`, or empty `balasan` -> `404 NOT_FOUND`; missing config, non timeout `ConnectionException`, non `200` HTTP errors, malformed JSON/structure, non numeric `saldo`, or unexpected `status.code` -> `502 BAD_GATEWAY`.
- **AC-5**: Two FormRequests (`LookupCifRequest`, `LookupAccountRequest`) trim string inputs in `prepareForValidation()` and validate `projection` (`nullable` enum `MasterDataProjection` -> `422` on invalid values) before role checks run on `POST /bff/master-data/lookup-cif` (`bff.master-data.lookup-cif`) and `POST /bff/master-data/lookup-account` (`bff.master-data.lookup-account`) behind `['auth', 'throttle:60,1']`. Valid `super_admin` and `lobby_device` requests return HTTP `200` with the constant `message: 'Data nasabah ditemukan.'` and their permitted projection. A valid `admin` request to either lookup endpoint returns HTTP `200`, `success: true`, `message: 'Pencarian berhasil diproses. Data nasabah dari server bank hanya dapat dilihat oleh Super Admin.'`, and `data: null`, without calling the bank client or writing a balance view audit. Super Admin projections are `'pre_pin'` (`{ cif, exists, masked_name, account_count, allowed_transactions: [] }`), `'deposit_only'` (`{ matched_norek, kdunit, produk, produk_label, masked_name, allowed_transactions: ['deposit'] }` with zero `saldo`, `cif`, `tanggal_buka`, unmasked names, sibling accounts, or withdrawal access), `'kiosk'` (`{ cif, nama_cif, accounts, allowed_transactions: ['deposit', 'withdrawal'], matched_norek? }` with full `saldo`, exposed server side only after Feature 6 PIN verification), and `'staff'` (full `accounts` with decimal string `saldo`, plus `matched_norek` confirmed via strict match on `lookup-account`).
- **AC-6**: Strict role and PIN gate ceilings are enforced server side on both BFF lookup endpoints via `MasterDataLookupService`: `lobby_device` calling `/bff/master-data/lookup-cif` receives `'pre_pin'` only and receives `403 FORBIDDEN` if requesting `'kiosk'`, `'deposit_only'`, or `'staff'` before PIN verification; `lobby_device` calling `/bff/master-data/lookup-account` (no PIN needed) receives `'deposit_only'` only and receives `403 FORBIDDEN` if requesting `'kiosk'`, `'pre_pin'`, or `'staff'`; `admin` receives the fixed successful `data: null` envelope from both BFF lookup controllers and is denied every direct lookup call by the service; only `super_admin` may request `'staff'` or `'kiosk'` projections and write an `activity_logs` row on `'staff'` lookups using `App\Models\ActivityLog` fillable columns (`actor_user_id`, `actor_role_id`, `action: 'master_data.balance_viewed'`, `target_type: 'customer'`, `target_id`, `ip_address`, truncated `user_agent`, and `metadata`) without storing raw `saldo` or customer names; users without a valid assigned role receive `403 FORBIDDEN`.
- **AC-7**: `openapi/openapi.yaml` defines `POST /bff/master-data/lookup-cif`, `POST /bff/master-data/lookup-account`, request validation schemas (`LookupCifRequest`, `LookupAccountRequest`), and projection response union `MasterDataLookupData` (`oneOf`: `MasterDataPrePinData`, `MasterDataDepositOnlyData`, `MasterDataFullData`, plus `MasterDataProjection` and `MasterDataAccountData`). Both lookup response schemas allow nullable `data` for Admin's fixed success response. `resources/js/types/api.ts` exports matching TypeScript types, `pnpm run api:types` + `pnpm run api:check` stay in sync cleanly with `resources/js/types/open-api.d.ts`, Wayfinder helpers regenerate cleanly, and automated Pest tests plus `composer ci:check` pass.

## Decision

**Chosen option**: Option 1: Driver interface (`MasterDataClientInterface`) with `mock` and `http` implementations, four server enforced security projections (`pre_pin`, `deposit_only`, `kiosk`, `staff`), and two `POST` BFF endpoints in `routes/web.php`. Super Admin is the only staff role permitted to receive bank data; Admin BFF lookup requests return a fixed successful response with `data: null` without contacting the bank.

Abstract bank master API calls behind `MasterDataClientInterface` resolved from `config/bpr.php`, keep CIF lookups locked behind `'pre_pin'` until Feature 10's PIN gate verifies the customer's 6 digit PIN to unlock post PIN `'kiosk'` balance and withdrawal access, restrict PIN less `'lookup-account'` calls to `'deposit_only'` with zero balance or secret PII exposure, restrict staff bank data to Super Admin, and audit Super Admin balance lookups into `activity_logs`.

**Implementation skills**: `laravel-best-practices` (`laravel/boost`, `.agents/skills/laravel-best-practices/`) · `testing-best-practices` (`laravel/boost`, `.agents/skills/testing-best-practices/`) · `wayfinder-development` (`laravel/boost`, `.agents/skills/wayfinder-development/`)

## Rationale

Reasoning and options: see [rationale.md](rationale.md).

## Feature design

**Data model sketch**:

This feature introduces **zero new database tables or migrations** (persistent local storage of live bank balances or customer identities is prohibited). Instead it defines immutable in memory data transfer objects (DTOs), backed enums, and reuses the existing `activity_logs` table from spec `0002`:

1. **`MasterDataCustomer`** (`App\Services\MasterData\Data\MasterDataCustomer`, `final readonly class`):
    - `cif`: `string` (whitespace trimmed identifier from `balasan[0].cif`, exactly six digits, preserving leading zeros; any other upstream CIF shape is an invalid payload)
    - `namaCif`: `string` (from `balasan[0].nama_cif`)
    - `accounts`: `non-empty-list<MasterDataAccount>`
2. **`MasterDataAccount`** (`App\Services\MasterData\Data\MasterDataAccount`, `final readonly class`):
    - `kdunit`: `string`
    - `produk`: `string` (raw bank code `'T'`, `'D'`, etc.)
    - `produkLabel`: `string` (mapped label: `'T'` -> `'Tabungan'`, `'D'` -> `'Deposito'`, fallback raw `produk`)
    - `norek`: `string`
    - `cif`: `string`
    - `namaCif`: `string`
    - `namaRek`: `string` (exact string preserved, with `null` coerced to `""`)
    - `namaRekening`: `string` (exact string preserved, with `null` coerced to `""`)
    - `tanggalBuka`: `string` (`YYYY-MM-DD`, with `null` coerced to `""`)
    - `saldo`: `string` (numeric/decimal string such as `'123123.00'`, never exposed in `pre_pin` or `deposit_only`)
3. **`MasterDataProjection`** (`App\Enums\MasterDataProjection` string enum):
    - `PrePin = 'pre_pin'` -> `{ cif: string, exists: true, masked_name: string, account_count: int, allowed_transactions: [] }` (unverified CIF entry before PIN gate)
    - `DepositOnly = 'deposit_only'` -> `{ matched_norek: string, kdunit: string, produk: string, produk_label: string, masked_name: string, allowed_transactions: ['deposit'] }` (PIN less account number lookup; omits `saldo`, `cif`, `tanggal_buka`, unmasked names, sibling accounts, and withdrawal capability)
    - `Kiosk = 'kiosk'` -> `{ cif: string, nama_cif: string, accounts: list<MasterDataAccountData>, allowed_transactions: ['deposit', 'withdrawal'], matched_norek?: string }` (full post PIN kiosk projection returned server side by `MasterDataLookupService::projectCustomer()` only after Feature 10 verifies the customer PIN gate)
    - `Staff = 'staff'` -> `{ cif: string, nama_cif: string, accounts: list<MasterDataAccountData>, matched_norek?: string }` (Super Admin projection with `saldo` plus `activity_logs` audit)
4. **`activity_logs` audit row** (written via `App\Models\ActivityLog` fillable columns only when resolved projection is `Staff` and lookup returns `200`):
    - `actor_user_id`: `$user->id`
    - `actor_role_id`: `$user->role_id`
    - `lobby_device_id`: `null`
    - `action`: `'master_data.balance_viewed'`
    - `target_type`: `'customer'`
    - `target_id`: resolved `$customer->cif`
    - `ip_address`: `$request->ip()`
    - `user_agent`: `Str::limit((string) $request->userAgent(), 512, '')`
    - `metadata`: `{ lookup_type: 'cif' | 'account_number', projection: 'staff', account_count: int, request_id: string, description: "Melihat data saldo nasabah untuk CIF {$customer->cif}.", matched_norek?: string }` (never logs `saldo` or customer names)

**API surface**:

| Endpoint                          | Method | Key inputs                                                                   | Key outputs                                                                                  | Auth                              | Key errors                                                                                    |
| --------------------------------- | ------ | ---------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------- | --------------------------------- | --------------------------------------------------------------------------------------------- |
| `/bff/master-data/lookup-cif`     | `POST` | `cif: string` (req, exactly six digits), `projection?: string` (opt enum)    | `ApiSuccessEnvelope` wrapping `pre_pin` (kiosk before PIN) or `staff` / requested projection | Session (`auth`, `throttle:60,1`) | `401 UNAUTHENTICATED`, `403 FORBIDDEN`, `404 NOT_FOUND`, `422 VALIDATION_ERROR`, `502`, `504` |
| `/bff/master-data/lookup-account` | `POST` | `account_number: string` (req, 4..32 `[A-Za-z0-9.-]`), `projection?: string` | `ApiSuccessEnvelope` wrapping `deposit_only` (kiosk no PIN) or `staff` / requested view      | Session (`auth`, `throttle:60,1`) | `401 UNAUTHENTICATED`, `403 FORBIDDEN`, `404 NOT_FOUND`, `422 VALIDATION_ERROR`, `502`, `504` |

**Value sourcing**:

| Action                                            | Value produced / displayed                | Source                                                                                                                                                                                                                                                                          |
| ------------------------------------------------- | ----------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Both lookup endpoints                             | `message` (`200`)                         | Constant `'Data nasabah ditemukan.'`                                                                                                                                                                                                                                            |
| Any lookup endpoint                               | Normalized `cif` / `account_number` input | Trimmed via FormRequest `prepareForValidation()`, validated before role check, preserved as string to keep leading zeros intact                                                                                                                                                 |
| `lookup-cif` endpoint                             | Effective `projection`                    | `'staff'` default for `super_admin` (may request any); Admin receives a fixed success envelope with `data: null`; locked strictly to `'pre_pin'` for `lobby_device` (`403 FORBIDDEN` on any other value over HTTP; `'kiosk'` unlocked server side in Feature 10 after PIN gate) |
| `lookup-account` endpoint                         | Effective `projection`                    | `'staff'` default for `super_admin` (may request any); Admin receives a fixed success envelope with `data: null`; locked strictly to `'deposit_only'` for `lobby_device` (`403 FORBIDDEN` on `'kiosk'`, `'pre_pin'`, or `'staff'` over HTTP)                                    |
| `MockMasterDataClient`                            | Customer and `balasan` accounts           | Deterministic PHP fixture array (`'000101'`/`'1001000101'`, `'000655'`/`'1000655001'`..`'1000655003'`) matching `master-api-output-example.json`                                                                                                                                |
| `HttpMasterDataClient`                            | Upstream request payload                  | Single key JSON body `{ config('bpr.master_data.http.cif_payload_key'): $cif }` or `{ account_payload_key: $accountNumber }` (omitting `diterima`)                                                                                                                              |
| `MasterDataAccount`                               | `produk_label`                            | Derived from `produk` (`'T'` -> `'Tabungan'`, `'D'` -> `'Deposito'`, unknown -> raw `$produk` value)                                                                                                                                                                            |
| `MasterDataAccount`                               | `nama_cif`, `nama_rek`, `nama_rekening`   | Preserved verbatim as returned in `balasan[]` strings (`null` coerced to `''`)                                                                                                                                                                                                  |
| `pre_pin` & `deposit_only` projections            | `masked_name`                             | On `pre_pin`: resolved from `$customer->accounts[0]`; on `deposit_only`: resolved from matched account; if all three names blank return `'Nasabah'` literally, else mask each `\s+` word (`<=1` -> `'*'`, `2..3` -> 1 + `'*'`, `>=4` -> 2 + `'*'`)                              |
| `pre_pin` projection                              | `account_count`                           | `count($customer->accounts)`                                                                                                                                                                                                                                                    |
| `pre_pin` / `deposit_only` / `kiosk`              | `allowed_transactions`                    | `[]` on `pre_pin`; `['deposit']` on `deposit_only` (withdrawal forbidden); `['deposit', 'withdrawal']` on post PIN `kiosk`                                                                                                                                                      |
| `lookup-account` (`deposit_only`/`kiosk`/`staff`) | `matched_norek`                           | Trimmed `account_number` confirmed via strict string match (`===`) in `$customer->accounts` (throws `MasterDataNotFoundException` `404` if absent)                                                                                                                              |
| `staff` lookup audit                              | `activity_logs` row fields                | `actor_user_id`, `actor_role_id`, `target_type='customer'`, `target_id=$customer->cif`, `$request->ip()`, `Str::limit((string) $request->userAgent(), 512, '')`, `AssignRequestId::resolve($request)`                                                                           |
| Lookup error responses                            | Indonesian `message` and `error.code`     | Fixed Indonesian `ApiErrorCode` defaults (`403 Forbidden`, `404 NotFound`, `422 ValidationError`, `502 BadGateway`, `504 GatewayTimeout`) from `HttpException` empty message `''` via `ApiExceptionRenderer`                                                                    |

**Key invariants**:

- The Vue frontend never communicates directly with the bank master server or reads bank API credentials; all requests travel via `apiClient.ts` to `routes/web.php` `/bff/master-data/*`.
- Customer identifiers (`cif`, `norek`, `kdunit`) and decimal balances (`saldo`) stay strings end to end so leading zeros and fixed decimals never corrupt.
- `balasan` account fields (`nama_cif`, `nama_rek`, `nama_rekening`) remain intact on normalized `MasterDataAccount` DTOs and post PIN `kiosk`/`staff` payloads.
- Responses are never cached in Laravel Cache, Redis, session, or database tables (`Cache-Control: no-store, private` from spec `0003` blocks intermediary caching).
- Balances (`saldo`) and unmasked customer PII (`nama_*`, `tanggal_buka`, `cif` on account lookup, sibling accounts) are NEVER returned in `pre_pin` or `deposit_only`: `lobby_device` only sees `saldo` and withdrawal access inside the post PIN `'kiosk'` projection rendered server side after Feature 10 validates the customer's 6 digit PIN, whereas PIN less `lookup-account` only permits `'deposit'` (`allowed_transactions: ['deposit']`) and blocks withdrawal.
- Non production `mock_fail_triggers` are forced off whenever `app()->isProduction()` is `true`.

**Security model**:

- Both `/bff/master-data/lookup-cif` and `/bff/master-data/lookup-account` require authenticated sessions (`['auth', 'throttle:60,1']`, CSRF validated via `web` middleware).
- Calling controllers validate request inputs first (`422` on malformed CIF/account number or unknown `projection`), then authorize `$request->user()?->role?->code` via `MasterDataLookupService` before querying or returning payloads:
    - `lobby_device` is locked to `'pre_pin'` on `/bff/master-data/lookup-cif` and `'deposit_only'` on `/bff/master-data/lookup-account`, failing closed with `403 FORBIDDEN` if attempting to request `'kiosk'` or `'staff'` directly over HTTP before passing the Feature 10 PIN gate.
    - Post PIN `'kiosk'` payloads (containing `saldo` and both `'deposit'` and `'withdrawal'`) are produced only server side via `MasterDataLookupService::projectCustomer()` after Feature 10 confirms the 6 digit PIN gate passed.
    - `super_admin` may inspect `staff` (default), `pre_pin`, `deposit_only`, and `kiosk`; Admin lookup controllers return a fixed successful `data: null` response without contacting the bank, and direct Admin calls to `MasterDataLookupService` receive `403 FORBIDDEN`; users with missing or unknown roles receive `403 FORBIDDEN`. (Feature 6 later layers route level RBAC and active user middleware across all `/bff/*` groups.)
- Domain exceptions extend `HttpException` with empty message `''` so `ApiExceptionRenderer` always returns fixed Indonesian defaults without leaking upstream error text.
- Every successful Super Admin `staff` balance lookup writes an immutable `activity_logs` record (`actor_user_id`, `actor_role_id`, `target_type`, `target_id`, IP, truncated `512` char user agent, and `request_id` in `metadata`) without persisting balance figures or PII names in log metadata. Admin lookup requests create no audit row because no bank data is read or returned.

**Configuration required**:

- `MASTER_DATA_DRIVER`: active client driver (`'mock'` default in local/testing, `'http'` for live bank gateway).
- `MASTER_DATA_MOCK_FAIL_TRIGGERS`: boolean enabling deterministic mock timeout (`'999504'`) and gateway failure (`'999502'`) identifiers outside production (`false` forced when `APP_ENV=production`).
- `MASTER_DATA_HTTP_BASE_URL`: base URL of the private bank master API over internal LAN.
- `MASTER_DATA_HTTP_CIF_PATH`: relative endpoint path for CIF lookup (default `'/customers/lookup'`).
- `MASTER_DATA_HTTP_ACCOUNT_PATH`: relative endpoint path for account number lookup (default `'/accounts/lookup'`).
- `MASTER_DATA_HTTP_CIF_KEY`: JSON request field name for CIF lookup (default `'cif'`).
- `MASTER_DATA_HTTP_ACCOUNT_KEY`: JSON request field name for account number lookup (default `'account_number'`).
- `MASTER_DATA_HTTP_AUTH_HEADER`: HTTP header carrying the bank API secret (default `'Authorization'`).
- `MASTER_DATA_HTTP_AUTH_SCHEME`: optional scheme prefix such as `'Bearer'` (empty for raw token headers).
- `MASTER_DATA_HTTP_AUTH_TOKEN`: optional bank API credential secret; omit auth header when empty (never logged or serialized).
- `MASTER_DATA_HTTP_TIMEOUT`: total HTTP timeout per attempt in seconds (default `8`).
- `MASTER_DATA_HTTP_CONNECT_TIMEOUT`: TCP connect timeout in seconds (default `3`).
- `MASTER_DATA_HTTP_RETRY_TIMES`: retry count on `ConnectionException` or `5xx` `RequestException` failures only, never `4xx` (default `1`).
- `MASTER_DATA_HTTP_RETRY_SLEEP_MS`: retry backoff delay in milliseconds (default `150`).
- `MASTER_DATA_HTTP_VERIFY_TLS`: TLS certificate verification toggle (default `true`).

**Critical test scenarios**:

- Happy path CIF and multi account lookup (`mock` and `Http::fake()`): `MasterDataClientInterface::findByCif('000655')` and staff `POST /bff/master-data/lookup-cif` return `200`, `Cache-Control: no-store, private`, all 3 accounts (`"T"` Tabungan and `"D"` Deposito), intact `nama_cif`/`nama_rek`/`nama_rekening`, leading zeros preserved, verifies **AC-1**, **AC-2**, **AC-3**, **AC-5**.
- PIN less account number lookup (`deposit_only`) vs post PIN `kiosk` projection: `lobby_device` calling `POST /bff/master-data/lookup-account` returns `'deposit_only'` with `allowed_transactions: ['deposit']`, matched account info + `masked_name`, zero `saldo`, zero `cif`, and zero sibling accounts; `lobby_device` calling `lookup-cif` returns `'pre_pin'` (`allowed_transactions: []`, zero `saldo`/`norek`) and gets `403 FORBIDDEN` when attempting to request `'kiosk'` or `'staff'` directly over HTTP; server side `projectCustomer($customer, MasterDataProjection::Kiosk)` (post PIN gate) unlocks `saldo` and `allowed_transactions: ['deposit', 'withdrawal']`; Super Admin calling `'staff'` receives `saldo` and writes one `activity_logs` row, Admin lookup requests receive the fixed success envelope with `data: null` and make no bank call or audit row, and roleless users get `403`; verifies **AC-5**, **AC-6**.
- Upstream failure & timeout mapping: empty `balasan` or status `'001'` -> `404 NOT_FOUND`; simulated or faked timeout -> `504 GATEWAY_TIMEOUT`; malformed JSON, missing `base_url`, or unexpected upstream `500`/status `'999'` -> `502 BAD_GATEWAY`; validation errors -> `422 VALIDATION_ERROR`, verifies **AC-2**, **AC-3**, **AC-4**.
- OpenAPI & generated frontend contract: `pnpm run api:check`, `vue-tsc --noEmit`, `pnpm test`, `composer ci:check`, and Pest schema parity tests pass cleanly, verifies **AC-7**.

## Build plan

Following **Tracer Bullet**, stand up configuration, contract interfaces, DTOs, exceptions, `mock` and `http` drivers, role/PIN gate projection services, `/bff/master-data/*` endpoints, OpenAPI types, and full Pest conformance tests end to end in vertical order:

1. Extend `config/bpr.php`, `.env.example`, and `.env.docker.example` with `bpr.master_data.*` settings, and create `App\Enums\MasterDataProjection` (`PrePin`, `DepositOnly`, `Kiosk`, `Staff`), `App\Services\MasterData\Data\MasterDataAccount`, `App\Services\MasterData\Data\MasterDataCustomer`, `HttpException` subclasses (`MasterDataNotFoundException` `404`, `MasterDataTimeoutException` `504`, `MasterDataUpstreamException` `502` using empty message `''`), and `App\Services\MasterData\Contracts\MasterDataClientInterface`, satisfies **AC-1**, **AC-4**.
2. Implement `App\Services\MasterData\Support\CustomerNameMasker`, `App\Services\MasterData\Support\MasterDataPayloadNormalizer` (validating upstream HTTP -> JSON/structure -> `status.code` -> non empty `balasan` in order, coercing nulls, keeping numeric `saldo` strings, Indonesian `produk_label` mapping, and intact raw names), and `App\Services\MasterData\MockMasterDataClient` (`'000101'`/`'1001000101'`, `'000655'`/`'1000655001'`..`'1000655003'`, missing customer, and `'999504'`/`'999502'` runtime triggers), satisfies **AC-2**, **AC-3**, **AC-4**.
3. Implement `App\Services\MasterData\HttpMasterDataClient` using Laravel `Http` facade (`{ cif }` / `{ account_number }` POST requests, `8`s timeout, `1` retry scoped to `ConnectionException`/5xx, timeout `ConnectionException` classified as `504` vs other connect failures `502`, zero caching), bind `MasterDataClientInterface` lazily via `$this->app->bind(...)` in `AppServiceProvider`, and build `App\Services\MasterData\MasterDataLookupService` enforcing the Admin lookup denial, Super Admin bank data access, per endpoint `lobby_device` ceilings (`pre_pin` on `lookup-cif`, `deposit_only` on `lookup-account`, `403` on direct `kiosk`/`staff`), post PIN `kiosk` projection helper, strict `matched_norek` check, and `ActivityLog` writes (`actor_user_id`, `actor_role_id`, truncated `user_agent`), satisfies **AC-1**, **AC-3**, **AC-4**, **AC-5**, **AC-6**.
4. Add `LookupCifRequest`, `LookupAccountRequest` (with `prepareForValidation()` trim + `nullable` enum validation), `App\Http\Controllers\Bff\LookupCustomerByCifController`, and `App\Http\Controllers\Bff\LookupCustomerByAccountController`, register `POST /bff/master-data/lookup-cif` and `POST /bff/master-data/lookup-account` under `['auth', 'throttle:60,1']` in `routes/web.php`, and regenerate Wayfinder helpers, satisfies **AC-5**, **AC-6**, **AC-7**.
5. Update `openapi/openapi.yaml` (`MasterDataLookupData` `oneOf` union across `MasterDataPrePinData`, `MasterDataDepositOnlyData`, and `MasterDataFullData` plus `LookupCifRequest`/`LookupAccountRequest`) and export matching TypeScript types in `resources/js/types/api.ts` (`MasterDataProjection`, `MasterDataTransactionType`, `LookupCifRequest`, `LookupAccountRequest`, `MasterDataPrePinData`, `MasterDataDepositOnlyData`, `MasterDataAccountData`, `MasterDataFullData`, `MasterDataLookupData`), regenerate `resources/js/types/open-api.d.ts` via `pnpm run api:types`, and verify `pnpm run api:check`, `pnpm run check`, and `pnpm run types:check`, satisfies **AC-7**.
6. Add comprehensive Pest feature tests covering `MockMasterDataClient` fixtures, `HttpMasterDataClient` via `Http::fake()` (request shape without `diterima`, retries, `404`/`502`/`504` errors, intact raw names), `pre_pin` vs `deposit_only` (`allowed_transactions: ['deposit']`, zero `saldo`/`cif`/sibling accounts) vs post PIN `kiosk` (`['deposit', 'withdrawal']` + `saldo`) vs `staff`, `403` ceiling blocking `lobby_device` from bypassing PIN on HTTP, `activity_logs` audit assertions, and `openapi/openapi.yaml` parity, and verify `composer ci:check` passes cleanly, satisfies **AC-1**, **AC-2**, **AC-3**, **AC-4**, **AC-5**, **AC-6**, **AC-7**.

## Consequences

**Positive**:

- Protects customer balances and secret details completely before PIN verification on CIF lookup, while still giving PIN less account number users a frictionless deposit only path without exposing balances or allowing withdrawals.
- Cuts cleanly from development mocks (`MASTER_DATA_DRIVER=mock`) to the bank's private internal HTTP server (`MASTER_DATA_DRIVER=http`) via `.env` without modifying controllers, Vue components, or OpenAPI contracts.
- Audits every Super Admin balance lookup in `activity_logs`, returns no bank data to Admin lookup requests, and keeps raw bank account fields (`nama_cif`, `nama_rek`, `nama_rekening`, `produk`, decimal string `saldo`) intact for downstream QR sheet, PIN gate, and thermal slip features (Features 8, 10, 11, 12, and 13).

**Negative / tradeoffs**:

- Unverified `lookup-account` omits unmasked `nama_rekening` and `cif` in `deposit_only` browser payloads (`masked_name` only), so Feature 11's deposit slip submission endpoint must resolve the full recipient name server side via `MasterDataClientInterface` when printing the thermal receipt.
- Sending uncached live HTTP requests on every lookup prioritizes real time balance freshness and zero PII persistence over latency reduction if the upstream bank gateway slows down.

**Neutral**:

- Feature 6 (`RBAC, closed auth & session security`) will later enforce shared route level role middleware and `is_active` checks cleanly on top of `/bff/master-data/*`.
- Feature 10 (`Kiosk QR scan, account entry & PIN gate`) owns verifying the 6 digit PIN and calling `MasterDataLookupService::projectCustomer($customer, MasterDataProjection::Kiosk)` server side to unlock `saldo` and `['deposit', 'withdrawal']`; Feature 11 (`Deposit & withdrawal slip & thermal print`) enforces server side that PIN less account lookups can submit deposit slips only.

## Follow-up

- [ ] Layer Feature 6 route level RBAC and `is_active` user middleware onto `/bff/master-data/*` once spec 0005 (`RBAC, closed auth & session security`) is built.
- [ ] In Feature 10 (`Kiosk QR scan, account entry & PIN gate`), unlock `MasterDataProjection::Kiosk` server side only after 6 digit PIN verification passes, and in Feature 11 (`Deposit & withdrawal slip & thermal print`), enforce deposit only submission (rejecting withdrawals) when a kiosk session started from PIN less account number lookup.
- [ ] Confirm final live bank endpoint paths (`MASTER_DATA_HTTP_CIF_PATH`, `MASTER_DATA_HTTP_ACCOUNT_PATH`), request body keys, auth scheme/token, and TLS CA configuration prior to live cutover.
