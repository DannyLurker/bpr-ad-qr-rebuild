# 0002. Core Data Model and Migrations

**Date**: 2026-12-03
**Status**: Proposed

## Summary

This spec defines how to turn the draft schema in `database.md` into Laravel migrations, typed PHP enums (fixed sets of allowed text values), Eloquent models, factories, and repeatable seeders. It covers all eight core tables (`roles`, `users`, `settings`, `lobby_devices`, `lobby_device_sessions`, `customer_pins`, `transaction_logs`, and `activity_logs`) while keeping the starter kit authentication columns intact. Every table works on both MySQL 8.4 in production and SQLite in memory during automated tests, enforces strict database constraints, and keeps sensitive hashes and audit logs safe by default.

## Requirements

**User stories**:

- As a developer, I want clean migrations, typed models, and factories covering all eight core entities so that every vertical slice builds on one verified database schema.
- As a `Super Admin` or system operator, I want repeatable seeders to create the three roles, the single `settings` row, and the initial `Super Admin` safely from environment config without overwriting live changes on repeat runs.
- As an auditor or bank operator, I want database constraints and model guards to prevent duplicate print logs, multiple `settings` rows, accidental deletions of referenced devices, and tampering with `transaction_logs` or `activity_logs`.

**Acceptance criteria**:

- **AC-1**: Running `php artisan migrate:fresh` on both a clean SQLite in memory database and MySQL 8.4 creates all eight domain tables (`roles`, `users`, `settings`, `lobby_devices`, `lobby_device_sessions`, `customer_pins`, `transaction_logs`, `activity_logs`) with columns, nullability, defaults, and composite indexes matching `database.md`, while preserving nullable Fortify columns (`email_verified_at`, `two_factor_secret`, `two_factor_recovery_codes`, `two_factor_confirmed_at`, `remember_token`) and the `passkeys` table.
- **AC-2**: Enumerated columns (`termination_reason` on `lobby_device_sessions` and `transaction_type` on `transaction_logs`) are stored as `varchar` columns backed by PHP backed enums (`RoleCode`, `TerminationReason`, `TransactionType`) and SQL `CHECK` constraints, and `transaction_logs.amount` enforces `CHECK (amount > 0)` in both MySQL 8.4 and SQLite.
- **AC-3**: The `settings` table enforces a single row invariant (`id` as a non auto incrementing unsigned tiny integer primary key with `CHECK (id = 1)`), and the `Setting` model sets `$incrementing = false`, exposes `Setting::current()`, and blocks inserting extra rows or deleting the singleton row.
- **AC-4**: Database foreign keys (`RESTRICT` on `users.role_id`, `lobby_devices.user_id`, `lobby_device_sessions.user_id`, and `transaction_logs.lobby_device_id`; `CASCADE` on `lobby_device_sessions.lobby_device_id`; `SET NULL` on creator, updater, terminator, resetter, session, and log actor references) and unique indexes (`roles.code`, `users.email`, `lobby_devices.user_id`, `lobby_devices.device_code`, `lobby_devices.active_session_id`, `lobby_device_sessions.session_id`, `customer_pins.cif`, `transaction_logs.idempotency_key`) are enforced by the database engine.
- **AC-5**: Every domain table has a typed Eloquent model (`Role`, `User`, `Setting`, `LobbyDevice`, `LobbyDeviceSession`, `CustomerPin`, `TransactionLog`, `ActivityLog`) using explicit `#[Fillable]`, `#[Hidden]` (hiding `pin_hash` and `temp_pin_hash` on `CustomerPin`, plus `password`, `two_factor_*`, and `remember_token` on `User`), explicit `casts()`, `SoftDeletes` on `User` and `LobbyDevice`, concrete relationship return types, and Eloquent hooks blocking updates and deletes on append only `TransactionLog` and `ActivityLog`.
- **AC-6**: All eight domain models have factories, and `UserFactory` auto resolves or creates a valid `Role` record by default so existing starter kit tests keep passing while offering `superAdmin()`, `admin()`, `lobbyDevice()`, `inactive()`, and `mustChangePassword()` helper states.
- **AC-7**: Running `php artisan db:seed` executes idempotent seeders (`RoleSeeder`, `SettingSeeder`, `InitialSuperAdminSeeder`, plus optional local and testing sample accounts gated by environment) that populate all three roles (`super_admin`, `admin`, `lobby_device`), baseline `settings` defaults (`max_lobby_devices = 1`, `kiosk_idle_timeout_seconds = 120`, `pin_max_failed_attempts = 3`, `pin_lockout_minutes = 15`), and the initial `Super Admin` (`must_change_password = true`, `email_verified_at` populated) from config backed env keys, failing safely in production when the initial password env key is empty and never overwriting existing rotated passwords or changed settings on repeat runs.
- **AC-8**: `config/app.php` reads `env('APP_TIMEZONE', 'Asia/Jakarta')` so PHP and Eloquent timestamps align with the `+07:00` WIB MySQL server timezone configured in spec `0001`.

