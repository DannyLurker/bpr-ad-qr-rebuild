# 0009. Lobby Device Lock, Full Screen and Admin Exit

**Date**: 2026-12-10
**Updated**: 2026-12-11
**Status**: In Progress

## Summary

This spec locks each `lobby_device` account to one active kiosk session, so a shared kiosk credential cannot be used on two terminals at once. The kiosk runs in browser full screen with a blocking overlay whenever full screen is exited. Staff end a kiosk session through a hidden three click area at the bottom left and valid Admin credentials, which frees the account and returns the terminal to the login screen. A kiosk that crashes or closes its browser keeps its session until staff end it from the back office (feature 14).

## Requirements

**User stories**:

- As a bank security officer, I want each Lobby Device account restricted to one active kiosk session, so a shared kiosk credential cannot be used on two terminals at once.
- As a kiosk operator, I want the kiosk to stay in full screen and block interaction when full screen is exited, so customers cannot navigate away from the transaction surface.
- As an Admin or Super Admin, I want a concealed exit control on the kiosk that accepts my credentials and ends the kiosk session cleanly, so a stuck or handed over terminal can return to login without a back office trip.
- As an auditor, I want session start, rejection, revocation, and admin exit recorded in `activity_logs` with minimal metadata and no secrets.

**Acceptance criteria**:

- **AC-1**: Single active session at login. A valid `lobby_device` login is rejected when the device already has an open `lobby_device_sessions` row (`ended_at = null`). The login returns a specific Indonesian message, no new session row is written, `active_session_id` is unchanged, and the existing kiosk keeps working. When no open row exists (there is no row, or the latest row has ended), the login proceeds and clears any orphan `active_session_id` first. A `lobby_device` account whose `lobby_devices` row is missing, inactive, or soft deleted is rejected with a specific Indonesian message and audited.
- **AC-2**: Request guard. On every authenticated request from a `lobby_device`, `App\Http\Middleware\EnsureLobbyDeviceSession` (alias `lobby.lock`) compares the current Laravel session id with `lobby_devices.active_session_id` and verifies the device is active and not soft deleted. A mismatch revokes only the current request session: `302 /login` for web and Inertia, `401 UNAUTHENTICATED` for `/bff/*`, with `kiosk.session_revoked` logged, and the legitimate open row and lock stay untouched. An inactive or soft deleted device ends its open session row with `ended_at`, `termination_reason = system`, and a cleared `active_session_id` before it revokes the request the same way. A match updates `lobby_device_sessions.last_activity_at`, `lobby_devices.last_seen_at`, and `lobby_devices.last_ip_address`. The guard also runs on `/password/force-change`, and the forced password change updates the stored session id after `session()->regenerate()`.
- **AC-3**: Heartbeat and ended session notice. `POST /bff/lobby-device/heartbeat` is authenticated as a `lobby_device`, returns the standard success envelope, and updates the open session's `last_activity_at` plus the device's `last_seen_at`. The kiosk shell calls it every configured 30 seconds. A `401` response shows a blocking `Sesi Kios Berakhir` overlay with a `Masuk Kembali` action that returns to `/login`. The heartbeat is informational, it never extends or expires the lock.
- **AC-4**: Full screen enforcement. `KioskLayout` renders a blocking gate whenever `document.fullscreenElement` is null. On first load the gate shows `Aktifkan Layar Penuh`, and the tap calls the browser Fullscreen API. While not full screen, the kiosk content is inert and the overlay blocks pointer and keyboard interaction; only the gate control and the hidden exit hotspot stay operable. Exiting full screen at any time restores the overlay, and reentering clears it. A browser without the Fullscreen API shows a blocking Indonesian notice. The gate lives in the shared kiosk shell, so every `kiosk/*` page inherits it.
- **AC-5**: Admin exit. `#status` in `KioskLayout` hosts an invisible 56px bottom left hot area. Three clicks within the configured 2 seconds open the `Keluar dari Kios` modal. The modal collects a staff email and password and posts to `POST /kiosk/exit` with `useForm`. The route uses `auth`, `active`, `role:lobby_device`, `lobby.lock`, CSRF, and 5 attempts per minute per IP. Valid active `super_admin` or `admin` credentials (password only, even when the account has two factor enabled) terminate the current session in one transaction: set `ended_at`, `termination_reason = kiosk_exit_modal`, `terminated_by` to the authorizing admin, clear `active_session_id`, and write `kiosk.exit_authorized` with the admin as actor. The response logs out the kiosk session, invalidates it, regenerates the CSRF token, and redirects to `/login` with an Indonesian flash message. Invalid, inactive, or non staff credentials return a `422` Indonesian error, write `kiosk.exit_rejected`, and leave the kiosk session running.
- **AC-6**: Self logout. `POST /logout` for a `lobby_device` with `must_change_password = false` returns `403`, and the kiosk shell renders no self logout control. While `must_change_password = true`, self logout stays available on `/password/force-change` so an operator can leave an abandoned temporary password; that logout closes the open session row with `termination_reason = system` and clears `active_session_id`. Staff logout is unchanged.
- **AC-7**: Audit and secrets. Append only `activity_logs` rows record `kiosk.session_started`, `kiosk.login_rejected_active`, `kiosk.login_rejected_inactive`, `kiosk.session_revoked`, `kiosk.exit_authorized`, and `kiosk.exit_rejected`. The existing `auth.login`, `auth.login_failed`, and `auth.logout` rows remain, and the failure reasons gain `device_locked` and `device_inactive`. Metadata stays minimal: role, device code or id, reason, request id, description. No password, PIN, recovery code, two factor secret, or plaintext credential is ever logged or returned.
- **AC-8**: Contract, configuration, and gates. The heartbeat route is documented in `openapi/openapi.yaml` with the standard envelope and `401`, `403`, `429`; generated `open-api.d.ts` and Wayfinder stay current (`pnpm run api:check`). The web exit route is available through Wayfinder. `config/bpr.php` exposes the kiosk timing keys with env overrides, and both env examples list them. `php artisan route:list` shows `lobby.lock` on the kiosk, heartbeat, exit, and `/bff/*` routes. `composer ci:check`, `pnpm run check`, `pnpm run types:check`, `pnpm run build`, and the Pest and Vitest suites pass.

