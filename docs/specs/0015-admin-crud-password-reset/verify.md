# Verify: Admin CRUD and forced password reset · spec 0015 · updated 2026-12-17

_Steps derived from spec 0015 acceptance criteria. `/check verify` runs these; `/test` locks the durable ones._

## UI / manual

- [ ] Sign in as Super Admin, open Pengaturan, then the Pengguna tab, and confirm the account table loads with the Super Admin row showing the Dilindungi badge and read only actions → AC-1, AC-8
- [ ] Sign in as Admin, open `/settings/users`, and expect a 403 page → AC-1
- [ ] Sign in as Lobby Device, open `/settings/users`, and expect a 403 page → AC-1
- [ ] Create an Admin with the generated temporary password, sign out, sign in with the temporary password, and expect the forced password change page → AC-3, AC-6
- [ ] Filter the Pengguna table by role and by inactive status, and confirm only matching accounts show → AC-2, AC-8
- [ ] Deactivate a signed in Admin account, and confirm that account is signed out on its next request → AC-4
- [ ] Reset an Admin password, and confirm the old session is signed out and the next sign in forces a password change → AC-6
- [ ] Reset a Lobby Device password during an open kiosk session, and confirm the kiosk session ends and the device returns to sign in → AC-6, AC-7
- [ ] Edit a Lobby Device row from Pengguna, and confirm the paired device name and active state sync in Perangkat Kios → AC-8

## Commands

- [ ] `php artisan test --compact tests/Feature/UserManagementBffTest.php` → 8 tests pass → AC-1 through AC-7
- [ ] `pnpm test` → all Vitest tests pass, including `useUserManagement.test.ts` → AC-8
- [ ] `pnpm run api:check` → generated OpenAPI types are current → AC-9
- [ ] `pnpm run check` → format and lint clean → AC-9
- [ ] `pnpm run types:check` and `composer types:check` → type checks clean → AC-9
- [ ] `pnpm run build` → frontend build succeeds and the Vite manifest includes `settings/Users` → AC-9
- [ ] `composer ci:check` → full backend and frontend gate passes → AC-9

## Acceptance criteria coverage

- AC-1 covered by the Pengguna tab step, both 403 steps, and the Pest auth test · AC-2 covered by the filter step and the Pest list test · AC-3 covered by the create and forced change step and the Pest create test · AC-4 covered by the deactivate step and the Pest update test · AC-5 covered by the Pest delete test · AC-6 covered by both reset steps and the Pest reset test · AC-7 covered by the kiosk reset step, the Pest lobby device test, and `pnpm run api:check` · AC-8 covered by the UI steps and `pnpm test` · AC-9 covered by the command steps
