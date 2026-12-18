# 0017. Printer and Master API Health Diagnostics

**Date**: 2026-12-18
**Status**: Proposed

## Summary

Super Admin staff get one top level Diagnostik page that answers the two morning questions before the lobby opens: can this server reach the bank master API, and can it reach the selected lobby device thermal printer on port `9100`. Opening the page runs one master probe and one printer probe, the buttons rerun either check on demand, a device picker chooses which printer the card and the test print target, and Cetak slip uji sends a clearly marked test slip through the existing printer stack while writing only an activity audit row and never a transaction log. In mock driver mode the page says so honestly and probes nothing, and deliberate checks and test prints appear in a Pemeriksaan terbaru list read from `activity_logs`, so no new table stores health history.

## Requirements

**User stories**:

- As a Super Admin, I want one page that shows the master data driver mode, whether the bank server answers, and how long it took, so that I can tell a bank side outage from a local config problem before customers arrive.
- As a Super Admin, I want to pick a lobby device, see whether its thermal printer accepts a TCP connection on port `9100`, and send a marked test slip, so that printer faults surface from the back office instead of at the first printed slip.
- As a security reviewer, I want probes that send no auth token and no customer data, and test prints that never enter `transaction_logs`, so that health checking cannot become a data leak or pollute the financial trail.

**Acceptance criteria**:

- **AC-1**: `GET /diagnostics` (`diagnostics.index`) sits inside the `['auth', 'active', 'password.changed', 'role:super_admin']` middleware group in `routes/web.php` and renders `diagnostics/Index` inside `AppLayout`. Guests redirect to `/login` and `must_change_password` accounts redirect to `/password/force-change`; `admin` and `lobby_device` accounts receive `403` on `/diagnostics` and on both BFF endpoints. `AppSidebar.vue` shows the `Diagnostik` entry (lucide `Activity` icon) only when `useAuth().isSuperAdmin` is true; the route still enforces `403` for direct visits by other roles. Opening the page writes no audit row.
- **AC-2**: `MasterDataClientInterface` gains one probe method returning a master probe result with `mode` (`mock` or `http`), `state` (`simulation`, `reachable`, `unreachable`, or `not_configured`), `http_status` (integer or `null`), and `latency_ms` (integer or `null`). The mock client answers `mode = mock`, `state = simulation`, both numbers `null`, and performs no network call. The http client reuses its existing validated config, then sends one `GET` request to the configured base URL root with a `2` second connect timeout and a `3` second total timeout, no auth header attached even when a token is configured, and TLS verification following the existing `verify_tls` config. Any HTTP status received counts as `reachable` with that status recorded, including `4xx` and `5xx`; a connection exception or timeout counts as `unreachable` with `http_status = null`. A missing or invalid base URL (including blank env) answers `not_configured` instead of throwing. Latency is measured around the request in whole milliseconds. No customer lookup method is used for probing, so no lookup audit row and no customer data ever result from a probe.
- **AC-3**: `GET /bff/diagnostics` (`bff.diagnostics.index`) sits inside the `bff` route group with route level `role:super_admin` and accepts optional query inputs `probe` (`all` default, `master`, or `printer`) and `lobby_device_id` (integer). Device resolution runs on every call: the requested device when it exists and is active, otherwise the first active device ordered by `device_code` that has a non blank `printer_ip`, otherwise the first active device ordered by `device_code`, otherwise none. With `probe = all` the server runs the master probe (AC-2) and, when the selected device has a valid printer IP, one TCP connect probe to that address on port `9100` with a `2` second connect timeout, sending zero bytes and measuring latency; with `probe = master` only the master section is probed and `printer` is `null`; with `probe = printer` only the printer section is probed and `master` is `null`. A selected device with a blank or invalid `printer_ip` is never probed and reports `state = not_configured` with `printer_address = null`. It returns `200` in the shared envelope with `master` (`mode`, `driver_label` naming the bound client class such as `MockMasterDataClient` or `HttpMasterDataClient`, `state`, `http_status`, `latency_ms`, `host_display` holding scheme plus host plus optional port parsed from the configured base URL in http mode when configured and `null` otherwise, `checked_at`, or `null` when not probed), `printer` (`device` object with `id`, `device_code`, `device_name`, `state` one of `reachable`, `unreachable`, `not_configured`, `no_device`, `printer_address` formatted `ip:9100` or `null`, `port` `9100`, `latency_ms`, `checked_at`, or `null` when not probed; with `state = no_device` the `device` is `null`), `devices` (picker options: every active device ordered by `device_code`, each `id`, `device_code`, `device_name`, `printer_ip` string or `null`, `has_printer_ip` boolean), and `recent_checks` (the latest `5` diagnostics audit rows per AC-5, newest first, each `kind` one of `master_check`, `printer_check`, `test_print`, `label` from the stored Indonesian description, `result` one of `success`, `failed`, `simulation`, `not_configured`, `device_code` string or `null`, `created_at`). `checked_at` values are server timestamps in the app timezone, formatted to WIB by the client. Load probes (`probe = all`) run the network checks without writing any audit row. Invalid `probe` values and non integer `lobby_device_id` values return `422 VALIDATION_ERROR`; `not_configured` states are `200` results, never errors.
- **AC-4**: `POST /bff/diagnostics/test-print` (`bff.diagnostics.test-print`) sits inside the `bff` route group with route level `role:super_admin`. It requires `lobby_device_id` (integer): a missing or non integer value, an unknown or inactive device, or an active device with a blank or invalid `printer_ip` returns `422 VALIDATION_ERROR`, with the blank IP case carrying the message `Alamat IP printer belum diatur untuk perangkat ini.` The endpoint builds a test slip document with exactly `ownerName = 'Tes Printer'`, `accountNumber = '-'`, `accountType = '-'`, `transactionType = Deposit`, `transactionDate` = today in the app timezone, `amount = 0`, `terbilang = 'Nol rupiah'`, `phoneNumber = '-'`, `sourceOfFunds = null`, and `remarks` = `Slip uji diagnostik · {device_code} · {timestamp WIB}`. It addresses the printer from the selected device `printer_ip` only, through the existing `PrinterAddress` and `ReceiptPrinterInterface`, never through the global fallback resolver used by production slips, measures latency around the print call, and writes the matching audit row (AC-5) in every outcome. An accepted result returns `200` with `printed = true`, the `PrinterResultCode` value as `code`, `bytes_written`, `latency_ms`, `device_code`, `printer_address` (`ip:9100`), and `checked_at`. A failed result (`connection_failed`, `write_failed`, or `timeout`) returns `502 BAD_GATEWAY` in the shared envelope with `code`, `uncertain`, `bytes_written`, and `latency_ms` carried in meta. No outcome ever writes a `transaction_logs` row.
- **AC-5**: Deliberate checks and test prints write `activity_logs` rows through the existing writer conventions (actor Super Admin with role snapshot, actor IP, user agent truncated to `512`, `request_id` in metadata, Indonesian `description`). Explicit master probes (`probe = master`, including in mock and not configured states) write `diagnostics.master_checked` with metadata `driver_mode`, `state`, `http_status`, `latency_ms`. Explicit printer probes (`probe = printer`, including picker changes which send this scope, and the not configured case) write `diagnostics.printer_checked` with metadata `device_code`, `printer_ip`, `state`, `latency_ms`, and `target_type = 'lobby_device'` with the device id as target. Test prints write `diagnostics.test_printed` (metadata `device_code`, `printer_ip`, `bytes_written`, `latency_ms`, same lobby device target) or `diagnostics.test_print_failed` (metadata `device_code`, `printer_ip`, `result_code`, `uncertain`, `bytes_written`, `latency_ms`, same target). Page loads (`probe = all`), status reads, and failed validations write nothing. History result mapping: master `simulation` becomes `simulation`, `reachable` becomes `success`, `unreachable` becomes `failed`, `not_configured` stays `not_configured`; printer `reachable` becomes `success`, `unreachable` becomes `failed`, `not_configured` stays `not_configured`; accepted test prints become `success`, failed test prints become `failed`. Audit metadata never contains customer data, tokens, or the master base URL path.
- **AC-6**: `resources/js/composables/useDiagnostics.ts` holds all state and `apiRequest()` calls via Wayfinder helpers: initial load (`probe = all`), master recheck (`probe = master`), printer recheck and picker changes (`probe = printer` with the newly selected `lobby_device_id`), test print with pending flags per button, and retention of the last known section values when a scoped response returns the other section as `null`. `resources/js/pages/diagnostics/Index.vue` renders UI only inside `AppLayout` with breadcrumbs, following `design.md` light only tokens, `antislop` rules, `44` px minimum touch targets, `tabular-nums` for IPs, ports and latencies, and Indonesian copy. Composition: a header (title `Diagnostik perangkat`, subtitle `Periksa koneksi layanan bank dan kesiapan printer sebelum operasional.`), a summary row of three cards (Mode data bank showing `Mock` with `Lingkungan pengujian` in mock mode or `Server bank` with `host_display` in http mode; Koneksi master API showing the state label with latency plus HTTP status when present, or `Mode simulasi` and `Belum diatur` labels with a dash for latency; Printer termal showing the selected device name or `Belum ada perangkat` with `Port 9100` plus the printer state label), a Layanan bank card (mode badge, `Pemeriksaan terakhir` time in WIB or a dash, rows Driver data = `driver_label`, Cek koneksi = `Berhasil`, `Tidak terhubung`, `Mode simulasi` or `Belum diatur`, Durasi respons = latency in `ms` or a dash, an outline Uji koneksi ulang button disabled while the master probe runs, and the note `Tidak ada data nasabah yang diminta dalam pemeriksaan ini.`), a Printer termal card (state badge `Siap`, `Tidak terjangkau` or `Belum diatur`, subline with device name and checked time or the empty state `Tidak ada perangkat aktif untuk dipilih.`, the device picker, rows Alamat printer = `ip:9100` or a dash and Jangkauan jaringan = `Tersedia`, `Tidak tersedia` or `Belum diatur`, an outline Periksa printer button and a primary Cetak slip uji button, both disabled when no device is selected, when the selected device has no printer IP, or while their request runs, and the note `Slip uji tidak menggunakan data nasabah.`), and a Pemeriksaan terbaru card listing `recent_checks` as label plus `time WIB · result label` (`Berhasil`, `Gagal`, `Mode simulasi`, `Belum diatur`), with the empty state `Belum ada pemeriksaan tercatat.` A successful test print shows `Slip uji terkirim ke printer {device_code}.`; a failed one shows the server error message inline, plus `Kertas mungkin sudah tercetak sebagian. Periksa printer sebelum mencoba lagi.` when `uncertain` is true. First load shows skeleton cards; a failed fetch keeps the last loaded values and surfaces the shared API error.
- **AC-7**: `openapi/openapi.yaml` documents both paths, every parameter, the probe scope, result and error schemas, and the `502` test print failure; `pnpm run api:types` regenerates `resources/js/types/open-api.d.ts`; `resources/js/types/api.ts` exports the matching handwritten types; Wayfinder regenerates helpers for `/diagnostics` and both BFF endpoints. Tests cover: the mock probe performing zero network calls; the http probe recording `200` and `404` as reachable with status, a connection failure as unreachable, a blank base URL as `not_configured`, and no auth header sent (HTTP fake assertions); device resolution defaulting and falling back on the status endpoint while refusing unknown or inactive devices on test print with `422`; scoped probes returning `null` for the unprobed section; explicit checks writing exactly one audit row each while load probes and validations write none; recent checks returning the latest `5` in order with the AC-5 result mapping; test print accepted returning `200`, connection failure returning `502` with meta, uncertain write failure flagged, blank printer IP returning `422`, inactive device returning `422`, and `transaction_logs` count unchanged in every outcome; role denial (`403` for `admin` and `lobby_device`, `401` for guests) on the page and both endpoints; the printer probe sending zero bytes (socket level assertion through the injected connector seam or a loopback listener). Vitest covers the composable (load parameters, recheck scopes, picker change behaviour, null section retention, test print pending state). `pnpm run api:check`, `pnpm run check`, `pnpm run types:check`, `pnpm run build`, `pnpm test`, and `composer ci:check` pass cleanly.