## Decision

**Chosen option**: Option 1: database backed single session lock with explicit end, a web route for the credentialed Admin exit, a BFF heartbeat, and full screen enforcement in the shared kiosk shell.

The kiosk session is a `lobby_device_sessions` row mirrored by `lobby_devices.active_session_id`. A `Login` listener starts it, `EnsureLobbyDeviceSession` guards every kiosk request, and a 30 second heartbeat keeps the activity timestamps current. A session ends only through the hidden Admin exit, the forced change self logout, or the remote termination in feature 14. `KioskLayout` owns the full screen gate, the blocking overlay, the hidden exit hotspot, and the exit modal. The exit posts to the web route `POST /kiosk/exit`, while the heartbeat posts to the BFF route `POST /bff/lobby-device/heartbeat`. No new database tables or columns are needed.

**Implementation skills**: `laravel-best-practices` (`laravel/boost`, `.agents/skills/laravel-best-practices/`) · `testing-best-practices` (`laravel/boost`, `.agents/skills/testing-best-practices/`) · `fortify-development` (`laravel/boost`, `.agents/skills/fortify-development/`) · `wayfinder-development` (`laravel/boost`, `.agents/skills/wayfinder-development/`) · `inertia-vue-development` (`laravel/boost`, `.agents/skills/inertia-vue-development/`) · `tailwindcss-development` (`laravel/boost`, `.agents/skills/tailwindcss-development/`)

## Rationale

Reasoning and options: see [rationale.md](rationale.md).

## Feature design

**Data model sketch**:

This feature adds zero migrations. It uses existing columns from spec 0002:

