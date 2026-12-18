# Scope: BPR QR Scanner & Banking Transaction Slip App

An internal bank lobby application where customers scan encrypted QR codes or type their account number, verify a 6 digit PIN, and print deposit or withdrawal slips on thermal printers while staff manage QR sheets, balances, PIN resets, and kiosk sessions from a secured back office. Built for bank lobby kiosk stations, operational Admin staff, and Super Admin governance accessed over a private LAN cable network.

**Build approach:** Tracer Bullet (vertical slices built end to end through database, BFF routes, OpenAPI contract, Vue interface, and audit logs so each slice works as it lands).
**Workflow:** GA (after `/develop`, run `/check verify`, `/test`, a fresh model `/check review`, then `/document`). The project default level of rigor for banking security and privacy. `/architect` is the recommended first stop for a feature with a real decision, and you can skip anything you already know how to build. Any feature can carry its own tag (such as `· Prototype` or `· Beta`) to do more or less.

**Notes:**

1. Session will last for 9 Hours. From 8 AM to 5 PM
2. use antislop skill for generating UI

_These are recommendations to keep your build orderly, not requirements. Skip anything that does not fit: if you already know how to build a feature, use `/develop` and skip `/architect`. You decide when a feature is `done`._

## At a glance

| #   | Feature                                     | Phase      | Status      |
| --- | ------------------------------------------- | ---------- | ----------- |
| A   | Starter kit & auth base                     | Existing   | existing    |
| 1   | Coding standards & tooling                  | Foundation | done        |
| 2   | Docker & Nginx LAN HTTPS setup              | Foundation | done        |
| 3   | Core data model & migrations                | Foundation | done        |
| 4   | API contract & response envelope            | Foundation | done        |
| 5   | Master data BFF bridge                      | Foundation | done        |
| 6   | RBAC, closed auth & session security        | Foundation | done        |
| 7   | Indonesian UI & kiosk design system         | Foundation | done        |
| 8   | Single QR generator & PDF sheet             | Slice 1    | done        |
| 9   | Lobby device lock, full screen & admin exit | Slice 1    | done        |
| 10  | Kiosk QR scan, account entry & PIN gate     | Slice 1    | done        |
| 11  | Deposit & withdrawal slip & thermal print   | Slice 1    | done        |
| 12  | Bulk QR upload & batch PDF export           | Slice 2    | done        |
| 13  | Customer balance lookup & PIN reset         | Slice 2    | done        |
| 14  | Settings & lobby device session control     | Slice 3    | done        |
| 15  | Admin CRUD & forced password reset          | Slice 3    | done        |
| 16  | Activity & transaction log viewers          | Slice 3    | in-progress |
| 17  | Printer & master API health diagnostics     | Slice 3    | in-progress |

## Existing context

### A. Starter kit & auth base · existing

Laravel, Inertia v3, Vue 3, TypeScript, Fortify auth scaffolding, and `shadcn-vue` UI components already in the repository. code in `app/`, `resources/js/`

## Foundations

### 1. Coding standards & tooling · done

Capture repository conventions in `AGENTS.md`, and verify linting, static analysis, type checking, and tests run clean before building new slices.
**Done when:** `AGENTS.md` reflects real project conventions and Pint, PHPStan, `vue-tsc`, `vp check`, and Pest pass cleanly.

- [x] Capture conventions + tooling: `/audit`

### 2. Docker & Nginx LAN HTTPS setup · done

Package the application, MySQL database, and Nginx reverse proxy in Docker for private LAN cable deployment (never publicly hosted), serving HTTPS for camera QR scanning and forwarding `X-Forwarded-For` and `X-Real-IP` headers cleanly.
**Done when:** the Docker Compose stack boots on the local LAN over HTTPS, Laravel resolves client device IPs accurately behind Nginx, and the container can reach LAN thermal printers.
spec [0001](../specs/0001-docker-nginx-lan-https/index.md) · code in `Dockerfile`, `compose.yaml`, `compose.dev.yaml`, `docker/`, `config/trustedproxy.php`, `bootstrap/app.php`

- [x] Design it (spec): `/architect docker & nginx setup`
- [x] Build it: `/develop docker & nginx setup`
    - [x] Multi stage Dockerfiles for `app` and `nginx`, PHP FPM tuning, and container entrypoint (`AC-1`, `AC-7`, `AC-8`)
    - [x] Laravel `TrustProxies` cached config, SSR env toggle, and `.env.docker.example` setup (`AC-2`, `AC-5`, `AC-7`)
    - [x] Nginx HTTPS TLS 1.2/1.3, FastCGI IP forwarding, security headers, and `compose.yaml` healthcheck stack (`AC-1`, `AC-4`, `AC-5`, `AC-6`, `AC-7`, `AC-8`)
    - [x] OpenSSL CA and SAN cert script plus `compose.dev.yaml` Vite HMR HTTPS override (`AC-2`, `AC-3`)
- [x] Verify it: `/check verify docker & nginx setup`
- [x] Test it: `/test docker & nginx setup`
- [x] Review it (fresh model): `/check review docker & nginx setup`
- [x] Document it: `/document docker & nginx setup`

