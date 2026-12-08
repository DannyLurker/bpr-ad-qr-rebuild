# Verify: RBAC, closed auth & session security · spec 0005 · updated 2026-12-08

_Steps derived from spec 0005 acceptance criteria and value sourcing rules. `/check verify` runs these; `/test` locks the durable ones._

## UI / manual

- [x] Open `/login` → no sign up link and no forgot password link → AC-1
- [x] Open `/settings/profile` as an authenticated staff user → no delete account section and no email verification banner → AC-1
- [x] Open `/` as a guest → redirects to `/login`; as `super_admin` or `admin` → `/dashboard`; as `lobby_device` → `/receipt-generator`; as a flagged account → `/password/force-change` → AC-2, AC-3, AC-4
- [x] Log in as a `super_admin` or `admin` → lands on `/dashboard`; log in as a `lobby_device` → lands on `/receipt-generator` → AC-2, AC-4
- [x] Log in with `must_change_password = true` → lands on `/password/force-change`; visiting `/dashboard`, `/settings/*`, `/receipt-generator`, or `/bff/*` keeps blocking access until the password is changed → AC-3
- [x] Submit the temporary password again on `/password/force-change` → validation fails with an Indonesian message → AC-3
- [x] Submit a new valid password on `/password/force-change` → redirects to the role home, clears the flag, sets `password_changed_at`, and records `auth.password_forced_change` → AC-3, AC-6
- [x] Open `/receipt-generator` as `admin` or `super_admin` → `403`; open it as `lobby_device` → kiosk page → AC-4
- [x] Open `/dashboard` or `/settings/profile` as `lobby_device` → `403` → AC-4
- [x] Deactivate an authenticated user, then refresh `/dashboard` → returns to `/login`; a `/bff/*` call returns `401 UNAUTHENTICATED` → AC-2
- [x] On `/password/force-change` with `must_change_password = true`, verify the page renders in Indonesian (`Ganti Kata Sandi Wajib`), client navigation away to `/dashboard` or `/receipt-generator` stays blocked by `authGuard.ts`, and `Keluar dari akun ini` (`POST /logout`) still signs out → AC-3
- [x] Open `/receipt-generator` as `lobby_device` → renders `kiosk/ReceiptGenerator` in Indonesian with no `AppLayout` sidebar → AC-4
- [x] Inspect Inertia shared `auth.user` on `/dashboard` and `/login` → authenticated response exposes only `id`, `name`, `email`, `is_active`, `must_change_password`, and `role: { id, code, name }` without secrets; guest response exposes `null` → AC-7
- [x] Log in behind a trusted proxy (`X-Forwarded-For` from `trustedproxy.proxies`) and behind an untrusted peer → `users.last_login_ip` and `activity_logs.ip_address` store the forwarded LAN IP only when the proxy is trusted → AC-6
- [x] Log in as `admin` with `url.intended` set to `/settings/profile` vs `/receipt-generator`, and as `lobby_device` with `url.intended` set to `/dashboard` → `LoginResponse` honors compatible URLs and falls back to role home for cross role URLs → AC-4

## Commands