1. `lobby_devices.active_session_id` (`varchar(255)`, nullable, unique) stores the current Laravel session id. It is cleared in the same transaction that ends the open session row.
2. `lobby_devices.last_ip_address` (`varchar(45)`, nullable) and `last_seen_at` (`timestamp`, nullable) are refreshed by the heartbeat and the request guard.
3. `lobby_device_sessions` holds one row per successful kiosk login: `session_id` (unique), `ip_address`, `user_agent`, `started_at`, `last_activity_at`, `ended_at`, `termination_reason`, and `terminated_by`. The existing unique index on `session_id` and the index on `(lobby_device_id, ended_at)` support the lock checks.
4. `activity_logs` holds the six kiosk actions. `activity_logs` and `lobby_device_sessions` keep their existing append only and transaction rules.
5. `settings` is unchanged. The timing values live in `config/bpr.php`.

**State transitions**:

A kiosk session moves through these states:

1. `available`: no open row, `active_session_id = null`, a login may start a session.
2. `active`: one open row with `ended_at = null`, and `active_session_id` equals the current Laravel session id.
3. `ended`: the row has `ended_at`, with `kiosk_exit_modal` for an Admin exit, `system` for a forced change self logout or a deactivated device, and `remote_admin` reserved for feature 14. The lock is cleared.
4. `revoked`: the current session id does not match the stored lock, or the device was deactivated. A mismatch logs out only that request with `kiosk.session_revoked` and leaves the legitimate lock untouched. A deactivated device ends its open row as `system`, clears the lock, and logs out the request.

A successful login while `active` is rejected. A login is allowed when no open row exists, and any orphan `active_session_id` is cleared first. The check and the write run inside one `DB::transaction()` with `lockForUpdate()` on the device row, so two simultaneous logins cannot both start.

**API surface**:

| Endpoint / Route                                                  | Method       | Key inputs                | Key outputs                                           | Auth / middleware                                                            | Key errors                                                            |
| ----------------------------------------------------------------- | ------------ | ------------------------- | ----------------------------------------------------- | ---------------------------------------------------------------------------- | --------------------------------------------------------------------- |
| `/login` (`login.store`)                                          | `POST`       | `email`, `password`       | `302` role home, or a validation error                | Fortify `guest`, `throttle:login`                                            | `422` with the specific device lock or device inactive message, `429` |
| `/receipt-generator` (`kiosk.receipt-generator`)                  | `GET`        | Session cookie            | `kiosk/ReceiptGenerator` inside the full screen shell | `auth`, `active`, `password.changed`, `role:lobby_device`, `lobby.lock`      | `302 /login`, `403` staff                                             |
| `POST /logout` (`logout`)                                         | `POST`       | CSRF token                | `302 /login`                                          | `auth` plus the self logout policy                                           | `403` for a `lobby_device` without a forced change                    |
| `POST /kiosk/exit` (`kiosk.exit`)                                 | `POST`       | Admin `email`, `password` | `302 /login` plus a flash message                     | `auth`, `active`, `role:lobby_device`, `lobby.lock`, CSRF, exit rate limiter | `422` invalid or non staff credentials, `429` too many attempts       |
| `POST /bff/lobby-device/heartbeat` (`bff.lobby-device.heartbeat`) | `POST`       | Session cookie            | `ApiSuccessEnvelope` with `KioskHeartbeatData`        | `auth`, `active`, `role:lobby_device`, `lobby.lock`, `throttle:60,1`         | `401 UNAUTHENTICATED`, `403 FORBIDDEN`, `429`                         |
| `/password/force-change` (`password.force-change`)                | `GET`, `PUT` | New password              | Forced change page or role home                       | `auth`, `active`, `lobby.lock`                                               | `422`, `302 /login` on a lock mismatch                                |

`KioskHeartbeatData` is exactly `{ status: 'active', server_time: string, last_activity_at: string }`. It never returns the session id, customer data, or credentials.

**Value sourcing**:

