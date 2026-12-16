# 0004. Master Data BFF Bridge (Rationale)

## Context

> ⚠️ Premise note: This feature enforces role ceilings (`super_admin`, `admin`, `lobby_device`) using `User->role->code` from spec `0002`, while Feature 6 (`RBAC, closed auth & session security`) has no spec yet. Feature 5 enforces explicit controller/service role checks directly now (`403 FORBIDDEN` on unauthorized or roleless users) and assumes Feature 6 will layer shared role and active account middleware over `/bff/*` routes before production launch.

Customer records, deposit and savings accounts, and live balances live on the bank's private internal API (`master-api-output-example.json`) rather than inside the application's MySQL database. Direct calls from Vue browser code would expose private LAN endpoints, API credentials, and sensitive balances before customer PIN verification or staff authorization. At the same time, live access to the bank's API is not yet provisioned during initial slice development, so engineers and automated tests need a deterministic local implementation matching `balasan` (including customers holding multiple `"T"` Tabungan and `"D"` Deposito accounts) while preparing a drop in HTTP driver ready for `.env` cutover.

Compliance and privacy constraints from `scope-plan.md` require hiding balances (`saldo`) and secret customer details until PIN verification passes on CIF lookup (`pre_pin` before PIN, `kiosk` after PIN) or Super Admin authorizes a view (`staff` with `activity_logs` audit). Admin master data lookup requests return a fixed successful envelope with no data and never reach the bank API. Meanwhile, customers looking up by account number (`lookup-account`) proceed without a PIN strictly in `deposit_only` mode (deposit allowed, withdrawal blocked, zero balances or secret customer details leaked). All payloads and failures follow the spec `0003` BFF envelope and Indonesian messaging rules.

## Options considered

### Option 1: Driver interface (`MasterDataClientInterface`) with `mock` and `http` implementations, four server enforced security projections (`pre_pin`, `deposit_only`, `kiosk`, `staff`), and two `POST` BFF endpoints in `routes/web.php`

Bind `MasterDataClientInterface` via `config('bpr.master_data.driver')` to either `MockMasterDataClient` or `HttpMasterDataClient` (sending `{ cif }` or `{ account_number }` JSON requests and preserving `balasan` accounts verbatim), project payloads server side into `'pre_pin'` (unverified CIF lookup), `'deposit_only'` (PIN less account lookup), `'kiosk'` (post PIN server unlocked view), or `'staff'` (Super Admin audited view), and expose `POST /bff/master-data/lookup-cif` and `POST /bff/master-data/lookup-account` in `routes/web.php` + `openapi/openapi.yaml`. Admin requests return a fixed successful envelope with `data: null` before any client call.

**Pros**:

- Exercises the entire Tracer Bullet pipeline (route, FormRequest validation, role ceiling, projection filtering, `activity_logs`, OpenAPI `3.1.0`, and generated TypeScript types) immediately before Features 8, 10, 12, and 13 land.
- Using `POST` JSON bodies keeps CIFs and account numbers out of Nginx access logs and browser URL history.
- Separating `pre_pin`, `deposit_only`, post PIN `kiosk`, and audited `staff` projections makes accidental balance, PII, or withdrawal access structurally impossible before PIN verification or during PIN less account lookups.

**Cons**:

- Introduces two explicit BFF lookup routes alongside future module specific endpoints in Features 8, 10, and 13.
- Uncached live HTTP lookups rely directly on upstream bank server latency.

### Option 2: PHP interface and drivers only (`Mock` + `Http`), deferring all `/bff/*` routes to Features 8, 10, and 13

Implement only `MasterDataClientInterface`, DTOs, and mock/HTTP clients without adding `routes/web.php` endpoints or OpenAPI paths until UI slices consume them.

**Pros**:

- Minimal initial route and OpenAPI surface during Foundation 5.
- Avoids anticipating endpoint URL conventions needed by later UI controllers.

**Cons**:

- Breaks end to end Tracer Bullet verification (`pnpm run api:check`, HTTP integration tests, CSRF + `apiClient.ts` roundtrip) until downstream slices arrive.
- Delays verifying role based field stripping, `404`/`502`/`504` BFF exception envelopes, and `activity_logs` recording across real HTTP boundaries.

### Option 3: `GET` REST lookup endpoints with short TTL customer caching

Expose `GET /bff/master-data/customers/{cif}` and `GET /bff/master-data/accounts/{accountNumber}` backed by Laravel cache entries (for instance `30` seconds TTL).

**Pros**:

- Reduces repeated upstream requests when UI flows inspect the same customer in sequence.
- Conventional REST resource URL ergonomics.

**Cons**:

- Places banking identifiers (`cif` and `norek`) directly into server access logs and browser history.
- Introduces stale balance risk on deposit and withdrawal slips and persists customer PII inside cache storage against strict zero leakage rules.

## Rationale

Option 1 directly satisfies the Tracer Bullet architecture in `AGENTS.md`, `scope.md`, and spec `0003` while upholding bank privacy constraints from day one. Routing both CIF lookups (returning all customer accounts in `balasan`) and account number lookups through `POST` endpoints keeps banking identifiers out of server URL logs, enforces `pre_pin` / `kiosk` / `staff` data minimization on the server rather than trusting Vue filtering, preserves `nama_cif`, `nama_rek`, `nama_rekening`, and decimal string `saldo` cleanly as specified by `master-api-output-example.json`, and makes cutover from mock fixtures to the private bank API a pure `.env` configuration switch.