- [x] `php artisan route:list` → no `register`, `forgot-password`, `reset-password`, `email/verify`, or `profile.destroy` entries; `/password/force-change`, `/receipt-generator`, and the BFF groups show the declared role middleware → AC-1, AC-3, AC-4
- [x] `php artisan test --compact tests/Feature/Auth/ClosedAuthTest.php` → every closed authentication endpoint returns 404 → AC-1
- [x] `php artisan test --compact tests/Feature/Settings/ProfileUpdateTest.php` → the self deletion route is gone, `DELETE /settings/profile` returns `405`, the account stays active, and submitted email changes are ignored without resetting verification state → AC-1, AC-6, AC-8
- [x] `php artisan test --compact tests/Feature/Auth/AuthSecurityTest.php` → role-aware redirects, foreign intended URL rejection, active-session eviction, roleless and invalid stored role code denial, password-change guard, Fortify staff guard, and login/logout/failure audit pass → AC-2, AC-3, AC-4, AC-6
- [x] `php artisan test --compact tests/Feature/Auth/ForcePasswordChangeTest.php` → forced password change rejects the temporary password, rotates the password, regenerates the session, redirects to the role home, and writes `auth.password_forced_change` → AC-3, AC-6
- [x] `php artisan test --compact tests/Feature/Auth/RouteIsolationTest.php` → `/` redirects by session state, authenticated users visiting `/login` redirect by role, staff and kiosk routes stay isolated, all active roles reach `/bff/contract-ping`, and the declared middleware lists match → AC-3, AC-4
- [x] `php artisan test --compact tests/Feature/Settings/SecurityTest.php` → a voluntary password update sets `password_changed_at` and writes `auth.password_changed` without leaking the password → AC-6
- [x] `php artisan test --compact tests/Feature/ApiContractEnvelopeTest.php` → `/bff/contract-ping` documents `401`, `403`, `405`, and `429` responses → AC-7
- [x] `php artisan test --compact tests/Feature/MasterDataBffEndpointsTest.php` → a roleless BFF session returns `401 UNAUTHENTICATED` and writes `auth.session_revoked_inactive`, and both master data routes declare the full `auth`, `active`, `password.changed`, role, and throttle stack → AC-2, AC-4, AC-6
- [x] `php artisan tinker --execute 'echo config("session.lifetime");'` with `SESSION_LIFETIME` unset → prints `540` → AC-5
- [x] `php artisan tinker --execute 'var_dump(config("session.http_only"), config("session.same_site"));'` → prints `true` and `lax` → AC-5
- [x] After `pnpm run build` (Inertia page tests require `public/build/manifest.json`), `php artisan test --compact` → 183 Pest tests pass with 1466 assertions → AC-1, AC-2, AC-3, AC-4, AC-5, AC-6
- [x] `composer types:check` → no PHPStan errors → AC-7
- [x] `pnpm run types:check` → no Vue TypeScript errors → AC-7
- [x] `pnpm run api:check` → generated OpenAPI types match `openapi/openapi.yaml` → AC-7
- [x] `pnpm test` → 22 Vitest tests pass, including auth guard, role-aware layout resolution, and closed-auth page copy/link contracts → AC-7
- [x] `pnpm run check` → Vite Plus lint and formatting pass across 109 formatted files and 63 linted files → AC-7
- [x] `pnpm run build` → production Vite bundle builds cleanly without obsolete starter kit pages → AC-1, AC-7
- [x] `composer ci:check` → all formatting, OpenAPI sync, TypeScript, Vitest, PHPStan, and Pest gates pass → AC-7

## Acceptance-criteria coverage

- AC-1: closed authentication endpoints return 404, `DELETE /settings/profile` returns 405, and the login and profile pages have no signup, reset, verification, or self deletion controls.
- AC-2: inactive, soft-deleted, roleless, and invalid-role accounts cannot log in or keep an authenticated session; `auth.login_failed` and `auth.session_revoked_inactive` are recorded.
- AC-3: `must_change_password` accounts are redirected to `/password/force-change` after login and on protected routes, receive `403 FORBIDDEN` on `/bff/*`, and can replace the temporary password only once with a different valid password.
- AC-4: role middleware, the staff-only Fortify guard, and the route group middleware lists enforce the three-role boundary between back office pages, the kiosk, and the BFF.
- AC-5: session lifetime defaults to 540 minutes, with http only and lax same site cookie settings.
- AC-6: login, failed login, logout, session revocation, forced password change, and voluntary password change are audited with proxy-resolved IPs, immutable rows, and no secret leakage.
- AC-7: Inertia shares sanitized `auth.user` and role metadata, `useAuth` and `authGuard.ts` enforce client types and navigation guards, obsolete starter kit UI is removed, OpenAPI types stay in sync, and all CI checks pass.
- AC-8: Profile email addresses are immutable in this slice; submitted email changes are ignored and `email_verified_at` is never reset.