| Action                      | Value produced or displayed                     | Source                                                                                                                                                                          |
| --------------------------- | ----------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Current kiosk session id    | The Laravel session id compared to the lock     | `$request->session()->getId()` after login and after `session()->regenerate()`                                                                                                  |
| Active lock                 | Device row lock value                           | `lobby_devices.active_session_id` loaded from `$request->user()->lobbyDevice`                                                                                                   |
| Device state for revocation | Active and soft deleted check, open row cleanup | The `lobby_devices` row loaded by `user_id` with `withTrashed()`                                                                                                                |
| Heartbeat response          | `status`, `server_time`, and `last_activity_at` | Fixed literal `active`; `now()` on the server; the open row's `last_activity_at` after the touch                                                                                |
| Heartbeat interval          | `30` seconds on the client                      | `config('bpr.kiosk.heartbeat_seconds')` shared by `HandleInertiaRequests` as `kiosk.heartbeat_seconds` for `lobby_device` only                                                  |
| Exit click count and window | Three clicks in two seconds on the client       | `config('bpr.kiosk.exit_clicks')` and `config('bpr.kiosk.exit_click_window_ms')`, shared as `kiosk.exit_clicks` and `kiosk.exit_click_window_ms`                                |
| Exit rate limit             | Attempts per minute per IP                      | `config('bpr.kiosk.exit_rate_limit_per_minute')` checked by the controller with `RateLimiter`                                                                                   |
| Authorizing admin           | Admin user record                               | Request body `email` and `password`, lowercased and trimmed, verified with `Hash::check`, then checked for active, not trashed, and `RoleCode::Admin` or `RoleCode::SuperAdmin` |
| Client IP                   | Audit and session IP                            | `$request->ip()` through the trusted proxy setup from spec 0001                                                                                                                 |
| Termination reason          | Session row reason                              | `TerminationReason::KioskExitModal` or `TerminationReason::System`                                                                                                              |
| Device identity             | Header and audit                                | `$request->user()->lobbyDevice` `device_code`, `device_name`, `location`                                                                                                        |
| Full screen state           | Gate and overlay                                | `document.fullscreenElement` on the client                                                                                                                                      |
| Exit success message        | Login flash                                     | Fixed Indonesian string in the controller                                                                                                                                       |

**Key invariants**:

- At most one open `lobby_device_sessions` row exists per device, and `lobby_devices.active_session_id` mirrors it. Both change in one transaction.
- A `lobby_device` request is valid only when the session id matches and the device is active and not soft deleted.
- A session ends only through the Admin exit, the forced change self logout, or the feature 14 remote termination. There is no time based expiry, so the lock never expires on its own.
- A successful kiosk login never uses a remember cookie. The authenticator forces `remember = false` for `lobby_device`.
- Full screen is enforced on the kiosk shell, not inside individual pages. The overlay blocks pointer and keyboard interaction while leaving the gate and the exit hotspot operable.
- `POST /logout` is blocked for a `lobby_device` only when `must_change_password` is false.
- The exit modal never creates a staff session. Admin credentials are verified in place.
- `activity_logs` never contains a password, PIN, recovery code, two factor secret, or session id.
- The heartbeat and exit routes stay reachable while `must_change_password` is true, so the lock can be released before the password is changed.

**Security model**:

- **Session isolation**: the account to device binding is one to one (`lobby_devices.user_id` is unique). The active session id is the only key that keeps the kiosk logged in. A second login is rejected while the lock is held, so a shared kiosk credential cannot serve two terminals.
- **Device state**: a missing, inactive, or soft deleted device row rejects login. An inactive or soft deleted device also ends its open row and clears the lock on the next request, so reactivation cannot inherit a dead session. This keeps feature 14 and 15 deactivation effective immediately.
- **Admin gate**: the exit endpoint accepts only active `super_admin` or `admin` credentials and never issues an admin session. Password checks use `Hash::check` and the same lowercased email rule as Fortify. Two factor enabled accounts are allowed by password only because the action ends a kiosk session on a physically controlled LAN; the tradeoff is recorded in the rationale.
- **Abuse control**: the exit route is limited to 5 attempts per minute per IP, and the login route keeps Fortify's 5 per minute limiter. Rejected exits and logins are audited.
- **Secret discipline**: no password, PIN, recovery code, two factor secret, or session id is written to an audit row or returned in a response. The heartbeat response carries only a status and timestamps.
- **Full screen is not a security boundary**: it is a deterrent against casual customer navigation. The real control is the session lock plus the credential gated exit.

