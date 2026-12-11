# Verify: Lobby Device Lock, Full Screen and Admin Exit · spec 0009 · updated 2026-12-11

_Steps derived from spec 0009 acceptance criteria and value sourcing rules. `/check verify` runs these; `/test` locks the durable ones._

## UI / manual

- [x] Log in as a `lobby_device` → lands on `/receipt-generator`, one open `lobby_device_sessions` row exists with `ended_at = null`, `lobby_devices.active_session_id` equals the Laravel session id, and the shell shows the full screen gate with `Aktifkan Layar Penuh` → AC-1, AC-4
- [x] Stay on the kiosk past 30 seconds → the heartbeat fires, `last_activity_at` and `lobby_devices.last_seen_at` advance, and no new session row appears → AC-3
- [x] Attempt a second `lobby_device` login from another browser while the first session is open → the login fails with the specific Indonesian device lock message, no second session row is written, `active_session_id` is unchanged, and the first kiosk still responds → AC-1, AC-7
- [x] Clear the open session row directly while `active_session_id` remains, then log in again → the orphan `active_session_id` is cleared and the new session starts → AC-1
- [x] Set the `lobby_devices` row to inactive, then log in as that device → the login fails with the specific Indonesian device inactive message and `kiosk.login_rejected_inactive` is written; restore the row afterwards → AC-1, AC-7
- [x] While a kiosk is open, change `lobby_devices.active_session_id` in the database → the next page request returns `302 /login`, the next heartbeat returns `401`, the shell shows the blocking `Sesi Kios Berakhir` overlay with `Masuk Kembali`, `kiosk.session_revoked` is written, and the lock stays at the new value → AC-2, AC-3, AC-7
- [x] While a kiosk is open, deactivate or soft delete its device row → the open row ends with `termination_reason = system`, `active_session_id` is cleared, the next page request returns `302 /login`, and the next `/bff/*` request returns `401 UNAUTHENTICATED`, with `kiosk.session_revoked` written; restore the row afterwards → AC-2, AC-7
- [x] On first load, tap `Aktifkan Layar Penuh` → the browser enters full screen and the gate clears; press Escape → the blocking overlay returns, kiosk content is inert to pointer and keyboard, and only the gate and the hidden hotspot respond; tap the gate again → full screen returns and the overlay clears → AC-4
- [x] Open the kiosk in a browser without the Fullscreen API → a blocking Indonesian notice explains that full screen is unavailable → AC-4
- [x] Open `/receipt-generator` at 1024x768 and at tablet width → the gate, overlay, and hotspot render without horizontal overflow, and the hotspot occupies the invisible 56 px bottom left area → AC-4, AC-5
- [x] Click the bottom left hotspot twice, then three times spread over three seconds → the `Keluar dari Kios` modal does not open; click it three times within two seconds → the modal opens, asks for email and password, and cancel or Escape closes it → AC-5
- [x] Submit a valid active `admin` email and password in the exit modal → redirects to `/login` with the Indonesian flash message, the session row ends with `kiosk_exit_modal`, `terminated_by` is the authorizing admin, `active_session_id` is cleared, `kiosk.exit_authorized` names the admin as actor, the kiosk session is invalidated, and the CSRF token is regenerated → AC-5, AC-7
- [x] Submit a valid active `super_admin` account with two factor enabled using its password only → the exit succeeds, proving the password only rule → AC-5
- [x] Submit a wrong password, an inactive staff account, a `lobby_device` account, and an unknown email → each returns a `422` Indonesian error, writes `kiosk.exit_rejected`, and leaves the kiosk session running → AC-5, AC-7
- [x] Attempt the exit six times in one minute from one IP → the first five are evaluated and the sixth returns `429`, while the kiosk session stays running → AC-5
- [x] After the kiosk password is set, press `POST /logout` from the kiosk → `403`, and the shell renders no self logout control → AC-6
- [x] Log in with a `must_change_password` account, then log out from `/password/force-change` → the logout succeeds, the open row ends with `termination_reason = system`, and `active_session_id` is cleared → AC-6
- [x] Complete `/password/force-change` → `session()->regenerate()` runs, the stored session row and `active_session_id` follow the new id, and the kiosk continues to load and heartbeat without a lock mismatch → AC-2, AC-3, AC-6
- [x] Log out as staff from `/dashboard` → the staff logout behaves exactly as before this feature → AC-6
- [x] Inspect `activity_logs` after one start, one duplicate rejection, one inactive rejection, one lock mismatch revocation, one device deactivation revocation, one authorized exit, and one rejected exit → the six kiosk actions exist alongside `auth.login`, `auth.login_failed`, and `auth.logout`, failure reasons include `device_locked` and `device_inactive`, and `metadata` holds only role, device code or id, reason, request id, and the pinned description → AC-7
- [x] Inspect every kiosk response, flash message, and audit row → no password, PIN, recovery code, two factor secret, or Laravel session id appears anywhere → AC-7
- [x] Inspect the schema → no migration was added, `active_session_id` stays nullable and unique, and the new behavior uses only the spec 0002 columns → AC-1