### 3. Core data model & migrations · done

Translate `database.md` into MySQL migrations, constraints, indexes, models, factories, and seeders covering `users`, `settings`, `lobby_devices`, `lobby_device_sessions`, `customer_pins`, `transaction_logs`, and `activity_logs`.
**Done when:** migrations run cleanly on a fresh database, the single row `settings` constraint and unique locks hold, and seeders provide initial Super Admin and settings defaults.
spec [0002](../specs/0002-core-data-model/index.md) · code in `app/Enums/`, `app/Models/`, `config/bpr.php`, `database/`

- [x] Design it (spec): `/architect core data model`
- [x] Build it: `/develop core data model`
    - [x] Config, PHP backed enums, and portable MySQL and SQLite migrations across all eight tables (`AC-1`, `AC-2`, `AC-3`, `AC-4`, `AC-8`)
    - [x] Typed Eloquent models with hidden hashes, singleton settings, `started_at` hook, and append only guards (`AC-3`, `AC-5`)
    - [x] Factories for all eight models plus `CreateNewUser` and `ProfileUpdateTest` compatibility updates (`AC-6`)
    - [x] Idempotent role, settings, `Super Admin`, and local dev seeders plus full Pest, Pint, and Larastan suite (`AC-1`, `AC-2`, `AC-3`, `AC-4`, `AC-5`, `AC-6`, `AC-7`, `AC-8`)
- [x] Verify it: `/check verify core data model`
- [x] Test it: `/test core data model`
- [x] Review it (fresh model): `/check review core data model`
- [x] Document it: `/document core data model`

### 4. API contract & response envelope · done

Establish the single source OpenAPI 3.x specification, typed frontend request helpers, and shared Laravel `ApiResponse` trait so every `web.php` JSON endpoint returns one consistent success and error shape.
**Done when:** the OpenAPI document validates cleanly, frontend types match backend payloads, and all JSON responses use the `ApiResponse` envelope.
spec [0003](../specs/0003-api-contract-envelope/index.md) · code in `openapi/openapi.yaml`, `resources/js/types/open-api.d.ts`, `resources/js/types/api.ts`, `resources/js/lib/apiClient.ts`, `app/Enums/ApiErrorCode.php`, `app/Http/Concerns/ApiResponse.php`, `app/Http/Middleware/AssignRequestId.php`, `app/Http/Responses/`, `app/Http/Controllers/Bff/`, `bootstrap/app.php`, `routes/web.php`, `tests/Feature/ApiContractEnvelopeTest.php`

- [x] Design it (spec): `/architect api contract`
- [x] Build it: `/develop api contract`
    - [x] OpenAPI 3.1.0 schema, `openapi-typescript` codegen, `vite.config.ts` exclusion, and `api:check` CI check (`AC-1`)
    - [x] `ApiErrorCode`, `AssignRequestId` middleware, `ApiEnvelope`, `ApiResponse` trait, and `ApiExceptionRenderer` scoped to `/bff/*` (`AC-2`, `AC-3`, `AC-4`, `AC-5`)
    - [x] Authenticated `GET /bff/contract-ping` endpoint, Wayfinder types, and `apiClient.ts` typed `fetch` helper (`AC-1`, `AC-6`, `AC-7`)
    - [x] Pest OpenAPI conformance, exception, pagination, and correlation suite plus `composer test`, `vp check`, and `vue-tsc` (`AC-1`, `AC-2`, `AC-3`, `AC-4`, `AC-5`, `AC-6`, `AC-7`)
- [x] Verify it: `/check verify api contract`
- [x] Test it: `/test api contract`
- [x] Review it (fresh model): `/check review api contract`
- [x] Document it: `/document api contract`

### 5. Master data BFF bridge · done

Route all bank customer lookups strictly through Laravel `web.php` behind `MasterDataClientInterface`, supporting CIF and account number lookups across a `mock` driver matching `master-api-output-example.json` and a live `http` driver ready for cutover.
**Done when:** the frontend never contacts the bank server directly, the mock driver covers valid, multi account, account number, and missing customer cases, and role based filtering strips sensitive fields before PIN verification.
spec [0004](../specs/0004-master-data-bff-bridge/index.md) · code in `app/Services/MasterData/`, `app/Enums/MasterDataProjection.php`, `app/Http/Requests/Bff/`, `app/Http/Controllers/Bff/`, `config/bpr.php`, `routes/web.php`, `openapi/openapi.yaml`, `resources/js/types/api.ts`, `resources/js/routes/bff/master-data/`

