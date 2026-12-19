# Changelog

All notable changes to this project will be documented in this file.

## [0.15.0] - 2026-12-19

### Important to read

- Currently this project with production environment doesn't allow a HTTP request without TLS. It must be HTTPS. If still want to use HTTP only (without TLS), need to change the codebase.

### Added

- Super Admin diagnostics page for master API and lobby printer health, including explicit checks and marked test slips that do not create transaction log entries (see spec 0017).

### Fixed

- Diagnostics now show the configured bank host when the base URL contains surrounding whitespace, and probe configuration keeps the production HTTPS rule, TLS setting, and dedicated timeouts covered by tests.
- Diagnostics actions no longer overlap across the bank and printer cards, and test print feedback clears its pending state as soon as printing finishes.
- Printer connection failure now has direct coverage, and the diagnostics verification command points to the probe tests that exist.

## [0.14.0] - 2026-12-19

### Added

- Log viewer page at `/logs` (`pages/logs/Index.vue`, `Log` sidebar entry with the `ScrollText` icon) for `super_admin` users, with `Aktivitas` and `Transaksi` tabs over the existing append only `activity_logs` and `transaction_logs` tables. Both tabs open on the last 30 days in WIB, offer `Hari ini`, `7 hari terakhir`, `30 hari terakhir`, and `Semua waktu` presets plus manual date inputs, a `Terbaru`/`Terlama` sort toggle, 15 rows per page, and expandable detail rows, all in Indonesian copy. Shared pieces live in `resources/js/pages/logs/components/` (preset bar, date inputs, device selects, sort toggle, pagination, expand button, device cell, empty state) with filter state and requests in `useActivityLogs.ts`, `useTransactionLogs.ts`, `logPresets.ts`, and `useExpandedRows.ts` (see spec 0016).
- Activity log endpoint `GET /bff/activity-logs` backed by `LogViewerService`, `ListActivityLogsRequest`, and `IndexActivityLogsController`. Optional filters: `page`, `from` and `until` as whole `Asia/Jakarta` days on `activity_logs.created_at`, `actor` by user id or the literal `system` for null actors, `action_group` across `auth`, `kiosk`, `master_data`, `qr_token`, `settings`, `lobby_device`, `user`, `customer_pin`, and `log_viewer`, exact `cif` on `target_id`, `lobby_device_id`, exact device account email, exact `ip_address`, and `sort`. Each row carries the actor resolved with soft deleted users (name kept, role read from the write time snapshot, never the current role), the device resolved with soft deleted devices plus its account email, the promoted `metadata.description`, sanitized metadata, and user agent. `meta.filter_options` returns every actor (including soft deleted, ordered by name) and every device (including soft deleted, ordered by device code).
- Transaction log endpoint `GET /bff/transaction-logs` backed by `LogViewerService`, `ListTransactionLogsRequest`, and `IndexTransactionLogsController`. Optional filters: `page`, `from` and `until` on `transaction_logs.transaction_date`, `type` (`deposit` or `withdrawal`, labelled `Slip Setoran` or `Slip Penarikan`), literal case insensitive `search` across account number, CIF, owner name, and phone number, exact `cif`, `lobby_device_id`, exact device account email, session `ip_address` (rows without a lobby session never match), and `sort`. Every stored field is shown in full to Super Admin, including phone number, the amount as a two place string, and the session IP or null. `idempotency_key` and the lobby session id are never returned. `meta.filter_options` returns devices only.
- Index only migration `2026_12_18_113208_add_log_viewer_indexes`: `activity_logs(created_at)`, `activity_logs(ip_address)`, `transaction_logs(transaction_date)`, and `transaction_logs(created_at)`, portable across MySQL and SQLite with a matching rollback. No new tables or columns, and both log models keep their append only guards.
- OpenAPI contract additions for both list paths (every query parameter, row schemas, `filter_options`, shared pagination meta), regenerated TypeScript definitions, matching types in `resources/js/types/api.ts`, and Wayfinder helpers for `/logs` and both BFF routes.
- Pest feature suite (`LogViewersBffTest`, 29 tests) and Vitest composable suites (`useActivityLogs`, `useTransactionLogs`, `useExpandedRows`) covering every filter on both tabs, sort both ways, pagination at 15, invalid ranges and invalid IP, email, actor, and type values returning `422 VALIDATION_ERROR`, role denial, the metadata poison strip across all five secret fragments, snapshot roles, soft deleted actors, devices, and device account users, sessionless IP exclusion, literal `%_` search, page open audit counts, constant query counts as rows grow, the four indexes, and WIB presets with 300 ms debounce and dispose cleanup.

