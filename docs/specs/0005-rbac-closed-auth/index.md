# 0005. RBAC, Closed Auth, and Session Security

**Date**: 2026-12-06
**Status**: In Progress

## Summary

This spec locks down application authentication for internal bank operations and enforces strict Role Based Access Control (RBAC) across `super_admin`, `admin`, and `lobby_device` accounts. It disables starter kit public registration, email verification, public password reset emails, and user self-deletion, configures a `540`-minute (9-hour) operating session lifetime, enforces active-account (`is_active`) and `must_change_password` guards across both Laravel middleware and Inertia navigation, isolates back-office routes from the `/receipt-generator` lobby kiosk route, and logs every login, failed login, logout, session revocation, and password change with proxy-resolved client IPs into `activity_logs`.

## Requirements

**User stories**:

- As a `Super Admin`, I want public signup, self-service password reset, email verification, and self-deletion completely disabled so only provisioned bank staff and lobby devices can ever access the system.
- As a security reviewer, I want deactivated or soft-deleted users, roleless users, and accounts with `must_change_password = true` blocked immediately on both Inertia pages and `/bff/*` endpoints, and every authentication event recorded with the real LAN client IP in `activity_logs`.
- As a bank operator (`Admin`, `Super Admin`, or `Lobby Device`), I want login to route me automatically to my role-appropriate workspace (`/dashboard`, `/receipt-generator`, or `/password/force-change` when required) without exposing staff tools to kiosk stations.

**Acceptance criteria**:

- **AC-1**: `config/fortify.php` disables `Features::registration()`, `Features::resetPasswords()`, `Features::emailVerification()`, and `Features::passkeys()` (keeping `twoFactorAuthentication` strictly for staff roles); `FortifyServiceProvider` removes `registerView`, `verifyEmailView`, `requestPasswordResetLinkView`, and `resetPasswordView`; `App\Models\User` drops `implements MustVerifyEmail` and passkey support; `DELETE /settings/profile` (`profile.destroy`) and `DeleteUser` UI are removed; and `GET /register`, `POST /register`, `GET /forgot-password`, `POST /forgot-password`, `GET /reset-password/{token}`, `POST /reset-password`, `GET /email/verify`, and `POST /email/verification-notification` return `404` while `GET /` redirects guests to `/login` and authenticated users to their role home.
- **AC-2**: `Fortify::authenticateUsing(...)` validates credentials via `Hash::check` on lowercased trimmed email, rejects inactive (`is_active === false`), soft-deleted, or roleless (`! $user->role?->code instanceof RoleCode`) accounts, and `App\Http\Middleware\EnsureActiveUser` (alias `'active'`) enforces `is_active === true`, `! $user->trashed()`, and a valid `RoleCode` on every authenticated web/Inertia and `/bff/*` request—immediately invalidating the session and redirecting to `/login` (or returning `401 UNAUTHENTICATED` on `/bff/*`) when an already logged-in user is deactivated.
- **AC-3**: `App\Http\Middleware\EnsurePasswordChanged` (alias `'password.changed'`) blocks users with `must_change_password === true` from all protected pages, Fortify `/user/*` security endpoints, and `/bff/*` routes (except `GET/PUT /password/force-change` and `POST /logout`), redirecting web/Inertia callers to `/password/force-change` and returning `403 FORBIDDEN` on `/bff/*`; `GET /password/force-change` renders `auth/ForcePasswordChange` in Indonesian (`PUT /password/force-change` validates `Password::defaults()` + `confirmed`, rejects reusing the current password via `Hash::check`, clears `must_change_password = false`, sets `password_changed_at = now()`, regenerates the session ID, logs `auth.password_forced_change`, and redirects to role home), and `resources/js/lib/authGuard.ts` blocks client-side Inertia navigation away from `/password/force-change` while `must_change_password` is `true`.
- **AC-4**: `App\Http\Middleware\EnsureUserRole` (alias `'role'`) isolates every route by `App\Enums\RoleCode` (throwing `InvalidArgumentException` on misconfigured role names and aborting `403` for unauthorized roles): `/dashboard` and `/settings/*` (`profile.*`, `security.edit`, `user-password.update`, `appearance.edit`) plus staff Fortify `/user/*` endpoints require `role:super_admin,admin`; `/receipt-generator` (`kiosk.receipt-generator`) requires `role:lobby_device` and renders `resources/js/pages/kiosk/ReceiptGenerator.vue` with `layout: null` in `resources/js/app.ts` (no `AppLayout` sidebar); `/bff/contract-ping` and `/bff/master-data/*` require `['auth', 'active', 'password.changed', 'role:super_admin,admin,lobby_device', 'throttle:60,1']` (`403` listed in `openapi/openapi.yaml` on `/bff/contract-ping`); and custom Fortify `LoginResponse` / `TwoFactorLoginResponse` redirect by role (`/password/force-change` -> `/receipt-generator` -> `/dashboard`, honoring `intended` only when compatible with the user's role).
- **AC-5**: `config/session.php` sets default `lifetime` to `(int) env('SESSION_LIFETIME', 540)` (9 hours, `8 AM` to `5 PM`, aligned in `.env.example` and `.env.docker.example`) with `http_only = true` and `same_site = 'lax'`.
- **AC-6**: Auth event listeners (`App\Listeners\AuthActivityAuditListener` subscribed to `Login`, `Failed`, and `Logout` on the `'web'` guard) and password-update controllers record `users.last_login_ip` / `users.last_login_at` (using `$request->ip()` resolved via `TrustProxies`) and write immutable `activity_logs` rows for `auth.login`, `auth.login_failed` (`metadata.reason`: `'invalid_credentials' | 'inactive_account' | 'deleted_account' | 'unknown_user'`), `auth.logout`, `auth.session_revoked_inactive`, `auth.password_forced_change`, and `auth.password_changed` (alongside `password_changed_at = now()` on voluntary password updates) without ever logging plaintext passwords or secrets.
- **AC-7**: `HandleInertiaRequests` shares sanitized `auth.user` (`id`, `name`, `email`, `is_active`, `must_change_password`, `role: { id, code, name }`), `resources/js/types/auth.ts` and `resources/js/composables/useAuth.ts` expose typed role helpers, `Login.vue` and `settings/Profile.vue` remove public signup, forgot-password, email-verification, and self-deletion links/controls, Wayfinder + OpenAPI types stay in sync (`pnpm run api:check`), and all Pest, Vitest, Pint, PHPStan, and `vp check` gates (`composer ci:check`) pass cleanly.

## Decision

**Chosen option**: Option 1: Hardened Fortify closed-auth configuration, dedicated `active` / `password.changed` / `role` middleware, role-aware Inertia guards, and event-driven `activity_logs` auditing.

Keep Fortify's login, throttling, and optional staff 2FA pipeline while disabling `registration`, `resetPasswords`, `emailVerification`, `passkeys`, and profile self-deletion; enforce `EnsureActiveUser`, `EnsurePasswordChanged`, and `EnsureUserRole` middleware across Inertia and `/bff/*` routes paired with an Inertia navigation guard; set `540`-minute sessions; and audit all authentication lifecycle events with proxy-resolved client IPs into `activity_logs`.

**Implementation skills**: `laravel-best-practices` (`laravel/boost`, `.agents/skills/laravel-best-practices/`) · `testing-best-practices` (`laravel/boost`, `.agents/skills/testing-best-practices/`) · `wayfinder-development` (`laravel/boost`, `.agents/skills/wayfinder-development/`) · `inertia-vue-development` (`laravel/boost`, `.agents/skills/inertia-vue-development/`)

## Rationale

Reasoning and options: see [rationale.md](rationale.md).

## Feature design

**Data model & shared state sketch**:

This feature introduces **zero new database migrations** (all `users`, `roles`, and `activity_logs` columns were created in spec `0002`). It defines shared auth props, middleware contracts, and audit payloads:

1. **Inertia `auth.user` shared prop** (`App\Http\Middleware\HandleInertiaRequests` & `resources/js/types/auth.ts`):
    - `id`: `int`
    - `name`: `string`
    - `email`: `string`
    - `is_active`: `bool`
    - `must_change_password`: `bool`
    - `role`: `{ id: int, code: 'super_admin' | 'admin' | 'lobby_device', name: string } | null`
    - Sensitive user columns (`password`, `two_factor_secret`, `two_factor_recovery_codes`, `remember_token`) remain hidden and excluded.
2. **Backend middleware aliases** (registered in `bootstrap/app.php` and enforced on `web` / route groups):
    - `active` -> `App\Http\Middleware\EnsureActiveUser` (also enforces active status across authenticated `web` / Fortify requests except `logout` and `up`).
    - `password.changed` -> `App\Http\Middleware\EnsurePasswordChanged` (also enforces forced password change across authenticated `web` / Fortify requests except `logout`, `password.force-change*`, and `up`).
    - `role` -> `App\Http\Middleware\EnsureUserRole` (`role:super_admin,admin`, `role:lobby_device`, `role:super_admin,admin,lobby_device`).
    - `staff.fortify` -> `App\Http\Middleware\EnsureStaffOnlyFortifyAccess` (protects Fortify's `/user/*` routes with `active` + `password.changed` + `role:super_admin,admin` so `lobby_device` and `must_change_password` accounts cannot bypass route isolation).
3. **`activity_logs` audit actions** (written via `App\Models\ActivityLog` fillable columns; never stores plaintext passwords):
    - `auth.login`: `actor_user_id`, `actor_role_id`, `lobby_device_id` (if linked), `target_type: 'user'`, `target_id: (string) $user->id`, `ip_address`, truncated `user_agent` (`512`), `metadata: { role, must_change_password, request_id, description }`.
    - `auth.login_failed`: `actor_user_id: null`, `actor_role_id: null`, `target_type: 'user'`, `target_id: ?string` (matched user ID if found), `ip_address`, truncated `user_agent`, `metadata: { email, reason: 'invalid_credentials' | 'inactive_account' | 'deleted_account' | 'unknown_user', request_id, description }`.
    - `auth.logout`: `actor_user_id`, `actor_role_id`, `lobby_device_id`, `target_type: 'user'`, `target_id: (string) $user->id`, `ip_address`, truncated `user_agent`, `metadata: { role, request_id, description }`.
    - `auth.session_revoked_inactive`: `actor_user_id`, `actor_role_id`, `lobby_device_id`, `target_type: 'user'`, `target_id: (string) $user->id`, `ip_address`, truncated `user_agent`, `metadata: { reason: 'inactive_or_deleted', request_id, description }`.
    - `auth.password_forced_change` & `auth.password_changed`: `actor_user_id`, `actor_role_id`, `lobby_device_id`, `target_type: 'user'`, `target_id: (string) $user->id`, `ip_address`, truncated `user_agent`, `metadata: { request_id, description }`.

**Route & API surface**:

| Endpoint / Route                                                       | Method                | Key inputs                              | Key outputs                                                                                 | Auth / Middleware                                                                            | Key errors                                                                             |
| ---------------------------------------------------------------------- | --------------------- | --------------------------------------- | ------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------- |
| `/` (`home`)                                                           | `GET`                 | Session cookie                          | `302` redirect to `/login`, `/password/force-change`, `/receipt-generator`, or `/dashboard` | Public (`web`)                                                                               | None                                                                                   |
| `/login` (`login`, `login.store`)                                      | `GET`, `POST`         | `email`, `password`, `remember`         | `auth/Login` page or `302` role-aware redirect                                              | `guest` / Fortify `throttle:login` (`5/min`)                                                 | `422` invalid/inactive credentials, `429` rate limit                                   |
| `/logout` (`logout`)                                                   | `POST`                | CSRF token                              | `302` redirect to `/login` + `auth.logout` log                                              | `auth`                                                                                       | `419` CSRF mismatch                                                                    |
| `/password/force-change` (`password.force-change`)                     | `GET`                 | Session cookie                          | `auth/ForcePasswordChange` Inertia page (`AuthLayout`)                                      | `auth`, `active` (exempt from `password.changed`)                                            | `302` to role home if `must_change_password` is `false`                                |
| `/password/force-change` (`password.force-change.update`)              | `PUT`                 | `password`, `password_confirmation`     | `302` role home + `must_change_password = false` + session regenerate                       | `auth`, `active`, `throttle:6,1`                                                             | `422` weak password or matches current password                                        |
| `/dashboard` (`dashboard`)                                             | `GET`                 | Session cookie                          | `Dashboard` Inertia page (`AppLayout`)                                                      | `auth`, `active`, `password.changed`, `role:super_admin,admin`                               | `302` `/login` or `/password/force-change`, `403` `lobby_device`                       |
| `/settings/*`                                                          | `GET`, `PATCH`, `PUT` | Profile/password/security inputs        | Profile, security, or appearance Inertia pages (`profile.destroy` removed)                  | `auth`, `active`, `password.changed`, `role:super_admin,admin`                               | `302` `/password/force-change`, `403` `lobby_device`, `405` `DELETE /settings/profile` |
| `/receipt-generator` (`kiosk.receipt-generator`)                       | `GET`                 | Session cookie                          | `kiosk/ReceiptGenerator` minimal Inertia shell (`layout: null`)                             | `auth`, `active`, `password.changed`, `role:lobby_device`                                    | `302` `/login` or `/password/force-change`, `403` `admin`/`super_admin`                |
| `/bff/contract-ping`                                                   | `GET`                 | `X-Request-Id`                          | `ApiSuccessEnvelope` (`ContractPingData`)                                                   | `auth`, `active`, `password.changed`, `role:super_admin,admin,lobby_device`, `throttle:60,1` | `401 UNAUTHENTICATED`, `403 FORBIDDEN`, `429`                                          |
| `/bff/master-data/*`                                                   | `POST`                | `cif` or `account_number`, `projection` | `ApiSuccessEnvelope` (`MasterDataLookupData`)                                               | `auth`, `active`, `password.changed`, `role:super_admin,admin,lobby_device`, `throttle:60,1` | `401 UNAUTHENTICATED`, `403 FORBIDDEN`, `404`, `422`, `502`, `504`                     |
| `/register`, `/forgot-password`, `/reset-password/*`, `/email/verify*` | `ALL`                 | Any                                     | Disabled (closed auth)                                                                      | None                                                                                         | `404 Not Found`                                                                        |

**Value sourcing**:

| Action                                                  | Value produced / displayed                                                               | Source                                                                                                                                                                                                 |
| ------------------------------------------------------- | ---------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Client IP (`last_login_ip`, `activity_logs.ip_address`) | LAN client IPv4/IPv6                                                                     | `$request->ip()` resolved through spec `0001` `TrustProxies` + `config('trustedproxy.proxies')` and Nginx `X-Forwarded-For`                                                                            |
| Post-login target URL (`LoginResponse`)                 | Redirect path                                                                            | `password.force-change` when `must_change_password === true`; else compatible `session('url.intended')` or role home (`/receipt-generator` for `lobby_device`, `/dashboard` for `admin`/`super_admin`) |
| `must_change_password` current-password reuse check     | Validation rejection on `PUT /password/force-change`                                     | `Hash::check($password, $user->password)` checked server side in `ForcePasswordChangeRequest` / `ForcePasswordChangeController`                                                                        |
| `HandleInertiaRequests` `auth.user`                     | User + role summary (`id`, `name`, `email`, `is_active`, `must_change_password`, `role`) | Loaded from `$request->user()?->loadMissing('role')`                                                                                                                                                   |
| `SESSION_LIFETIME` default                              | `540` minutes (9 hours)                                                                  | `config/session.php` default `(int) env('SESSION_LIFETIME', 540)` + `.env.example` + `.env.docker.example`                                                                                             |
| Inactive-user session eviction                          | Immediate logout + `401` or `/login` redirect                                            | `EnsureActiveUser` checks `$user->is_active`, `! $user->trashed()`, and `$user->role?->code instanceof RoleCode`, setting `$request->attributes->set('auth.revoked_inactive', true)` before logout     |

**Key invariants**:

- Public self-registration (`/register`), email verification (`/email/verify*`, `MustVerifyEmail`), self-service password reset (`/forgot-password`, `/reset-password*`), and profile self-deletion (`DELETE /settings/profile`) are unreachable (`404`) and absent from UI components.
- No user can access any protected Inertia page, Fortify security action, or `/bff/*` endpoint while `is_active === false`, soft-deleted, roleless, or `must_change_password === true` (except `GET/PUT /password/force-change` and `POST /logout`).
- `lobby_device` accounts can never reach `/dashboard`, `/settings/*`, or Fortify `/user/*` endpoints (`403`), and staff accounts (`admin`, `super_admin`) can never reach `/receipt-generator` (`403`).
- `kiosk/ReceiptGenerator.vue` never mounts `AppLayout` (no back-office sidebar or user dropdown leaks into the kiosk surface).
- Plaintext passwords, current temporary passwords, recovery codes, and 2FA secrets are never written to `activity_logs` or Laravel application logs.

**Security model**:

- **Closed authentication**: Login accepts email + password (and optional staff 2FA); `Fortify::authenticateUsing` enforces lowercased trimmed email lookup, `Hash::check`, `is_active === true`, non-trashed status, and valid `RoleCode` within Fortify's constant-time `Timebox` and `5/min` rate limiter (`email|ip`).
- **Mid-session revocation**: `EnsureActiveUser` runs on every authenticated request so accounts deactivated or deleted by a Super Admin lose access immediately on their very next request rather than surviving for the remainder of the `540`-minute session.
- **Forced password rotation**: `ForcePasswordChangeController` rejects reusing the temporary password (`Hash::check`), updates `password` + `password_changed_at`, sets `must_change_password = false`, calls `$request->session()->regenerate()`, and logs `auth.password_forced_change`.
- **Network & proxy IP integrity**: `$request->ip()` respects `config/trustedproxy.php` (`TRUSTED_PROXIES`) and `bootstrap/app.php` `TrustProxies` headers so spoofed `X-Forwarded-For` headers from untrusted peers are ignored while valid Nginx-proxied LAN IPs are recorded in `users.last_login_ip` and `activity_logs.ip_address`.

**Configuration required**:

- `config/fortify.php`: remove `Features::registration()`, `Features::resetPasswords()`, and `Features::emailVerification()`.
- `config/session.php`: update default `'lifetime' => (int) env('SESSION_LIFETIME', 540)` and align `.env.docker.example` (`SESSION_LIFETIME=540`) with `.env.example`.
- `bootstrap/app.php`: register middleware aliases (`'active' => EnsureActiveUser::class`, `'password.changed' => EnsurePasswordChanged::class`, `'role' => EnsureUserRole::class`, `'staff.fortify' => EnsureStaffOnlyFortifyAccess::class`) and enforce `EnsureStaffOnlyFortifyAccess` / `active` / `password.changed` cleanly across Fortify `/user/*` endpoints.

**Critical test scenarios**:

- Closed auth surface & `540`-minute session config: `GET/POST /register`, `GET/POST /forgot-password`, `GET/POST /reset-password/*`, `GET /email/verify*`, `POST /email/verification-notification`, and `DELETE /settings/profile` all return `404`; `GET /` redirects guests to `/login` and authenticated users to role home; `config('session.lifetime')` defaults to `540`, verifies **AC-1**, **AC-5**.
- Active-account enforcement & proxy-resolved login audit: active staff/kiosk login updates `users.last_login_ip` and `last_login_at` and writes `auth.login` in `activity_logs` with proxy-forwarded LAN IP (ignoring untrusted spoofed headers); inactive or soft-deleted user login fails and records `auth.login_failed` (`inactive_account` / `deleted_account`); deactivating an already authenticated user immediately revokes their session on next Inertia (`302 /login`) or `/bff/*` (`401 UNAUTHENTICATED`) request and writes `auth.session_revoked_inactive`; explicit logout records `auth.logout`, verifies **AC-2**, **AC-6**.
- Forced password change (`must_change_password`): user with `must_change_password = true` is redirected to `/password/force-change` on login and on any visit to `/dashboard`, `/settings/*`, `/receipt-generator`, or `/user/*`, receives `403 FORBIDDEN` on `/bff/contract-ping` and `/bff/master-data/*`, fails `422` when submitting the current temporary password on `PUT /password/force-change`, succeeds with a new valid password (clearing flag, setting `password_changed_at`, regenerating session ID, logging `auth.password_forced_change`, redirecting to role home), and frontend Vitest tests confirm `authGuard.ts` blocks client navigation away from `/password/force-change`, verifies **AC-3**, **AC-6**, **AC-7**.
- RBAC route isolation across all 3 roles: `super_admin` and `admin` access `/dashboard`, `/settings/*`, `/user/*`, and `/bff/*` (`200`) and receive `403` on `/receipt-generator`; `lobby_device` accesses `/receipt-generator` (with `layout: null` / no sidebar) and `/bff/*` (`200` within spec `0004` projections) and receives `403` on `/dashboard`, `/settings/*`, and `/user/*`; roleless or invalid-role users receive `403`, and `openapi/openapi.yaml` + `pnpm run api:check` pass cleanly, verifies **AC-4**, **AC-7**.

## Build plan

Following **Tracer Bullet**, close starter-kit public auth surfaces and configure 9-hour sessions, build the RBAC and session-security middleware + Fortify login/audit pipeline, wire role-isolated routes + forced password change end to end (Laravel + Inertia/Vue), update OpenAPI/frontend types & guards, and verify with full Pest, Vitest, Pint, PHPStan, and `vp check` gates:

1. Close starter-kit auth surfaces in `config/fortify.php` (disable `registration`, `resetPasswords`, `emailVerification`, `passkeys`), `App\Models\User` (remove `MustVerifyEmail` and passkey support), `config/session.php` + `.env.docker.example` (`540`-minute session lifetime), `routes/settings.php` (remove `profile.destroy`, `'verified'`, and the passkey discovery route), remove the `passkeys` migration and passkey UI/components, and remove unused starter-kit auth pages/bindings in `FortifyServiceProvider`, satisfies **AC-1**, **AC-5**.
2. Implement `EnsureActiveUser`, `EnsurePasswordChanged`, `EnsureUserRole`, `EnsureStaffOnlyFortifyAccess`, `App\Http\Responses\LoginResponse` / `TwoFactorLoginResponse`, `Fortify::authenticateUsing`, and `App\Listeners\AuthActivityAuditListener` (recording `last_login_ip`, `last_login_at`, and `auth.login`, `auth.login_failed`, `auth.logout`, `auth.session_revoked_inactive` in `activity_logs` with proxy-resolved `$request->ip()` and zero secret leakage), and register aliases + middleware wiring in `bootstrap/app.php` and `AppServiceProvider`, satisfies **AC-2**, **AC-3**, **AC-4**, **AC-6**.
3. Build `ForcePasswordChangeController` + `ForcePasswordChangeRequest` (`GET/PUT /password/force-change`), update `SecurityController::update` (`password_changed_at`, `must_change_password = false`, `auth.password_changed` log) and `ProfileController::update` (stop resetting `email_verified_at`), isolate `routes/web.php` (`/` role redirect, `/dashboard` + `/settings/*` behind `role:super_admin,admin`, `/receipt-generator` behind `role:lobby_device`, `/bff/*` behind `['auth', 'active', 'password.changed', 'role:super_admin,admin,lobby_device', 'throttle:60,1']`), and update `openapi/openapi.yaml` (`/bff/contract-ping` `403`) + regenerate `open-api.d.ts` and Wayfinder helpers, satisfies **AC-1**, **AC-3**, **AC-4**, **AC-6**, **AC-7**.
4. Update `HandleInertiaRequests` (`auth.user` with `role`, `is_active`, `must_change_password`), `resources/js/types/auth.ts`, `resources/js/composables/useAuth.ts`, and `resources/js/lib/authGuard.ts` (wired in `resources/js/app.ts` alongside `kiosk/*` `layout: null` branch), add `resources/js/pages/auth/ForcePasswordChange.vue` and minimal `resources/js/pages/kiosk/ReceiptGenerator.vue`, clean up `Login.vue` and `settings/Profile.vue` (and remove obsolete starter-kit `Register.vue`, `ForgotPassword.vue`, `ResetPassword.vue`, `VerifyEmail.vue`, `Welcome.vue`, `DeleteUser.vue`), and run comprehensive Pest + Vitest + `composer ci:check` verification (replacing obsolete starter-kit registration/verification/password-reset/self-delete tests with closed-auth, RBAC, forced-password-change, active-eviction, proxy-IP audit, and OpenAPI parity tests), satisfies **AC-1**, **AC-2**, **AC-3**, **AC-4**, **AC-5**, **AC-6**, **AC-7**.

## Consequences

**Positive**:

- Eliminates all unauthenticated onboarding, self-service password reset, email-verification, passkey, and self-deletion attack surfaces while preserving Fortify login throttling and optional staff 2FA.
- Guarantees immediate mid-session revocation for deactivated accounts, inescapable forced password rotation for temporary/reset passwords, and strict separation between back-office staff (`/dashboard`, `/settings/*`) and lobby kiosks (`/receipt-generator`).
- Establishes durable `activity_logs` evidence (`auth.login`, `auth.login_failed`, `auth.logout`, `auth.session_revoked_inactive`, `auth.password_forced_change`, `auth.password_changed`) tied to real LAN IPs behind Nginx.

**Negative / tradeoffs**:

- Starter-kit feature tests covering public registration, email verification, password reset links, and profile deletion (`RegistrationTest`, `EmailVerificationTest`, `VerificationNotificationTest`, `PasswordResetTest`, `ProfileUpdateTest` destroy cases, `CoreDataModelTest` `CreateNewUser` assertion) must be removed or updated to test closed-auth `404` behavior.
- `lobby_device` accounts retain standard `POST /logout` capability temporarily during Foundation 6–8 until Feature 9 (`Lobby device lock, full screen & admin exit`) disables self-logout behind the 3-click Admin Exit Modal.

**Neutral**:

- Spec `0004` `MasterDataLookupService` retains its per-projection role ceiling checks as defense-in-depth beneath the new `active`, `password.changed`, and `role` route middleware.

## Follow-up

- [ ] In Feature 9 (`Lobby device lock, full screen & admin exit`), enforce single active session locking (`lobby_devices.active_session_id` and `lobby_device_sessions`), disable `POST /logout` for `lobby_device` accounts, and implement full-screen enforcement + the 3-click Admin Exit Modal on `/receipt-generator`.
- [ ] In Feature 7 (`Indonesian UI & kiosk design system`), align `Login.vue`, `ForcePasswordChange.vue`, `Dashboard.vue`, and `AppSidebar.vue` with the Wonder Design MCP visual system and complete Indonesian navigation labels.
- [ ] In Feature 15 (`Admin CRUD & forced password reset`), invalidate active database sessions whenever a Super Admin resets a user's password or sets `is_active = false`, relying on `EnsureActiveUser` and `EnsurePasswordChanged` as runtime enforcement.