**Configuration required**:

- `KIOSK_HEARTBEAT_SECONDS`: interval between kiosk heartbeats in seconds, default `30`.
- `KIOSK_EXIT_CLICKS`: clicks required to open the exit modal, default `3`.
- `KIOSK_EXIT_CLICK_WINDOW_MS`: window for those clicks in milliseconds, default `2000`.
- `KIOSK_EXIT_RATE_LIMIT_PER_MINUTE`: exit attempts allowed per IP per minute, default `5`.
- All four keys live under `bpr.kiosk` in `config/bpr.php` and are listed in `.env.example` and `.env.docker.example`.

**Critical test scenarios**:

- Happy path: a `lobby_device` logs in, a session row and lock are written, `/receipt-generator` renders the shell, the heartbeat updates the timestamps, and three clicks plus valid Admin credentials end the session, clear the lock, log the exit, and redirect to `/login`, verifies **AC-1**, **AC-3**, **AC-5**, **AC-7**.
- Duplicate login: a second valid login while the first session is open returns the specific Indonesian message, leaves the first session untouched, and writes `kiosk.login_rejected_active`, verifies **AC-1**, **AC-7**.
- Orphan lock: leave `active_session_id` set with no open session row, then log in again, the orphan lock is cleared and the new session starts, verifies **AC-1**.
- Revocation: change `active_session_id`, the next web request returns `302 /login` and the next `/bff/*` request returns `401 UNAUTHENTICATED`, while the stored lock stays untouched, verifies **AC-2**, **AC-7**.
- Device deactivation: deactivate or soft delete the device, the open row ends with `termination_reason = system`, `active_session_id` is cleared, and the next request returns `302 /login` or `401 UNAUTHENTICATED`, verifies **AC-2**, **AC-7**.
- Full screen gate: the shell renders the gate when `fullscreenElement` is null, blocks the page while not full screen, clears after `requestFullscreen()`, and returns after Escape, verifies **AC-4**.
- Exit failures: invalid, inactive, or non staff credentials return `422`, write `kiosk.exit_rejected`, and leave the kiosk session running; the sixth attempt in a minute returns `429`, verifies **AC-5**, **AC-7**.
- Self logout: a lobby device gets `403` on `POST /logout` after the password is set, but can log out from `/password/force-change` while `must_change_password` is true, verifies **AC-6**.
- Forced change rotation: changing the password updates the session row and lock to the regenerated id, and the kiosk continues to work, verifies **AC-2**, **AC-6**.
- Contract and gates: OpenAPI, Wayfinder, `api:check`, `composer ci:check`, `pnpm run check`, `pnpm run types:check`, `pnpm run build`, and the full Pest and Vitest suites pass, verifies **AC-8**.

## Build plan

Following Tracer Bullet, the first slice makes one kiosk session start, guard, heartbeat, and end work end to end before the shell is polished. Each task tags the ACs it satisfies.

