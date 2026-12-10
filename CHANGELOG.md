# Changelog

All notable changes to this project will be documented in this file.

## [0.6.0] - 2026-12-10

### Added

- Single QR generation for Admin and Super Admin users: entering a CIF creates or reuses its stable 12-character token and previews a QR payload without calling the bank master API or exposing CIF data in the QR.
- In-memory A4 PDF QR sheets with authenticated download and audit records for token creation and successful downloads.

## [0.5.0] - 2026-12-09

### Added

- BPR Agra Dhana Tailwind CSS v4 token map in `resources/css/app.css`: brand red `#c8000a`, brand red dark `#9e0008`, brand gold `#e6b800`, brand orange `#ff8a00`, semantic status and sidebar tokens, `bg-brand-gradient`, and the `Inter` / `Montserrat` / `Archivo Black` font families.
- Offline font assets in `resources/fonts/`: WOFF2 files for Inter 400 to 700, Montserrat 700 and 800, Archivo Black 400, plus OFL license files and one `@font-face` rule per file.
- `resources/js/layouts/KioskLayout.vue` as the single kiosk shell with device identity, temporary `Keluar` logout, 56px actions, footer, and inert `#status` region; `layoutResolver.ts` maps `kiosk/*` to it and `ReceiptGenerator.vue` renders content only.
- `resources/js/lib/formatters.ts` with `formatRupiah`, `formatDateId`, and `formatTimeWib`, including strict Jakarta calendar validation that rejects impossible dates.
- `lang/id/auth.php`, `lang/id/validation.php`, `lang/id/passwords.php`, `lang/id/messages.php`, and `lang/id.json`, plus Indonesian flash messages for profile and password updates.
- Indonesian `Beranda` dashboard with readiness copy, role and account status, and service highlights; read only `Tema Terang` policy page at `/settings/appearance`.
- `tests/Feature/DesignSystemFoundationTest.php`, `resources/js/lib/formatters.test.ts`, and `resources/js/composables/useAppearance.test.ts` covering tokens, light lock, branding, shell isolation, formatters, and Indonesian copy.

### Changed

- The application is light only: `HandleAppearance` shares `light`, `useAppearance.ts` always resolves `light`, `app.blade.php` renders `lang="id"` with `color-scheme: light`, and every `dark:` utility, `@custom-variant dark`, and `.dark` token block is removed.
- `app.blade.php` drops the `@fonts` directive and `vite.config.ts` drops the Bunny Fonts plugin. `config/app.php` defaults to `BPR Agra Dhana` and `id`, and both env examples keep `APP_NAME`, `VITE_APP_NAME`, and `APP_LOCALE=id`.
- `AppLogoIcon` renders the inline AD monogram and `AppLogo` renders the fixed wordmark; `app.ts` uses `BPR Agra Dhana` as the title fallback and `#C8000A` for the Inertia progress bar.
- Sidebar navigation is limited to `Beranda` and `Pengaturan`; settings navigation is limited to `Profil` and `Keamanan`; `NavFooter`, `AppHeader`, `AppHeaderLayout`, and `AppearanceTabs` are removed.
- Shared auth, settings, and form components use formal Indonesian copy and Indonesian `aria-label` values; the password toggle is at least 44px and has no negative tab index.
- Back office controls use `min-h-11 min-w-11`, kiosk actions use `min-h-14 min-w-14`, and focus is a 2px `#ff8a00` indicator with a 2px offset that survives `prefers-reduced-motion`.
- Input errors use `text-danger`, and dialog, sheet, and breadcrumb close or link targets meet the 44px minimum.
- Profile, password, and forced password flash strings now resolve through `lang/id/messages.php` instead of hardcoded controller strings.

### Fixed

- `formatDateId` and `formatTimeWib` now reject impossible calendar dates (`2026-02-30`, `2027-02-29`, month 13, day 32) instead of letting JavaScript normalize them into another date.
- Restored the customer PIN migration opening after an accidental `#region` marker and indentation change, so migrations print clean output again.
- Replaced English screen reader text in the mobile sidebar and dialog scroll content with Indonesian.
- Gave the dialog and sheet close controls and breadcrumb links full 44px hit areas.
- Removed positive `tabindex` values from `Login.vue` so keyboard order follows the form.
- Removed the unused `STITCH_API_KEY` placeholder and restored the trailing newline in `.env.example`.
- Extended the Pest and Vitest suites for invalid calendar dates, migration output, Indonesian labels, and target sizes.

### Security