### Security

- The `/logs` page, both BFF endpoints, and the sidebar entry allow `super_admin` only, behind `auth`, `active`, and `password.changed` (plus the shared `bff` stack with `lobby.lock` and `throttle:60,1`). Admin and lobby device accounts receive `403` (`FORBIDDEN` on BFF routes), guests receive `401 UNAUTHENTICATED` on BFF routes or a redirect to `/login` on pages, and `must_change_password` accounts redirect to `/password/force-change` with no audit row written.
- Opening `/logs` writes exactly one append only `activity_logs` row (`log_viewer.page_viewed`, actor plus role snapshot, actor IP, user agent truncated to 512, metadata with `request_id` and `description` only) before the page renders, and a failed audit write aborts the page load with `500` (fail closed). Filter changes, pagination, tab switches, and both BFF list fetches write nothing.
- Before any activity row leaves the backend, metadata keys containing `pin`, `password`, `secret`, `token`, or `credential` (case insensitive, at any depth) are stripped server side, so a secret shaped value stored by a future writer can never surface through this viewer. Responses keep the shared envelope with `Cache-Control: no-store, private`.
- When a fetch fails on an empty result set, the error alert shows above the filters and the filter controls stay mounted and usable, so an invalid free text filter (for example a mistyped IP) can be corrected in place instead of trapping the user behind a retry button.

### Upgrade notes

- Run `php artisan migrate` to apply the index only migration. No new environment variables or dependencies are required, and both log tables stay append only with no retention or deletion changes.
- Run `pnpm run build` after pulling so the Vite manifest includes `logs/Index` (page tests and the page route itself need it), then run `composer ci:check` and `pnpm run check` before deploying.
- There is no log export in this release. Downloadable audit reports remain a deferred idea in `docs/scope/scope.md`.

## [0.13.0] - 2026-12-18

### Added

- Account management page at `/settings/users` (`settings/Users.vue`, `Pengguna` tab inside `Pengaturan`) for `super_admin` users, backed by `GET`, `POST`, `PATCH`, and `DELETE /bff/users` and `UserManagementService`. Super Admin can view every account with search plus role and active state filters at `15` rows per page, create Admin accounts with a generated or typed temporary password, and edit, deactivate, reactivate, or soft delete Admin accounts from confirmation dialogs. Lobby Device rows in the same list open the existing device edit form, and the paired device name and active state stay in sync through the lobby device endpoints (see spec 0015).
- Forced password reset for Admin and Lobby Device accounts from `Pengguna` and from `Perangkat Kios`, backed by `POST /bff/users/{user}/reset-password`. The reset stores the new password hashed, sets `must_change_password` so the next sign in must choose a personal password at `/password/force-change`, clears the remember token and database sessions, and, for a lobby device with an open kiosk session, ends that session as `remote_admin` and destroys the kiosk Laravel session. Resetting an inactive account works without activating it.
- `user_id` on every `LobbyDeviceData` response from the lobby device endpoints, so both account screens can call the shared reset endpoint for a device account directly.
- OpenAPI contract additions for the five `/bff/users*` endpoints and the `user_id` field, regenerated TypeScript definitions, matching types in `resources/js/types/api.ts`, and Wayfinder helpers for `/settings/users` and the new routes.
- Pest feature suite (`UserManagementBffTest`) and Vitest composable suite (`useUserManagement`) covering role isolation, filters and pagination, session flags with zero N+1 queries, email normalization and reservation, session revocation on deactivate, delete, and reset, kiosk session termination on reset, two factor preservation, audit rollback on failure, and dialog state handling in the composable.

### Security