- [x] Design it (spec): `/architect master data bridge`
- [x] Build it: `/develop master data bridge`
    - [x] Config, contracts, DTOs, `MasterDataProjection` (`pre_pin`, `deposit_only`, `kiosk`, `staff`), `HttpException` classes, `CustomerNameMasker`, and `MasterDataPayloadNormalizer` (`AC-1`, `AC-3`, `AC-4`)
    - [x] `MockMasterDataClient` deterministic fixtures and uncached `HttpMasterDataClient` bound lazily via `AppServiceProvider` (`AC-1`, `AC-2`, `AC-3`, `AC-4`)
    - [x] Role and PIN gate enforced `MasterDataLookupService` with `ActivityLog` auditing plus `POST /bff/master-data/lookup-cif` and `lookup-account` (`AC-5`, `AC-6`, `AC-7`)
    - [x] `openapi/openapi.yaml` schemas, `open-api.d.ts` and `api.ts` types, Wayfinder helpers, and Pest + CI suite (`AC-1`, `AC-2`, `AC-3`, `AC-4`, `AC-5`, `AC-6`, `AC-7`)
- [x] Verify it: `/check verify master data bridge`
- [x] Test it: `/test master data bridge`
- [x] Review it (fresh model): `/check review master data bridge`
- [x] Document it: `/document master data bridge`

### 6. RBAC, closed auth & session security · done

Disable starter kit public signup and email verification, isolate `web.php` routes by role (`super_admin`, `admin`, `lobby_device`), trust Nginx proxy headers for client IPs, and enforce `must_change_password` guards on login.
**Done when:** public registration is unreachable, every route enforces role middleware, forced password change blocks all other pages until updated, and logins record client IP in `activity_logs`.
spec [0005](../specs/0005-rbac-closed-auth/index.md) · code in `app/Http/Middleware/`, `app/Http/Responses/`, `app/Http/Controllers/Auth/`, `app/Listeners/AuthActivityAuditListener.php`, `app/Providers/FortifyServiceProvider.php`, `config/fortify.php`, `config/session.php`, `bootstrap/app.php`, `routes/`, `resources/js/lib/authGuard.ts`, `resources/js/composables/useAuth.ts`, `resources/js/types/auth.ts`, `resources/js/pages/auth/ForcePasswordChange.vue`, `resources/js/pages/kiosk/ReceiptGenerator.vue`

- [x] Design it (spec): `/architect rbac & closed auth`
- [x] Build it: `/develop rbac & closed auth`
    - [x] Closed Fortify auth (`registration`, `resetPasswords`, `emailVerification`, `passkeys`, `profile.destroy` disabled) and `540`-minute session lifetime (`AC-1`, `AC-5`)
    - [x] `EnsureActiveUser`, `EnsurePasswordChanged`, `EnsureUserRole`, `EnsureStaffOnlyFortifyAccess`, role-aware `LoginResponse`, and `AuthActivityAuditListener` (`AC-2`, `AC-3`, `AC-4`, `AC-6`)
    - [x] `ForcePasswordChangeController` (`/password/force-change`), role-isolated `routes/web.php` + `/bff/*` + `/receipt-generator`, and OpenAPI `/bff/contract-ping` `403` sync (`AC-1`, `AC-3`, `AC-4`, `AC-6`, `AC-7`)
    - [x] Inertia `auth.user` + `useAuth` + `authGuard.ts`, `ForcePasswordChange.vue` + minimal `kiosk/ReceiptGenerator.vue`, closed-auth UI cleanup, and Pest/Vitest/CI suite (`AC-1`, `AC-2`, `AC-3`, `AC-4`, `AC-5`, `AC-6`, `AC-7`)
- [x] Verify it: `/check verify rbac & closed auth`
- [x] Test it: `/test rbac & closed auth`
- [x] Review it (fresh model): `/check review rbac & closed auth`
- [x] Document it: `/document rbac & closed auth`

### 7. Indonesian UI & kiosk design system · done

Use `design.md` as the visual source, define Indonesian interface copy rules, establish source owned `shadcn-vue` and `Vue Bits` component conventions, set large touch target ergonomics for lobby kiosks, and build shared layouts for back office and kiosk screens.
**Done when:** `design.md`, offline local fonts, light only tokens, shared back office and kiosk layouts, Indonesian copy, and touch accessibility rules render cleanly across back office and kiosk screens.
spec [0006](../specs/0006-indonesian-ui-kiosk-design/index.md) · code in `resources/css/app.css`, `resources/js/components/AppLogo.vue`, `resources/js/components/AppLogoIcon.vue`, `resources/js/layouts/`, `resources/js/pages/`, `resources/js/lib/formatters.ts`, `lang/id/`

- [x] Design it (spec): `/architect ui foundation`
- [x] Build it: `/develop ui foundation`
    - [x] Offline fonts, Tailwind v4 tokens, light mode lock, configuration, and `design.md` (`AC-1`, `AC-2`)
    - [x] Brand identity, app and auth layouts, sidebar navigation, and Indonesian Dashboard (`AC-3`, `AC-4`)
    - [x] Kiosk shell owns the chrome, ReceiptGenerator renders content only (`AC-3`, `AC-5`)
    - [x] Indonesian copy, framework messages, formatters, and the full CI matrix (`AC-6`, `AC-7`, `AC-8`)
- [x] Verify it: `/check verify ui foundation`
- [x] Test it: `/test ui foundation`
- [x] Review it (fresh model): `/check review ui foundation`
- [x] Document it: `/document ui foundation`