## Decision

**Chosen option**: Option 1: Portable `varchar` enum columns with SQL `CHECK` constraints, incremental migrations preserving starter kit Fortify columns, and config backed idempotent seeders.

Translate all eight tables from `database.md` via focused incremental migrations compatible with both MySQL 8.4 and SQLite, pair them with PHP 8.4 backed enums and Laravel 13 attributed Eloquent models (`#[Fillable]`, `#[Hidden]`, `casts()`), enforce append only and singleton invariants in both SQL and Eloquent hooks, and seed baseline data idempotently through cached config.

**Implementation skills**: `laravel-best-practices` (`laravel/boost`, `.agents/skills/laravel-best-practices/`) · `testing-best-practices` (`laravel/boost`, `.agents/skills/testing-best-practices/`)

## Rationale

Reasoning and options: see [rationale.md](rationale.md).

## Feature design

**Data model sketch**:

All eight domain tables plus preserved starter kit tables (`password_reset_tokens`, `sessions`, `cache`, `jobs`, `passkeys`):

1. **`roles`** (`Role`)
   - Columns: `id` (`bigint` PK, auto increment), `code` (`varchar(50)`, unique, required), `name` (`varchar(100)`, required), `description` (`varchar(255)`, nullable), `created_at`, `updated_at`.
   - Relationships: `hasMany(User::class)` and `hasMany(ActivityLog::class, 'actor_role_id')`.
2. **`users`** (`User`, alters existing starter kit table via a new migration)
   - Added columns: `role_id` (`bigint` unsigned, required, FK `roles.id` `RESTRICT`), `is_active` (`boolean`, default `true`), `must_change_password` (`boolean`, default `false`), `password_changed_at` (`timestamp`, nullable), `last_login_ip` (`varchar(45)`, nullable), `last_login_at` (`timestamp`, nullable), `created_by` (`bigint` unsigned, nullable, FK `users.id` `SET NULL`), `deleted_at` (`timestamp`, nullable).
   - Preserved starter kit columns: `id`, `name`, `email` (unique), `email_verified_at` (nullable), `password`, `two_factor_secret` (nullable), `two_factor_recovery_codes` (nullable), `two_factor_confirmed_at` (nullable), `remember_token` (nullable), `created_at`, `updated_at`.
   - Indexes: `idx_users_role_active` on `(role_id, is_active)`.
   - Relationships: `belongsTo(Role::class)`, `belongsTo(User::class, 'created_by')`, `hasOne(LobbyDevice::class)`, `hasMany(LobbyDeviceSession::class)`.
3. **`settings`** (`Setting`)
   - Columns: `id` (`unsignedTinyInteger` PK, not auto incrementing, default `1`, `CHECK (id = 1)`), `max_lobby_devices` (`unsignedInteger`, default `1`), `kiosk_idle_timeout_seconds` (`unsignedInteger`, default `120`), `pin_max_failed_attempts` (`unsignedTinyInteger`, default `3`), `pin_lockout_minutes` (`unsignedTinyInteger`, default `15`), `updated_by` (`bigint` unsigned, nullable, FK `users.id` `SET NULL`), `updated_at` (`timestamp`, nullable or current timestamp).
   - Timestamps: `CREATED_AT = null` (no `created_at` column).
   - Relationships: `belongsTo(User::class, 'updated_by')`.
