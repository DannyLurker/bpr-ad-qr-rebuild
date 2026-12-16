# 0013. Customer Balance Lookup and PIN Reset

**Date**: 2026-12-16
**Status**: In Progress

## Summary

Bank staff (`admin` and `super_admin`) can use a dedicated back office page to inspect local kiosk PIN status and search a customer. Admin can see the CIF and customer name, while only Super Admin can receive account and balance data. Both roles can reset a PIN whenever a local `customer_pins` row exists, even when the bank does not recognize the CIF or is temporarily unavailable. Every name view, balance view, and PIN reset has a separate minimal audit record.

## Requirements

**User stories**:

- As a Super Admin, I want to search a customer by their six digit CIF to view read only account balances so I can assist customers at the counter with every view audited.
- As an Admin or Super Admin, I want to check whether a customer's kiosk PIN is active, waiting for a first change, locked, or not yet provisioned, and reset a forgotten or locked PIN behind a confirmation dialog without ever viewing or entering a PIN.
- As a security officer, I want PIN resets to record the acting staff member, timestamp, and previous lock state in `activity_logs` without storing or returning hashes, plaintext PINs, or balances in logs.

**Acceptance criteria**:

- **AC-1**: `GET /customer-lookup` (`customer-lookup`) sits inside the existing `['auth', 'active', 'password.changed', 'role:super_admin,admin']` middleware group in `routes/web.php` and renders `customers/BalancePinLookup` with breadcrumb `Saldo & PIN` (`/customer-lookup`); `AppSidebar.vue` adds a `Saldo & PIN` entry linking to `customerLookup()` between `QR Nasabah` and `Pengaturan`. Guests redirect to `/login`, `lobby_device` receives `403`, and `must_change_password` accounts redirect to `/password/force-change`.
- **AC-2**: Searching on `BalancePinLookup.vue` accepts only a six digit CIF (`/^\d{6}$/`, preserving leading zeros) and trims whitespace client side. For `super_admin`, it calls `POST /bff/master-data/lookup-cif` with the `staff` projection, displays read only customer summary (`cif`, `nama_cif`) and account rows (`norek`, `produk_label`, `kdunit`, `tanggal_buka` formatted with `formatDateId`, `saldo` formatted with `formatRupiah`) using `tabular-nums`, never persists balances locally, and records `master_data.balance_viewed` in `activity_logs`. For `admin`, the same CIF endpoint returns only `{ cif, nama_cif }` and the message `Nama nasabah ditemukan. Data rekening dan saldo hanya dapat dilihat oleh Super Admin.` It never returns account rows or balances, and records `master_data.customer_name_viewed` without the customer name in audit metadata. When the bank has no matching CIF, the normal `404` response is shown. The parallel local PIN status request remains available to Admin.
- **AC-3**: `GET /bff/customer-pins/{cif}` (`bff.customer-pins.show`) sits inside the `bff` route group with `role:super_admin,admin` and `->where('cif', '[0-9]{6}')`, makes zero calls to `MasterDataClientInterface`, writes zero audit rows, and returns `200` with `Cache-Control: no-store, private`, `message: 'Status PIN nasabah berhasil dimuat.'`, and `data: { cif, exists, status, must_change_pin, failed_attempts, max_failed_attempts, locked_until, pin_changed_at, last_reset_at, last_reset_by_name }`. It never returns `pin_hash`, `temp_pin_hash`, or any plaintext PIN. When no `customer_pins` row exists, it returns `exists: false`, `status: 'not_provisioned'`, `must_change_pin: false`, `failed_attempts: 0`, `max_failed_attempts` from `Setting::current()->pin_max_failed_attempts`, and `null` for timestamps and `last_reset_by_name`. When a row exists, `status` is `'locked'` when `locked_until !== null && locked_until->isFuture()`, else `'temp_pin'` when `must_change_pin === true`, else `'active'`, and `last_reset_by_name` resolves from `lastResetBy?->name` (when `last_reset_at !== null` and `lastResetBy` is deleted or `null`, the UI renders `'Petugas tidak tersedia'`).
- **AC-4**: `POST /bff/customer-pins/{cif}/reset` (`bff.customer-pins.reset`) sits inside the `bff` route group with `role:super_admin,admin` and `->where('cif', '[0-9]{6}')`, makes zero calls to `MasterDataClientInterface`, and executes inside `DB::transaction()` with `lockForUpdate()` on `customer_pins` where `cif = $cif`. If no row exists, it returns `404 NOT_FOUND` (`Data PIN nasabah belum tersedia.`). It derives the temporary PIN via `TempPinGenerator::generate($cif)` (failing closed with `409 CONFLICT` if `null`), sets `pin_hash = null`, `temp_pin_hash = Hash::make($tempPin)`, `must_change_pin = true`, `failed_attempts = 0`, `locked_until = null`, `last_reset_by = $actor->id`, and `last_reset_at = now()`, saves the row, writes the audit row in the same transaction, and returns `200` with `Cache-Control: no-store, private`, `message: 'PIN nasabah berhasil direset ke PIN sementara.'`, and the updated `CustomerPinStatusData` (`status: 'temp_pin'`, `failed_attempts: 0`, `locked_until: null`, `last_reset_at`, `last_reset_by_name: $actor->name`).
- **AC-5**: `POST /bff/customer-pins/{cif}/reset` writes one `activity_logs` row inside the reset transaction with `actor_user_id: $actor->id`, `actor_role_id: $actor->role_id`, `lobby_device_id: null`, `action: 'customer_pin.reset'`, `target_type: 'customer'`, `target_id: $cif`, `ip_address: $request->ip()`, truncated `user_agent` (`512` chars), and `metadata: { request_id, previous_status, was_locked, previous_failed_attempts, description: "Mereset PIN nasabah ke PIN sementara untuk CIF {$cif}." }`. If the audit write fails, the transaction rolls back (`500 INTERNAL_ERROR`). Zero hashes, plaintext PINs, customer names, or balances appear in `activity_logs`.
- **AC-6**: Both PIN BFF routes enforce `auth`, `active`, `password.changed`, `role:super_admin,admin`, `throttle:60,1`, and the shared `ApiResponse` envelope: guests get `401 UNAUTHENTICATED`, `lobby_device` or invalid roles get `403 FORBIDDEN`, malformed path `{cif}` or missing `customer_pins` row on reset gets `404 NOT_FOUND`, non six digit CIF generator failure gets `409 CONFLICT`, rate limit excess gets `429 RATE_LIMITED`, and unexpected errors get `500 INTERNAL_ERROR`.
- **AC-7**: `BalancePinLookup.vue` runs the bank lookup request and `GET /bff/customer-pins/{cif}` in parallel on search. When bank master data returns `404` and local `exists === false`, the page renders one Indonesian not found state (`Data nasabah tidak ditemukan.`). When it returns `404` or `502`/`504` and local `exists === true`, the page shows the bank error alongside local PIN status and keeps reset available for both roles. A successful Admin lookup shows the customer name only. Local PIN status and reset depend on `customer_pins`, not bank lookup results.
- **AC-8**: `BalancePinLookup.vue` follows `design.md` light only tokens, `antislop` rules, `44` px minimum touch targets, and Indonesian copy. Admin sees the customer CIF and name when found, no account or balance data, and local PIN status. Super Admin sees balances and the manual `Muat ulang saldo` action. A reset confirmation shows the CIF and customer name when the bank returned it, or `'Nama nasabah tidak tersedia'` when bank data is unavailable or not found. Reset is enabled only when a local `customer_pins` row exists, regardless of master data availability. Submit buttons disable while requests are pending. A successful reset updates only the local PIN status card without another bank lookup, and any active kiosk session for that CIF continues until it finishes or expires.
- **AC-9**: `openapi/openapi.yaml` documents the Admin name only response for CIF lookup, the Admin nullable response for account lookup, and both PIN endpoints (`CustomerPinStatusData`, `CustomerPinStatus` enum, `200`, `401`, `403`, `404`, `409`, `429`, `500`). `resources/js/types/api.ts` exports matching TypeScript types; `pnpm run api:types` updates `resources/js/types/open-api.d.ts`; Wayfinder generates helpers for `BalancePinLookup` and both PIN endpoints; `pnpm run api:check`, `pnpm run check`, `pnpm run types:check`, `pnpm test`, and `composer ci:check` pass cleanly.