## Slice 1: Core QR to thermal slip thread

### 8. Single QR generator & PDF sheet · done

Let Admin and Super Admin type a single customer CIF, mint or reuse a short random token, preview a QR that encodes `APP_URL/q/CODE` with no plaintext PII, and download it as a formatted A4 PDF. No master data lookup runs, so the QR appears even when the bank API is down.
**Done when:** an Admin can type a CIF and immediately preview a token only QR, repeat the request for a stable reprint, download a clean PDF without leaving files in `public/` or `storage/`, and see both the mint and the download in `activity_logs`.

spec [0007](../specs/0007-single-qr-generator/index.md)

- [x] Design it (spec): `/architect single qr generator`
- [x] Build it: `/develop single qr generator`
    - [x] `token_cifs` migration, `TokenCif` model, and factory (`AC-1`)
    - [x] QR token services and `POST /bff/qr-tokens` with the OpenAPI contract (`AC-3`, `AC-4`, `AC-5`, `AC-10`)
    - [x] `QrGenerator` page, sidebar entry, and the token only preview states (`AC-2`, `AC-9`)
    - [x] DomPDF sheet, role guarded PDF download, and both audit actions (`AC-6`, `AC-7`, `AC-8`)
- [x] Verify it: `/check verify single qr generator`
- [x] Test it: `/test single qr generator`
- [x] Review it (fresh model): `/check review single qr generator`
- [x] Document it: `/document single qr generator`

### 9. Lobby device lock, full screen & admin exit · done

Restrict each Lobby Device account to one active session, enforce browser full screen on `/receipt-generator` with a blocking overlay, disable self logout, and provide a 3 click bottom left Admin Exit Modal.
**Done when:** duplicate Lobby Device logins are rejected, exiting full screen blocks kiosk interaction, and valid Admin credentials on the hidden exit modal terminate the session, log the exit, and return to login.

spec [0009](../specs/0009-lobby-device-lock/index.md) · code in `app/Services/Kiosk/`, `app/Http/Middleware/EnsureLobbyDeviceSession.php`, `app/Http/Controllers/`, `app/Http/Requests/`, `app/Listeners/`, `bootstrap/app.php`, `config/bpr.php`, `routes/web.php`, `openapi/openapi.yaml`, `resources/js/composables/`, `resources/js/components/kiosk/`, `resources/js/layouts/KioskLayout.vue`

- [x] Design it (spec): `/architect lobby device lock`
- [x] Build it: `/develop lobby device lock`
    - [x] Session lifecycle core and request guard: `bpr.kiosk` config, `KioskSessionService`, login gate, `lobby.lock`, forced change rotation (`AC-1`, `AC-2`, `AC-6`, `AC-7`)
    - [x] Admin exit and self logout policy: `POST /kiosk/exit`, credential checker, rate limiter, audit actions, forced change logout exception (`AC-5`, `AC-6`, `AC-7`)
    - [x] Heartbeat contract: `POST /bff/lobby-device/heartbeat`, OpenAPI path, generated types (`AC-3`, `AC-8`)
    - [x] Kiosk shell: full screen gate, ended overlay, exit hotspot and modal, shared kiosk config, temporary `Keluar` button removed (`AC-3`, `AC-4`, `AC-5`, `AC-6`)
    - [x] Verification: Pest and Vitest coverage, source scan update, manual `1024x768` check, full gates (`AC-1` through `AC-8`)
- [x] Verify it: `/check verify lobby device lock`
- [x] Test it: `/test lobby device lock`
- [x] Review it (fresh model): `/check review lobby device lock`
- [x] Document it: `/document lobby device lock`

### 10. Kiosk QR scan, account entry & PIN gate · done

Accept a printed QR (camera scanner, keyboard wedge, or manual URL or code) on `/receipt-generator` and resolve it to a real CIF through `token_cifs`, verify a 6 digit PIN starting from a 6 digit CIF derived `temp_pin` with a forced change, lock the CIF across kiosks after 5 failures, and expose balances only after PIN. A typed account number stays a deposit only path with no PIN and no balance.
**Done when:** scanning a printed QR opens the PIN gate with zero PII leaked beforehand, first time customers must set a new PIN, five failures lock the CIF for 15 minutes on every kiosk, and a typed account number reaches only the deposit placeholder.

spec [0010](../specs/0010-kiosk-entry-pin-gate/index.md) · code in `app/Services/Kiosk/`, `app/Services/MasterData/MasterDataLookupService.php`, `app/Services/MasterData/Support/CustomerNameMasker.php`, `app/Http/Controllers/Bff/KioskController.php`, `app/Http/Controllers/Kiosk/`, `app/Http/Requests/Bff/Kiosk*Request.php`, `routes/web.php`, `openapi/openapi.yaml`, `resources/js/pages/kiosk/ReceiptGenerator.vue`

