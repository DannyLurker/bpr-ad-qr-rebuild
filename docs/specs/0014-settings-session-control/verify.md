# Verify: Settings and Lobby Device Session Control · spec 0014 · updated 2026-12-17

_Steps derived from spec 0014 acceptance criteria. `/check verify` runs these; `/test` can later lock the durable ones. Slice 1 (system settings), slice 2 (lobby devices), and slice 3 (kiosk sessions) steps below._

## UI / manual

- [ ] Sign in as Super Admin and open `/settings/system` → the `Pengaturan Sistem` tab is visible in settings navigation, the four saved values load, and current device usage shows as count versus maximum → AC-1, AC-2, AC-8
- [ ] Sign in as Admin → no `Pengaturan Sistem` tab, and opening `/settings/system` directly returns `403` → AC-1
- [ ] As guest, open `/settings/system` → redirect to `/login`; as a `must_change_password` Super Admin → redirect to `/password/force-change` → AC-1
- [ ] As Super Admin, set `max_lobby_devices` to `0` and save → Indonesian field error under the input, nothing is saved → AC-2
- [ ] As Super Admin, set idle timeout to `180` and save → success message, values persist after reload, and `activity_logs` holds one `settings.updated` row with previous and new values → AC-2
- [ ] As Super Admin, lower `max_lobby_devices` below the current device count and save → save succeeds, existing devices remain listed with the over limit warning → AC-2

## Commands

- [ ] `php artisan test --compact tests/Feature/SettingsBffTest.php` → all tests pass → AC-1, AC-2, AC-7
- [ ] `pnpm test resources/js/composables/useSystemSettings.test.ts` → all tests pass → AC-8
- [ ] `pnpm run api:check && pnpm run build && composer ci:check` → all gates pass → AC-9

## Acceptance criteria coverage

- AC-1 covered by manual steps 1 to 3 and SettingsBffTest page cases · AC-2 covered by manual steps 1, 4, 5, 6 and SettingsBffTest service cases · AC-7 covered by SettingsBffTest envelope, role, validation, and rollback cases · AC-8 covered by manual step 1 and the useSystemSettings Vitest cases · AC-9 covered by the command steps.

## Slice 2: lobby devices

### UI / manual

- [ ] Sign in as Super Admin and open `/settings/lobby-devices` via the `Perangkat Kios` tab → quota badge shows count versus maximum, and the list or empty state renders → AC-1, AC-8
- [ ] Add a device with a lowercase code and a temporary password → success message, device appears in the list, the kiosk account requires a password change on first login, and `activity_logs` holds `lobby_device.created` with no password anywhere → AC-3
- [ ] Fill the quota, then try to add another device → the add button is disabled with a clear limit warning, and a direct API create returns `422 MAX_LOBBY_DEVICES_REACHED` with no new rows → AC-3, AC-7
- [ ] Submit a duplicate device code or email from a deleted device → Indonesian field errors, nothing created → AC-3
- [ ] Edit a device code, name, and a blank printer IP → values save, the linked kiosk account name follows the device name, and the printer IP clears to empty → AC-4
- [ ] Deactivate a device with an active kiosk session → the session ends as `remote_admin`, the terminal returns to the login screen, and the kiosk account is inactive → AC-4
- [ ] Delete a device with an active session from the warning dialog → both the device and its user are soft deleted, the session ends, and the code and email stay reserved for audit → AC-4
- [ ] Sign in as Admin or as a lobby device → no `Perangkat Kios` tab and `403` on the page and on every `/bff/lobby-devices*` route; as guest → `/login`; as `must_change_password` → `/password/force-change` → AC-1, AC-7

### Commands

- [ ] `php artisan test --compact tests/Feature/LobbyDevicesBffTest.php` → all tests pass → AC-3, AC-4, AC-7
- [ ] `pnpm test resources/js/composables/useLobbyDevices.test.ts` → all tests pass → AC-8
- [ ] `pnpm run api:check && pnpm run build && composer ci:check` → all gates pass → AC-9

### Slice 2 coverage

- AC-1 covered by the page access manual step and LobbyDevicesBffTest page cases · AC-3 covered by the create, quota, and validation manual steps and service cases · AC-4 covered by the edit, deactivate, and delete manual steps and lifecycle cases · AC-7 covered by envelope, role, quota, validation, and rollback cases · AC-8 covered by the manual steps and the useLobbyDevices Vitest cases · AC-9 covered by the command steps.

## Slice 3: kiosk sessions

### UI / manual

- [ ] Sign in as Admin and open `Sesi Kios` from the sidebar, then press `Muat Ulang` → active sessions list device code and name, location, client IP address, user agent summary, start time, and last activity time → AC-1, AC-5, AC-8
- [ ] Scroll to recent ended sessions → end time, reason label, and terminating staff name show per row, and the page controls move through history at 15 rows per page → AC-5
- [ ] Terminate an active session from the confirmation modal (device name and active IP shown, no password prompt) → success message appears, the session leaves the active table and appears in history as `Dihentikan Admin`, and the kiosk terminal returns to the login screen → AC-6, AC-8
- [ ] Terminate the same session again through the API → `409 SESSION_ALREADY_ENDED` with no state change → AC-6, AC-7
- [ ] Sign in as a lobby device → `403` on `/kiosk-sessions` and on both `/bff/lobby-device-sessions*` routes; as guest → `/login`; as `must_change_password` staff → `/password/force-change` → AC-1, AC-7

### Commands

- [ ] `php artisan test --compact tests/Feature/LobbyDeviceSessionsBffTest.php` → all tests pass → AC-5, AC-6, AC-7
- [ ] `pnpm test resources/js/composables/useLobbyDeviceSessions.test.ts` → all tests pass → AC-8
- [ ] `pnpm run api:check && pnpm run build && composer ci:check` → all gates pass → AC-9

### Slice 3 coverage

- AC-1 covered by the page access manual step and LobbyDeviceSessionsBffTest page cases · AC-5 covered by the list and pagination manual steps and service cases · AC-6 covered by the terminate, repeat terminate, and rollback cases · AC-7 covered by envelope, role, validation, and rollback cases · AC-8 covered by the manual steps and the useLobbyDeviceSessions Vitest cases · AC-9 covered by the command steps.