- The `Pengguna` tab and every `/bff/users*` endpoint allow `super_admin` only behind `auth`, `active`, and `password.changed` (plus `throttle:60,1` on BFF routes). Admin and lobby device accounts receive `403`, guests receive `401 UNAUTHENTICATED` on BFF routes or a redirect to `/login` on pages, and `must_change_password` accounts redirect to `/password/force-change`.
- The single seeded Super Admin account is protected: creating, promoting, editing, deactivating, deleting, or resetting it through these endpoints is blocked, and account roles cannot be changed through the update endpoint. Lobby Device accounts return `409` from the Admin update, delete, and create role paths and stay managed through `Perangkat Kios`.
- Emails stay globally unique across active and soft deleted accounts, so a retired address remains reserved. Every mutation and reset writes an append only `activity_logs` row inside its transaction (`user.created`, `user.updated`, `user.deactivated`, `user.reactivated`, `user.deleted`, `user.password_reset_forced`) and rolls back fully if the audit write fails. Temporary passwords are hashed on creation and never appear in responses or audit metadata, and forced resets leave the two factor secret and recovery codes untouched.

### Upgrade notes

- No database migrations, environment variables, or new dependencies are required. The feature reuses the `users`, `sessions`, `roles`, `lobby_devices`, `lobby_device_sessions`, and `activity_logs` tables from specs 0002 and 0011.
- Run `pnpm run build` after pulling to generate Wayfinder helpers and compile the new pages, then run `composer ci:check` and `pnpm run check` before deploying.
- There is still exactly one Super Admin account, created by seeding. This release adds no path to create a second one.

## [0.12.0] - 2026-12-17

### Added

- System settings page at `/settings/system` (`settings/System.vue`, `Pengaturan Sistem` tab) for `super_admin` users, backed by `GET` and `PUT /bff/settings` and `SystemSettingsService`. Super Admin can set the lobby device cap (`1` to `100`), kiosk idle timeout (`30` to `3600` seconds), maximum failed PIN attempts (`1` to `20`), and PIN lockout duration (`1` to `1440` minutes), see current device usage beside the inputs, and lower the device cap below the current count without deleting existing devices (see spec 0014).
- Lobby device management page at `/settings/lobby-devices` (`settings/LobbyDevices.vue`, `Perangkat Kios` tab) for `super_admin` users, backed by `GET`, `POST`, `PATCH`, and `DELETE /bff/lobby-devices` and `LobbyDeviceManagementService`. Creating a device provisions the device record and its kiosk login account together in one transaction under a lock on the settings row, so concurrent requests cannot exceed `max_lobby_devices`; at the cap the API returns `422 MAX_LOBBY_DEVICES_REACHED` and creates nothing. Editing syncs the linked user name and active state, deactivating or deleting a device ends any open kiosk session, and deletion soft deletes both records while keeping the device code and email reserved for audit.
- Kiosk session monitoring page at `/kiosk-sessions` (`kiosk-sessions/Index.vue`, `Sesi Kios` sidebar entry) for `super_admin` and `admin` users, backed by `GET /bff/lobby-device-sessions` and `POST /bff/lobby-device-sessions/{id}/terminate` and `LobbyDeviceSessionService`. Staff see active sessions with device code, name, location, client IP address, user agent summary, start time, and last activity time, plus paginated ended history at `15` rows per page. Refresh is manual via `Muat Ulang` (no background polling). Remote termination from the confirmation modal ends the session as `remote_admin`, destroys the kiosk Laravel session, unlocks the account for a new login, and returns `409 SESSION_ALREADY_ENDED` when called on an already closed session.
- OpenAPI contract additions in `openapi/openapi.yaml` (seven Feature 14 BFF endpoints, `SystemSettingsData`, `LobbyDeviceData`, and `LobbyDeviceSessionData` schemas, and the `MAX_LOBBY_DEVICES_REACHED` and `SESSION_ALREADY_ENDED` error codes), regenerated TypeScript definitions, matching types in `resources/js/types/api.ts`, and Wayfinder helpers for the new web and BFF routes.
- Pest feature suites (`SettingsBffTest`, `LobbyDevicesBffTest`, `LobbyDeviceSessionsBffTest`) and Vitest composable suites (`useSystemSettings`, `useLobbyDevices`, `useLobbyDeviceSessions`) covering quota enforcement, session termination and revocation, IP display, role isolation, validation, rollback on audit failure, and error envelopes including `429 RATE_LIMITED`.