- [x] Design it (spec): `/architect kiosk entry & pin gate`
- [x] Build it: `/develop kiosk entry & pin gate`
    - [x] PIN domain and baseline: settings 5, IP keyed limiter, `KIOSK_SESSION_EXPIRED`, PIN enums and services, audit logger (`AC-3`, `AC-4`, `AC-5`, `AC-13`, `AC-14`)
    - [x] Entry and session core: QR parser, customer resolvers, session state, entry service, verified projection (`AC-1`, `AC-2`, `AC-3`, `AC-6`, `AC-8`)
    - [x] End to end kiosk thread and contract: BFF routes, controller, `/q/{code}` redirect, page, OpenAPI and generated types (`AC-1`, `AC-4`, `AC-6`, `AC-7`, `AC-9`)
    - [x] First use, lockout, and account path: change flow, lockout, deposit tab, state restore, transaction modal (`AC-2`, `AC-4`, `AC-5`, `AC-7`, `AC-8`, `AC-11`, `AC-12`)
    - [x] Camera and entry polish: scanner, `1024x768` (`AC-10`, `AC-11`)
    - [x] Verification: Pest and Vitest coverage, no secret scans, full gates (`AC-1` through `AC-15`)
- [x] Verify it: `/check verify kiosk entry & pin gate`
- [x] Test it: `/test kiosk entry & pin gate`
- [x] Review it (fresh model): `/check review kiosk entry & pin gate`
- [x] Document it: `/document kiosk entry & pin gate`

### 11. Deposit & withdrawal slip & thermal print · in-progress

Let PIN verified customers choose Deposit (`Slip Setoran`) or Withdrawal (`Slip Penarikan`), validate all Indonesian slip fields and `terbilang` server side, print raw ESC/POS bytes over TCP port 9100 via `ReceiptPrinterInterface`, log `transaction_logs` with `idempotency_key`, and wipe customer state after print or idle timeout.
**Done when:** submitting a valid slip prints once on the thermal printer even on double clicks, records `transaction_logs` and `activity_logs`, handles printer errors clearly for retry, and clears customer data while keeping the kiosk logged in.

spec [0011](../specs/0011-deposit-withdrawal-slip/index.md) · code in `app/Services/Kiosk/Printing/`, `app/Services/Kiosk/`, `app/Http/Controllers/Bff/KioskController.php`, `app/Http/Requests/Bff/`, `app/Models/TransactionLog.php`, `app/Models/LobbyDevice.php`, `routes/web.php`, `openapi/openapi.yaml`, `resources/js/pages/kiosk/ReceiptGenerator.vue`

- [x] Design it (spec): `/architect deposit & withdrawal slip`
- [x] Build it: `/develop deposit & withdrawal slip`
    - [x] Printer interface, Mike42 adapter, address configuration, and device field (`AC-7`, `AC-8`, `AC-10`)
    - [x] BFF preview, bank account projection, validation, contract, and review screen (`AC-1` through `AC-5`, `AC-9`, `AC-11`)
    - [x] Idempotent print, transaction and activity records, and printer outcomes (`AC-2`, `AC-4`, `AC-6` through `AC-8`, `AC-10`, `AC-11`)
    - [x] Retry, session lifecycle, automated coverage, and Epson verification (`AC-1`, `AC-6` through `AC-11`)
- [x] Verify it: `/check verify deposit & withdrawal slip`
- [x] Test it: `/test deposit & withdrawal slip`
- [x] Review it (fresh model): `/check review deposit & withdrawal slip`
- [x] Document it: `/document deposit & withdrawal slip`

## Slice 2: Bulk QR & customer PIN operations

### 12. Bulk QR upload & batch PDF export · done

Let Admin and Super Admin upload a new line separated `.txt` file of CIFs, sanitize and deduplicate entries, display valid versus missing CIFs, and download a combined DomPDF QR sheet securely.
**Done when:** uploading a `.txt` batch validates file limits and each CIF against the BFF, clearly separates valid and failed entries, exports a clean multi QR PDF, and logs the batch action.
spec [0012](../specs/0012-bulk-qr-upload/index.md) · code in `app/Services/Qr/BulkQrLineParser.php`, `app/Http/Requests/Bff/ValidateBulkQrRequest.php`, `app/Http/Controllers/Bff/ValidateBulkQrController.php`, `app/Services/Qr/BulkQrPdfService.php`, `app/Http/Controllers/Bff/DownloadBulkQrPdfController.php`, `resources/views/pdf/qr-sheet-bulk.blade.php`, `resources/js/pages/qr/BulkQrGenerator.vue`, `resources/js/components/QrModeSwitch.vue`, `resources/js/lib/apiClient.ts`

- [x] Design it (spec): `/architect bulk qr upload`
- [x] Build it: `/develop bulk qr upload`
    - [x] Newline `.txt` parser, validation endpoint, OpenAPI contract, and Wayfinder helpers (`AC-2`, `AC-3`, `AC-4`, `AC-7`, `AC-10`)
    - [x] `BulkQrGenerator.vue`, `Satuan`/`Massal` switch, sidebar prefix match, and `apiBlobRequest()` (`AC-1`, `AC-9`)
    - [x] Batch token minting, `3` by `4` A4 DomPDF sheet (`5` by `5` cm QRs), and audit logs (`AC-5`, `AC-6`, `AC-7`, `AC-8`)
    - [x] Pest and Vitest coverage plus `pnpm run build`, `pnpm run check`, and `composer ci:check` (`AC-1` through `AC-10`)