## Decision

**Chosen option**: Reuse `POST /bff/master-data/lookup-cif` alongside dedicated `GET /bff/customer-pins/{cif}` and `POST /bff/customer-pins/{cif}/reset` endpoints using CIF derived temporary PINs. Super Admin receives account and balance data; Admin receives only the CIF and customer name. Both roles can reset PINs whenever a local `customer_pins` row exists.

Reuse the spec `0004` master data lookup endpoint for audited read only balances. For Admin, return an explicit CIF and customer name projection, without account or balance fields, and record a separate name access audit. Keep the two local PIN endpoints available to both staff roles and run the bank lookup request alongside the local PIN status request from `BalancePinLookup.vue`. A bank `404` or outage must not hide or disable reset when the local PIN row exists.

**Implementation skills**: `laravel-best-practices` (`laravel/boost`, `.agents/skills/laravel-best-practices/`) · `testing-best-practices` (`laravel/boost`, `.agents/skills/testing-best-practices/`) · `wayfinder-development` (`laravel/boost`, `.agents/skills/wayfinder-development/`) · `inertia-vue-development` (`laravel/boost`, `.agents/skills/inertia-vue-development/`) · `tailwindcss-development` (`laravel/boost`, `.agents/skills/tailwindcss-development/`) · `antislop` (`antislop`, `.agents/skills/antislop/`)