### Security

- Settings and lobby device routes allow `super_admin` only; kiosk session routes allow `super_admin` and `admin`. All Feature 14 routes keep `auth`, `active`, `password.changed`, and BFF `throttle:60,1`. Guests receive `401 UNAUTHENTICATED` on BFF routes or a redirect to `/login` on pages, `lobby_device` accounts receive `403` on every Feature 14 route, and `must_change_password` accounts are redirected to `/password/force-change`.
- Every mutation writes an append only `activity_logs` row inside its transaction (`settings.updated` with previous and new values, `lobby_device.created`, `lobby_device.updated`, `lobby_device.deleted`, `kiosk.session_terminated_remote` with device code, session record id, kiosk IP, and reason). Temporary passwords are hashed on creation and never appear in API responses or audit metadata. A terminated kiosk is rejected on its next request with `401` on `/bff/*` and a redirect to `/login` on web pages.

### Upgrade notes

- No database migrations, environment variables, or new dependencies are required. The feature reuses the `settings`, `users`, `lobby_devices`, and `lobby_device_sessions` tables from specs 0002 and 0011.
- Run `pnpm run build` after pulling to generate Wayfinder helpers and compile the new pages, then run `composer ci:check` and `pnpm run check` before deploying.

## [0.11.0] - 2026-12-16

### Added

- Staff customer lookup page for read only PIN status and balance support. Super Admin receives account and balance details, while Admin receives only the CIF and customer name (see spec 0013).
- Staff PIN reset for existing customer PIN records. The reset sets the CIF as a temporary PIN, requires the customer to change it, clears failed attempts and lockout state, and records the action in the audit log.

### Security

- Customer balance and name views use separate audit actions. PIN values and hashes are not returned or stored in reset audit metadata, and bank lookup failures do not prevent reset of an existing local PIN record.

### Upgrade notes

- No database migrations, environment variables, or new dependencies are required.

## [0.10.0] - 2026-12-16

### Added

- Bulk QR upload page at `/qr-generator/bulk` (`qr/BulkQrGenerator.vue`) for `super_admin` and `admin` users, paired with a `Satuan` and `Massal` switch (`QrModeSwitch.vue`) shared with `/qr-generator` and parent prefix highlighting in the sidebar (`NavMain.vue` and `useCurrentUrl.ts`) (see spec 0012).
- Newline `.txt` CIF validation endpoint (`POST /bff/qr-tokens/bulk/validate`) powered by `BulkQrLineParser` and `ValidateBulkQrRequest`. It checks `.txt` uploads up to `5 MB` (`5120` KB) for non empty valid `UTF-8` text with zero null bytes, strips leading `UTF-8` BOM and invisible Unicode spaces, enforces `1.000` non blank lines and `200` unique six digit CIFs, deduplicates repeated CIFs, sorts invalid rows ahead of valid rows by `1` based line number, and runs without writing to `token_cifs` or calling the bank master API.
- Batch PDF export endpoint (`POST /bff/qr-tokens/bulk/pdf`) powered by `BulkQrPdfService`, `BulkQrPdfRequest`, `QrSheetPdfRenderer`, and `resources/views/pdf/qr-sheet-bulk.blade.php`. It checks `APP_URL` before any database write, prefetches existing `token_cifs` rows, mints missing CIFs in independent short transactions, and streams one combined in memory A4 portrait PDF (`lembar-qr-nasabah-massal-{YYYYMMDD-HHMMSS}.pdf`) arranged in a `3` by `4` cut guide grid (`50` by `50` mm QR codes) with each CIF printed above its QR and no bank identity text, customer names, or token codes on paper.
- Shared `apiBlobRequest()` helper in `resources/js/lib/apiClient.ts` for authenticated binary downloads with `X-XSRF-TOKEN`, `Content-Type: application/pdf` verification, `Content-Disposition` filename parsing, and Indonesian error handling, plus `formatFileSizeId()` in `resources/js/lib/formatters.ts`.
- OpenAPI 3.1 contract definitions (`BulkQrValidateData`, `BulkQrValidationRow`, `BulkQrPdfRequest`), regenerated TypeScript definitions (`resources/js/types/open-api.d.ts`, `resources/js/types/api.ts`), and Wayfinder route helpers for `/qr-generator/bulk`, `POST /bff/qr-tokens/bulk/validate`, and `POST /bff/qr-tokens/bulk/pdf`.
- Append only bulk QR audit events in `activity_logs` (`qr_token.bulk_validated` and `qr_token.bulk_pdf_downloaded`, alongside `qr_token.created` for newly minted CIFs) recording batch counts and `request_id` without storing file names, token codes, QR payloads, or raw CIF lists.
- Unit, feature, and mounted Vue tests (`BulkQrLineParserTest`, `BulkQrValidationTest`, `BulkQrPdfTest`, `BulkQrGenerator.test.ts`, `useCurrentUrl.test.ts`, plus `apiClient.test.ts` and `formatters.test.ts`), with `jsdom` added as a frontend dev dependency.