- [x] Verify it: `/check verify bulk qr upload`
- [x] Test it: `/test bulk qr upload`
- [x] Review it (fresh model): `/check review bulk qr upload`
- [x] Document it: `/document bulk qr upload`

### 13. Customer balance lookup & PIN reset · done

Let Super Admin look up read only customer balances via the BFF, while Admin can see only the customer name. Both roles can inspect local PIN status and reset forgotten or locked PINs without staff viewing or entering a PIN.
**Done when:** Super Admin balance lookups show read only account details and log each view in `activity_logs`; Admin lookups return only the CIF and customer name. Both roles can reset a PIN into a forced `temp_pin` state whenever the CIF has a `customer_pins` row, even when the bank has no CIF record or is unavailable. `temp_pin` is the CIF value.
spec [0013](../specs/0013-balance-lookup-pin-reset/index.md) · code in `app/Services/Kiosk/`, `app/Http/Controllers/Bff/`, `routes/web.php`, `openapi/openapi.yaml`, `resources/js/pages/customers/`, `resources/js/composables/`, `tests/Feature/CustomerPinBffEndpointsTest.php`, `resources/js/composables/useCustomerBalancePinLookup.test.ts`

- [x] Design it (spec): `/architect balance lookup & pin reset`
- [x] Build it: `/develop balance lookup & pin reset`
    - [x] Staff PIN status and atomic reset service, BFF controllers, and route guards (`AC-3`, `AC-4`, `AC-5`, `AC-6`)
    - [x] OpenAPI contract, TypeScript wrappers, and Wayfinder route generation (`AC-3`, `AC-4`, `AC-9`)
    - [x] Back office Saldo & PIN page, Admin name only projection and audit, confirmation modal, and local reset during bank errors (`AC-1`, `AC-2`, `AC-5`, `AC-7`, `AC-8`)
    - [x] Pest and Vitest coverage plus OpenAPI, type, lint, and full CI gates (`AC-1` through `AC-9`)
- [x] Verify it: `/check verify balance lookup & pin reset`
- [x] Test it: `/test balance lookup & pin reset`
- [x] Review it (fresh model): `/check review balance lookup & pin reset`
- [x] Document it: `/document balance lookup & pin reset`

## Slice 3: Governance, diagnostics & audit viewers

### 14. Settings & lobby device session control · done

Let Super Admin manage the single row `settings` configuration and provision `lobby_devices` within `max_lobby_devices`, while Admin and Super Admin monitor active kiosk sessions and remotely terminate stuck devices.
**Done when:** creating a Lobby Device past `max_lobby_devices` fails cleanly, active sessions display device IP and activity times, and remote termination revokes the kiosk session and unlocks the account. On device session control, there will be a data about which IP that use that lobby device account

spec [0014](../specs/0014-settings-session-control/index.md)

- [x] Design it (spec): `/architect settings & session control`
- [x] Build it: `/develop settings & session control`
    - [x] Error codes, `SystemSettingsService`, `GET/PUT /bff/settings`, OpenAPI types, and Super Admin `System.vue` (`AC-1`, `AC-2`, `AC-7`, `AC-8`, `AC-9`)
    - [x] `LobbyDeviceManagementService` with `settings` row lock, atomic user plus device provisioning, edit/delete sync, `/bff/lobby-devices*`, and `LobbyDevices.vue` (`AC-1`, `AC-3`, `AC-4`, `AC-7`, `AC-8`, `AC-9`)
    - [x] `LobbyDeviceSessionService` with IP display, paginated history, remote termination, `/bff/lobby-device-sessions*`, `AppSidebar` entry, and `kiosk-sessions/Index.vue` (`AC-1`, `AC-5`, `AC-6`, `AC-7`, `AC-8`, `AC-9`)
    - [x] Pest and Vitest coverage plus `api:check`, `build`, `check`, `types:check`, and `ci:check` (`AC-1` through `AC-9`)
- [x] Verify it: `/check verify settings & session control`
- [x] Test it: `/test settings & session control`
- [x] Review it (fresh model): `/check review settings & session control`
- [x] Document it: `/document settings & session control`

### 15. Admin CRUD & forced password reset · done

Let Super Admin create, edit, deactivate, or delete Admin and Lobby Device accounts, set temporary passwords that trigger `must_change_password`, and protect the last active Super Admin.
**Done when:** Super Admin manages accounts cleanly, password resets revoke active sessions and force a password update on next login, and deleting or demoting the last Super Admin is blocked.

spec [0015](../specs/0015-admin-crud-password-reset/index.md)