## Rationale

Reasoning and options: see [rationale.md](rationale.md).

## Feature design

**Data model sketch**:

This feature introduces zero new tables or migrations, reusing `customer_pins`, `users`, and `activity_logs` from spec `0002`, plus the unstored `MasterDataCustomer` DTO from spec `0004`:

| Entity          | Primary Key     | Key Columns                                                                                                                                                                                                                                                                                              | Relationships & Constraints                                                                  |
| --------------- | --------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------- |
| `customer_pins` | `id` (`bigint`) | `cif` (`string(6)`, unique), `pin_hash` (`nullable`), `temp_pin_hash` (`nullable`), `must_change_pin` (`bool`), `failed_attempts` (`uint8`), `locked_until` (`nullable timestamp`), `pin_changed_at` (`nullable timestamp`), `last_reset_by` (`nullable bigint`), `last_reset_at` (`nullable timestamp`) | `last_reset_by` -> `users.id` (`N:1`, `nullOnDelete`)                                        |
| `users`         | `id` (`bigint`) | `name`, `email`, `role_id`, `is_active`, `deleted_at`                                                                                                                                                                                                                                                    | `users` (`1`) to `customer_pins.last_reset_by` (`N`) and `activity_logs.actor_user_id` (`N`) |
| `activity_logs` | `id` (`bigint`) | `actor_user_id`, `actor_role_id`, `lobby_device_id`, `action`, `target_type`, `target_id`, `ip_address`, `user_agent`, `metadata`, `created_at`                                                                                                                                                          | Append only; `actor_user_id` -> `users.id`, `actor_role_id` -> `roles.id`                    |

**State transitions**:

```text
[not_provisioned] --(first kiosk QR scan, spec 0010)--> [temp_pin]
[temp_pin]        --(customer sets permanent PIN)-----> [active]
[temp_pin|active] --(5 failed kiosk PIN attempts)-----> [locked]
[locked]          --(lock expires)---------------------> [temp_pin|active]
[temp_pin|active|locked] --(staff POST reset)----------> [temp_pin]
```