## Decision

**Chosen option**: Option 1: Top level Diagnostik page over one scoped status endpoint plus a test print endpoint.

Build a Super Admin only `/diagnostics` page with a device picker, one `GET /bff/diagnostics` endpoint whose `probe` scope runs the master probe, the selected printer probe, or both, one `POST /bff/diagnostics/test-print` endpoint over the existing printer stack with no fallback addressing and no transaction log, and history read back from `activity_logs` diagnostics rows written only by deliberate checks and test prints.

**Implementation skills**: `laravel-best-practices` (`laravel/boost`, `.agents/skills/laravel-best-practices/`) · `testing-best-practices` (`laravel/boost`, `.agents/skills/testing-best-practices/`) · `wayfinder-development` (`laravel/boost`, `.agents/skills/wayfinder-development/`) · `inertia-vue-development` (`laravel/boost`, `.agents/skills/inertia-vue-development/`) · `tailwindcss-development` (`laravel/boost`, `.agents/skills/tailwindcss-development/`) · `antislop` (`antislop`, `.agents/skills/antislop/`)

## Rationale

Reasoning and options: see [rationale.md](rationale.md).

## Feature design

**Data model sketch**:

No new entities and no migration. Reuses existing tables and adds one method to an existing interface:

| Entity or seam | What this feature uses | Relationships used | Notes |
| --- | --- | --- | --- |
| `MasterDataClientInterface` (seam, Spec 0004) | New probe method returning `mode`, `state`, `http_status`, `latency_ms` | Bound to `MockMasterDataClient` or `HttpMasterDataClient` by driver config | Mock performs no network call; http sends a token free `GET` to the base URL root and maps missing config to `not_configured` without throwing |
| `activity_logs` | Four new action strings (AC-5) with device, result, latency and description metadata | Actor is the signed in Super Admin; printer and test print rows target the lobby device | Append only as today; the existing `action` plus `created_at` index serves the latest `5` recent checks query |
| `lobby_devices` | `device_code`, `device_name`, `printer_ip`, `is_active`, soft delete state for picker options | Picker lists active devices only; test print requires an active device with a valid printer IP | Blank printer IP never falls back to the global printer config in this feature |
| `transaction_logs` | Nothing | Nothing | Explicitly untouched: test prints write no transaction row in any outcome |
| Printer stack (Spec 0011) | `PrinterAddress` (port `9100`), `ReceiptPrinterInterface::print`, `SlipReceiptRenderer`, `PrinterResult` | Address built from the selected device `printer_ip` only | Reachability probe connects with a `2` second timeout and sends zero bytes; test print keeps the production `5` second connect behaviour of the adapter |