1. [x] **Session lifecycle core**: add the `bpr.kiosk` config keys and both env examples, create `App\Services\Kiosk\KioskSessionService` (start, current, touch, end) and `KioskActivityLogger`, and wire a dedicated `KioskSessionLifecycleListener` to the `Login` and `Logout` events. The service writes the session row and lock in one transaction, forces `remember = false` for lobby devices, and ends the row with the right reason, satisfies **AC-1**, **AC-6**, **AC-7**.
2. [x] **Login gate and request guard**: extend the Fortify authenticator to reject a duplicate lock while an open session exists and a missing or inactive device with the specific Indonesian messages and failure reasons `device_locked` and `device_inactive`. Create `App\Http\Middleware\EnsureLobbyDeviceSession` (alias `lobby.lock`), register it in `bootstrap/app.php`, apply it to the kiosk, force change, exit, heartbeat, and `/bff/*` routes, and update `ForcePasswordChangeController` to rotate the stored session id after `session()->regenerate()`, satisfies **AC-1**, **AC-2**, **AC-6**, **AC-7**.
3. [x] **Admin exit and self logout policy**: create `POST /kiosk/exit` with a form request, a dedicated admin credential checker, a per IP `RateLimiter`, one transaction that ends the session and clears the lock, `kiosk.exit_authorized` and `kiosk.exit_rejected` audit rows, session invalidation, CSRF regeneration, and the login flash. Block `POST /logout` for lobby devices except while `must_change_password` is true, satisfies **AC-5**, **AC-6**, **AC-7**.
4. [x] **Heartbeat contract**: add `POST /bff/lobby-device/heartbeat`, the `KioskHeartbeatData` schema, the OpenAPI path, and the generated types and Wayfinder helpers, satisfies **AC-3**, **AC-8**.
5. [x] **Kiosk shell**: restructure `KioskLayout` so the shell content can be inert while the full screen gate and the `#status` hotspot stay operable. Add `useKioskFullscreen`, `useKioskHeartbeat`, `KioskFullscreenGate`, `KioskSessionEndedOverlay`, `KioskExitHotspot`, and `KioskExitDialog` under `resources/js/components/kiosk/` and `resources/js/composables/`, render the Indonesian copy, share the kiosk config through `HandleInertiaRequests`, and remove the temporary `Keluar` button, satisfies **AC-3**, **AC-4**, **AC-5**, **AC-6**.
6. [x] **Verification**: add the Pest feature tests for login, duplicate rejection, orphan cleanup, guard, heartbeat, exit, self logout, forced change, and audit rows; add the Vitest tests for the full screen gate, overlay, hotspot window, modal states, and heartbeat 401; update the source scan that expects `kiosk-logout-button`; run the manual `1024x768` check; run `vendor/bin/pint --dirty --format agent`, `composer ci:check`, `pnpm run check`, `pnpm run types:check`, `pnpm run api:check`, `pnpm run build`, and the full suites, satisfies **AC-1**, **AC-2**, **AC-3**, **AC-4**, **AC-5**, **AC-6**, **AC-7**, **AC-8**.

## Consequences

**Positive**:

- Closes the shared kiosk credential risk at login and on every request.
- The lock never expires behind a working kiosk, so a slow network or a paused browser tab cannot hand the session to a second terminal.
- The full screen gate lives in the shared shell, so future kiosk pages inherit it.
- The admin exit gives branch staff a local recovery path without waiting for feature 14.

**Negative / tradeoffs**:

- A kiosk that crashes or closes its browser keeps the device locked until staff end the session remotely in feature 14. Until that feature ships, the interim recovery is a database update.
- The kiosk still depends on the heartbeat to show the ended notice and refresh the activity timestamps; a network outage delays that notice, but it does not affect the lock.
- Staff accounts with two factor can authorize an exit with password only. This is a deliberate tradeoff for a physically controlled LAN and is recorded for review.
- The force change page keeps self logout as an exception, which is one more rule to test.
- Full screen cannot be enforced by the server. A local user who controls the browser can still leave full screen; the overlay is a deterrent, not a security boundary.

**Neutral**:

- No database migration, no new dependency, and no change to the `settings` row.
- `lobby.lock` does nothing for staff roles because only lobby device rows carry `active_session_id`.
- Feature 14 will reuse the same transaction and the `remote_admin` reason for remote termination.

## Follow-up

- [ ] In feature 14 (`Settings & lobby device session control`), reuse `KioskSessionService` for remote termination with `TerminationReason::RemoteAdmin` and the same lock clearing transaction. Until then, a kiosk that crashes after its browser session is gone can only be unlocked with a database update.
- [ ] In feature 16 (`Activity & transaction log viewers`), include the six kiosk actions and confirm no secrets appear in the exit metadata.
- [ ] Confirm the hidden exit hotspot placement during QA at `1024x768` and tablet width, and that it stays reachable behind the full screen overlay.
- [ ] Decide whether the kiosk should display a connection warning when heartbeats fail repeatedly, or whether the ended notice is enough.
- [ ] Consider a follow up spec for a staff two factor code on the exit modal if the bank requires a stricter exit gate.