**API surface**:

| Endpoint                                    | Method | Key inputs                | Key outputs                                                                         | Auth                                                                   | Key errors                                      |
| ------------------------------------------- | ------ | ------------------------- | ----------------------------------------------------------------------------------- | ---------------------------------------------------------------------- | ----------------------------------------------- |
| `/customer-lookup`                          | `GET`  | None                      | Inertia `customers/BalancePinLookup`                                                | `auth`, `active`, `password.changed`, `role:super_admin,admin`         | `302 /login`, `403`                             |
| `/bff/master-data/lookup-cif` (spec `0004`) | `POST` | `cif: string` (`^\d{6}$`) | Super Admin: `MasterDataStaffData`; Admin: `MasterDataNameData` (`cif`, `nama_cif`) | `bff` group (`super_admin` receives `staff`; Admin receives name only) | `401`, `403`, `404`, `422`, `429`, `502`, `504` |
| `/bff/customer-pins/{cif}`                  | `GET`  | Path `cif` (`[0-9]{6}`)   | `CustomerPinStatusData`                                                             | `bff` group + `role:super_admin,admin`                                 | `401`, `403`, `404`, `429`, `500`               |
| `/bff/customer-pins/{cif}/reset`            | `POST` | Path `cif` (`[0-9]{6}`)   | Updated `CustomerPinStatusData`                                                     | `bff` group + `role:super_admin,admin`                                 | `401`, `403`, `404`, `409`, `429`, `500`        |

**Value sourcing**:

| Action              | Value produced or displayed                                                                       | Source                                                                                                                                                                                                                                                                   |
| ------------------- | ------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Customer search     | Customer `cif` and `nama_cif`                                                                     | Admin: `MasterDataLookupService::lookupCustomerNameByCif()` returns only these fields. Super Admin: `POST /bff/master-data/lookup-cif` returns the full staff projection.                                                                                                |
| Customer search     | Account rows and `saldo`                                                                          | Super Admin only: `POST /bff/master-data/lookup-cif` (`MasterDataProjection::Staff`, spec `0004`); formatted client side via `formatDateId` and `formatRupiah`.                                                                                                          |
| Balance view audit  | `master_data.balance_viewed` row                                                                  | Super Admin's `MasterDataLookupService::recordBalanceViewAudit()` using `$actor`, `$customer->cif`, `$request->ip()`, `user_agent`, `AssignRequestId::resolve($request)`                                                                                                 |
| Customer name audit | `master_data.customer_name_viewed` row                                                            | Admin's name lookup records actor, CIF, request ID, IP, and truncated user agent. It does not include the customer name or bank account data.                                                                                                                            |
| PIN status read     | `exists`, `must_change_pin`, `failed_attempts`, `locked_until`, `pin_changed_at`, `last_reset_at` | `customer_pins` row queried by path `cif` (`false`/`0`/`null` when absent)                                                                                                                                                                                               |
| PIN status read     | `status` (`not_provisioned`, `locked`, `temp_pin`, `active`)                                      | Derived server side from row presence, `locked_until?->isFuture()`, and `must_change_pin`                                                                                                                                                                                |
| PIN status read     | `max_failed_attempts`                                                                             | `Setting::current()->pin_max_failed_attempts`                                                                                                                                                                                                                            |
| PIN status read     | `last_reset_by_name`                                                                              | `CustomerPin->lastResetBy?->name`; UI renders `'Petugas tidak tersedia'` when `last_reset_at !== null` and `last_reset_by_name === null`                                                                                                                                 |
| PIN reset           | New `temp_pin_hash`                                                                               | `Hash::make(TempPinGenerator::generate($cif))` (`409 CONFLICT` if `null`)                                                                                                                                                                                                |
| PIN reset           | `last_reset_by`, `last_reset_at`                                                                  | Authenticated `$request->user()->id` and `now()` inside the transaction                                                                                                                                                                                                  |
| PIN reset audit     | `customer_pin.reset` row fields                                                                   | `$actor->id`, `$actor->role_id`, `target_type='customer'`, `target_id=$cif`, `$request->ip()`, truncated `user_agent`, `AssignRequestId::resolve($request)`, plus pre reset `previous_status`, `was_locked`, `previous_failed_attempts` captured under `lockForUpdate()` |
| Confirmation modal  | Target customer name                                                                              | `nama_cif` from loaded bank lookup state, or `'Nama nasabah tidak tersedia'` when bank lookup failed or returned `404`                                                                                                                                                   |