4. **`lobby_devices`** (`LobbyDevice`)
   - Columns: `id` (`bigint` PK, auto increment), `user_id` (`bigint` unsigned, required, unique, FK `users.id` `RESTRICT`), `device_code` (`varchar(50)`, required, unique), `device_name` (`varchar(150)`, required), `location` (`varchar(150)`, nullable), `is_active` (`boolean`, required, default `true`), `active_session_id` (`varchar(255)`, nullable, unique, unlinked string to avoid circular FK), `last_ip_address` (`varchar(45)`, nullable), `last_seen_at` (`timestamp`, nullable), `created_by` (`bigint` unsigned, nullable, FK `users.id` `SET NULL`), `created_at`, `updated_at`, `deleted_at` (`timestamp`, nullable).
   - Relationships: `belongsTo(User::class)`, `belongsTo(User::class, 'created_by')`, `hasMany(LobbyDeviceSession::class)`, `hasMany(TransactionLog::class)`, `hasMany(ActivityLog::class)`.
5. **`lobby_device_sessions`** (`LobbyDeviceSession`)
   - Columns: `id` (`bigint` PK, auto increment), `lobby_device_id` (`bigint` unsigned, required, FK `lobby_devices.id` `CASCADE`), `user_id` (`bigint` unsigned, required, FK `users.id` `RESTRICT`), `session_id` (`varchar(255)`, required, unique), `ip_address` (`varchar(45)`, required), `user_agent` (`varchar(512)`, nullable), `started_at` (`timestamp`, required, `useCurrent`), `last_activity_at` (`timestamp`, nullable), `ended_at` (`timestamp`, nullable), `termination_reason` (`varchar(50)`, nullable, `CHECK` in `remote_admin`, `kiosk_exit_modal`, `expired`, `system`), `terminated_by` (`bigint` unsigned, nullable, FK `users.id` `SET NULL`).
   - Timestamps: `$timestamps = false` (lifecycle recorded via `started_at`, `last_activity_at`, `ended_at`).
   - Indexes: `idx_lobby_sessions_device_ended` on `(lobby_device_id, ended_at)`.
   - Relationships: `belongsTo(LobbyDevice::class)`, `belongsTo(User::class)`, `belongsTo(User::class, 'terminated_by')`, `hasMany(TransactionLog::class, 'lobby_session_id')`.
6. **`customer_pins`** (`CustomerPin`)
   - Columns: `id` (`bigint` PK, auto increment), `cif` (`varchar(50)`, required, unique), `pin_hash` (`varchar(255)`, nullable), `temp_pin_hash` (`varchar(255)`, nullable), `must_change_pin` (`boolean`, required, default `true`), `failed_attempts` (`unsignedTinyInteger`, required, default `0`), `locked_until` (`timestamp`, nullable), `pin_changed_at` (`timestamp`, nullable), `last_reset_by` (`bigint` unsigned, nullable, FK `users.id` `SET NULL`), `last_reset_at` (`timestamp`, nullable), `created_at`, `updated_at`.
   - Relationships: `belongsTo(User::class, 'last_reset_by')`.
7. **`transaction_logs`** (`TransactionLog`)
   - Columns: `id` (`bigint` PK, auto increment), `idempotency_key` (`varchar(64)`, required, unique), `lobby_device_id` (`bigint` unsigned, required, FK `lobby_devices.id` `RESTRICT`), `lobby_session_id` (`bigint` unsigned, nullable, FK `lobby_device_sessions.id` `SET NULL`), `account_owner_name` (`varchar(150)`, nullable), `initiator_phone_number` (`varchar(50)`, nullable), `cif` (`varchar(50)`, required), `transaction_type` (`varchar(30)`, required, `CHECK` in `deposit`, `withdrawal`), `transaction_date` (`date`, required), `account_number` (`varchar(50)`, required), `account_type` (`varchar(100)`, required), `source_of_funds` (`varchar(150)`, nullable), `amount` (`decimal(18,2)`, required, `CHECK (amount > 0)`), `remarks` (`varchar(500)`, nullable), `created_at` (`timestamp`, required, `useCurrent`).
   - Timestamps: `UPDATED_AT = null` (append only).
   - Indexes: `idx_tx_logs_cif_date` on `(cif, transaction_date)` and `idx_tx_logs_device_date` on `(lobby_device_id, transaction_date)`.
   - Relationships: `belongsTo(LobbyDevice::class)`, `belongsTo(LobbyDeviceSession::class, 'lobby_session_id')`.
