# 0016. Activity and Transaction Log Viewers

**Date**: 2026-12-18
**Status**: Proposed

## Summary

Super Admin staff get one new back office page at `/logs` with two tabs, Aktivitas and Transaksi, for reading the `activity_logs` and `transaction_logs` tables that every earlier feature already writes. Each tab lists rows newest or oldest first, fifteen per page, and filters server side by date range, lobby device, device account email and IP address, plus actor, action group and CIF on the Aktivitas tab and transaction type, CIF and a search box on the Transaksi tab. Only Super Admin can open the page or its two list endpoints, every field is shown in full for that role, and the server strips secret shaped keys from activity metadata before any row leaves the backend, with automated tests proving no password, PIN or credential value can appear in a response.

## Requirements

**User stories**:

- As a Super Admin, I want to search activity logs by date, actor, action group, CIF, lobby device, device email and IP address so that I can reconstruct who did what during an incident, such as a PIN lockout or a forced password change.
- As a Super Admin, I want to search transaction logs by date, lobby device, device email, IP address, transaction type, CIF and account details so that I can settle a customer slip dispute against the exact printed record.
- As a security reviewer, I want the viewers confined to Super Admin, opening the page itself recorded in `activity_logs`, and secret shaped metadata keys stripped server side, so that browsing the audit trail never becomes a new exposure path.

**Acceptance criteria**:

- **AC-1**: `GET /logs` (`logs.index`) sits inside the `['auth', 'active', 'password.changed', 'role:super_admin']` middleware group in `routes/web.php` and is served by a dedicated page controller that writes the page open audit row (AC-5) before rendering `logs/Index` inside `AppLayout`. Guests redirect to `/login` and `must_change_password` accounts redirect to `/password/force-change`; `admin` and `lobby_device` accounts receive `403` on `/logs` and on both BFF endpoints. `AppSidebar.vue` shows the `Log` entry (lucide `ScrollText` icon) only when `useAuth().isSuperAdmin` is true; the route still enforces `403` for direct visits by other roles.
- **AC-2**: `GET /bff/activity-logs` (`bff.activity-logs.index`) sits inside the `bff` route group with route level `role:super_admin` and accepts optional query inputs `page` (integer `1` or greater, default `1`), `from` and `until` (dates, interpreted in the app timezone `Asia/Jakarta`, `from` at `00:00:00` and `until` at `23:59:59` on `activity_logs.created_at`, with omitted bounds unbounded and `from` after `until` rejected with `422 VALIDATION_ERROR`), `actor` (integer user id, or the literal `system` for rows where `actor_user_id IS NULL`, absent meaning all actors), `action_group` (one of `auth`, `kiosk`, `master_data`, `qr_token`, `settings`, `lobby_device`, `user`, `customer_pin`, `log_viewer`, matched on the action prefix before the first dot), `cif` (trimmed string, max `64`, exact match on `target_id`), `lobby_device_id` (integer), `lobby_device_email` (valid email, max `255`, exact match on the device account email resolved through `lobby_devices.user_id` to `users.email`), `ip_address` (valid IP via the `ip` rule, exact match on `activity_logs.ip_address`), and `sort` (`desc` default newest first, or `asc` oldest first, both on `created_at`). It returns `200` in the shared envelope with `15` rows per page ordered by `sort`, each row carrying `id`, `action`, `description` (the `metadata.description` string or `null`), `actor` (object with `id`, `name`, `is_deleted`, `role_code`, `role_label`, resolved with trashed users so soft deleted actors keep their name, or `null` when `actor_user_id IS NULL`), `device` (object with `id`, `device_code`, `device_name`, `email`, `is_deleted`, resolved with trashed devices, or `null`), `target_type`, `target_id`, sanitized `metadata` (AC-4), `user_agent`, `ip_address`, and `created_at`. Meta carries the shared `pagination` object plus `filter_options` with `actors` (every user including soft deleted, ordered by name, each `id`, `name`, `role_code`, `role_label`, `is_deleted`) and `devices` (every lobby device including soft deleted, ordered by `device_code`, each `id`, `device_code`, `device_name`, `email`, `is_deleted`). Rows load with batched `withTrashed()` relations and zero N+1 queries. The actor role label comes from the snapshot `actor_role_id` role row, never from the actor's current role.
- **AC-3**: `GET /bff/transaction-logs` (`bff.transaction-logs.index`) sits inside the `bff` route group with route level `role:super_admin` and accepts optional query inputs `page` (integer `1` or greater, default `1`), `from` and `until` (dates in `Asia/Jakarta`, applied to `transaction_logs.transaction_date`, omitted bounds unbounded, `from` after `until` rejected with `422 VALIDATION_ERROR`), `type` (`deposit` or `withdrawal`, on `transaction_type`), `search` (trimmed string, max `100`, case insensitive partial match across `account_number`, `cif`, `account_owner_name` and `initiator_phone_number`), `cif` (trimmed string, max `64`, exact match on `cif`, combined with `search` by AND when both are present), `lobby_device_id` (integer), `lobby_device_email` (valid email, max `255`, exact match on the device account email through `lobby_devices.user_id` to `users.email`), `ip_address` (valid IP via the `ip` rule, exact match on the linked `lobby_device_sessions.ip_address` through `lobby_session_id`; rows with no session never match an IP filter), and `sort` (`desc` default, or `asc`, both on `created_at`). It returns `200` in the shared envelope with `15` rows per page, each row carrying `id`, `type` (`value` `deposit` or `withdrawal` plus Indonesian `label` `Slip Setoran` or `Slip Penarikan` from `TransactionType::label()`), `cif`, `account_number`, `account_type`, `account_owner_name`, `initiator_phone_number`, `source_of_funds`, `amount` (string, decimal `2`), `remarks`, `transaction_date` (`Y-m-d`), `created_at`, `device` (object with `id`, `device_code`, `device_name`, `email`, `is_deleted`, resolved with trashed devices), and `session_ip_address` (string or `null` when the row has no session). Every stored field is shown in full to Super Admin, including phone number. `idempotency_key` and the session `session_id` are never returned. Meta carries the shared `pagination` object plus `filter_options.devices` in the same shape as AC-2. Rows load with batched `withTrashed()` relations and zero N+1 queries.
- **AC-4**: Both endpoints enforce the shared `bff` group stack (`auth`, `active`, `password.changed`, `lobby.lock`, `throttle:60,1`) plus route level `role:super_admin`, return the `ApiResponse` envelope with `Cache-Control: no-store, private`, and surface `401 UNAUTHENTICATED`, `403 FORBIDDEN`, `422 VALIDATION_ERROR`, `429 RATE_LIMITED` and `500 INTERNAL_ERROR` from the shared `ApiErrorCode` set. Before serialization, the service strips every metadata key whose lowercase name contains `pin`, `password`, `secret`, `token` or `credential`, at the top level and in nested objects, so stored metadata can never leak a secret shaped value through this viewer even if a future writer stores one. All other metadata keys pass through unchanged, including `request_id` and `description`.
- **AC-5**: Opening `/logs` writes exactly one `activity_logs` row with `action = 'log_viewer.page_viewed'`, the signed in Super Admin as actor with role snapshot, actor IP, user agent truncated to `512`, and metadata holding only `request_id` and `description`. The audit write happens before the Inertia render and a failure aborts the page load, so a view is never served unaudited. Filter changes, pagination, tab switches and both BFF list fetches write nothing. The row is visible on the Aktivitas tab under the `log_viewer` action group.
- **AC-6**: `resources/js/composables/useActivityLogs.ts` and `resources/js/composables/useTransactionLogs.ts` hold all filter state, `apiRequest()` calls via Wayfinder helpers, pagination, loading and error state, mirroring `useLobbyDeviceSessions.ts`. `resources/js/pages/logs/Index.vue` renders UI only inside `AppLayout` with breadcrumbs, following `design.md` light only tokens, `antislop` rules, `44` px minimum touch targets, `tabular-nums` for dates, IPs, amounts and CIFs, and Indonesian copy throughout. The page has two shadcnVue tabs, Aktivitas (default) and Transaksi. Each tab offers `from` and `until` date inputs with presets Hari ini, 7 hari terakhir, 30 hari terakhir (the default view) and Semua waktu computed in WIB, a Terlama/Terbaru sort toggle, a lobby device dropdown labelled with device code and account email, an email dropdown of device accounts, and an IP address text input. The Aktivitas tab adds an actor dropdown (names plus a Sistem entry bound to the `system` value), an action group dropdown labelled in Indonesian, and a CIF text input. The Transaksi tab adds a type dropdown (Semua jenis, Slip Setoran, Slip Penarikan), a CIF text input, and one search box labelled for account number, CIF, owner name or phone. Selects, toggles, dates and presets apply immediately and reset `page` to `1`; the search box and IP input debounce by `300` ms. Aktivitas columns are Waktu, Aktor (name plus role, Sistem when `actor` is `null`, with a `dihapus` badge for soft deleted actors and devices), Aksi (action string plus description), Target (target id with its type as a caption), Perangkat (device code plus name, dash when none), and IP. Transaksi columns are Waktu cetak, Tanggal transaksi, Jenis (badge with the Indonesian label), CIF, Nomor rekening, Nama pemilik, Telepon, Jumlah (rupiah formatted through `lib/formatters.ts`), Perangkat, and IP sesi (dash when the row has no session). An expand toggle on each row opens detail in place: Aktivitas shows the full description, the sanitized metadata as formatted JSON, and the user agent; Transaksi shows account type, source of funds and remarks in full. An empty result shows `Tidak ada data untuk filter ini.` and a failed fetch surfaces the shared API error message while keeping the last loaded rows on screen.
- **AC-7**: One new migration adds indexes only, with no new tables and no new columns: `activity_logs(created_at)`, `activity_logs(ip_address)`, `transaction_logs(transaction_date)`, and `transaction_logs(created_at)`, using portable schema builder calls that run on both MySQL (production) and SQLite (tests), with a matching `down()` that drops exactly those indexes. Existing composite indexes from Spec 0002 stay untouched, and both log models keep their append only guards unchanged.
- **AC-8**: `openapi/openapi.yaml` documents both list paths, every query parameter, the row schemas, `filter_options`, and the shared pagination meta; `pnpm run api:types` regenerates `resources/js/types/open-api.d.ts`; `resources/js/types/api.ts` exports the matching handwritten types; Wayfinder regenerates helpers for `/logs` and `/bff/activity-logs` plus `/bff/transaction-logs`. Pest feature tests cover each filter on both tabs, the sort toggle both ways, invalid ranges and invalid IP or email values returning `422`, role denial (`403` for `admin` and `lobby_device`, `401` for guests), the metadata poison strip (a factory row carrying `pin`, `password` and nested `token` keys returns none of them), soft deleted actor and device labels, a sessionless transaction excluded by an IP filter, the page open audit written exactly once with BFF fetches writing nothing, and zero N+1 query counts on both lists. Vitest covers both composables (filter state mapped to query objects, preset ranges, page reset on filter change). `pnpm run api:check`, `pnpm run check`, `pnpm run types:check`, `pnpm run build`, `pnpm test`, and `composer ci:check` pass cleanly.