- [x] Design it (spec): `/architect admin crud & password reset`
- [x] Build it: `/develop admin crud & password reset`
    - [x] User lifecycle service, validation requests, response data, session revocation, audit records, and protected routes (`AC-1` through `AC-7`)
    - [x] OpenAPI contract, generated types, and Wayfinder helpers (`AC-7`, `AC-9`)
    - [x] Super Admin account screens and Lobby Device password reset controls (`AC-1`, `AC-8`)
    - [x] Feature verification and quality gates (`AC-1` through `AC-9`)
- [x] Verify it: `/check verify admin crud & password reset`
- [x] Test it: `/test admin crud & password reset`
- [x] Review it: `/check review admin crud & password reset`
- [x] Document it: `/document admin crud & password reset`

### 16. Activity & transaction log viewers · in-progress

Provide searchable and filterable back office tables for `transaction_logs` and `activity_logs` by date, actor, action, CIF, and Lobby Device while guaranteeing zero sensitive secrets ever appear in logs. Only super_admin can access actvity and transaction log
**Done when:** super admin can filter operational and transaction logs accurately in Indonesian UI tables and automated checks confirm no passwords, PINs, or exit credentials are ever logged or returned.

spec [0016](../specs/0016-log-viewers/index.md) · code in `app/Services/Logs/LogViewerService.php`, `database/migrations/2026_12_18_113208_add_log_viewer_indexes.php`, `app/Http/Controllers/Bff/IndexActivityLogsController.php`, `app/Http/Requests/Bff/ListActivityLogsRequest.php`, `app/Http/Controllers/Bff/IndexTransactionLogsController.php`, `app/Http/Requests/Bff/ListTransactionLogsRequest.php`, `app/Http/Controllers/LogViewerController.php`, `resources/js/pages/logs/Index.vue`, `resources/js/components/AppSidebar.vue`

- [x] Design it (spec): `/architect log viewers`
- [x] Build it: `/develop log viewers`
    - [x] Index migration, `LogViewerService` with the activity query, metadata sanitizer and filter options, activity BFF endpoint, and its OpenAPI contract (`AC-2`, `AC-4`, `AC-7`, `AC-8`)
    - [x] Transaction query and BFF endpoint with its OpenAPI contract (`AC-3`, `AC-8`)
    - [x] Super Admin only `/logs` page route with the fail closed page open audit row and sidebar gate, plus the Vue page with Aktivitas and Transaksi tabs, composables, filters, sort toggle and expandable rows (`AC-1`, `AC-5`, `AC-6`)
    - [x] Pest and Vitest coverage plus `api:check`, `build`, `check`, `types:check`, and `ci:check` (`AC-8`)
- [ ] Verify it: `/check verify log viewers`
- [ ] Test it: `/test log viewers`
- [ ] Review it (fresh model): `/check review log viewers`
- [ ] Document it: `/document log viewers`

### 17. Printer & master API health diagnostics · in-progress

Give Admin and Super Admin a diagnostic status screen showing master data driver mode and connectivity plus thermal printer TCP port 9100 reachability with a safe test print action. Only super admin can access this feature
**Done when:** staff can inspect live or mock bank API health and send a thermal test slip from the back office with clear Indonesian error feedback when unreachable.

spec [0017](../specs/0017-health-diagnostics/index.md) · code in `app/Providers/AppServiceProvider.php`, `app/Services/MasterData/Contracts/MasterDataClientInterface.php`, `app/Services/MasterData/Data/MasterDataProbeResult.php`, `app/Services/MasterData/MockMasterDataClient.php`, `app/Services/MasterData/HttpMasterDataClient.php`, `app/Services/Diagnostics/Contracts/PrinterProbeInterface.php`, `app/Services/Diagnostics/DiagnosticsService.php`, `app/Services/Diagnostics/TcpPrinterProbe.php`, `app/Http/Requests/Bff/ListDiagnosticsRequest.php`, `app/Http/Requests/Bff/TestPrintRequest.php`, `app/Http/Controllers/Bff/IndexDiagnosticsController.php`, `app/Http/Controllers/Bff/TestPrintController.php`, `routes/web.php`, `resources/js/components/AppSidebar.vue`, `resources/js/composables/useDiagnostics.ts`, `resources/js/composables/useDiagnostics.test.ts`, `resources/js/pages/diagnostics/`, `openapi/openapi.yaml`, `resources/js/types/api.ts`, `tests/Feature/DiagnosticsBffTest.php`, `tests/Feature/DiagnosticsPageTest.php`

- [x] Design it (spec): `/architect health diagnostics`
- [x] Build it: `/develop health diagnostics`
    - [x] Probe method on the master data client interface (mock simulation answer, token free http base URL request, latency and status recording) with unit tests (`AC-2`)
    - [x] Diagnostics service (device resolution, zero byte printer probe, audit writers, recent checks) and `GET /bff/diagnostics` status endpoint with its OpenAPI contract (`AC-3`, `AC-5`, `AC-7`)
    - [x] Test print endpoint over the existing printer stack (device IP only, marked test slip, no transaction log) with its OpenAPI contract (`AC-4`, `AC-5`, `AC-7`)
    - [x] Super Admin only `/diagnostics` page route and role gated sidebar entry (`AC-1`)
    - [x] `useDiagnostics.ts` and the diagnostics page with summary cards, picker, recheck and test print actions, recent checks, and Indonesian copy (`AC-6`)
    - [x] Pest and Vitest coverage for the diagnostics UI and behavior, plus the full gates (`AC-7`)
