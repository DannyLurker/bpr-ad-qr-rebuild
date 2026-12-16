# 0014. Settings and Lobby Device Session Control

**Date**: 2026-12-16
**Status**: Proposed

## Summary

Super Admin staff can configure global kiosk limits (such as device cap, idle timeout, and PIN lockout rules) and manage registered lobby devices on dedicated back office settings tabs. Creating a new device builds both the device record and its kiosk login account together while locking the settings row so concurrent requests cannot exceed the device limit. Both Admin and Super Admin staff can monitor active kiosk sessions with client IP addresses and remotely end stuck sessions so the terminal unlocks and returns to login.

## Requirements

**User stories**:

- As a Super Admin, I want to manage the single row `settings` configuration so that kiosk idle timeouts, PIN lockout policies, and the maximum number of lobby devices reflect bank policy immediately.
- As a Super Admin, I want to create, edit, deactivate, and soft delete lobby devices (alongside provisioning each device's kiosk login account within `max_lobby_devices`) so that kiosk terminals can be rolled out and retired cleanly.
- As an Admin or Super Admin, I want to view active kiosk sessions (including the client IP address using each account) and recent session history, and remotely terminate any stuck session so that the terminal logs out and its account unlocks for login.
- As an auditor, I want every settings change, device lifecycle change, and remote session termination recorded in `activity_logs` without ever logging temporary passwords or secrets.

**Acceptance criteria**:

- **AC-1**: `GET /kiosk-sessions` (`kiosk-sessions.index`) sits inside the `['auth', 'active', 'password.changed', 'role:super_admin,admin']` middleware group in `routes/web.php` and renders `kiosk-sessions/Index` inside `AppLayout` with breadcrumb `Sesi Kios` (`/kiosk-sessions`); `AppSidebar.vue` adds a `Sesi Kios` navigation entry between `Saldo & PIN` and `Pengaturan`. `GET /settings/system` (`system-settings.edit`) and `GET /settings/lobby-devices` (`lobby-devices.index`) sit inside a `['auth', 'active', 'password.changed', 'role:super_admin']` group in `routes/settings.php` and render `settings/System` and `settings/LobbyDevices` inside `[AppLayout, SettingsLayout]`. `resources/js/layouts/settings/Layout.vue` shows `Pengaturan Sistem` and `Perangkat Kios` tabs only when `useAuth().isSuperAdmin` is true. Guests redirect to `/login`, `must_change_password` accounts redirect to `/password/force-change`, `lobby_device` accounts receive `403` on all three routes, and `admin` accounts receive `403` on `/settings/system` and `/settings/lobby-devices`.
- **AC-2**: `GET /bff/settings` (`bff.settings.show`) and `PUT /bff/settings` (`bff.settings.update`) sit inside the `bff` route group with `role:super_admin`. `GET /bff/settings` returns `200` with `Setting::current()` fields (`max_lobby_devices`, `kiosk_idle_timeout_seconds`, `pin_max_failed_attempts`, `pin_lockout_minutes`, `updated_at`, `updated_by_name`) plus `current_device_count` (count of `LobbyDevice` where `deleted_at IS NULL`). `PUT /bff/settings` validates required integers within bounds: `max_lobby_devices` (`1` to `100`), `kiosk_idle_timeout_seconds` (`30` to `3600`), `pin_max_failed_attempts` (`1` to `20`), and `pin_lockout_minutes` (`1` to `1440`). Lowering `max_lobby_devices` below `current_device_count` is permitted and keeps existing devices intact while blocking new creations until the count drops below the cap. Saving sets `updated_by` to the acting Super Admin, writes `settings.updated` to `activity_logs` inside the same database transaction with previous and new values (rolling back on audit failure), and takes effect immediately for all `Setting::current()` consumers.
- **AC-3**: `GET /bff/lobby-devices` (`bff.lobby-devices.index`) and `POST /bff/lobby-devices` (`bff.lobby-devices.store`) sit inside the `bff` route group with `role:super_admin`. `GET /bff/lobby-devices` returns `200` with `current_device_count`, `max_lobby_devices`, and all non deleted `lobby_devices` ordered by `device_code` (`id`, `device_code`, `device_name`, `location`, `printer_ip`, `is_active`, `has_active_session`, `last_ip_address`, `last_seen_at`, `user_email`, `created_at`). `POST /bff/lobby-devices` validates `device_code` (required, trimmed uppercase, max `50`, alphanumeric with hyphens or underscores, globally unique on `lobby_devices.device_code` including soft deleted rows), `device_name` (required, max `150`), `location` (nullable, max `150`), `printer_ip` (nullable, valid IPv4 or IPv6 via Laravel `ip`), `is_active` (optional boolean, defaults to `true`), `email` (required, lowercased trimmed valid email, globally unique on `users.email` including soft deleted rows), and `password` (required, `Password::defaults()`). Inside `DB::transaction()`, the service locks the singleton `settings` row (`lockForUpdate()`) before counting `LobbyDevice::query()->count()` (`deleted_at IS NULL`). If the count is greater than or equal to `max_lobby_devices`, it aborts without creating any row and returns `422` (`MAX_LOBBY_DEVICES_REACHED`). Otherwise, it creates the `User` (`role_id` for `lobby_device`, `name = device_name`, `email`, hashed `password`, `is_active`, `must_change_password = true`), creates the `LobbyDevice` (`created_by = $actor->id`), and writes `lobby_device.created` to `activity_logs` in the same transaction without ever logging or returning the plaintext temporary password.
- **AC-4**: `PATCH /bff/lobby-devices/{lobbyDevice}` (`bff.lobby-devices.update`) and `DELETE /bff/lobby-devices/{lobbyDevice}` (`bff.lobby-devices.destroy`) sit inside the `bff` route group with `role:super_admin`. `PATCH` validates `device_code` (required, globally unique ignoring the current device across all rows including soft deleted), `device_name`, `location`, `printer_ip` (nullable IPv4 or IPv6, blank normalized to `null`), and `is_active` (boolean). Updating `device_name` syncs `user.name`, and updating `is_active` syncs `user.is_active` inside the transaction. When `PATCH` sets `is_active` from `true` to `false` or `DELETE` soft deletes the device, any open session (`ended_at IS NULL`) is ended inside the transaction via `KioskSessionService::end($device, TerminationReason::RemoteAdmin, $actor)`, and if an active Laravel session ID existed, it is destroyed via `Session::getHandler()->destroy($sessionId)`. `DELETE` sets `user.is_active = false` and soft deletes both `User` and `LobbyDevice` inside the transaction (leaving `device_code` and `email` globally reserved for audit integrity), and records `lobby_device.deleted` (while `PATCH` records `lobby_device.updated`) in `activity_logs`.
- **AC-5**: `GET /bff/lobby-device-sessions` (`bff.lobby-device-sessions.index`) sits inside the `bff` route group with `role:super_admin,admin` and accepts an optional `page` integer (`1` or greater) for ended session history (`15` per page). It returns `200` with `active_sessions` (all rows where `ended_at IS NULL` ordered by `started_at` desc, containing `id`, `lobby_device_id`, `device_code`, `device_name`, `location`, `account_email`, `ip_address`, `user_agent`, `started_at`, `last_activity_at`) and `recent_sessions` (paginated rows where `ended_at IS NOT NULL` ordered by `ended_at` desc, adding `ended_at`, `termination_reason`, `termination_reason_label`, and `terminated_by_name`). `ip_address` displays the proxy resolved IP recorded on `lobby_device_sessions` for that kiosk login, and queries eager load `lobbyDevice`, `user`, and `terminatedBy` without N+1 queries.
- **AC-6**: `POST /bff/lobby-device-sessions/{lobbyDeviceSession}/terminate` (`bff.lobby-device-sessions.terminate`) sits inside the `bff` route group with `role:super_admin,admin`. Inside `DB::transaction()`, it locks the target session (`lockForUpdate()`) and its `LobbyDevice`. If `$lobbyDeviceSession->ended_at !== null`, it returns `409` (`SESSION_ALREADY_ENDED`, `Sesi kios sudah berakhir.`) without modifying state. Otherwise, it calls `KioskSessionService::end($device, TerminationReason::RemoteAdmin, $actor, $lobbyDeviceSession->session_id)`, destroys the stored Laravel session via `Session::getHandler()->destroy($lobbyDeviceSession->session_id)`, writes `kiosk.session_terminated_remote` to `activity_logs` inside the transaction (`actor_user_id`, `lobby_device_id`, staff `ip_address`, and metadata with `request_id`, `device_code`, `session_record_id`, `kiosk_ip`, `reason: 'remote_admin'`), and returns `200` with the updated session item. The kiosk account is immediately unlocked for a new login, and any subsequent request from the terminated terminal is rejected (`302 /login` on web, `401 UNAUTHENTICATED` on `/bff/*`).
- **AC-7**: All Feature 14 `/bff/*` endpoints enforce `auth`, `active`, `password.changed`, `throttle:60,1`, role checks (`role:super_admin` for settings and devices; `role:super_admin,admin` for sessions), and the shared `ApiResponse` envelope: guests receive `401 UNAUTHENTICATED`, unauthorized roles receive `403 FORBIDDEN`, validation failures receive `422 VALIDATION_ERROR` (or `422 MAX_LOBBY_DEVICES_REACHED`), terminating an already closed session receives `409 SESSION_ALREADY_ENDED`, missing device or session targets receive `404 NOT_FOUND`, rate limit excess receives `429 RATE_LIMITED`, and transaction or audit failures roll back cleanly (`500 INTERNAL_ERROR`).
- **AC-8**: `settings/System.vue`, `settings/LobbyDevices.vue`, and `kiosk-sessions/Index.vue` follow `design.md` light only tokens, `antislop` rules, `44` px minimum touch targets, `tabular-nums` for counts, timestamps, and IP addresses, and Indonesian UI copy. `settings/System.vue` displays current device usage alongside the four settings inputs. `settings/LobbyDevices.vue` shows the device quota badge, device list, create modal (with temporary password input and clear capacity limit errors), edit modal (`device_code`, `device_name`, `location`, `printer_ip`, `is_active`), and soft delete dialog (warning when an active session will close). `kiosk-sessions/Index.vue` provides a manual `Muat Ulang` refresh button (no background polling), active sessions table (device code, name, location, IP address, user agent summary, start time, last activity time, and terminate button), a confirmation modal showing device name, active IP, and impact warning (without an extra password prompt), and a paginated recent ended sessions table. Action buttons disable while requests are pending.
- **AC-9**: `openapi/openapi.yaml` documents all Feature 14 `/bff/*` routes, schemas, and error codes (`MAX_LOBBY_DEVICES_REACHED`, `SESSION_ALREADY_ENDED`); `resources/js/types/api.ts` exports matching TypeScript types; `pnpm run api:types` updates `resources/js/types/open-api.d.ts`; Wayfinder generates helpers for all new web and BFF routes; and `pnpm run api:check`, `pnpm run check`, `pnpm run types:check`, `pnpm run build`, `pnpm test`, and `composer ci:check` pass cleanly.

## Decision

**Chosen option**: Option 1: Atomic device plus user provisioning with Inertia GET pages and OpenAPI documented `/bff/*` endpoints.

Build Feature 14 using Inertia GET pages (`/kiosk-sessions`, `/settings/system`, `/settings/lobby-devices`) paired with seven `/bff/*` JSON endpoints in `routes/web.php` backed by `ApiResponse` and `openapi/openapi.yaml`. Provision `lobby_devices` and their linked `lobby_device` `User` rows atomically under a `lockForUpdate()` check on the singleton `settings` row, and terminate active sessions via `KioskSessionService::end()` plus Laravel's session handler.

**Implementation skills**: `laravel-best-practices` (`laravel/boost`, `.agents/skills/laravel-best-practices/`) · `testing-best-practices` (`laravel/boost`, `.agents/skills/testing-best-practices/`) · `wayfinder-development` (`laravel/boost`, `.agents/skills/wayfinder-development/`) · `inertia-vue-development` (`laravel/boost`, `.agents/skills/inertia-vue-development/`) · `tailwindcss-development` (`laravel/boost`, `.agents/skills/tailwindcss-development/`) · `antislop` (`antislop`, `.agents/skills/antislop/`)

## Rationale

Reasoning and options: see [rationale.md](rationale.md).

## Feature design

**Data model sketch**:
Reuses the existing tables from spec `0002` and spec `0011` with zero new migrations:

| Entity | Primary Key | Key Fields (Type, Nullability) | Foreign Keys & Relationships | Invariants & Constraints |
| --- | --- | --- | --- | --- |
| `settings` | `id` (`tinyint`, fixed `1`) | `max_lobby_devices` (`uint`, req), `kiosk_idle_timeout_seconds` (`uint`, req), `pin_max_failed_attempts` (`utinyint`, req), `pin_lockout_minutes` (`utinyint`, req), `updated_by` (`bigint`, null), `updated_at` (`timestamp`) | `updated_by` references `users.id` (`N:1`, `SET NULL`) | Single row invariant (`CHECK id = 1`); validated bounds in request layer |
| `users` | `id` (`bigint`) | `role_id` (`bigint`, req, `lobby_device`), `name` (`varchar(255)`, req), `email` (`varchar(255)`, req, unique), `password` (`varchar`, hashed), `is_active` (`bool`, req), `must_change_password` (`bool`, req), `deleted_at` (`timestamp`, null) | `role_id` references `roles.id` (`N:1`, `RESTRICT`); `1:1` with `lobby_devices` | Provisioned atomically with `lobby_devices`; mirrors `is_active` and soft delete |
| `lobby_devices` | `id` (`bigint`) | `user_id` (`bigint`, req, unique), `device_code` (`varchar(50)`, req, unique), `device_name` (`varchar(150)`, req), `location` (`varchar(150)`, null), `printer_ip` (`varchar(45)`, null), `is_active` (`bool`, req), `active_session_id` (`varchar(255)`, null, unique), `last_ip_address` (`varchar(45)`, null), `last_seen_at` (`timestamp`, null), `created_by` (`bigint`, null), `deleted_at` (`timestamp`, null) | `user_id` references `users.id` (`1:1`, `RESTRICT`); `created_by` references `users.id` (`N:1`, `SET NULL`); `1:N` to `lobby_device_sessions` | Non deleted count (`deleted_at IS NULL`) cannot exceed `settings.max_lobby_devices` when creating; `device_code` globally unique |
| `lobby_device_sessions` | `id` (`bigint`) | `lobby_device_id` (`bigint`, req), `user_id` (`bigint`, req), `session_id` (`varchar(255)`, req, unique), `ip_address` (`varchar(45)`, req), `user_agent` (`varchar(512)`, null), `started_at` (`timestamp`, req), `last_activity_at` (`timestamp`, null), `ended_at` (`timestamp`, null), `termination_reason` (`varchar(50)`, null), `terminated_by` (`bigint`, null) | `lobby_device_id` references `lobby_devices.id` (`N:1`, `CASCADE`); `user_id` references `users.id` (`N:1`, `RESTRICT`); `terminated_by` references `users.id` (`N:1`, `SET NULL`) | Open session means `ended_at IS NULL`; remote termination sets `ended_at`, `termination_reason = remote_admin`, `terminated_by`, and clears `lobby_devices.active_session_id` |

**State transitions**:
- `lobby_device_sessions`: Open (`ended_at = null`, `lobby_devices.active_session_id = session_id`) transitions to Closed (`ended_at = now()`, `termination_reason = remote_admin`, `terminated_by = actor.id`, `lobby_devices.active_session_id = null`, Laravel session destroyed). Attempting to terminate an already Closed session fails with `409 SESSION_ALREADY_ENDED`.
- `lobby_devices` and linked `users`: Active (`is_active = true`, `deleted_at = null`) can toggle to Inactive (`is_active = false` on both models; any open session closes as `remote_admin`) or Soft Deleted (`is_active = false` and `deleted_at = now()` on both models; any open session closes as `remote_admin`).

**API surface**:
| Endpoint | Method | Key inputs | Key outputs | Auth | Key errors |
| --- | --- | --- | --- | --- | --- |
| `/kiosk-sessions` | `GET` | none | Inertia page `kiosk-sessions/Index` | `auth`, `active`, `password.changed`, `role:super_admin,admin` | `302 /login`, `403` |
| `/settings/system` | `GET` | none | Inertia page `settings/System` | `auth`, `active`, `password.changed`, `role:super_admin` | `302 /login`, `403` |
| `/settings/lobby-devices` | `GET` | none | Inertia page `settings/LobbyDevices` | `auth`, `active`, `password.changed`, `role:super_admin` | `302 /login`, `403` |
| `/bff/settings` | `GET` | none | `SystemSettingsData` + `current_device_count` | `bff` + `role:super_admin` | `401`, `403`, `429`, `500` |
| `/bff/settings` | `PUT` | `max_lobby_devices`, `kiosk_idle_timeout_seconds`, `pin_max_failed_attempts`, `pin_lockout_minutes` (int, req) | Updated `SystemSettingsData` | `bff` + `role:super_admin` | `401`, `403`, `422`, `429`, `500` |
| `/bff/lobby-devices` | `GET` | none | `current_device_count`, `max_lobby_devices`, `devices[]` | `bff` + `role:super_admin` | `401`, `403`, `429`, `500` |
| `/bff/lobby-devices` | `POST` | `device_code`, `device_name`, `location` (opt), `printer_ip` (opt), `is_active` (opt), `email`, `password` | Created `LobbyDeviceData` (`201`) | `bff` + `role:super_admin` | `401`, `403`, `422` (`MAX_LOBBY_DEVICES_REACHED`, `VALIDATION_ERROR`), `429`, `500` |
| `/bff/lobby-devices/{lobbyDevice}` | `PATCH` | `device_code`, `device_name`, `location` (opt), `printer_ip` (opt), `is_active` | Updated `LobbyDeviceData` | `bff` + `role:super_admin` | `401`, `403`, `404`, `422`, `429`, `500` |
| `/bff/lobby-devices/{lobbyDevice}` | `DELETE` | none | `{ deleted: true }` (`200`) | `bff` + `role:super_admin` | `401`, `403`, `404`, `429`, `500` |
| `/bff/lobby-device-sessions` | `GET` | `page` (int, opt, default `1`) | `active_sessions[]`, `recent_sessions` (paginated `15` per page) | `bff` + `role:super_admin,admin` | `401`, `403`, `422`, `429`, `500` |
| `/bff/lobby-device-sessions/{lobbyDeviceSession}/terminate` | `POST` | none | Updated closed `LobbyDeviceSessionData` | `bff` + `role:super_admin,admin` | `401`, `403`, `404`, `409` (`SESSION_ALREADY_ENDED`), `429`, `500` |

**Value sourcing**:
| Action | Value produced / displayed | Source |
| --- | --- | --- |
| Load/update settings | `max_lobby_devices`, `kiosk_idle_timeout_seconds`, `pin_max_failed_attempts`, `pin_lockout_minutes` | `Setting::current()` columns (`settings` table row `id = 1`) |
| Load/update settings | `updated_at`, `updated_by_name` | `settings.updated_at` and `settings.updatedBy?->name` |
| Load settings / devices | `current_device_count` | `LobbyDevice::query()->count()` (all rows where `deleted_at IS NULL`) |
| List lobby devices | `device_code`, `device_name`, `location`, `printer_ip`, `is_active`, `last_ip_address`, `last_seen_at`, `created_at` | `lobby_devices` columns |
| List lobby devices | `has_active_session`, `user_email` | Derived (`active_session_id !== null`) and `lobby_devices.user->email` (`withTrashed` safety if needed, normally active user) |
| Provision lobby device | `role_id` for new `User` | `Role::query()->where('code', RoleCode::LobbyDevice->value)->firstOrFail()` |
| Provision lobby device | `must_change_password` on new `User` | Fixed `true` on initial provisioning (per spec `0005` closed auth policy) |
| List active sessions | `ip_address`, `user_agent`, `started_at`, `last_activity_at` | `lobby_device_sessions` columns (client IP originally captured via `TrustProxies` on kiosk login) |
| List active/recent sessions | `device_code`, `device_name`, `location`, `account_email` | `session.lobbyDevice` (`withTrashed()`) and `session.user->email` |
| List recent ended sessions | `ended_at`, `termination_reason`, `termination_reason_label`, `terminated_by_name` | `session.ended_at`, `TerminationReason` enum value + `label()`, and `session.terminatedBy?->name` |
| Audit logs | `ip_address`, `user_agent`, `request_id` | Acting staff `$request->ip()`, truncated `$request->userAgent()`, and `AssignRequestId::resolve($request)` |

**Key invariants**:
- `settings` remains a single row (`id = 1`); concurrent `POST /bff/lobby-devices` calls serialize on `Setting::query()->whereKey(1)->lockForUpdate()` before checking `LobbyDevice::query()->count() < $setting->max_lobby_devices`.
- `device_code` on `lobby_devices` and `email` on `users` remain globally unique across all rows including soft deleted records.
- `lobby_devices.is_active` and `lobby_devices.deleted_at` stay synchronized with the linked `User` row (`is_active`, `deleted_at`).
- Deactivating, soft deleting, or remotely terminating a device with an open session closes `lobby_device_sessions` with `termination_reason = remote_admin` and `terminated_by = $actor->id`, clears `lobby_devices.active_session_id`, and destroys the Laravel session ID via `Session::getHandler()->destroy($sessionId)`.
- No plaintext temporary password or secret ever appears in API responses or `activity_logs` metadata.

**Security model**:
- `GET /settings/system`, `GET /settings/lobby-devices`, `/bff/settings*`, and `/bff/lobby-devices*` are strictly restricted to `super_admin` (`role:super_admin`). `admin` and `lobby_device` receive `403`.
- `GET /kiosk-sessions` and `/bff/lobby-device-sessions*` allow `super_admin` and `admin` (`role:super_admin,admin`). `lobby_device` receives `403`.
- All routes enforce `auth`, `active`, and `password.changed`; BFF endpoints also enforce `throttle:60,1` and `Cache-Control: no-store, private` (or standard BFF JSON envelope headers).
- Every mutation writes an append only `activity_logs` row inside its database transaction (`settings.updated`, `lobby_device.created`, `lobby_device.updated`, `lobby_device.deleted`, `kiosk.session_terminated_remote`), rolling back the mutation if the audit write fails.

**Critical test scenarios**:
- Happy path: Super Admin updates `settings` within bounds and immediately sees updated values applied to `Setting::current()`, verifies **AC-2**.
- Happy path: Super Admin provisions a new lobby device with `POST /bff/lobby-devices` within `max_lobby_devices`, creating both `User` (`lobby_device`, `must_change_password = true`) and `LobbyDevice` plus audit log, verifies **AC-3**.
- Failure case: Super Admin attempts to create a lobby device when `current_device_count >= max_lobby_devices` and receives `422 MAX_LOBBY_DEVICES_REACHED` with zero rows created, verifies **AC-3**, **AC-7**.
- Happy path and failure case: Admin views active sessions with client IP and remotely terminates an active session (`200`, `remote_admin`, `active_session_id = null`, Laravel session destroyed, kiosk next request rejected with `401` or `302 /login`), and a repeat termination call returns `409 SESSION_ALREADY_ENDED`, verifies **AC-5**, **AC-6**, **AC-7**.
- Lifecycle edge case: Deactivating (`is_active = false`) or soft deleting a lobby device syncs the linked `User` state, closes any open session with `remote_admin`, and destroys the active Laravel session, verifies **AC-4**.
- Auth/permission: `admin` receives `403` on `/settings/system`, `/settings/lobby-devices`, `/bff/settings*`, and `/bff/lobby-devices*`; `lobby_device` receives `403` on all Feature 14 pages and BFF routes, verifies **AC-1**, **AC-7**.

## Build plan

Ordered vertical Tracer Bullet slices delivering end to end working increments across backend services, BFF routes, OpenAPI contract, Vue screens, and tests (no schema migration required):

1. Add `MaxLobbyDevicesReached` and `SessionAlreadyEnded` to `ApiErrorCode`, build `SystemSettingsService` with request validation and transactional `settings.updated` auditing, expose `GET/PUT /bff/settings` and `GET /settings/system`, update `openapi/openapi.yaml` and generated types, and build `settings/System.vue` with Super Admin tab visibility in `settings/Layout.vue`, satisfies **AC-1**, **AC-2**, **AC-7**, **AC-8**, **AC-9**.
2. Build `LobbyDeviceManagementService` (with `lockForUpdate()` quota enforcement on `Setting`, atomic `User` + `LobbyDevice` creation, `device_code` and `is_active` sync, soft delete cascade to `User`, and automatic session closure via `KioskSessionService::end()` + `Session::getHandler()->destroy()`), expose `GET/POST/PATCH/DELETE /bff/lobby-devices` and `GET /settings/lobby-devices`, update `openapi/openapi.yaml`, and build `settings/LobbyDevices.vue`, satisfies **AC-1**, **AC-3**, **AC-4**, **AC-7**, **AC-8**, **AC-9**.
3. Build `LobbyDeviceSessionService` (eager loaded active sessions with IP and paginated ended history, plus locked remote termination via `KioskSessionService::end()` + session handler destruction + `kiosk.session_terminated_remote` audit), expose `GET /bff/lobby-device-sessions`, `POST /bff/lobby-device-sessions/{lobbyDeviceSession}/terminate`, and `GET /kiosk-sessions`, add `Sesi Kios` to `AppSidebar.vue`, update `openapi/openapi.yaml`, and build `kiosk-sessions/Index.vue`, satisfies **AC-1**, **AC-5**, **AC-6**, **AC-7**, **AC-8**, **AC-9**.
4. Write comprehensive Pest feature tests (`SettingsBffTest`, `LobbyDevicesBffTest`, `LobbyDeviceSessionsBffTest`) and Vitest composable/UI tests covering quota locking, session termination, IP display, RBAC isolation, and error envelopes, then run `pnpm run api:check`, `pnpm run build`, `pnpm run check`, `pnpm run types:check`, `pnpm test`, and `composer ci:check`, satisfies **AC-1** through **AC-9**.

## Consequences

**Positive**:
- Super Admin can adjust operational limits and onboard or retire kiosk stations completely through the back office without database seeding or waiting on Feature 15.
- Admin staff gain one click visibility into which LAN IP address holds each kiosk account and can immediately clear crashed or hung terminals.
- Serializing device creation on the singleton `settings` row lock closes concurrent quota bypasses cleanly on both MySQL and SQLite.

**Negative / tradeoffs**:
- Provisioning `lobby_device` accounts here while deferring Admin/Staff account CRUD and password resets to Feature 15 means Feature 14 supports creating kiosk credentials, while rotating a forgotten kiosk password waits for Feature 15.
- Manual refresh on `Sesi Kios` avoids background BFF request noise, so staff must click `Muat Ulang` to see a newly connected kiosk or updated heartbeat timestamp.

**Neutral**:
- Existing `Setting::current()` callers (`CustomerPinService`, `KioskCustomerSession`, `StaffCustomerPinService`, `ReceiptGeneratorController`) already read live values from the database on each request, so no cache invalidation layer is introduced.
- Soft deleted `device_code` and `email` values stay globally reserved to preserve historical `transaction_logs` and `activity_logs` integrity.

## Follow-up

- [ ] When designing and building Feature 15 (`Admin CRUD & forced password reset`), respect the `1:1` pairing between `lobby_device` user accounts and `lobby_devices` so Feature 15 handles password resets and email updates without breaking `lobby_devices` lifecycle sync.