**Key invariants**:

- `pin_hash`, `temp_pin_hash`, and plaintext temporary or permanent PINs are never returned in HTTP responses, Inertia props, or `activity_logs` metadata.
- Bank balances are never cached in MySQL, Laravel cache, or session state. Super Admin searches or clicks `Muat ulang saldo` receive the full staff projection. Admin CIF searches receive only `cif` and `nama_cif`, and never receive account rows or balances.
- PIN status and reset are sourced only from `customer_pins`. A bank `404`, `502`, or `504` does not hide or disable reset when the local row exists. Reset never creates a local row for an unprovisioned CIF.
- `POST /bff/customer-pins/{cif}/reset` mutates `customer_pins` and inserts `customer_pin.reset` atomically inside one `DB::transaction()` with `lockForUpdate()`, rolling back both if either write fails.
- Staff PIN reset never creates a `customer_pins` row for an unprovisioned customer (`404 NOT_FOUND`).
- Existing `customer_pins` rows with an expired lock (`locked_until->isPast()`) report as unlocked (`temp_pin` or `active`) and can still be reset cleanly.

**Security model**:

- `super_admin` and `admin` may access `/customer-lookup`, `GET /bff/customer-pins/{cif}`, and `POST /bff/customer-pins/{cif}/reset` (`auth`, `active`, `password.changed`, `role:super_admin,admin`, plus `throttle:60,1` on `/bff/*`). Admin may retrieve only the CIF and customer name from CIF lookup. Only Super Admin may receive account rows and balances. `lobby_device` and invalid role codes receive `403 FORBIDDEN`.
- Banking privacy & audit scope: Super Admin balance views use `master_data.balance_viewed`; Admin customer name views use `master_data.customer_name_viewed`; staff PIN resets use `customer_pin.reset`. Audit metadata omits customer names, balances, and PIN material.
- Active kiosk customer sessions on `/receipt-generator` are not scanned or interrupted mid slip; `CustomerPinService` row locking keeps PIN verification and change consistent, and the reset takes effect on the customer's next kiosk scan.

**Critical test scenarios**:

- Happy path: Admin and Super Admin load `/customer-lookup`. Super Admin searches CIF `'000655'` and sees unmasked balances plus `master_data.balance_viewed`; Admin receives only CIF and customer name plus `master_data.customer_name_viewed`. Both roles can reset a locked or active local PIN via confirmation modal to `status: 'temp_pin'` (`failed_attempts: 0`, `locked_until: null`, `last_reset_by_name`, `customer_pin.reset` audit row), then verify the customer can sign in on the kiosk using their CIF as temporary PIN; verifies **AC-1**, **AC-2**, **AC-3**, **AC-4**, **AC-5**, **AC-8**.
- Failure case: bank master API `502`/`504` (e.g. CIF `'999502'`/`'999504'`) or bank `404` alongside an existing `customer_pins` row still renders local PIN status and lets staff reset the PIN; resetting when no `customer_pins` row exists returns `404`; malformed CIF path returns `404`; non six digit `TempPinGenerator` failure returns `409`; audit insert failure rolls back the `customer_pins` reset; verifies **AC-3**, **AC-4**, **AC-5**, **AC-6**, **AC-7**.
- Auth/permission: guest (`302` / `401`), `must_change_password` (`302` / `403` or `401` per middleware), `lobby_device` (`403 FORBIDDEN`), and invalid role (`401`/`403`) cannot visit `/customer-lookup` or call either PIN BFF route; verifies **AC-1**, **AC-6**.
- Contract & UI checks: OpenAPI schema conformance for Admin name only lookup, Admin nullable account lookup, and both PIN endpoints; `pnpm run api:check`, `pnpm run check`, `pnpm run types:check`, Vitest coverage of role specific projections, confirmation modal, bank errors with local PIN records, and manual balance refresh without triggering balance lookup again after reset; verifies **AC-2**, **AC-7**, **AC-8**, **AC-9**.