## Decision

**Chosen option**: Option 1: One Super Admin only page with two tabs over two BFF list endpoints.

Build one `/logs` page with Aktivitas and Transaksi tabs, served by two filtered, paginated BFF list endpoints over the existing append only tables, gated to Super Admin on the page route, both endpoints and the sidebar entry, with full field display for that role, an index only migration, and a page open audit row written fail closed before the first render.

**Implementation skills**: `laravel-best-practices` (`laravel/boost`, `.agents/skills/laravel-best-practices/`) · `testing-best-practices` (`laravel/boost`, `.agents/skills/testing-best-practices/`) · `wayfinder-development` (`laravel/boost`, `.agents/skills/wayfinder-development/`) · `inertia-vue-development` (`laravel/boost`, `.agents/skills/inertia-vue-development/`) · `tailwindcss-development` (`laravel/boost`, `.agents/skills/tailwindcss-development/`) · `antislop` (`antislop`, `.agents/skills/antislop/`)

## Rationale

Reasoning and options: see [rationale.md](rationale.md).

## Feature design

**Data model sketch**:

No new entities. Reuses the Spec 0002 tables, both append only (the models throw `LogicException` on update and delete), plus one index migration (AC-7):

| Entity | Key fields used by this feature | Relationships used | Notes |
| --- | --- | --- | --- |
| `activity_logs` | `actor_user_id` (null), `actor_role_id` (null), `lobby_device_id` (null), `action` (req), `target_type` (null), `target_id` (null, holds the CIF for customer actions), `ip_address` (null), `user_agent` (null), `metadata` (json, null), `created_at` (req) | `actor_user_id` to `users.id` (`SET NULL`, resolved `withTrashed()`), `actor_role_id` to `roles.id` (`SET NULL`, the role snapshot), `lobby_device_id` to `lobby_devices.id` (`SET NULL`, resolved `withTrashed()`) | Date filter and sort run on `created_at`; new index on `created_at` and `ip_address` |
| `transaction_logs` | `idempotency_key` (req, unique, never returned), `lobby_device_id` (req), `lobby_session_id` (null), `account_owner_name`, `initiator_phone_number` (req), `cif` (req), `transaction_type` (req enum `deposit`, `withdrawal`), `transaction_date` (req), `account_number` (req), `account_type` (req), `source_of_funds` (null), `amount` (decimal `2`, req), `remarks` (null), `created_at` (req) | `lobby_device_id` to `lobby_devices.id` (`RESTRICT`, resolved `withTrashed()`), `lobby_session_id` to `lobby_device_sessions.id` (`SET NULL`, source of the session IP only) | Date filter runs on `transaction_date`; sort runs on `created_at`; new indexes on both |
| `users` | `name`, `email`, `deleted_at` | `actor` relation of `activity_logs`; device account through `lobby_devices.user_id` | Actor options and device emails resolve `withTrashed()` so deleted accounts stay filterable |
| `lobby_devices` | `device_code`, `device_name`, `user_id` (req), `deleted_at` | `1:N` to both log tables; `user_id` to the device account email | Soft deleted devices stay in filter options with `is_deleted = true` |
| `lobby_device_sessions` | `ip_address` (req) | `transaction_logs.lobby_session_id` | Sole source of the transaction IP; the session `session_id` itself is never returned |

