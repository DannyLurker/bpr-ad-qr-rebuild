# 0015. Admin CRUD and Forced Password Reset

**Date**: 2026-12-17
**Status**: In Progress

## Summary

Super Admin staff can create, edit, deactivate, and soft delete Admin accounts from a new `Pengguna` tab inside `Pengaturan`, and can issue forced password resets for both Admin and Lobby Device accounts. Resetting a password sets `must_change_password` (a flag that blocks all pages except password update on next login), clears active database sessions, and ends any open kiosk session so the user must sign in again with the temporary password. Only one Super Admin account may exist in the system, so creating, promoting, demoting, deactivating, or deleting Super Admin accounts is blocked.

## Requirements

**User stories**:

- As a Super Admin, I want to view all system accounts, search or filter by role and status, and create, edit, deactivate, or soft delete Admin accounts so that staff access matches current bank staffing.
- As a Super Admin, I want to set a temporary password for any Admin or Lobby Device account so that locked out staff or kiosk operators regain access while being forced to choose a new personal password on next login.
- As a security reviewer, I want forced password resets, deactivations, and deletions to revoke active sessions immediately, keep the single Super Admin account protected against changes or removal, and record every action in `activity_logs` without exposing temporary passwords.

**Acceptance criteria**:

- **AC-1**: `GET /settings/users` (`users.index`) sits inside the `['auth', 'active', 'password.changed', 'role:super_admin']` middleware group in `routes/settings.php` and renders `settings/Users` inside `[AppLayout, SettingsLayout]`. `resources/js/layouts/settings/Layout.vue` shows a `Pengguna` navigation tab only when `useAuth().isSuperAdmin` is true, alongside `Pengaturan Sistem` and `Perangkat Kios`. Guests redirect to `/login`, `must_change_password` accounts redirect to `/password/force-change`, and both `admin` and `lobby_device` accounts receive `403` on `/settings/users` and all `/bff/users*` endpoints.
- **AC-2**: `GET /bff/users` (`bff.users.index`) sits inside the `bff` route group with `role:super_admin` and accepts optional query inputs `page` (integer `1` or greater, default `1`), `search` (trimmed string matching `name` or `email` case insensitively), `role` (`super_admin`, `admin`, or `lobby_device`), and `is_active` (boolean). It returns `200` with paginated non deleted users (`15` per page, eager loading `role`, `creator`, and `lobbyDevice` plus a batched `sessions` existence lookup with zero N+1 queries) containing `id`, `name`, `email`, `role` (`code`, `label`), `is_active`, `must_change_password`, `has_active_session`, `last_login_ip`, `last_login_at`, `created_at`, `created_by_name`, `device_code`, and `device_name`, alongside `super_admin_count` (`1`). Soft deleted users are excluded from the list, and direct calls referencing a soft deleted `{user}` return `404 NOT_FOUND`.
- **AC-3**: `POST /bff/users` (`bff.users.store`) sits inside the `bff` route group with `role:super_admin`. It validates `name` (required, trimmed string, max `255`), `email` (required, lowercased trimmed valid email, max `255`, globally unique on `users.email` across all rows including soft deleted), `password` (required, `Password::defaults()`), and `is_active` (optional boolean, defaults to `true`), and rejects any request attempting to assign `role` equal to `super_admin` or `lobby_device` with `422 VALIDATION_ERROR`. Inside `DB::transaction()`, the service locks the `super_admin` `Role` row (`lockForUpdate()`) to guard the single Super Admin invariant, creates the `User` with `role_id` for `admin`, hashed `password`, `is_active`, `must_change_password = true`, and `created_by = $actor->id`, writes `user.created` to `activity_logs` inside the transaction without logging or returning the plaintext temporary password, and returns `201` with the created user summary.
- **AC-4**: `PATCH /bff/users/{user}` (`bff.users.update`) sits inside the `bff` route group with `role:super_admin`. Targeting a `super_admin` user returns `403 FORBIDDEN`; targeting a `lobby_device` user returns `409 CONFLICT` (directing callers to Perangkat Kios); and submitting `role` or `role_id` changes fails validation (`422 VALIDATION_ERROR`). For an `admin` user, it validates `name` (required, trimmed, max `255`), `email` (required, lowercased trimmed valid email, max `255`, globally unique across all `users.email` rows including soft deleted while ignoring the target user), and `is_active` (required boolean). Inside `DB::transaction()`, it locks the target `User` row (`lockForUpdate()`), updates `name`, `email`, and `is_active`, and when `is_active` transitions from `true` to `false`, revokes all active sessions for that user (deletes matching `user_id` rows from `sessions` when `config('session.driver') === 'database'` and clears `remember_token`), writes `user.deactivated` (or `user.reactivated` when `false` to `true`, or `user.updated` when status is unchanged) to `activity_logs` inside the same transaction, and returns `200` with the updated user summary.
- **AC-5**: `DELETE /bff/users/{user}` (`bff.users.destroy`) sits inside the `bff` route group with `role:super_admin`. Targeting a `super_admin` user returns `403 FORBIDDEN`, and targeting a `lobby_device` user returns `409 CONFLICT`. For an `admin` user inside `DB::transaction()`, it locks the target `User` row (`lockForUpdate()`), sets `is_active = false`, clears `remember_token`, deletes matching `user_id` rows from `sessions` (when `config('session.driver') === 'database'`), soft deletes the `User` (leaving `email` permanently reserved for audit integrity), writes `user.deleted` to `activity_logs` inside the transaction, and returns `200` with `{ deleted: true }`.
- **AC-6**: `POST /bff/users/{user}/reset-password` (`bff.users.reset-password`) sits inside the `bff` route group with `role:super_admin`. Targeting a `super_admin` user returns `403 FORBIDDEN`. For an `admin` or `lobby_device` user (whether `is_active` is `true` or `false`, without changing `is_active`), it validates a single `password` field against `Password::defaults()` without checking against the user's current password. Inside `DB::transaction()`, it locks the target `User` row (`lockForUpdate()`), updates `password`, sets `must_change_password = true`, clears `remember_token`, deletes all matching `user_id` rows from `sessions` (when `config('session.driver') === 'database'`), and when the user has a linked `LobbyDevice` with an open `LobbyDeviceSession`, locks the device, ends the open session via `KioskSessionService::end($device, TerminationReason::RemoteAdmin, $actor)`, and calls `Session::getHandler()->destroy($sessionId)`. It writes `user.password_reset_forced` to `activity_logs` inside the transaction without logging or returning the plaintext temporary password, and returns `200` with the updated user summary.
- **AC-7**: `LobbyDeviceData` returned by `GET /bff/lobby-devices`, `POST /bff/lobby-devices`, and `PATCH /bff/lobby-devices/{lobbyDevice}` includes `user_id` (`int`) so `settings/LobbyDevices.vue` calls `POST /bff/users/{user}/reset-password` directly. All Feature 15 `/bff/*` endpoints enforce `auth`, `active`, `password.changed`, `throttle:60,1`, `role:super_admin`, and the shared `ApiResponse` envelope (`401 UNAUTHENTICATED`, `403 FORBIDDEN`, `404 NOT_FOUND`, `409 CONFLICT`, `422 VALIDATION_ERROR`, `429 RATE_LIMITED`, `500 INTERNAL_ERROR` with full transaction rollback on audit failure).
- **AC-8**: `resources/js/composables/useUserManagement.ts` holds all user management state and `apiRequest()` calls, while `resources/js/pages/settings/Users.vue` renders the UI following `design.md` light only tokens, `antislop` rules, `44` px minimum touch targets, `tabular-nums` for dates, IPs, and counts, and Indonesian copy. `Users.vue` provides search, role, and status filters, a paginated user table (`Super Admin` shown with a `Dilindungi` badge and read only actions; `Admin` with edit, activate/deactivate, reset password, and delete actions; `Perangkat Lobi` with read only device info and reset password action), a create/edit Admin modal, an optional client side random password generator button (`crypto.getRandomValues`) with show/hide toggle before submit, and confirmation modals for deactivation, deletion, and forced password reset. `settings/LobbyDevices.vue` adds a `Reset Kata Sandi` action and confirmation modal showing an explicit Indonesian warning whenever the target device currently has an active kiosk session. Action buttons disable while requests are pending.
- **AC-9**: `openapi/openapi.yaml` documents all Feature 15 `/bff/users*` paths, schemas, and `LobbyDeviceData.user_id`; `resources/js/types/api.ts` exports matching TypeScript types; `pnpm run api:types` updates `resources/js/types/open-api.d.ts`; Wayfinder generates helpers for `/settings/users` and `/bff/users*`; and `pnpm run api:check`, `pnpm run check`, `pnpm run types:check`, `pnpm run build`, `pnpm test`, and `composer ci:check` pass cleanly.