8. **`activity_logs`** (`ActivityLog`)
   - Columns: `id` (`bigint` PK, auto increment), `actor_user_id` (`bigint` unsigned, nullable, FK `users.id` `SET NULL`), `actor_role_id` (`bigint` unsigned, nullable, FK `roles.id` `SET NULL`), `lobby_device_id` (`bigint` unsigned, nullable, FK `lobby_devices.id` `SET NULL`), `action` (`varchar(100)`, required), `target_type` (`varchar(100)`, nullable), `target_id` (`varchar(100)`, nullable), `ip_address` (`varchar(45)`, nullable), `user_agent` (`varchar(512)`, nullable), `metadata` (`json`, nullable), `created_at` (`timestamp`, required, `useCurrent`).
   - Timestamps: `UPDATED_AT = null` (append only).
   - Indexes: `idx_activity_logs_actor_created` on `(actor_user_id, created_at)`, `idx_activity_logs_action_created` on `(action, created_at)`, `idx_activity_logs_target` on `(target_type, target_id)`.
   - Relationships: `belongsTo(User::class, 'actor_user_id')`, `belongsTo(Role::class, 'actor_role_id')`, `belongsTo(LobbyDevice::class)`.

**State transitions**:

No HTTP workflows live in this spec, though two model level state invariants are established here for Slices 1 to 3:

- `LobbyDeviceSession`: starts with `ended_at = null` while `lobby_devices.active_session_id` equals `session_id`; terminates once by setting `ended_at`, `termination_reason` (`TerminationReason`), and optional `terminated_by`, while clearing `lobby_devices.active_session_id` to `null`.
- `CustomerPin`: starts in forced change state (`must_change_pin = true`, `temp_pin_hash` set, `pin_hash = null`) until customer sets a permanent PIN (`must_change_pin = false`, `pin_hash` set, `temp_pin_hash = null`, `failed_attempts = 0`, `locked_until = null`); staff reset returns the row to forced change state (`last_reset_by`, `last_reset_at`).

**API surface**:

This feature introduces no HTTP routes or OpenAPI endpoints (API contract and BFF endpoints are owned by Features 4 to 17). Its programming interface is the Laravel schema, enums, models, factories, and seeders:

| Surface | Type | Purpose | Key contract |
| --- | --- | --- | --- |
| `App\Enums\{RoleCode,TerminationReason,TransactionType}` | Backed string enums | Canonical domain enum values and Indonesian display labels | Values match SQL `CHECK` constraints |
| `App\Models\{Role,User,Setting,LobbyDevice,LobbyDeviceSession,CustomerPin,TransactionLog,ActivityLog}` | Eloquent models | Typed relationships, casts, hidden attributes, and mutation guards | `Setting::current()`, immutable logs, string `cif` and `account_number` |
| `Database\Factories\*Factory` | Model factories | Test data builders for all eight models | `UserFactory` auto resolves a `Role` by default |
| `Database\Seeders\{DatabaseSeeder,RoleSeeder,SettingSeeder,InitialSuperAdminSeeder,LocalDevelopmentSeeder}` | Idempotent seeders | Fresh bootstrap and repeatable seeding | Production guard on empty `SEED_SUPER_ADMIN_PASSWORD` |

**Value sourcing**:

| Action | Value produced / displayed | Source |
| --- | --- | --- |
| Role lookup seeding (`RoleSeeder`) | `super_admin`, `admin`, `lobby_device` codes and names | `App\Enums\RoleCode` enum cases and labels |
| Singleton settings seeding (`SettingSeeder`) | `id = 1`, `max_lobby_devices = 1`, `kiosk_idle_timeout_seconds = 120`, `pin_max_failed_attempts = 3`, `pin_lockout_minutes = 15` | Baseline defaults in `settings` migration and `SettingSeeder` |
| Initial `Super Admin` provisioning (`InitialSuperAdminSeeder`) | `name`, `email`, hashed `password`, `must_change_password`, `email_verified_at` | `config/bpr.php` reading `SEED_SUPER_ADMIN_*` env keys (never calling `env()` outside `config/`) |
| Local and testing sample accounts (`LocalDevelopmentSeeder`) | Sample `Admin` and `Lobby Device` (`lobby_devices` row + linked `User`) | Seeded only when `app()->environment(['local', 'testing'])` and `config('bpr.seed.dev_samples')` is true |
| PHP and Eloquent timestamps | `+07:00` WIB `Carbon` timestamps matching MySQL | `config('app.timezone')` reading `env('APP_TIMEZONE', 'Asia/Jakarta')` |
| Default `role_id` in `UserFactory` | Valid `roles.id` foreign key | `Role::query()->firstOrCreate(['code' => RoleCode::Admin->value], ...)` inside `UserFactory` |

**Key invariants**:

- `settings` never holds more than one row (`CHECK (id = 1)` at SQL level, `$incrementing = false` and `creating`/`deleting` model guards blocking extra inserts or deletion).
- `TransactionLog` and `ActivityLog` are strictly append only (`UPDATED_AT = null`, `updating` and `deleting` model hooks throwing `LogicException` if application code attempts mutation).
- Plain unique indexes stay on `users.email`, `lobby_devices.user_id`, and `lobby_devices.device_code` alongside `SoftDeletes`; routine staff or device retirement uses `is_active = false`, and only explicit soft delete operations that need identifier reuse suffix the deleted identifier beforehand.
- `cif` and `account_number` remain `varchar(50)` strings in SQL and `string` casts in Eloquent so leading zeros such as `"000655"` are never stripped.
- `transaction_logs.amount` uses `decimal(18,2)` with `CHECK (amount > 0)` so zero or negative slips fail at the database boundary.
- `InitialSuperAdminSeeder` and `SettingSeeder` never overwrite existing `Super Admin` passwords or operator updated `settings` rows when `db:seed` runs again.

**Security model**:

- **Credential and PIN isolation**: `CustomerPin` hides `pin_hash` and `temp_pin_hash` via `#[Hidden]`; `User` keeps `password`, `two_factor_secret`, `two_factor_recovery_codes`, and `remember_token` hidden. Seeders hash passwords with `Hash::make` (or `User` `hashed` cast).
- **Production seed protection**: `InitialSuperAdminSeeder` throws a runtime exception in `production` if `config('bpr.seed.super_admin_password')` is empty, preventing default credential deployment. Seeded `Super Admin` defaults to `must_change_password = true` unless explicitly configured otherwise.
- **Audit and ledger integrity**: Append only hooks on `TransactionLog` and `ActivityLog` plus `ON DELETE RESTRICT` on `lobby_devices` and `users` referenced by historical logs protect banking audit trails from silent erasure.
- **Compliance scope**: Handles internal Indonesian banking customer identifiers (`cif`, `account_number`, `account_owner_name`, `initiator_phone_number`) and secret PIN hashes; full PII filtering and log redaction rules live in Features 5, 6, 10, and 16.

**Configuration required**:

- `APP_TIMEZONE` (`Asia/Jakarta` default in `config/app.php`, `.env.example`, and `.env.docker.example`).
- `config/bpr.php` exposing `seed.*` keys backed by:
  - `SEED_SUPER_ADMIN_NAME` (default `Super Admin`)
  - `SEED_SUPER_ADMIN_EMAIL` (default `superadmin@bprad.local`)
  - `SEED_SUPER_ADMIN_PASSWORD` (nullable in `.env.example`; required non empty in production; local fallback only outside production)
  - `SEED_SUPER_ADMIN_MUST_CHANGE_PASSWORD` (default `true`)
  - `SEED_DEV_SAMPLES` (default `false` in production, `true` optional in local dev)

**Critical test scenarios**:

- Happy path migration and seeding: `php artisan migrate:fresh --seed` creates all eight tables, `roles`, singleton `settings` row, and `Super Admin` with `must_change_password = true`, while `User::factory()->create()` still works for starter kit auth tests, verifies **AC-1**, **AC-6**, **AC-7**, **AC-8**.
- Database constraints and enum enforcement: inserting a second `settings` row (`id = 2`), deleting the `settings` row, inserting `transaction_logs.amount <= 0`, inserting an invalid `transaction_type` or `termination_reason`, inserting a duplicate `idempotency_key` or `active_session_id`, or hard deleting a referenced `Role` or `LobbyDevice` fails cleanly, verifies **AC-2**, **AC-3**, **AC-4**.
- Model immutability, serialization, and idempotent reseeding: `CustomerPin::toArray()` omits `pin_hash` and `temp_pin_hash`, updating or deleting `TransactionLog` or `ActivityLog` throws `LogicException`, `cif = "000655"` preserves leading zeros, and running `db:seed` twice keeps updated passwords and settings intact, verifies **AC-5**, **AC-7**.

## Build plan

Following the **Tracer Bullet** approach, lay down the foundational PHP enums, timezone and seed config, and portable migrations first so the schema stands up end to end, then wire typed Eloquent models and mutation guards, followed by factories, idempotent seeders, and Pest verification covering both schema constraints and starter kit compatibility.

