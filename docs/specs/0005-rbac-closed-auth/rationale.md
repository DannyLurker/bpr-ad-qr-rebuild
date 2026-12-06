# 0005. RBAC, Closed Auth, and Session Security (Rationale)

## Context

The repository started from Laravel's Vue starter kit with Fortify, which enables public self-registration (`/register`), email verification (`MustVerifyEmail` and `/email/verify`), self-service password reset emails (`/forgot-password`), profile self-deletion (`DELETE /settings/profile`), a public `Welcome` landing page, and a `120`-minute default session lifetime. For an internal closed-network banking application (`bpr-ad-qr-rebuild`) operating over a private LAN, all three user roles (`super_admin`, `admin`, and `lobby_device`) must be provisioned exclusively by an administrator, customer-facing lobby kiosks must be strictly isolated from back-office routes, deactivated accounts must lose access immediately even with an existing cookie, and users with temporary or reset passwords (`must_change_password = true`) must be trapped on a forced password-change flow until they choose a new personal password.

Specs `0001` through `0004` already laid down the database columns (`roles`, `users.role_id`, `is_active`, `must_change_password`, `password_changed_at`, `last_login_ip`, `last_login_at`, `deleted_at`, `activity_logs`), `TrustProxies` configuration (`config/trustedproxy.php` and `bootstrap/app.php`), and the `/bff/*` JSON envelope (`ApiExceptionRenderer`), while explicitly deferring shared route-level RBAC and active-account middleware to Feature 6. Additionally, `scope.md` specifies a 9-hour operating shift (`8 AM` to `5 PM`, i.e., `540` minutes) for authenticated sessions.

## Options considered

### Option 1: Hardened Fortify closed-auth configuration, dedicated `active` / `password.changed` / `role` middleware, role-aware Inertia guards, and event-driven `activity_logs` auditing

Keep Fortify's proven login, rate-limiting, session-regeneration, and optional staff 2FA/passkey pipeline while disabling `registration`, `resetPasswords`, `emailVerification`, and profile self-deletion; inject `EnsureActiveUser` and `EnsurePasswordChanged` across authenticated `web` and `/bff/*` traffic; apply explicit `EnsureUserRole` (`role:...`) middleware to every back-office, kiosk, and BFF route group; replace `/` with a role-aware redirect; enforce a frontend Inertia navigation guard alongside backend middleware for `must_change_password`; and record all login, failed-login, logout, session-revocation, and password-change events (with proxy-resolved client IP) via Laravel auth event listeners and controllers into `activity_logs`.

**Pros**:

- Eliminates all public onboarding, email-verification, and self-deletion surfaces cleanly while keeping Fortify's `Timebox`, `LoginRateLimiter`, CSRF protection, and optional staff 2FA/passkeys intact.
- Middleware layering (`auth` -> `active` -> `password.changed` -> `role:...`) makes route isolation explicit in `php artisan route:list`, catches deactivated accounts mid-session, and returns consistent `302` redirects on Inertia/web routes versus `401`/`403` `ApiEnvelope` JSON on `/bff/*`.
- Aligns with the Tracer Bullet architecture: lands a real `auth/ForcePasswordChange.vue` page, minimal `/receipt-generator` kiosk landing page (without `AppLayout` sidebar), and `auth.login` / `auth.logout` / `auth.login_failed` audit rows before Slice 1 builds kiosk locking and QR/PIN flows.

**Cons**:

- Starter-kit tests for public registration, email verification, password reset emails, and self-deletion (`RegistrationTest`, `EmailVerificationTest`, `VerificationNotificationTest`, `PasswordResetTest`, `ProfileUpdateTest` destroy tests) must be replaced or updated to assert `404` / closed-auth behavior.
- `lobby_device` self-logout (`POST /logout`) remains temporarily available until Feature 9 (`Lobby device lock, full screen & admin exit`) adds the 3-click Admin Exit Modal so kiosk operators are not locked out during Feature 6–8 development.

### Option 2: Replace Fortify entirely with custom authentication controllers and manual Gate/Policy checks inside every controller

Remove `laravel/fortify` completely, write custom `AuthController` login/logout actions, and invoke `Gate::authorize()` inside each individual controller rather than using route middleware.

**Pros**:

- Zero dependency on Fortify configuration or vendor route registration.
- Explicit PHP control over every line of the login pipeline.

**Cons**:

- Reimplements timing-safe credential checks (`Timebox`), per-email-and-IP login throttling, session fixation mitigation, and optional staff 2FA/passkey support unnecessarily.
- Relying on per-controller `Gate::authorize()` checks makes it easy to miss route-level isolation on Inertia-only routes (`Route::inertia(...)`) and violates the single-layer middleware defense-in-depth requirement.

### Option 3: Custom Spatie Permission package (`spatie/laravel-permission`) with dynamic database permission tables

Install `spatie/laravel-permission` to manage roles and permissions dynamically in additional tables alongside `roles`.

**Pros**:

- Familiar ecosystem pattern for applications with dozens of fine-grained, runtime-editable roles.

**Cons**:

- Violates `scope-plan.md`'s strict minimal-dependency rule and duplicates the fixed 3-role `roles` table + `App\Enums\RoleCode` (`super_admin`, `admin`, `lobby_device`) already established in spec `0002`.
- Adds unnecessary SQL joins and cache invalidation complexity for a system whose three roles have fixed, compliance-mandated boundaries.

## Rationale

Option 1 provides the cleanest, most auditable closed-auth and RBAC architecture for internal banking operations. By disabling Fortify's `registration`, `resetPasswords`, and `emailVerification` features, removing `MustVerifyEmail` from `User`, and removing `DELETE /settings/profile`, every unauthenticated onboarding or self-removal path ceases to exist (`404`) without discarding Fortify's hardened login throttling and session handling.

Splitting enforcement into three single-responsibility middleware classes—`EnsureActiveUser` (`active`), `EnsurePasswordChanged` (`password.changed`), and `EnsureUserRole` (`role:...`)—ensures that deactivated users are evicted immediately on their next request, users flagged with `must_change_password` cannot bypass `/password/force-change` via either Inertia navigation or direct `/bff/*` API requests, and back-office routes (`/dashboard`, `/settings/*`) remain strictly isolated from `/receipt-generator` (`lobby_device`). Finally, attaching `AuthActivityAuditListener` to Laravel's `Login`, `Failed`, and `Logout` events captures accurate proxy-forwarded client IPs (`$request->ip()`) into both `users` (`last_login_ip`, `last_login_at`) and append-only `activity_logs` regardless of whether login happened via password, 2FA, or passkey.