## Decision

**Chosen option**: Option 1: Unified account view inside Pengaturan with Perangkat Kios reset parity.

Manage Admin account CRUD on a new `Pengguna` tab (`/settings/users`), keep Lobby Device lifecycle management inside `Perangkat Kios` (`/settings/lobby-devices`), and share one atomic `POST /bff/users/{user}/reset-password` endpoint across both screens while enforcing single Super Admin protection and immediate session revocation inside locked database transactions.

**Implementation skills**: `laravel-best-practices` (`laravel/boost`, `.agents/skills/laravel-best-practices/`) · `testing-best-practices` (`laravel/boost`, `.agents/skills/testing-best-practices/`) · `wayfinder-development` (`laravel/boost`, `.agents/skills/wayfinder-development/`) · `inertia-vue-development` (`laravel/boost`, `.agents/skills/inertia-vue-development/`) · `tailwindcss-development` (`laravel/boost`, `.agents/skills/tailwindcss-development/`) · `antislop` (`antislop`, `.agents/skills/antislop/`)

## Rationale

Reasoning and options: see [rationale.md](rationale.md).

## Feature design

**Data model sketch**:

Reuses existing tables from Spec 0002 and Spec 0011 with zero new database migrations:

| Entity | Primary Key | Key Fields (Type, Nullability) | Foreign Keys & Relationships | Invariants & Constraints |
| --- | --- | --- | --- | --- |
| `users` | `id` (`bigint`) | `role_id` (`bigint`, req), `name` (`varchar(255)`, req), `email` (`varchar(255)`, req, unique across all rows), `password` (`varchar`, req, hashed), `is_active` (`bool`, req), `must_change_password` (`bool`, req), `password_changed_at` (`timestamp`, null), `last_login_ip` (`varchar(45)`, null), `last_login_at` (`timestamp`, null), `remember_token` (`varchar(100)`, null), `created_by` (`bigint`, null), `deleted_at` (`timestamp`, null) | `role_id` references `roles.id` (`N:1`, `RESTRICT`); `created_by` references `users.id` (`N:1`, `SET NULL`); `1:1` with `lobby_devices`; `1:N` with `lobby_device_sessions` and `sessions` | Only one `super_admin` user exists (`lockForUpdate()` on `roles` and `super_admin` row); Admin creation/edit/deletion cannot target `super_admin` or `lobby_device` roles; `email` stays unique across active and soft deleted rows |
| `roles` | `id` (`bigint`) | `code` (`varchar(50)`, req, unique: `super_admin`, `admin`, `lobby_device`), `name` (`varchar(100)`, req), `description` (`varchar(255)`, null) | `1:N` with `users`; `1:N` with `activity_logs` (`actor_role_id`) | Fixed three system roles; `super_admin` row locked during creation and promotion checks |
| `sessions` | `id` (`varchar(255)`) | `user_id` (`bigint`, null, indexed), `ip_address` (`varchar(45)`, null), `user_agent` (`text`, null), `payload` (`longtext`, req), `last_activity` (`int`, req, indexed) | Logical `N:1` to `users.id` (`user_id` column) | All rows matching `user_id` are deleted inside the transaction on password reset, deactivation, or soft delete when `SESSION_DRIVER=database` |
| `lobby_devices` | `id` (`bigint`) | `user_id` (`bigint`, req, unique), `device_code` (`varchar(50)`, req, unique), `device_name` (`varchar(150)`, req), `is_active` (`bool`, req), `active_session_id` (`varchar(255)`, null, unique), `deleted_at` (`timestamp`, null) | `user_id` references `users.id` (`1:1`, `RESTRICT`); `1:N` with `lobby_device_sessions` | Device CRUD stays in Perangkat Kios; Feature 15 triggers forced password reset on the linked `user_id` |
| `lobby_device_sessions` | `id` (`bigint`) | `lobby_device_id` (`bigint`, req), `user_id` (`bigint`, req), `session_id` (`varchar(255)`, req, unique), `started_at` (`timestamp`, req), `ended_at` (`timestamp`, null), `termination_reason` (`varchar(50)`, null), `terminated_by` (`bigint`, null) | `lobby_device_id` references `lobby_devices.id` (`N:1`, `CASCADE`); `user_id` references `users.id` (`N:1`, `RESTRICT`); `terminated_by` references `users.id` (`N:1`, `SET NULL`) | Any open row (`ended_at IS NULL`) closes with `termination_reason = remote_admin` when its Lobby Device password is reset |
| `activity_logs` | `id` (`bigint`) | `actor_user_id` (`bigint`, null), `actor_role_id` (`bigint`, null), `lobby_device_id` (`bigint`, null), `action` (`varchar(100)`, req), `target_type` (`varchar(100)`, null), `target_id` (`varchar(100)`, null), `ip_address` (`varchar(45)`, null), `metadata` (`json`, null), `created_at` (`timestamp`, req) | `actor_user_id` references `users.id` (`N:1`, `SET NULL`); `actor_role_id` references `roles.id` (`N:1`, `SET NULL`); `lobby_device_id` references `lobby_devices.id` (`N:1`, `SET NULL`) | Append only (`updating` and `deleting` throw `LogicException`); records user lifecycle and password reset events without passwords or secrets |