1. Add `APP_TIMEZONE` support (`Asia/Jakarta`) in `config/app.php`, create `config/bpr.php` with `SEED_SUPER_ADMIN_*` and `SEED_DEV_SAMPLES` config keys, update `.env.example` and `.env.docker.example`, and create backed enums `RoleCode`, `TerminationReason`, and `TransactionType`, satisfies **AC-2**, **AC-7**, **AC-8**.
2. Create portable migrations for `roles`, `users` domain alterations (keeping existing Fortify columns nullable), `settings` (`CHECK (id = 1)`), `lobby_devices`, `lobby_device_sessions`, `customer_pins`, `transaction_logs` (`CHECK (amount > 0)`), and `activity_logs` with exact foreign keys, `CHECK` constraints, and composite indexes from `database.md`, satisfies **AC-1**, **AC-2**, **AC-3**, **AC-4**.
3. Update `App\Models\User` (`SoftDeletes`, `#[Fillable]`, `#[Hidden]`, casts, and relationships) and create typed models `Role`, `Setting` (singleton `current()` and delete/extra insert guards), `LobbyDevice`, `LobbyDeviceSession`, `CustomerPin` (hiding hashes and preserving string `cif`), `TransactionLog`, and `ActivityLog` (with append only update/delete guards), satisfies **AC-3**, **AC-5**.
4. Update `UserFactory` (auto resolving a default `Role` plus role, active, and forced password states) and create factories for `Role`, `Setting`, `LobbyDevice`, `LobbyDeviceSession`, `CustomerPin`, `TransactionLog`, and `ActivityLog`, satisfies **AC-6**.
5. Implement idempotent `RoleSeeder`, `SettingSeeder`, `InitialSuperAdminSeeder` (with production empty password guard and non destructive reseeding), optional `LocalDevelopmentSeeder`, and wire `DatabaseSeeder`, satisfies **AC-7**.
6. Write Pest feature and unit tests verifying `migrate:fresh`, `CHECK` constraints, `RESTRICT`/`CASCADE`/`SET NULL` foreign keys, unique locks, hidden hash attributes, append only log hooks, `Setting::current()`, seeder idempotency, and `Asia/Jakarta` timezone, then run Pint, Larastan (`composer types:check`), and the full Pest suite, satisfies **AC-1**, **AC-2**, **AC-3**, **AC-4**, **AC-5**, **AC-6**, **AC-7**, **AC-8**.

## Consequences

**Positive**:

- Gives Features 4 through 17 one verified relational foundation with strict database locks (`active_session_id`, `idempotency_key`, `CHECK (id = 1)`, `CHECK (amount > 0)`).
- Preserves existing Fortify auth, `passkeys`, and starter kit tests while supporting both fast SQLite in memory tests and MySQL 8.4 production containers.
- Protects banking audit logs and customer PIN hashes at the model layer before any controller or UI exists.

**Negative / tradeoffs**:

- Storing enums as `varchar` plus `CHECK` constraints instead of native MySQL `ENUM` gives slightly looser storage compactness in exchange for smooth Laravel migrations and SQLite compatibility.
- Keeping plain unique indexes on `users.email` and `lobby_devices.device_code` alongside `SoftDeletes` means truly deleting a record and later reusing its exact email or code requires suffixing the deleted row's identifier first.
- Keeping `lobby_devices.active_session_id` as an unlinked unique string avoids circular foreign keys with `lobby_device_sessions`, so Feature 9 must clear `active_session_id` and set `ended_at` together inside one database transaction.

**Neutral**:

- Local developer machines running Laragon alongside Docker inherit `APP_TIMEZONE=Asia/Jakarta` once updated in `.env` and `.env.docker`.

## Follow-up

- [ ] Add `laravel-best-practices` and `testing-best-practices` pointers into root `AGENTS.md` (via `/sync`) so project wide rules stay explicitly indexed.
- [ ] When building Feature 9 (`Lobby device lock`) and Feature 14 (`Settings & lobby device session control`), wrap updates to `lobby_devices.active_session_id` and `lobby_device_sessions.ended_at` in one `DB::transaction()` so both remain synchronized.
- [ ] When building Feature 15 (`Admin CRUD & forced password reset`), deactivate staff via `is_active = false` by default and suffix `email` or `device_code` only if a soft deleted record's identifier must be reused.
- [ ] Run a MySQL 8.4 smoke check (`docker compose exec app php artisan migrate:fresh --seed`) alongside SQLite Pest tests during `/check verify` for this feature.