### Changed

- `QrSheetPdfRenderer` and the single and bulk PDF views no longer render a bank header, logo, or footer, matching amended spec 0007 and spec 0012, so a missing bank logo no longer blocks QR PDF downloads.
- `apiRequest()` and `apiBlobRequest()` in `resources/js/lib/apiClient.ts` now share one internal request builder and failure pipeline, and non PDF `2xx` responses on blob downloads fail as `INVALID_RESPONSE`.
- `ValidateBulkQrRequest` reads the uploaded `.txt` file once and passes its content to `ValidateBulkQrController`, and `BulkQrGenerator.vue` revokes downloaded blob URLs after a short delay instead of synchronously.

### Security

- `/qr-generator/bulk`, `POST /bff/qr-tokens/bulk/validate`, and `POST /bff/qr-tokens/bulk/pdf` allow `super_admin` and `admin` roles only behind `auth`, `active`, `password.changed`, `lobby.lock`, CSRF checks, and `throttle:60,1`. Lobby devices receive `403`, and guests receive `401` on BFF routes or a redirect to `/login`.
- Uploaded `.txt` files are read in PHP memory and never written to `public/` or `storage/`, with sanitized basenames, null byte checks, and line/CIF limits. Bulk sheets omit token codes and customer names, while `activity_logs` metadata omits file names, token codes, payloads, and CIF lists.

### Upgrade notes

- No new database migrations, tables, or environment variables are required (`token_cifs` and `APP_URL` from spec 0007 are reused).
- Run `pnpm install` to install `jsdom` for Vitest, then run `pnpm run build` to compile the `BulkQrGenerator` page and updated `apiClient`.
- Run `composer ci:check` and `pnpm run check` before deploying.

## [0.9.0] - 2026-12-15

### Added

- Deposit and withdrawal slip printing at the lobby kiosk (see spec 0011). A PIN verified customer chooses Setor or Penarikan, selects an account on the slip form, and fills amount, required initiator phone, deposit source, and optional remarks. The server validates the account and fields, computes the amount in Indonesian words, and returns a review with a short lived preview token before anything prints. A typed account number session can print a deposit slip only, with no PIN gate, no balance, and no withdrawal.
- Slip print endpoint with duplicate protection. A cache lock keyed by the server generated idempotency key guards the send, a repeated key after a success returns the prior result and never prints again, and a failed send creates no transaction record so a deliberate retry with a new preview stays possible. The kiosk warns that duplicate paper may result from a retry.
- Thermal printer support through `ReceiptPrinterInterface` and `mike42/escpos-php` over TCP port `9100`, with a per device `printer_ip` column, the `KIOSK_PRINTER_IP` shared fallback, and `KIOSK_PRINTER_CAPABILITY_PROFILE` for the printer model profile. Amount limits come from `KIOSK_TRANSACTION_MIN_AMOUNT` (default `1`) and the optional `KIOSK_TRANSACTION_MAX_AMOUNT` (no maximum until the bank sets one).
- Immutable slip records and print audit events. A `transaction_logs` row is written only after the printer accepts the complete payload, together with `kiosk.slip_print_started` and `kiosk.slip_print_accepted` activity rows. Failed sends write `kiosk.slip_print_failed` with a minimal result code and no transaction target. Activity metadata never holds a name, phone number, CIF, account number, amount, preview token, or idempotency key.
- Matched owner name on the typed account deposit entry reply (`owner_name`) for the slip form customer strip, under the spec 0011 amendment. The generic deposit only lookup projection stays masked, and no CIF, balance, sibling account, or withdrawal option is exposed.
- A stop button on the kiosk camera scanner, so staff can end camera scanning and use the manual code field.
- A global error toast for failures across the app, mounted in the back office, auth, and kiosk layouts. The toast stays silent for expired sessions, aborted requests, and background polls.