**State transitions**:

- `users` lifecycle (Admin accounts): Created (`is_active = true` or `false`, `must_change_password = true`, `deleted_at = null`) can toggle between Active (`is_active = true`) and Inactive (`is_active = false`, revokes all active `sessions` and `remember_token`), or transition to Soft Deleted (`is_active = false`, `deleted_at = now()`, revokes all active `sessions` and `remember_token`, email stays reserved).
- Forced password reset (Admin or Lobby Device): Any non deleted `admin` or `lobby_device` account (`is_active = true` or `false`) transitions `must_change_password` to `true`, keeps `is_active` unchanged, clears `remember_token`, deletes `sessions` rows for `user_id`, and (for `lobby_device`) closes any open `LobbyDeviceSession` via `KioskSessionService::end()` + `Session::getHandler()->destroy($sessionId)`. On next login, `EnsurePasswordChanged` (Spec 0005) enforces `/password/force-change`.

**API surface**:

| Endpoint | Method | Key inputs | Key outputs | Auth | Key errors |
| --- | --- | --- | --- | --- | --- |
| `/settings/users` | `GET` | none | Inertia page `settings/Users` | `auth`, `active`, `password.changed`, `role:super_admin` | `302 /login`, `403` |
| `/bff/users` | `GET` | `page` (int, opt), `search` (string, opt), `role` (enum, opt), `is_active` (bool, opt) | Paginated `UserSummaryData[]` (`15`/page), `super_admin_count` | `bff` + `role:super_admin` | `401`, `403`, `422`, `429`, `500` |
| `/bff/users` | `POST` | `name`, `email`, `password`, `is_active` (opt, bool), optional `role` (`admin` only) | Created `UserSummaryData` (`201`) | `bff` + `role:super_admin` | `401`, `403`, `422`, `429`, `500` |
| `/bff/users/{user}` | `PATCH` | `name`, `email`, `is_active` (bool) | Updated `UserSummaryData` (`200`) | `bff` + `role:super_admin` | `401`, `403`, `404`, `409`, `422`, `429`, `500` |
| `/bff/users/{user}` | `DELETE` | none | `{ deleted: true }` (`200`) | `bff` + `role:super_admin` | `401`, `403`, `404`, `409`, `429`, `500` |
| `/bff/users/{user}/reset-password` | `POST` | `password` (`Password::defaults()`, req) | Updated `UserSummaryData` (`200`) | `bff` + `role:super_admin` | `401`, `403`, `404`, `422`, `429`, `500` |
| `/bff/lobby-devices` | `GET`, `POST`, `PATCH` | Existing Spec 0014 inputs | Existing `LobbyDeviceData` with added `user_id` (`int`) | `bff` + `role:super_admin` | Existing Spec 0014 errors |