**State transitions**: None. Probes are stateless reads against external systems, and the only writes are append only audit rows.

**API surface**:

| Endpoint | Method | Key inputs | Key outputs | Auth | Key errors |
| --- | --- | --- | --- | --- | --- |
| `/diagnostics` | `GET` | none | Inertia page `diagnostics/Index` | `auth`, `active`, `password.changed`, `role:super_admin` | `302 /login`, `302 /password/force-change`, `403` |
| `/bff/diagnostics` | `GET` | `probe` (`all`, `master`, `printer`, opt), `lobby_device_id` (int, opt) | `master` and `printer` sections (`null` when out of scope), picker `devices`, `recent_checks` latest `5` | `bff` group plus `role:super_admin` | `401`, `403`, `422`, `429`, `500` |
| `/bff/diagnostics/test-print` | `POST` | `lobby_device_id` (int, req) | `printed`, `code`, `bytes_written`, `latency_ms`, `device_code`, `printer_address`, `checked_at` | `bff` group plus `role:super_admin` | `401`, `403`, `422`, `429`, `502`, `500` |

**Value sourcing**:

| Action | Value produced / displayed | Source |
| --- | --- | --- |
| Master probe | `mode` | `config('bpr.master_data.driver')` through the bound client |
| Master probe | `driver_label` | Class basename of the bound `MasterDataClientInterface` implementation |
| Master probe | `host_display` | Scheme, host and optional port parsed from the validated `http.base_url` config; `null` in mock mode or when unconfigured; path and token never included |
| Master probe | `state`, `http_status` | The single probe `GET` to the base URL root (AC-2), or the config validation outcome for `not_configured` |
| Master probe | `latency_ms` | Monotonic timing around the probe request; `null` in mock and not configured states |
| Printer probe | `printer_address`, `port` | Validated device `printer_ip` plus the `PrinterAddress::PORT` constant `9100` |
| Printer probe | `state`, `latency_ms` | One TCP connect with a `2` second timeout to the printer address, zero bytes sent |
| Printer probe | Selected `device` | Requested active `lobby_device_id`, else the AC-3 default resolution order over active devices |
| Picker options | `devices` list | Active `lobby_devices` rows ordered by `device_code`, with `has_printer_ip` derived from the stored `printer_ip` |
| Recent checks | `label`, `result`, `device_code`, `created_at` | Latest `5` `activity_logs` rows with the four diagnostics actions, `label` from stored `metadata.description`, `result` mapped per AC-5 |
| Test print | Slip fields on paper | Fixed test document constants (AC-4) plus device code and current WIB timestamp in `remarks`, today in the app timezone as `transactionDate` |
| Test print | `code`, `bytes_written`, `uncertain`, `latency_ms` | The returned `PrinterResult` from the existing printer stack and timing around the call |
| Audit rows | Actor, IP, user agent, `request_id` | Signed in Super Admin, `$request->ip()`, truncated `$request->userAgent()`, `AssignRequestId` resolution, mirroring existing writers |
| Checked times (UI) | `Pemeriksaan terakhir`, row times | Server `checked_at` and row `created_at` timestamps formatted to WIB by `lib/formatters.ts` |

