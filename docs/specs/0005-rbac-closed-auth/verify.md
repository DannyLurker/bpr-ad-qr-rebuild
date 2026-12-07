# Verify: RBAC, closed auth & session security · spec 0005 · updated 2026-12-07

_Steps derived from spec 0005 acceptance criteria. `/check verify` runs these; `/test` locks the durable ones. Build plan steps 1 and 2 cover AC-1, AC-2, AC-3, AC-5, and AC-6; later build steps append their own checks._

## UI / manual

- [ ] Open `/login` → no sign up link and no forgot password link → AC-1
- [ ] Open `/settings/profile` as an authenticated staff user → no delete account section and no email verification banner → AC-1
- [ ] Log in as a `super_admin` or `admin` → lands on `/dashboard`; log in as a `lobby_device` → lands on `/receipt-generator` → AC-2, AC-4
- [ ] Log in with `must_change_password = true` → lands on `/password/force-change`; visiting `/dashboard` keeps redirecting there until the password is changed → AC-3
- [ ] Deactivate an authenticated user, then refresh `/dashboard` → returns to `/login`; a `/bff/*` call returns `401 UNAUTHENTICATED` → AC-2

## Commands

- [ ] `php artisan route:list --except-vendor` → no `register`, `forgot-password`, `reset-password`, `email/verify`, or `profile.destroy` entries → AC-1
- [ ] `php artisan test --compact tests/Feature/Auth/ClosedAuthTest.php` → every closed authentication endpoint returns 404 → AC-1
- [ ] `php artisan test --compact tests/Feature/Settings/ProfileUpdateTest.php` → the self deletion route is gone and the account stays active → AC-1
- [ ] `php artisan test --compact tests/Feature/Auth/AuthSecurityTest.php` → role-aware redirects, active-session eviction, password-change guard, Fortify staff guard, and login/logout/failure audit pass → AC-2, AC-3, AC-4, AC-6
- [ ] `php artisan test --compact tests/Feature/MasterDataBffEndpointsTest.php` → a roleless BFF session returns `401 UNAUTHENTICATED` and writes `auth.session_revoked_inactive` → AC-2, AC-4, AC-6
- [ ] `php artisan tinker --execute 'echo config("session.lifetime");'` with `SESSION_LIFETIME` unset → prints `540` → AC-5
- [ ] `php artisan tinker --execute 'var_dump(config("session.http_only"), config("session.same_site"));'` → prints `true` and `lax` → AC-5
- [ ] `php artisan test --compact` → all Pest tests pass → AC-1, AC-2, AC-3, AC-4, AC-5, AC-6
- [ ] `composer types:check` → no PHPStan errors → AC-7
- [ ] `pnpm run types:check` → no Vue TypeScript errors → AC-7
- [ ] `pnpm test` → Vitest passes → AC-7

## Acceptance-criteria coverage

- AC-1: closed authentication endpoints return 404, and the login and profile pages have no signup, reset, verification, or self deletion controls.
- AC-2: inactive, soft-deleted, and roleless accounts cannot log in or keep an authenticated session; `auth.login_failed` and `auth.session_revoked_inactive` are recorded.
- AC-3: `must_change_password` accounts are redirected to `/password/force-change` after login and on protected routes, and receive `403 FORBIDDEN` on `/bff/*`.
- AC-4: role middleware and the staff-only Fortify guard enforce the three-role boundary; full route isolation lands in build plan step 3.
- AC-5: session lifetime defaults to 540 minutes, with http only and lax same site cookie settings.
- AC-6: successful logins update `last_login_ip` / `last_login_at` and write `auth.login` with proxy-resolved IPs; failures and logouts are audited without secret leakage.
- AC-7: remaining OpenAPI and `vp check` parity checks arrive with build plan steps 3 and 4.