**Value sourcing**:

| Action | Value produced / displayed | Source |
| --- | --- | --- |
| List users | `id`, `name`, `email`, `is_active`, `must_change_password`, `last_login_ip`, `last_login_at`, `created_at` | `users` table columns (non deleted rows where `deleted_at IS NULL`) |
| List users | `role.code`, `role.label` | Eager loaded `users.role->code` (`RoleCode` value + `label()`) |
| List users | `created_by_name` | Eager loaded `users.creator?->name` (nullable for seeded accounts) |
| List users | `device_code`, `device_name` | Eager loaded `users.lobbyDevice?->device_code` and `device_name` (`withTrashed()` safety or null for staff) |
| List users | `has_active_session` | Derived: for `lobby_device`, `user.lobbyDevice?->active_session_id !== null`; for staff, batched `DB::table(config('session.table', 'sessions'))->whereIn('user_id', $pageUserIds)->pluck('user_id')` when `config('session.driver') === 'database'` (else `false`) |
| List users | `super_admin_count` | `User::query()->whereHas('role', fn ($q) => $q->where('code', RoleCode::SuperAdmin->value))->count()` |
| Create Admin | `role_id`, `must_change_password`, `created_by` | `Role::query()->where('code', RoleCode::Admin->value)->firstOrFail()`, fixed `true`, and `$actor->id` |
| Generate password button (UI) | Temporary random string | Browser `crypto.getRandomValues()` formatted to satisfy `Password::defaults()` (displayed in modal input before submit, never persisted by client) |
| Reset Lobby Device modal | `user_id`, `has_active_session`, `device_name` | `LobbyDeviceData` returned by `GET /bff/lobby-devices` (`user_id` sourced from `lobby_devices.user_id`) |
| Audit logs | `ip_address`, `user_agent`, `request_id` | Acting Super Admin `$request->ip()`, truncated `$request->userAgent()`, and `AssignRequestId::resolve($request)` |

