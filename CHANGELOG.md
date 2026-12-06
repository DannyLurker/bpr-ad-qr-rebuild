# Changelog

All notable changes to this project will be documented in this file.

## [0.3.0] - 2026-12-06

### Added

- Swappable master data bridge (`MasterDataClientInterface`) with a deterministic `mock` driver for local/testing and a live `http` driver for the bank's private API, bound lazily from `config('bpr.master_data.driver')` with a loud failure for unsupported drivers.
- Immutable `MasterDataCustomer` / `MasterDataAccount` DTOs, `MasterDataProjection` (`pre_pin`, `deposit_only`, `kiosk`, `staff`), `CustomerNameMasker`, and `MasterDataPayloadNormalizer` preserving leading-zero identifiers, raw names, and decimal-string balances.
- Authenticated `POST /bff/master-data/lookup-cif` and `POST /bff/master-data/lookup-account` endpoints with input trimming, projection validation, role ceilings, `throttle:60,1`, and fixed Indonesian error envelopes.
- Server-side projection filtering that strips balances, unmasked names, sibling accounts, and withdrawal access from `pre_pin` and `deposit_only`, with strict account-number matching on `lookup-account`.
- `activity_logs` auditing (`master_data.balance_viewed`) for every successful balance-exposing (`staff` or `kiosk`) lookup, recording the actual projection, lookup type, account count, request ID, and optional matched account without balances or customer names.
- OpenAPI 3.1 schemas and response union (`MasterDataLookupData`), generated TypeScript definitions, exported types in `resources/js/types/api.ts`, and Wayfinder helpers for both endpoints.
- Master data bridge operations guide (`docs/guides/master-data-bridge.md`), independent review record, and accepted spec 0004.

### Changed

- The production Docker environment template now defaults to `MASTER_DATA_DRIVER=http` with a warning against using fabricated mock data in production.
- `HttpMasterDataClient` rejects non-HTTPS base URLs when `app()->isProduction()` is true.
- `MasterDataAccount::$saldo` is now a non-nullable decimal string, matching the OpenAPI contract and spec invariants.
- Spec 0004 status moved from `Proposed` to `Accepted`; verification counts now reflect the current suite.

### Fixed

- Closed a balance-view audit bypass where a staff session could request `projection=kiosk` and receive full balances and PII without an `activity_logs` row.
- Removed the production mock-driver default from `.env.docker.example`, preventing fabricated customers and balances from serving a live lobby out of the box.
- Corrected stale master data test counts and the accepted-spec status in the verification documents.

### Security

- Customer balances and unmasked PII are never returned before PIN verification or staff authorization.
- PIN-less account lookups permit deposits only and never expose balances, CIF, account-opening dates, unmasked names, or sibling accounts.
- Lookup responses are never cached or persisted and carry `Cache-Control: no-store, private`; upstream credentials and hostnames never reach the browser or logs.
- Production HTTP lookups require TLS, retries are scoped to connection failures and `5xx` responses, and mock failure triggers are disabled in production.

### Upgrade notes

- No database migrations are required. This release adds no tables and persists no bank customer data.
- Set `MASTER_DATA_DRIVER=http` in production, then configure `MASTER_DATA_HTTP_BASE_URL`, the auth header/scheme/token, and the final CIF/account paths.
- Keep `MASTER_DATA_HTTP_VERIFY_TLS=true`. For a private bank CA, mount it through `BANK_API_CA_CERT` and restart the `app` container so the entrypoint installs it.
- Clear cached configuration after changing master data settings, then smoke test a known CIF and account number through an authenticated session.
- Run `composer ci:check` and `pnpm run check`; the full Pest suite currently reports 151 tests / 1255 assertions.

## [0.2.0] - 2026-12-04

### Added