- No route, middleware, role, BFF endpoint, or projection changes. Role isolation and the closed authentication surface stay as shipped in v0.4.0.
- Offline fonts remove every external font request, so the LAN interface no longer depends on an internet font server.
- The unused `STITCH_API_KEY` placeholder is removed from the environment template so operators are not invited to provision a secret that nothing consumes.

### Upgrade notes

- No new database migrations. The customer PIN migration change restores its opening line only; the schema is unchanged.
- Set `APP_NAME=BPR Agra Dhana`, `VITE_APP_NAME=BPR Agra Dhana`, and `APP_LOCALE=id` in existing environment files, then run `php artisan optimize:clear`.
- Rebuild frontend assets with `pnpm run build` because the app name, locale, fonts, and tokens are compiled at build time.
- Confirm `public/build` has no `fonts.bunny.net` reference and the interface renders with the network disconnected.
- Run `composer ci:check` and `pnpm run check` before deploying. The suite currently reports 208 Pest tests with 3789 assertions and 43 Vitest tests.
- No new npm or Composer packages are required.

## [0.4.0] - 2026-12-08

### Added

- Closed authentication and role based access control for `super_admin`, `admin`, and `lobby_device` accounts, with `active`, `password.changed`, and `role` middleware on every protected page, Fortify security endpoint, and `/bff/*` route.
- Forced password change flow at `/password/force-change` for temporary or reset passwords, including current password reuse rejection, session regeneration, and Indonesian copy.
- Role aware login, home, and guest redirects (`/dashboard`, `/receipt-generator`, `/password/force-change`) with same host intended URL handling.
- Minimal `/receipt-generator` lobby device shell isolated from the back office `AppLayout`.
- Authentication audit events in `activity_logs`: `auth.login`, `auth.login_failed`, `auth.logout`, `auth.session_revoked_inactive`, `auth.password_forced_change`, and `auth.password_changed`, with proxy resolved client IPs and no secret values.
- Maintainer guidance in `guidance.md` and user facing release notes in `docs/releases/v0.4.0.md`.

### Changed

- Public registration, self service password reset, email verification, passkeys, and profile self deletion are disabled. Closed endpoints return `404`, `DELETE /settings/profile` returns `405`, and profile email is immutable in this slice.
- Session lifetime defaults to 540 minutes (9 hours), aligned across `config/session.php`, `.env.example`, and `.env.docker.example`.
- Fortify login rejects inactive, soft deleted, roleless, and invalid stored role code accounts. Already authenticated users with invalid state are logged out on their next request.
- Authenticated users visiting `/login` are redirected by role.
- `GET /` redirects guests to `/login` and authenticated users to their role home.
- BFF master data routes now sit behind the full `auth`, `active`, `password.changed`, role, and `throttle:60,1` stack.

### Fixed

- Invalid stored role codes no longer throw a `ValueError`; they are treated as an invalid role and denied or revoked.
- Intended URLs are honored only when they stay on the same host and inside the role's allowed paths.
- Verification documents and formatting checks now reflect actual results, and `.agents/**` is excluded from Vite Plus checks.
- Master data BFF middleware tests assert the full guard stack.
- Kiosk layout isolation and closed auth copy are covered by frontend tests.

### Security

- Deactivated, soft deleted, roleless, or invalid role sessions are revoked immediately (`302 /login` on web, `401 UNAUTHENTICATED` on BFF).
- Forced password change blocks all protected pages, Fortify security endpoints, and BFF routes until a different valid password is set.
- Login, failed login, logout, session revocation, and password changes are audited with proxy resolved IPs; plaintext passwords and secrets are never logged.
- Staff and kiosk routes are isolated by role, and lobby kiosk pages never mount the back office sidebar.
- Profile email changes are ignored; `email_verified_at` is never reset.

### Upgrade notes

- No new database migrations. All required columns exist from v0.2.0. If your database still has the starter kit `passkeys` table, it is no longer used and can be dropped manually after a backup.
- Set `SESSION_LIFETIME=540` in existing `.env` files if it is missing or different.
- Clear cached configuration after changing auth or session settings with `php artisan optimize:clear`.
- Rebuild frontend assets with `pnpm run build` before running the full Pest suite on a clean checkout because Inertia page tests need `public/build/manifest.json`.
- Run `composer ci:check` and `pnpm run check`; the current suite reports 183 Pest tests with 1466 assertions and 22 Vitest tests.
- Existing users who relied on self service password reset must have a Super Admin reset their password and set `must_change_password = true` until Feature 15 ships admin CRUD.
- Passkeys and public email verification are no longer available; existing passkey credentials cannot be used.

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