**Key invariants**:

- Exactly one `super_admin` user exists; creating a `super_admin`, promoting an account to `super_admin`, or editing, deactivating, deleting, or resetting the `super_admin` user via `/bff/users*` is rejected (`422` on creation/promotion, `403` on target mutations).
- `users.role_id` is immutable on `PATCH /bff/users/{user}`, and `lobby_device` accounts cannot be edited or deleted via `/bff/users/{user}` (`409 CONFLICT`), preserving `1:1` sync in `Perangkat Kios`.
- `users.email` remains lowercased, trimmed, and globally unique across all rows including soft deleted records.
- Every forced password reset, deactivation, or soft delete deletes active `sessions` rows for `user_id`, clears `remember_token`, and closes any open `LobbyDeviceSession` via `KioskSessionService::end()` inside the same transaction (rolling back on failure).
- Two factor authentication settings (`two_factor_secret`, `two_factor_recovery_codes`, `two_factor_confirmed_at`) remain untouched on forced password reset.
- Plaintext temporary passwords are never logged in `activity_logs` or returned by any API endpoint.

**Security model**:

- All `/settings/users` and `/bff/users*` routes require `auth`, `active`, `password.changed`, and `role:super_admin` (`throttle:60,1` on `/bff/*`). `admin` and `lobby_device` receive `403`.
- Forced password reset intentionally skips comparing the new temporary password against the target user's current `password` hash (`Hash::check`), preventing the form from acting as a password oracle against existing staff credentials.
- Every mutation writes an append only `activity_logs` entry inside `DB::transaction()` (`user.created`, `user.updated`, `user.deactivated`, `user.reactivated`, `user.deleted`, `user.password_reset_forced`) with `target_type = 'user'`, `target_id = (string) $user->id`, actor IP, and request ID.

**Critical test scenarios**:

- Happy path: Super Admin creates an Admin (`201`, `must_change_password = true`), edits their name, email, and active state (`200`), and resets their password (`200`, `sessions` deleted, `must_change_password = true`, `two_factor_secret` preserved), verifying next login forces `/password/force-change`, verifies **AC-3**, **AC-4**, **AC-6**.
- Happy path (Lobby Device reset): Super Admin resets a Lobby Device password while a kiosk session is active (`200`), ending `LobbyDeviceSession` with `termination_reason = remote_admin`, clearing `active_session_id`, destroying the Laravel session, setting `must_change_password = true`, and keeping `is_active` unchanged (even when `is_active = false`), verifies **AC-6**, **AC-7**.
- Failure case (Super Admin protection & role boundary): Attempting to create a `super_admin` or `lobby_device` via `POST /bff/users`, or passing `role` on `PATCH`, returns `422 VALIDATION_ERROR`; attempting to `PATCH`, `DELETE`, or `reset-password` on the `super_admin` user returns `403 FORBIDDEN`; attempting to `PATCH` or `DELETE` a `lobby_device` user via `/bff/users/{user}` returns `409 CONFLICT`; and deleting an Admin reserves their email against reuse (`422`), verifies **AC-3**, **AC-4**, **AC-5**.
- Failure case (audit rollback & soft deleted target): Any transaction or audit failure rolls back user mutations cleanly (`500 INTERNAL_ERROR`), and requests targeting a soft deleted `{user}` return `404 NOT_FOUND`, verifies **AC-2**, **AC-7**.
- Auth/permission: `admin` and `lobby_device` receive `403` on `/settings/users` and all `/bff/users*` endpoints; guests redirect to `/login` on web and receive `401 UNAUTHENTICATED` on BFF, verifies **AC-1**, **AC-7**.