## API / behaviour

- [x] `POST /bff/lobby-device/heartbeat` as a `lobby_device` → `200` with the success envelope and `data` exactly `{ status: 'active', server_time, last_activity_at }`, and the open row's `last_activity_at` plus `last_seen_at` advance → AC-3
- [x] Call the heartbeat unauthenticated, then as an Admin, then as a `lobby_device` with a mismatched lock → `401 UNAUTHENTICATED`, `403 FORBIDDEN`, then `401 UNAUTHENTICATED`, and the mismatched call does not advance any timestamp → AC-2, AC-3, AC-8
- [x] Call the heartbeat 61 times in one minute as one kiosk → the last call returns `429` with the standard envelope → AC-3, AC-8
- [x] `POST /kiosk/exit` without a CSRF token, then with missing fields → the first is rejected by CSRF, the second returns `422` with field errors, and neither ends the session → AC-5
- [x] Review the Inertia props for a `lobby_device` page → `kiosk.heartbeat_seconds`, `kiosk.exit_clicks`, and `kiosk.exit_click_window_ms` are present; review the same props for staff → they are absent → AC-4, AC-5, AC-8
- [x] `php artisan route:list` → `kiosk.receipt-generator`, `password.force-change`, `kiosk.exit`, `bff.lobby-device.heartbeat`, and the `/bff/*` routes show `lobby.lock`, and the heartbeat also shows `throttle:60,1` → AC-2, AC-8
- [x] Review `openapi/openapi.yaml` → the heartbeat path documents `KioskHeartbeatData`, the success envelope, and the `401`, `403`, and `429` responses, and the generated Wayfinder helper exists → AC-8
- [x] Review `config/bpr.php`, `.env.example`, and `.env.docker.example` → the four `KIOSK_*` keys exist with the documented defaults `30`, `3`, `2000`, and `5` → AC-8

## Commands

- [x] `php artisan test --compact tests/Feature/LobbyDeviceLockTest.php` → login, duplicate rejection, orphan cleanup, inactive device, request guard, heartbeat, exit, self logout, forced change rotation, and audit rows pass → AC-1, AC-2, AC-3, AC-5, AC-6, AC-7
- [x] `pnpm test --run kiosk` (Vitest) → full screen gate, blocking overlay, unsupported browser notice, hotspot window, modal states, and the heartbeat `401` notice pass → AC-3, AC-4, AC-5
- [x] `pnpm run api:types` then `pnpm run api:check` → the generated `open-api.d.ts` and Wayfinder helpers match the heartbeat contract → AC-8
- [x] `vendor/bin/pint --dirty --format agent` → PHP formatting is clean → AC-8
- [x] `composer types:check` → PHPStan reports no errors → AC-8
- [x] `pnpm run types:check` → `vue-tsc` reports no errors → AC-8
- [x] `pnpm run check` → Vite Plus lint, formatting, and Vitest pass → AC-8
- [x] `pnpm run build` → the production Vite bundle builds and the new kiosk components resolve → AC-4, AC-5, AC-8
- [x] `composer ci:check` → OpenAPI sync, Vitest, Pint, PHPStan, and the full Pest suite pass → AC-1 through AC-8
- [ ] On a clean checkout, `pnpm run build` then `php artisan test --compact` → the full Pest suite passes with `public/build/manifest.json` present → AC-8

## Acceptance-criteria coverage

- AC-1: successful login step, duplicate login step, orphan cleanup step, inactive device step, schema step, and the Pest suite.
- AC-2: mismatched lock step, deactivated device step, forced change rotation step, heartbeat guard steps, `route:list` step, and the Pest suite.
- AC-3: heartbeat refresh step, heartbeat API steps, revoked heartbeat step, end notice step, forced change rotation step, and the Vitest heartbeat test.
- AC-4: full screen gate step, unsupported browser step, layout step, Inertia props step, build command, and the Vitest gate tests.
- AC-5: hotspot step, valid exit step, two factor password only step, rejected exit step, rate limit step, CSRF step, layout step, Inertia props step, and the Vitest modal tests.
- AC-6: self logout step, forced change logout step, forced change rotation step, staff logout step, and the Pest suite.
- AC-7: duplicate, inactive, revocation, exit, and audit inspection steps, the secret sweep step, and the Pest suite.
- AC-8: heartbeat API steps, `route:list`, OpenAPI review, env and config review, and every command.
