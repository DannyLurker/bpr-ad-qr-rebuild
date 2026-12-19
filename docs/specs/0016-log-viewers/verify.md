# Verify: Activity and transaction log viewers · spec 0016 · updated 2026-12-18

_Steps derived from spec 0016 acceptance criteria. `/check verify` runs these; `/test` locks the durable ones._

## UI / manual

- [x] Sign in as Super Admin, open Log in the sidebar, and confirm the Aktivitas tab loads the last 30 days with newest first and 15 rows per page → AC-1, AC-6
- [x] Sign in as Admin, confirm the Log entry is absent from the sidebar, open `/logs` directly, and expect a 403 page → AC-1
- [x] Filter Aktivitas by action group `kiosk` and a known CIF, and confirm only matching customer action rows show → AC-2, AC-6
- [x] Expand an activity row and confirm the full description, formatted metadata JSON and user agent show, with no secret shaped keys present → AC-2, AC-6
- [x] Switch to Transaksi, filter by Slip Penarikan and a search term, and confirm the rows match the printed slip fields including phone number in full → AC-3, AC-6
- [x] Toggle Terlama on either tab, and confirm the same filtered rows return in reverse order → AC-2, AC-3, AC-6
- [x] Set an IP address filter on Transaksi with a sessionless transaction in range, and confirm that row is excluded and its IP session cell shows a dash → AC-3, AC-6
- [x] Open `/logs` twice as Super Admin, filter Aktivitas by the `log_viewer` group, and confirm exactly two page open rows exist with no extra rows from filtering or paging → AC-5

## Commands

- [x] `php artisan test --compact tests/Feature/LogViewersBffTest.php` → all tests pass → AC-1 through AC-5, AC-7
- [x] `pnpm test` → all Vitest tests pass, including the two log viewer composable tests → AC-6
- [x] `pnpm run api:check` → generated OpenAPI types are current → AC-8
- [x] `pnpm run check` → format and lint clean → AC-8
- [x] `pnpm run types:check` and `composer types:check` → type checks clean → AC-8
- [x] `pnpm run build` → frontend build succeeds and the Vite manifest includes `logs/Index` → AC-8
- [x] `composer ci:check` → full backend and frontend gate passes → AC-8

## Acceptance criteria coverage

- AC-1 covered by the Super Admin open step, the Admin 403 step, and the Pest route tests · AC-2 covered by the Aktivitas filter, expand and toggle steps and the Pest activity tests · AC-3 covered by the Transaksi filter, full fields and IP steps and the Pest transaction tests · AC-4 covered by the expand step, the validation expectations, and the Pest poison strip, role denial and query count tests · AC-5 covered by the double open step and the Pest audit test · AC-6 covered by the UI steps and the Vitest composable tests · AC-7 covered by the Pest migration and list tests · AC-8 covered by the command steps

## Build step 1 slice (indexes and activity service)

- [x] `php artisan migrate`, then confirm `idx_activity_logs_created_at`, `idx_activity_logs_ip_address`, `idx_tx_logs_transaction_date`, and `idx_tx_logs_created_at` exist on the live database → AC-7
- [x] `php artisan test --compact tests/Feature/CoreDataModelTest.php` → 18 pass, including rollback and reapply of all thirteen domain migrations → AC-7
- [x] Call `LogViewerService::activityLogs` with date range, actor, action group, CIF, lobby device, device email, IP address, and both sort directions against seeded rows, and confirm matching rows in order with trashed actors and devices still resolved → AC-2
- [x] Call `sanitizeMetadata` with nested pin, password and token keys, and confirm none of those keys appear in the output while safe keys pass through → AC-4
- [x] `vendor/bin/phpstan analyse app/Services/Logs --level=7` → clean → AC-2, AC-4

## Build step 2 slice (activity endpoint)

- [x] As guest, `GET /bff/activity-logs` → `401 UNAUTHENTICATED`; as Admin and as lobby device → `403 FORBIDDEN`; as Super Admin → `200` with rows, `meta.pagination` at 15 per page, and `meta.filter_options` actors and devices → AC-2, AC-4
- [x] Each filter (`from` and `until` inclusive days, `actor` id and `system`, `action_group`, `cif`, `lobby_device_id`, `lobby_device_email`, `ip_address`, `sort` in both directions) returns only matching rows → AC-2
- [x] `from` after `until`, a malformed IP address, an unknown action group, a garbage actor value, and `page` 0 each return `422 VALIDATION_ERROR` → AC-2, AC-4
- [x] A row carrying nested pin, password and token metadata keys returns none of them anywhere in the JSON body, while safe keys pass through → AC-4
- [x] Change an actor role after their row was written, then fetch: the row still shows the snapshot role code and label → AC-2
- [x] Count `activity_logs` rows before and after several fetches: unchanged → AC-4, AC-5
- [x] `pnpm run api:check` and `pnpm run types:check` pass → AC-8

## Build step 3 slice (transaction endpoint)

- [x] As guest, `GET /bff/transaction-logs` → `401 UNAUTHENTICATED`; as Admin and as lobby device → `403 FORBIDDEN`; as Super Admin → `200` with rows, `meta.pagination` at 15 per page, and `meta.filter_options` holding devices only → AC-3, AC-4
- [x] Each filter returns only matching rows: type, search by owner name fragment and by phone, CIF combined with search by AND (matching and excluding cases), lobby device id and email, and both sort directions → AC-3
- [x] The IP filter matches only rows whose linked lobby session carries that address, and sessionless rows never match it → AC-3
- [x] A date range selects by transaction date even when the row was created on a different day, with the end day included in full → AC-3
- [x] Row shape carries the type value plus Indonesian label, the amount as a two place string, the full phone number, and the session IP or null, with no idempotency key and no session id anywhere in the body → AC-3
- [x] Reversed date range, unknown type, malformed IP, overlong search, and `page` 0 each return `422 VALIDATION_ERROR` → AC-3, AC-4
- [x] Row counts in both log tables are unchanged after several fetches → AC-4, AC-5
- [ ] `pnpm run api:check` and `pnpm run types:check` pass (regenerate Wayfinder helpers with the form flag so older pages keep their form helpers) → AC-8

## Build step 4 slice (page route, audit, sidebar)

- [x] As guest, `GET /logs` redirects to login and writes no audit row → AC-1, AC-5
- [x] As Admin and as lobby device, `GET /logs` returns `403` with no audit row; as a must change Super Admin it redirects to the forced password change page with no audit row → AC-1
- [x] As Super Admin, `GET /logs` returns `200` rendering `logs/Index` and writes exactly one `log_viewer.page_viewed` row per open, carrying the actor, role snapshot, IP, user agent truncated to 512, and metadata holding only request id and description → AC-1, AC-5
- [x] Force the audit write to fail: the page load returns `500` and no row is recorded → AC-5
- [x] Fetch both BFF list endpoints: the audit count stays unchanged → AC-5
- [ ] Sign in as Admin and confirm no Log entry in the sidebar; sign in as Super Admin and confirm the Log entry between Sesi Kios and Pengaturan → AC-1