**Key invariants**:

- Probes never request customer data, never attach the master auth token, and never write lookup audit rows; the http master probe is a single token free `GET` to the base URL root.
- A test print only ever targets the selected active device `printer_ip`. The global fallback printer resolver used by production slips is not consulted, and a blank device IP blocks the print with `422`.
- No outcome of any endpoint in this feature writes a `transaction_logs` row.
- Load probes (`probe = all`) are read only against external systems and write no audit row; only deliberate single area checks, picker changes and test prints are recorded.
- Mock mode performs zero network calls and reports `simulation`, never a fabricated reachable state or latency.
- Printer reachability checks send zero bytes, so checking a printer can never move its paper; only the explicit test print writes to the device.

**Security model**:

Diagnostics reads and acts on internal operations data only: driver mode, a token free base URL host, lobby device printer IPs, probe latencies and test print outcomes on the private LAN deployment (Specs 0001 and 0005). Access is confined to `super_admin` at three layers: the page route, both BFF routes inside the shared `bff` stack (`auth`, `active`, `password.changed`, `throttle:60,1`), and the sidebar entry hidden for other roles. Responses carry `Cache-Control: no-store, private` through the shared envelope. The auth token and base URL path never appear in any payload or audit row, test slips carry no customer data and are marked as tests on paper, and deliberate checks plus every test print attempt are attributable in `activity_logs`. No new secrets, credentials or environment variables are introduced.

**Configuration required**: None. No new environment variables. Probe timeouts (`2` second master connect, `3` second master total, `2` second printer connect) are constants of the diagnostics service, deliberately separate from the lookup timeouts in `bpr.master_data.http` which govern customer lookups.

**Critical test scenarios**:

- Happy path: Super Admin opens `/diagnostics` in mock mode and sees Mode simulasi with dash latency and zero network calls, picks a device, checks its printer reachable, and test prints successfully with one `diagnostics.test_printed` row and no transaction log, verifies **AC-2**, **AC-3**, **AC-4**, **AC-6**.
- Happy path (live mode): With the http driver and an HTTP fake answering `404`, the master card shows Terhubung with status `404` recorded and sends no auth header, verifies **AC-2**, **AC-3**.
- Failure case (bank down): The probe connection fails and the card shows Tidak terhubung with an explicit recheck writing one `diagnostics.master_checked` failed row that tops Pemeriksaan terbaru, verifies **AC-3**, **AC-5**, **AC-6**.
- Failure case (printer down and partial write): The printer probe shows Tidak terjangkau, and a test print whose write fails after partial bytes returns `502` with `uncertain = true`, the UI warning about possible partial paper, and a `diagnostics.test_print_failed` row, verifies **AC-3**, **AC-4**, **AC-5**, **AC-6**.
- Failure case (blocked targets): A blank `printer_ip` device shows Belum diatur with both buttons disabled, and a direct test print call for it or for an inactive device returns `422` while a bogus status fetch device id falls back to the default selection, verifies **AC-3**, **AC-4**.
- Auth/permission: `admin` and `lobby_device` receive `403` on the page and both endpoints and never see the sidebar entry; guests receive `302 /login` on the page and `401 UNAUTHENTICATED` on BFF, verifies **AC-1**.

## Build plan

Following **Tracer Bullet**, stand up a thin end to end thread first (probe seam, status endpoint, page showing live master and printer state), then thicken it with recheck scopes, the test print action, history, and the full test net, so every slice works as it lands:

1. Add the probe method to `MasterDataClientInterface` with mock and http implementations (token free base URL request, `not_configured` mapping, latency measurement) and unit tests with HTTP fakes, satisfies **AC-2**.
2. Build the diagnostics service (device resolution, printer TCP probe sending zero bytes, audit writers, recent checks reader) with `ListDiagnosticsRequest`, `IndexDiagnosticsController`, the `/bff/diagnostics` route, and the OpenAPI path with regenerated types and Wayfinder helpers, satisfies **AC-3**, **AC-5**, **AC-7**.
3. Add the test slip document builder inside the service, `TestPrintRequest`, `TestPrintController`, the `/bff/diagnostics/test-print` route, and its OpenAPI path with regenerated types, satisfies **AC-4**, **AC-5**, **AC-7**.
4. Register the Super Admin only `/diagnostics` page route and the role gated sidebar entry, satisfies **AC-1**.
5. Build `useDiagnostics.ts` and `pages/diagnostics/Index.vue` with the summary cards, both detail cards, device picker, recheck and test print actions, recent checks list, and Indonesian copy to `design.md`, satisfies **AC-6**.
6. Add Pest feature tests for both endpoints and the probe seam plus Vitest composable tests, then run the full gate, satisfies **AC-7**.

## Consequences

**Positive**:

- Morning opening checks become one page: driver mode, bank reachability with latency and status, and the selected printer reachability, each recheckable on demand.
- Cutover from mock to the live bank server gains a visible signal: the mode card, host display and first real probe result replace guesswork about which driver is bound.
- Every deliberate check and test print lands in the same append only audit trail the log viewers read, so "when did we last test this printer" is answerable in the UI.

**Negative / tradeoffs**:

- The load time probes add latency when targets are down (up to about `5` seconds combined: `3` second master budget plus `2` second printer budget, sequential). Skeleton cards cover the wait, and scoped rechecks probe only one area, but a dead bank server makes every page open slow.
- Any HTTP status counts as reachable, so a bank server answering `500` still reads Terhubung with the status shown; the probe proves the process and port answer, not that lookups would succeed.
- History records deliberate checks only, so a morning load probe that finds an outage leaves no history row until someone presses a button; the on screen state is always current, but the trail is action based, not observation based.
- Test prints consume paper and can duplicate a partial slip after an uncertain write failure; the UI warning and audit row make the retry a conscious act, not a silent one.

**Neutral**:

- Probe timeouts are service constants, not env settings; tuning them later means a code change by design.
- No new tables, indexes, env vars or retention changes; diagnostics history grows `activity_logs` at staff check volume, which is tiny next to kiosk traffic.
- The global fallback printer used by production slips is untouched; diagnostics deliberately does not exercise it.

## Follow-up

- [ ] Consider a dashboard level health summary (last known master and printer state on Beranda) as its own scoped feature, fed by the same diagnostics endpoints.
