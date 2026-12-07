# Verify: RBAC, closed auth & session security · spec 0005 · updated 2026-12-07

_Steps derived from spec 0005 acceptance criteria. `/check verify` runs these; `/test` locks the durable ones. Build plan step 1 covers AC-1 and AC-5; later build steps append their own checks._

## UI / manual

- [ ] Open `/login` → no sign up link and no forgot password link → AC-1
- [ ] Open `/settings/profile` as an authenticated staff user → no delete account section and no email verification banner → AC-1

## Commands

- [ ] `php artisan route:list --except-vendor` → no `register`, `forgot-password`, `reset-password`, `email/verify`, or `profile.destroy` entries → AC-1
- [ ] `php artisan test --compact tests/Feature/Auth/ClosedAuthTest.php` → every closed authentication endpoint returns 404 → AC-1
- [ ] `php artisan test --compact tests/Feature/Settings/ProfileUpdateTest.php` → the self deletion route is gone and the account stays active → AC-1
- [ ] `php artisan tinker --execute 'echo config("session.lifetime");'` with `SESSION_LIFETIME` unset → prints `540` → AC-5
- [ ] `php artisan tinker --execute 'var_dump(config("session.http_only"), config("session.same_site"));'` → prints `true` and `lax` → AC-5
- [ ] `php artisan test --compact` → all Pest tests pass → AC-1, AC-5
- [ ] `composer types:check` → no PHPStan errors → AC-7
- [ ] `pnpm run types:check` → no Vue TypeScript errors → AC-7
- [ ] `pnpm test` → Vitest passes → AC-7

## Acceptance-criteria coverage

- AC-1: closed authentication endpoints return 404, and the login and profile pages have no signup, reset, verification, or self deletion controls.
- AC-5: session lifetime defaults to 540 minutes, with http only and lax same site cookie settings.
- AC-2, AC-3, AC-4, AC-6, and AC-7 remaining checks arrive with build plan steps 2 to 4.