### Changed

- PIN success now opens the transaction choice dialog directly. The earlier verified summary screen was removed because it duplicated the account choice on the slip form. The server verified stage and API wrapper did not change.
- The CIF is now exactly six digits everywhere (see specs 0002, 0004, 0007, and 0010). Both BFF entry points validate with `digits:6`, fresh databases create the CIF columns as `varchar(6)`, bank payload CIF values must be six digits, and the first use temporary PIN is the CIF itself. Leading zeros are preserved, and any other length returns `422`. The QR generator CIF input now enforces the same limit in the browser.
- The printed single QR sheet now shows the QR code only, without bank header, logo, cut guide, instruction line, or footer, matching the amended spec 0007.
- Input error messages render directly below their fields on the QR generator page and across the kiosk entry, PIN, and slip forms. Other errors keep the page alert and the previous preview where the flow already kept it.
- Colour classes that used opacity modifiers now use exact `rgba` values across the app, so the tablet browser renders the same colours as the development browser. One slip form hover state moved back to a muted background token in the current working tree.

### Security

- The initiator phone number is required at every layer, from the print request through the preview token and slip document to the NOT NULL `transaction_logs` column added by migration. Phone values stay out of activity metadata.
- Withdrawal amounts are rechecked against a fresh bank balance at preview and again at print, and the selected account is rechecked against the session CIF, or against the typed account match, before printing. The recheck balance value never appears in preview or print responses, the session, or activity logs.
- The preview token binds the normalised slip fields, the customer session, the transaction type, the matched account, and the current server date. Print revalidates the token and reloads bank details, and a cache error while taking the print lock fails closed.

### Upgrade notes

- Run the new migrations for the per device printer address (`2026_12_14_105633_add_printer_ip_to_lobby_devices_table`) and the required initiator phone column (`2026_12_14_183830_make_initiator_phone_number_required_on_transaction_logs_table`).
- Set `KIOSK_PRINTER_IP` or provision `printer_ip` per lobby device before printing. Printing fails closed when no printer address resolves. The optional `KIOSK_TRANSACTION_MAX_AMOUNT` stays unset until the bank sets a maximum.
- Existing databases keep their wider CIF columns, because the six digit change edited the original create migrations. Fresh installs get `varchar(6)` columns. Server validation enforces six digits on every path either way, and a follow up alter migration can narrow existing columns later.
- Rebuild frontend assets with `pnpm run build` after pulling these changes.

## [0.8.0] - 2026-12-13

### Added

- Kiosk entry for printed QR codes and typed account numbers. QR customers verify a six digit PIN before seeing their balances, while account number entry stays deposit only and does not expose balances (see spec 0010).
- First use PIN setup, five attempt lockouts, customer session restore and expiry, and minimal kiosk audit events for entry, PIN, and transaction choices.
- Camera and manual QR scanning with Indonesian fallback guidance when camera access is unavailable.

### Security

- Customer identifiers and balances stay out of the kiosk response until PIN verification. PIN attempts are limited, lockouts apply to the customer across kiosks, and PIN values are never written to the audit log.

## [0.7.0] - 2026-12-11

### Added