- Core banking data model across eight tables (`roles`, `users`, `settings`, `lobby_devices`, `lobby_device_sessions`, `customer_pins`, `transaction_logs`, `activity_logs`) with MySQL 8.4 and SQLite parity, foreign keys, unique indexes, and append-only protections.
- PHP backed enums (`RoleCode`, `TerminationReason`, `TransactionType`), typed Eloquent models, factories, and idempotent seeders for roles, baseline settings, and the initial Super Admin.
- `Asia/Jakarta` (`+07:00`) application and database timezone alignment.
- OpenAPI 3.1 contract (`openapi/openapi.yaml`), generated TypeScript definitions (`resources/js/types/open-api.d.ts`), and exported types in `resources/js/types/api.ts`.
- Shared `ApiResponse` trait, `ApiEnvelope`, `ApiExceptionRenderer`, and `AssignRequestId` middleware so BFF JSON responses use one success/error envelope with `X-Request-Id` correlation and `Cache-Control: no-store, private`.
- Typed `apiRequest()` client with CSRF handling, abort/network normalization, and a global unauthorized hook.
- Authenticated `GET /bff/contract-ping` readiness probe returning the application timezone, request ID, and WIB timestamp.
- Core data model and API contract review records.

### Changed

- BFF JSON errors now return stable machine codes with fixed Indonesian messages while leaving Inertia page visits and vendor JSON routes untouched.
- Sensitive responses disable browser and intermediary caching.
- Database seeding is repeatable and refuses to overwrite rotated passwords or changed settings.

### Fixed

- Normalized empty or list-style error details so unexpected validation payloads never break client error messages.
- Improved request cancellation and header handling so aborted network calls report connection issues instead of invalid server responses.
- Discarded malformed request tracking headers and replaced them with newly generated identifiers.
- Fixed Pint formatting failures and model attribute defaults that returned `null` for non-nullable booleans and counters before refresh.

### Security

- Customer PIN hashes and temporary PIN hashes are hidden from serialization; PIN records store encrypted values only.
- Transaction and activity logs reject updates and deletions at the model and database layers.
- Production seeding requires an initial Super Admin password and enforces stricter password defaults.
- BFF error details omit exception classes, file paths, and traces when debug mode is off.

### Upgrade notes

- Run `php artisan migrate` and `php artisan db:seed` to create the core tables, default roles, baseline settings, and initial Super Admin.
- Configure `SEED_SUPER_ADMIN_*` credentials before seeding in production.
- Run `pnpm run api:types` only when regenerating the OpenAPI TypeScript definitions; generated files are committed.
- Run `composer ci:check` and `pnpm run check` before deploying.

## [0.1.0] - 2026-12-03

### Added

- Multi-stage Docker runtime (`Dockerfile`) with `composer`, `assets` (`pnpm@12` + Wayfinder + Vite), `app` (`php:8.4-fpm-alpine` with `su-exec` and `appuser`), and `nginx` (`nginx:alpine`) targets.
- Production and development Docker Compose orchestration (`compose.yaml`, `compose.dev.yaml`) with MySQL 8.4 (`utf8mb4_unicode_ci`, `+07:00`), chained healthchecks, isolated `vite_node_modules` volume, `docker/php/dev-opcache.ini`, and HTTPS Vite HMR proxy (`docker/nginx/dev-vite.conf`).
- Internal LAN TLS provisioning script (`docker/scripts/generate-certs.sh`) creating an offline root CA in `docker/ca/` and X.509 v3 SAN leaf certificates in `docker/certs/` with Windows Git Bash support.
- Nginx TLS 1.2/1.3 reverse-proxy configuration (`docker/nginx/default.conf.template`, `security-headers.conf`, `nginx-entrypoint.sh`) with FastCGI forwarding, header spoofing protection, `Permissions-Policy: camera=(self)`, and no HSTS.
- Laravel `TrustProxies` configuration (`config/trustedproxy.php`, `bootstrap/app.php`), Inertia SSR toggle (`config/inertia.php`), `.env.docker.example`, and automated Pest tests (`tests/Feature/TrustedProxyTest.php`, `tests/Feature/InertiaConfigTest.php`).
- Docker, Nginx & LAN HTTPS operations guide (`docs/guides/docker-nginx-https.md`).