**State transitions**: None. Both log tables are insert only with no lifecycle, and this feature adds no write path to them besides the page open audit row (AC-5).

**API surface**:

| Endpoint | Method | Key inputs | Key outputs | Auth | Key errors |
| --- | --- | --- | --- | --- | --- |
| `/logs` | `GET` | none | Inertia page `logs/Index`; writes one `log_viewer.page_viewed` audit row first | `auth`, `active`, `password.changed`, `role:super_admin` | `302 /login`, `302 /password/force-change`, `403` |
| `/bff/activity-logs` | `GET` | `page`, `from`, `until`, `actor`, `action_group`, `cif`, `lobby_device_id`, `lobby_device_email`, `ip_address`, `sort` (all optional) | Paginated `ActivityLogData[]` (`15` per page) plus `meta.filter_options` (`actors`, `devices`) | `bff` group plus `role:super_admin` | `401`, `403`, `422`, `429`, `500` |
| `/bff/transaction-logs` | `GET` | `page`, `from`, `until`, `type`, `search`, `cif`, `lobby_device_id`, `lobby_device_email`, `ip_address`, `sort` (all optional) | Paginated `TransactionLogData[]` (`15` per page) plus `meta.filter_options.devices` | `bff` group plus `role:super_admin` | `401`, `403`, `422`, `429`, `500` |

**Value sourcing**:

| Action | Value produced / displayed | Source |
| --- | --- | --- |
| List activity logs | Row `action`, `target_type`, `target_id`, `ip_address`, `user_agent`, `created_at` | `activity_logs` columns of the same name |
| List activity logs | `description` | `metadata.description` inside the sanitized metadata, promoted to a top level field |
| List activity logs | `actor.name`, `actor.is_deleted` | Eager loaded `actor` (`withTrashed()`) `name` and `deleted_at`; `actor` is `null` when `actor_user_id IS NULL` and the UI shows Sistem |
| List activity logs | `actor.role_code`, `actor.role_label` | Snapshot `actor_role_id` role row through `RoleCode`, never the actor's current role |
| List activity logs | `device` object, device `email` | Eager loaded `lobbyDevice` (`withTrashed()`) code and name; email through `lobby_devices.user_id` to `users.email` (`withTrashed()`) |
| List activity logs | `cif` filter match | Input param `cif` matched exactly on `target_id`, which customer action writers set to the CIF |
| List activity logs | `action_group` match | Input param mapped to an action prefix allowlist (`auth.`, `kiosk.`, `master_data.`, `qr_token.`, `settings.`, `lobby_device.`, `user.`, `customer_pin.`, `log_viewer.`) in the service |
| List activity logs | `filter_options.actors` | `users` table including soft deleted rows, ordered by `name`; the Sistem entry is a frontend constant bound to `actor=system` |
| List transactions | Row `cif`, `account_number`, `account_type`, `account_owner_name`, `initiator_phone_number`, `source_of_funds`, `amount`, `remarks`, `transaction_date`, `created_at` | `transaction_logs` columns of the same name, shown in full per the engineer's decision |
| List transactions | `type.label` | `TransactionType::label()` for the enum value (`Slip Setoran`, `Slip Penarikan`) |
| List transactions | `session_ip_address`, IP filter match | `lobby_device_sessions.ip_address` through `lobby_session_id`; `null` and unmatchable when the row has no session |
| List transactions | `device` object, device `email` | Eager loaded `lobbyDevice` (`withTrashed()`); email through `lobby_devices.user_id` to `users.email` |
| List transactions | `search` match | Input param matched case insensitively across `account_number`, `cif`, `account_owner_name`, `initiator_phone_number` |
| Both lists | `filter_options.devices` | `lobby_devices` including soft deleted rows, ordered by `device_code`, with the account email per device |
| Both lists | `meta.pagination` (`current_page`, `per_page` `15`, `total`, `last_page`) | Laravel paginator over the filtered, sorted query, in the shared envelope from Spec 0003 |
| Both lists | Sanitized `metadata` (activity only) | Stored `activity_logs.metadata` minus every key containing `pin`, `password`, `secret`, `token` or `credential` (case insensitive, nested, AC-4) |
| Open `/logs` page | Audit row `action`, actor, role snapshot, IP, user agent, `request_id` | Fixed action string `log_viewer.page_viewed`; the signed in Super Admin, `$request->ip()`, truncated `$request->userAgent()`, and `AssignRequestId` resolution, mirroring existing writers |
| Preset date ranges (UI) | `from` and `until` values sent to both endpoints | Browser clock converted to WIB dates by `lib/formatters.ts`; presets are Hari ini, 7 hari terakhir, 30 hari terakhir (default) and Semua waktu (omitted bounds) |
| Sort toggle (UI) | `sort` value `asc` or `desc` | Terlama/Terbaru toggle; server default `desc` when absent |

**Key invariants**:

- Both log tables stay append only; this feature never updates or deletes a log row, and the only row it writes is the page open audit row.
- Only `super_admin` can reach the page or either endpoint; the sidebar hides the entry for other roles and the routes still deny direct visits.
- No response contains a metadata key matching the secret denylist (AC-4), no `idempotency_key`, and no lobby session `session_id`.
- The `15` per page size is fixed server side; clients cannot raise it.
- Actor labels use the role snapshot taken at write time; device and actor names resolve `withTrashed()` so history stays readable after an account or device is deleted.
- Date bounds are inclusive whole days in `Asia/Jakarta`; `from` after `until` is a validation error, never a silently swapped or empty range.

**Security model**:

This feature reads bank customer PII and financial records (CIF, account number, owner name, phone number, amounts) plus the operational audit trail, inside the private LAN deployment with no public access (Specs 0001 and 0005). Access is confined to `super_admin` at three layers: the page route, both BFF routes inside the shared `bff` stack (`auth`, `active`, `password.changed`, `throttle:60,1`), and the sidebar entry hidden for other roles. Responses carry `Cache-Control: no-store, private` through the shared envelope. The page open audit row makes every visit attributable, and its write failure blocks the page (fail closed). Metadata secret shaping runs server side on every row with poison row tests as the regression lock, so the viewer cannot become an exfiltration path even if a future writer stores a sensitive key. No new secrets, credentials or environment variables are introduced.

**Configuration required**: None. No new environment variables or third party credentials.

**Critical test scenarios**:

- Happy path: Super Admin opens `/logs`, filters Aktivitas by action group `kiosk` and a CIF, expands a row and reads sanitized metadata; then filters Transaksi by type `withdrawal` and a search term and matches the printed slip fields, verifies **AC-2**, **AC-3**, **AC-6**.
- Happy path (sorting and paging): Toggling Terlama returns the same filtered set in reverse order, and page `2` continues where page `1` stopped at `15` rows, verifies **AC-2**, **AC-3**, **AC-6**.
- Failure case (validation): `from` after `until`, a malformed IP address, or an unknown `action_group` returns `422 VALIDATION_ERROR` with no rows, verifies **AC-2**, **AC-3**, **AC-4**.
- Failure case (secret strip): A factory activity row whose metadata carries top level and nested `pin`, `password` and `token` keys returns none of those keys anywhere in the JSON body, verifies **AC-4**.
- Failure case (deleted references): A soft deleted actor and a soft deleted device still render their names and codes with `is_deleted` flags, and a sessionless transaction never matches an IP filter, verifies **AC-2**, **AC-3**.
- Auth/permission: `admin` and `lobby_device` receive `403` on `/logs` and both endpoints and never see the sidebar entry; guests receive `302 /login` on the page and `401 UNAUTHENTICATED` on BFF; one page open writes exactly one `log_viewer.page_viewed` row while BFF fetches write none, verifies **AC-1**, **AC-4**, **AC-5**.

## Build plan

Following **Tracer Bullet**, build a thin end to end thread first (indexes, the activity query and endpoint, the page wired to the Aktivitas tab), then thicken it with the Transaksi endpoint and tab, the page open audit, and the full test net, so every slice works as it lands:

1. Create the index migration (`activity_logs` on `created_at` and `ip_address`; `transaction_logs` on `transaction_date` and `created_at`) and build `LogViewerService` with the activity query, the metadata sanitizer (AC-4), batched `withTrashed()` loading, and the `filter_options` builders, satisfies **AC-2**, **AC-4**, **AC-7**.
2. Add `ListActivityLogsRequest`, `IndexActivityLogsController`, the `/bff/activity-logs` route under `role:super_admin`, and the OpenAPI path plus schemas with regenerated types and Wayfinder helpers, satisfies **AC-2**, **AC-8**.
3. Extend `LogViewerService` with the transaction query (type, search, session IP join), add `ListTransactionLogsRequest`, `IndexTransactionLogsController`, the `/bff/transaction-logs` route, and its OpenAPI path with regenerated types, satisfies **AC-3**, **AC-8**.
4. Add the `/logs` page controller writing the fail closed `log_viewer.page_viewed` audit row, register the Super Admin only page route, and add the role gated sidebar entry, satisfies **AC-1**, **AC-5**.
5. Build `useActivityLogs.ts` and `useTransactionLogs.ts` composables, then `pages/logs/Index.vue` with both tabs, all filters, presets, the sort toggle, expandable rows, empty and error states, and Indonesian copy to `design.md`, satisfies **AC-6**.
6. Add Pest feature tests for both endpoints, the page route and the audit row, plus Vitest composable tests, then run the full gate, satisfies **AC-8**.

## Consequences

**Positive**:

- Incident hunts (PIN lockouts, slip disputes, forced password changes) become self serve for Super Admin instead of raw database queries.
- The viewer reuses the Spec 0003 envelope, the Spec 0014 list shape and the existing writers, so it adds no new pattern for the next reader to learn.
- The poison strip and its tests lock in the guarantee that secret shaped values stay out of every response, even against future writers.

**Negative / tradeoffs**:

- Transaction fields, including phone number, are shown in full, so a shared screen or a screenshot exposes more customer data than a masked view would. This was the engineer's explicit choice for the Super Admin only audience (see rationale.md) and can be revisited without endpoint changes.
- Every page open adds one `log_viewer.page_viewed` row to the very table being browsed; staff filtering by action group `log_viewer` can exclude them, and the volume stays tiny next to kiosk traffic.
- The denylist strip is a backstop, not proof the writers are clean; a new secret keyed outside the denylist words would pass through until a test or review catches it.
- `filter_options` rides along on every list response; user and device counts on this LAN deployment are small, so the cost is negligible, but it would need revisiting if account counts grew by orders of magnitude.

**Neutral**:

- No export in this feature; downloadable audit reports stay on the Deferred list in the scope.
- No retention, deletion or archiving behaviour changes; both tables remain append only and keep growing as today.
- The IP filter on Transaksi silently excludes sessionless rows by design; the tab helper text in AC-6 keeps that honest on screen.

## Follow-up

- [ ] Revisit phone and account masking if the bank asks for a stricter screen sharing policy; the role gate and endpoint shape already allow per field masking without route changes.
- [ ] Consider a CSV export of the filtered set as its own scoped feature (already on the scope Deferred list as exportable audit reports).