## Build plan

Ordered in Tracer Bullet vertical slices (backend domain + BFF contract + UI + verification):

1. [x] Add `CustomerPinStatus` enum, `CustomerPinStatusData` DTO, staff PIN lookup and atomic reset service methods (using `TempPinGenerator`, `lockForUpdate()`, and `customer_pin.reset` audit logging), `ShowCustomerPinController`, and `ResetCustomerPinController` wired into `routes/web.php` with `role:super_admin,admin` and `[0-9]{6}` path constraint, satisfies **AC-3**, **AC-4**, **AC-5**, **AC-6**.
2. [x] Document `GET /bff/customer-pins/{cif}` and `POST /bff/customer-pins/{cif}/reset` in `openapi/openapi.yaml`, regenerate `resources/js/types/open-api.d.ts` and Wayfinder helpers, and export TypeScript wrappers in `resources/js/types/api.ts`, satisfies **AC-3**, **AC-4**, **AC-9**.
3. [x] Give Admin a name only CIF projection, audit name access without logging customer names, and keep account and balance data Super Admin only. Keep PIN status and reset available from local `customer_pins` when bank lookup returns `404`, `502`, or `504`, and update the page and API contract, satisfies **AC-2**, **AC-5**, **AC-7**, **AC-8**, **AC-9**.
4. [x] Add Pest feature tests and Vitest unit tests covering roles, happy path, kiosk temp PIN verification after reset, bank API outages, transaction rollback, OpenAPI conformance, and UI states, then run `pnpm run api:check`, `pnpm run check`, `pnpm run types:check`, `pnpm test`, and `composer ci:check`, satisfies **AC-1**, **AC-2**, **AC-3**, **AC-4**, **AC-5**, **AC-6**, **AC-7**, **AC-8**, **AC-9**.

## Consequences

**Positive**:

- Zero new database migrations or tables; reuses `customer_pins`, `activity_logs`, `TempPinGenerator`, and `MasterDataLookupService` cleanly.
- Decoupling PIN status and reset from bank master lookups keeps counter PIN recovery operational even during bank API outages and keeps `master_data.balance_viewed` audit counts accurate.
- Staff never view, generate, or handle plaintext PINs or hashes.

**Negative / tradeoffs**:

- Because temporary PINs use the six digit CIF (`TempPinGenerator`), anyone who knows a customer's CIF can pass the temporary PIN gate on a lobby kiosk right after a reset until the customer completes the forced PIN change; mitigating this later requires activating the deferred `Staff issued random temp PIN` feature.
- Searching a customer issues two parallel requests (`lookup-cif` and `customer-pins/{cif}`) instead of one, and staff must ask the customer for their six digit CIF rather than searching by account number.

**Neutral**:

- Active lobby kiosk sessions already past PIN verification continue uninterrupted until completion or idle timeout, taking effect on the next scan.
- `BalancePinLookup.vue` relies on `Setting::current()->pin_max_failed_attempts` surfaced through `CustomerPinStatusData` rather than hardcoding `5` in frontend code.

## Follow-up

- [ ] Ensure Feature 16 (`Activity & transaction log viewers`) indexes and displays the `customer_pin.reset` action alongside `master_data.balance_viewed` and `kiosk.*` events.
- [ ] Revisit `Staff issued random temp PIN` in `docs/scope/scope.md` (`## Deferred`) if compliance later requires non CIF temporary PINs delivered at the counter.
