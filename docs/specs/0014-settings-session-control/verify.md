# Verify: Settings and Lobby Device Session Control · spec 0014 · updated 2026-12-17

_Steps derived from spec 0014 acceptance criteria. `/check verify` runs these; `/test` can later lock the durable ones. Slice 1 (system settings) only; slices 2 and 3 append their steps._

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