- Single active kiosk session per lobby device: a `lobby_device` login writes one open `lobby_device_sessions` row and stores the Laravel session id in `lobby_devices.active_session_id`, while a second login on the same device is rejected with a specific Indonesian message and a `kiosk.login_rejected_active` audit row. A missing or inactive device is rejected with its own Indonesian message and `kiosk.login_rejected_inactive` (see spec 0009).
- Request guard `EnsureLobbyDeviceSession` (alias `lobby.lock`) on the kiosk page, forced password change, admin exit, heartbeat, and `/bff/*` routes. A session id mismatch returns `302 /login` for web requests and `401 UNAUTHENTICATED` for BFF requests, logs `kiosk.session_revoked`, and leaves the valid lock untouched. An inactive or soft deleted device ends its open session with reason `system` and clears the lock.
- `POST /bff/lobby-device/heartbeat` returns `status`, `server_time`, and `last_activity_at`, and refreshes the session and device activity timestamps every 30 seconds. The heartbeat never extends or expires the lock. A `401` response shows the blocking `Sesi Kios Berakhir` overlay with a `Masuk Kembali` action back to `/login`.
- Full screen gate in the shared kiosk shell: `Aktifkan Layar Penuh` blocks the kiosk on first load, the page content stays inert and unusable while full screen is off, the overlay returns whenever full screen is exited, and a browser without the Fullscreen API shows an Indonesian notice.
- Hidden three click exit: an invisible 56px area at the bottom left opens `Keluar dari Kios` when clicked three times within two seconds. Active `admin` or `super_admin` credentials end the current session with reason `kiosk_exit_modal`, clear the lock, write `kiosk.exit_authorized`, invalidate the kiosk session, regenerate the CSRF token, and redirect to `/login` with an Indonesian flash message. Invalid, inactive, or non staff credentials return `422`, write `kiosk.exit_rejected`, and leave the kiosk running. Exit attempts are limited to 5 per minute per IP.
- Six kiosk audit actions join the existing auth trail: `kiosk.session_started`, `kiosk.login_rejected_active`, `kiosk.login_rejected_inactive`, `kiosk.session_revoked`, `kiosk.exit_authorized`, and `kiosk.exit_rejected`. Metadata stays minimal and no secret is logged.
- `KIOSK_HEARTBEAT_SECONDS`, `KIOSK_EXIT_CLICKS`, `KIOSK_EXIT_CLICK_WINDOW_MS`, and `KIOSK_EXIT_RATE_LIMIT_PER_MINUTE` under `bpr.kiosk`, with defaults `30`, `3`, `2000`, and `5`, documented in both env examples.
- OpenAPI contract, generated TypeScript definitions, and Wayfinder helpers for the heartbeat endpoint, plus `kiosk.heartbeat_seconds`, `kiosk.exit_clicks`, and `kiosk.exit_click_window_ms` Inertia props shared with `lobby_device` accounts only.

### Changed

- `KioskLayout` now owns the full screen gate, ended session overlay, exit hotspot, and exit modal. The temporary `Keluar` logout button is removed, and every `kiosk/*` page inherits the guard.
- Lobby devices can no longer log out after their password is set: `POST /logout` returns `403` and the shell renders no logout control. While `must_change_password` is true, self logout stays available on `/password/force-change` and ends the open session with reason `system`.
- A forced password change rotates the stored session id after `session()->regenerate()`, so the kiosk keeps working without a lock mismatch.
- Lobby device logins never use a remember cookie.

### Security

- One active session per lobby device, checked at login and on every request, with no time based expiry.
- The admin exit verifies credentials in place and never creates a staff session. Accounts with two factor may authorize with password only, a deliberate tradeoff for the physically controlled LAN.
- Audit metadata stays minimal: role, device code or id, reason, request id, and description. No password, PIN, recovery code, two factor secret, or session id is logged or returned.
- Full screen is a deterrent against casual navigation, not a security boundary. The session lock and the credential gated exit are the real controls.

### Upgrade notes

- No new database migrations, tables, columns, or dependencies. The feature uses the existing `lobby_devices` and `lobby_device_sessions` columns from v0.2.0.
- Add the four `KIOSK_*` keys to existing environment files or keep the defaults, then run `php artisan optimize:clear`.
- Rebuild frontend assets with `pnpm run build` so the new kiosk components and shared kiosk props compile.
- Run `composer ci:check` and `pnpm run check` before deploying. The suite reports 248 Pest tests with 4388 assertions and 55 Vitest tests passing.
- Until feature 14 ships remote session termination, a kiosk that crashes after its browser session is gone can only be unlocked with a database update.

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
