# Review, master data bridge, 2026-12-06

**Reviewed by**: independent reviewer subagent (fresh model), reconciled in session
**Scope**: spec 0004 foundations 5 — services, DTOs, enum, requests, controllers, routes, config, OpenAPI/types/Wayfinder, tests and scope docs
**Verdict**: Approved _(re-verified 2026-12-06 after fixes)_

## Summary

This slice implements the swappable `MasterDataClientInterface` (`mock` / `http`), immutable customer/account DTOs, four server-side projections, both `/bff/master-data/*` POST endpoints with validation and role ceilings, Indonesian error envelopes, `activity_logs` balance-view auditing, OpenAPI 3.1 schemas, generated TypeScript types and Wayfinder helpers, and a broad Pest suite. DTO integrity, leading-zero and raw-name preservation, projection field stripping, error mapping, retry/caching behavior, and contract parity are well engineered.

The independent review found two security-relevant gaps: staff could inspect full balances through the `kiosk` projection without any audit row, and the production Docker environment template defaulted to the fabricated `mock` driver. Both were fixed and re-verified. The remaining findings are non-blocking hardening items documented below.

## Major

### 🟠 Balance-view audit bypass via explicit `kiosk` projection, `app/Services/MasterData/MasterDataLookupService.php:49-51,85-87,110-113`

**Problem**: `super_admin` / `admin` may request any projection, but auditing fired only when the resolved projection was exactly `Staff`. Requesting `projection=kiosk` returned identical full `saldo` / PII payloads plus `['deposit', 'withdrawal']` with **no** `activity_logs` row, and the old test asserted that as intended behavior. `MasterDataProjection::exposesBalances()` existed but was unused in production code.

**Why it matters**: The spec's privacy model requires every staff balance view to be audited. A one-field request could silently bypass the only durable evidence of who viewed a customer's balance.

**Resolution**: Auditing now fires whenever `$projection->exposesBalances()` is true, so both `staff` and `kiosk` balance views produce `master_data.balance_viewed` rows. `metadata.projection` records the actual projection (`staff` or `kiosk`), and audit metadata still excludes `saldo` and customer names. Server-side post-PIN `projectCustomer()` calls in Feature 10 remain outside HTTP lookup auditing. Tests were updated to assert the `kiosk` audit and its PII-free metadata.

### 🟠 Production Docker example defaulted to the mock driver, `.env.docker.example:2,62-63`

**Problem**: The template declares `APP_ENV=production` while setting `MASTER_DATA_DRIVER=mock`. An out-of-the-box production stack would serve fabricated customers and balances, allowing deposits against non-existent accounts.

**Why it matters**: Spec 0004 intends `mock` for local/testing and `http` for the live bank gateway; a production template using fixtures is a cutover hazard.

**Resolution**: The template now sets `MASTER_DATA_DRIVER=http` with an explicit warning against switching to `mock` in production, and a Pest test asserts the production example never declares the mock driver. Separately, `HttpMasterDataClient` now rejects plain `http://` base URLs whenever `app()->isProduction()`, with a regression test.

## Minor

- **Plaintext upstream credentials (fixed)**: `HttpMasterDataClient` previously accepted `http://` base URLs while sending the auth token. Production now requires HTTPS; local/testing behavior is unchanged.
- **verify.md drift (fixed)**: recorded 36 tests / 401 assertions versus the grown suite. Updated to 41 tests / 495 assertions for the documented command, and `composer ci:check` to 151 tests / 1255 assertions.
- **Spec status drift (fixed)**: `docs/specs/0004-master-data-bff-bridge/index.md` still said `Status: Proposed` while the scope had verified/tested boxes ticked; now `Accepted`, matching specs 0001–0003.
- **Nullable `saldo` (fixed)**: `MasterDataAccount::$saldo` was `?string` while OpenAPI and the spec require a decimal string. Tightened to `string`; all producers already returned strings.
- **Additional properties (accepted)**: `openapi.yaml` declares `additionalProperties: false` for both request schemas while FormRequests ignore unknown keys. Not exploitable and not required by AC-1..AC-7; revisit if strict rejection becomes a contract requirement.
- **Custom bank CA (accepted follow-up)**: `.env.docker.example` mentions `BANK_API_CA_CERT` but the client only exposes a `verify_tls` boolean. Spec 0004 `Follow-up` already defers final CA/TLS cutover configuration.
- **Timeout classification (accepted risk)**: `isTimeoutException()` matches cURL/Guzzle message text; a message or locale change could reclassify a `504` as `502`. Current tests pin the installed behavior; code-based classification is a future hardening.
- **`deposit_only` on CIF lookup (accepted nit)**: admin-requested `deposit_only` without a matched `norek` falls back to the first account. Low impact and staff-only, but the returned `matched_norek` is not verified against a requested account number.
- **Audit `target_id` truncation (accepted nit)**: `Str::limit(..., 100)` on a CIF validated to at most 32 characters is harmless.
- **OpenAPI projection enum (accepted nit)**: `MasterDataProjection` is defined once but inlined into both request schemas; generated types remain in sync via `api:check`.

## Nits

- Coverage still omits asserting `verify_tls=false` at the Guzzle option level, an explicit no-cache probe beyond the two different balances returned in sequence, `kiosk` + `matched_norek` over HTTP, and array-typed `projection` / `cif` inputs.
- `MasterDataProjection::exposesBalances()` is now used in the audit gate and unit tests.

## Strengths

- Immutable `final readonly` DTOs preserve leading zeros, `kdunit`, `produk`, `norek`, `cif`, `tanggal_buka`, decimal `saldo`, and raw `nama_cif` / `nama_rek` / `nama_rekening`; `produk_label` maps `T` → `Tabungan`, `D` → `Deposito`, with raw-code fallback.
- `pre_pin` and `deposit_only` are stripped server-side of balances, unmasked names, sibling accounts, CIF (on account lookup), and withdrawal capability; `CustomerNameMasker` masks per word with the `Nasabah` fallback.
- Empty-message `HttpException` subclasses plus spec 0003's renderer emit fixed Indonesian `404` / `502` / `504` envelopes, with tests asserting no host or token leakage.
- Lazy `$this->app->bind(...)` honors configuration per resolution and fails loudly on unsupported drivers; HTTP retries are scoped to `ConnectionException` / `5xx` and there is zero response caching or PII persistence.
- Role ceilings fail closed before upstream queries, strict `norek` matching blocks near-matches, `throttle:60,1` is enforced and tested, and the frontend has no bank API configuration or upstream references.

## Test coverage

**Commands observed after fixes**: `composer ci:check` — `vp check` (100 formatted / 65 linted), `api:check`, `vue-tsc --noEmit`, Vitest (10 passed), Pint (passed), PHPStan (0 errors), Pest (151 tests / 1255 assertions). Master-data-specific suite: 41 tests / 495 assertions.

Covered: all AC-1..AC-7 paths including lazy driver binding, mock fixtures and non-production failure triggers, HTTP request shape/auth/retry/error mapping, all four projections, role ceilings, strict account matching, throttle, audit rows (including `kiosk`) without PII or balances, OpenAPI schema parity, Wayfinder helper presence, and a frontend no-upstream-reference scan. Non-blocking gaps are the minor hardening items listed above.