## Build plan

Following **Tracer Bullet**, deliver end to end vertical slices from backend user governance and OpenAPI contracts through Vue UI and full verification (zero schema migration needed):

- [x] 1. Build `UserManagementService` (with `lockForUpdate()` single Super Admin guard, Admin CRUD, email normalization, session revocation across `sessions` and `KioskSessionService`, and transactional `activity_logs` auditing), `UserSummaryData`, `LobbyDeviceData.user_id` addition, Form Requests (`IndexUsersRequest`, `StoreUserRequest`, `UpdateUserRequest`, `ResetUserPasswordRequest`), and BFF controllers (`IndexUsersController`, `StoreUserController`, `UpdateUserController`, `DestroyUserController`, `ResetUserPasswordController`) registered under `role:super_admin` in `routes/web.php` plus `/settings/users` in `routes/settings.php`, satisfies **AC-1**, **AC-2**, **AC-3**, **AC-4**, **AC-5**, **AC-6**, **AC-7**.
- [x] 2. Update `openapi/openapi.yaml` with `/bff/users*` endpoints, pagination/error envelopes, and `LobbyDeviceData.user_id`; regenerate `resources/js/types/open-api.d.ts` (`pnpm run api:types`) and Wayfinder helpers; and export matching TypeScript types in `resources/js/types/api.ts`, satisfies **AC-7**, **AC-9**.
3. Build `resources/js/composables/useUserManagement.ts`, add the Super Admin `Pengguna` tab in `resources/js/layouts/settings/Layout.vue`, build `resources/js/pages/settings/Users.vue` (filters, paginated table with protected Super Admin and read only Lobby Device rows, create/edit Admin modal, client random password helper, and reset/deactivate/delete confirmations), and add the `Reset Kata Sandi` modal and active session warning to `resources/js/pages/settings/LobbyDevices.vue` / `useLobbyDevices.ts` following `design.md` and `antislop`, satisfies **AC-1**, **AC-8**.
4. Write Pest feature tests (`UserManagementBffTest`) and Vitest composable/UI tests (`useUserManagement.test.ts`), then run `pnpm run api:check`, `pnpm run check`, `pnpm run types:check`, `pnpm run build`, `pnpm test`, and `composer ci:check`, satisfies **AC-1** through **AC-9**.

## Consequences

**Positive**:

- Gives Super Admin complete, auditable Admin account lifecycle control and immediate credential rotation for both Admin staff and Lobby Devices without touching the database directly.
- Guarantees that forced password resets, deactivations, and deletions terminate active web and kiosk sessions immediately rather than letting stolen or stale sessions survive until the `540` minute timeout.
- Eliminates ambiguity around Super Admin governance by enforcing the single Super Admin invariant in both the UI and locked server transactions.

**Negative / tradeoffs**:

- Showing Lobby Device rows as read only metadata inside `Pengguna` means Super Admin still navigates to `Perangkat Kios` to change a kiosk email, device name, or active status.
- Direct `sessions` table deletion only evicts active staff sessions under `SESSION_DRIVER=database` (the project default); non database session drivers rely on `EnsureActiveUser` and `EnsurePasswordChanged` on the next request alongside `remember_token` clearing.

**Neutral**:

- Spec 0014's `LobbyDeviceData` payload gains `user_id` (`int`), which is backwards compatible with existing `LobbyDevices.vue` consumers.
- New `user.*` audit actions (`user.created`, `user.updated`, `user.deactivated`, `user.reactivated`, `user.deleted`, `user.password_reset_forced`) expand the event catalog that Feature 16 (`Activity & transaction log viewers`) will display and filter.

## Follow-up

- [ ] Include the new `user.*` audit actions (`user.created`, `user.updated`, `user.deactivated`, `user.reactivated`, `user.deleted`, `user.password_reset_forced`) in Feature 16 (`Activity & transaction log viewers`) filter options.
