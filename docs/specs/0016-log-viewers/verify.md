# Verify: Activity and transaction log viewers · spec 0016 · updated 2026-12-18

_Steps derived from spec 0016 acceptance criteria. `/check verify` runs these; `/test` locks the durable ones._

## UI / manual

- [ ] Sign in as Super Admin, open Log in the sidebar, and confirm the Aktivitas tab loads the last 30 days with newest first and 15 rows per page → AC-1, AC-6
- [ ] Sign in as Admin, confirm the Log entry is absent from the sidebar, open `/logs` directly, and expect a 403 page → AC-1
- [ ] Filter Aktivitas by action group `kiosk` and a known CIF, and confirm only matching customer action rows show → AC-2, AC-6
- [ ] Expand an activity row and confirm the full description, formatted metadata JSON and user agent show, with no secret shaped keys present → AC-2, AC-6
- [ ] Switch to Transaksi, filter by Slip Penarikan and a search term, and confirm the rows match the printed slip fields including phone number in full → AC-3, AC-6
- [ ] Toggle Terlama on either tab, and confirm the same filtered rows return in reverse order → AC-2, AC-3, AC-6
- [ ] Set an IP address filter on Transaksi with a sessionless transaction in range, and confirm that row is excluded and its IP session cell shows a dash → AC-3, AC-6
- [ ] Open `/logs` twice as Super Admin, filter Aktivitas by the `log_viewer` group, and confirm exactly two page open rows exist with no extra rows from filtering or paging → AC-5

## Commands

- [ ] `php artisan test --compact tests/Feature/LogViewersBffTest.php` → all tests pass → AC-1 through AC-5, AC-7
- [ ] `pnpm test` → all Vitest tests pass, including the two log viewer composable tests → AC-6
- [ ] `pnpm run api:check` → generated OpenAPI types are current → AC-8
- [ ] `pnpm run check` → format and lint clean → AC-8
- [ ] `pnpm run types:check` and `composer types:check` → type checks clean → AC-8
- [ ] `pnpm run build` → frontend build succeeds and the Vite manifest includes `logs/Index` → AC-8
- [ ] `composer ci:check` → full backend and frontend gate passes → AC-8

## Acceptance criteria coverage

- AC-1 covered by the Super Admin open step, the Admin 403 step, and the Pest route tests · AC-2 covered by the Aktivitas filter, expand and toggle steps and the Pest activity tests · AC-3 covered by the Transaksi filter, full fields and IP steps and the Pest transaction tests · AC-4 covered by the expand step, the validation expectations, and the Pest poison strip, role denial and query count tests · AC-5 covered by the double open step and the Pest audit test · AC-6 covered by the UI steps and the Vitest composable tests · AC-7 covered by the Pest migration and list tests · AC-8 covered by the command steps

## Build step 1 slice (indexes and activity service)

- [ ] `php artisan migrate`, then confirm `idx_activity_logs_created_at`, `idx_activity_logs_ip_address`, `idx_tx_logs_transaction_date`, and `idx_tx_logs_created_at` exist on the live database → AC-7
- [ ] `php artisan test --compact tests/Feature/CoreDataModelTest.php` → 18 pass, including rollback and reapply of all thirteen domain migrations → AC-7
- [ ] Call `LogViewerService::activityLogs` with date range, actor, action group, CIF, lobby device, device email, IP address, and both sort directions against seeded rows, and confirm matching rows in order with trashed actors and devices still resolved → AC-2
- [ ] Call `sanitizeMetadata` with nested pin, password and token keys, and confirm none of those keys appear in the output while safe keys pass through → AC-4
- [ ] `vendor/bin/phpstan analyse app/Services/Logs --level=7` → clean → AC-2, AC-4