- [ ] Verify it: `/check verify health diagnostics`
- [ ] Test it: `/test health diagnostics`
- [ ] Review it (fresh model): `/check review health diagnostics`
- [ ] Document it: `/document health diagnostics`

## Deferred

Out of scope for the current build pass, kept so the plan stays honest.

- **Staff issued random temp PIN**: replace the CIF derived temporary PIN with a staff issued random value delivered at the counter (from spec 0010) · needs a decision
- **QR token expiry or revocation**: expire or revoke a printed QR token without reprinting the sheet (from spec 0010, extends spec 0007) · needs a decision
- **Separate PIN attempt table**: move every failed PIN attempt out of `activity_logs` if the volume grows too quickly (from spec 0010) · needs a decision
- **Kiosk camera and browser compatibility check**: confirm the lobby hardware and browser support camera scanning at `1024x768` before the manual verification (from spec 0010) · needs a decision

- **Dot matrix receipt printer driver**: raw text ESC/P or ESC/POS driver behind `ReceiptPrinterInterface` for Version 2 hardware · needs a decision
- **Exportable audit reports**: download filtered transaction or activity logs as CSV or PDF for external archiving · needs a decision
- **Masked phone and account display in log viewers**: revisit the full field display from spec 0016 if the bank asks for a stricter screen sharing policy · needs a decision
- **Dashboard health summary**: show last known master API and printer state on Beranda from the diagnostics endpoints (from spec 0017) · needs a decision
- **Staff two factor login**: optional two factor authentication for Admin and Super Admin accounts · needs a decision
- **Kiosk exit two factor code**: require a staff two factor code on the Admin exit modal if the bank asks for a stricter gate (from spec 0009) · needs a decision
- **Kiosk connection warning**: warn the kiosk when heartbeats fail repeatedly instead of waiting for the ended notice (from spec 0009) · needs a decision
- **Self hosted offline Instrument Sans font**: bundle font assets locally instead of fetching from fonts.bunny.net if fully offline `docker build` inside branches becomes required (from spec 0001)
- **Remove unused starter kit auth layout variants**: delete `AuthCardLayout.vue` and `AuthSplitLayout.vue` if no future spec needs them after the UI foundation (from spec 0006)

## Legend

**The decision box.** Every feature with a real design choice carries one sub task whose label ends with `(spec)`. Skills locate that decision box by its `(spec)` suffix. Every other box is an execution box and `/architect` never ticks one.

**Feature lifecycle**: the scope updates as a feature moves through each stage:

| State                        | Set by                                         | The feature shows                                                                                                                                                                     |
| ---------------------------- | ---------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `planned` · needs a decision | `/scope`                                       | one box: `Design it (spec): /architect <feature>`                                                                                                                                     |
| `in-progress` (designed)     | `/architect` at spec capture                   | `Design it` ticked; spec linked; `Build it: /develop <feature>` with 2 to 5 milestones; `Verify it`, `Test it`, `Review it`, and `Document it` boxes per tier                         |
| `in-progress` (building)     | `/develop`                                     | milestone boxes tick one by one; code pointer filled                                                                                                                                  |
| `in-progress` (verified)     | `/check verify`                                | `Build it` and milestones ticked; `Verify it` ticked                                                                                                                                  |
| `done`                       | you, when you decide it is; `/sync` reconciles | completed boxes ticked, skipped ones marked skipped; at `GA` tier, `/test` (after `/develop` and `/check verify`, followed by `/check review` and `/document`) closes the build chain |

- **Next step** is always the first unticked box.
- **needs a decision** means run `/architect` first; otherwise start with `/develop` (or `/audit` for coding standards and tooling). The tag drops once the spec is captured.
- **Atomic build tasks live in the spec `## Build plan`, not here**: the scope carries only the milestone rollup.
- **Status** moves from `planned` to `in-progress` to `done`, alongside `existing` (already in the repository before this workflow) and `dropped` (removed from scope, kept for history).
- **Approach tag** beside a heading (such as `· Facade`) overrides the project default for that feature; no tag inherits it.
- **Workflow tier tag** beside a heading (such as `· Beta` or `· Prototype`) sets that feature's rigor above or below the project default; no tag inherits `GA`.
- **Workflow** (header line) is the project default: **Prototype** runs `/develop` only; **Alpha** adds `/check verify`; **Beta** adds `/test`; **GA** adds `/check review` and `/document`. A feature built on an unratified (`Assumed`) spec stays flagged until ratified, without blocking `done`.
- **Pointer line** (`spec <n> · code in <path>`): the spec link added by `/architect`, and the code path added by `/develop`.

## Notes

1. for UI design use design.md file
