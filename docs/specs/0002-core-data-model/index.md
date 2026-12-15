# 0002. Core Data Model and Migrations

**Date**: 2026-12-03
**Status**: Accepted

## Summary

This spec defines how to turn the draft schema in `database.md` into Laravel migrations, typed PHP enums (fixed sets of allowed text values), Eloquent models, factories, and repeatable seeders. It covers all eight core tables (`roles`, `users`, `settings`, `lobby_devices`, `lobby_device_sessions`, `customer_pins`, `transaction_logs`, and `activity_logs`) while keeping the starter kit authentication columns intact. Every table works on both MySQL 8.4 in production and SQLite in memory during automated tests, enforces strict database constraints, and keeps sensitive hashes and audit logs safe by default.

## Requirements

**User stories**:

- As a developer, I want clean migrations, typed models, and factories covering all eight core entities so that every vertical slice builds on one verified database schema.
- As a `Super Admin` or system operator, I want repeatable seeders to create the three roles, the single `settings` row, and the initial `Super Admin` safely from environment config without overwriting live changes on repeat runs.
- As an auditor or bank operator, I want database constraints and model guards to prevent duplicate print logs, multiple `settings` rows, accidental deletions of referenced devices, and tampering with `transaction_logs` or `activity_logs`.

**Acceptance criteria**:

- **AC-1**: Running `php artisan migrate:fresh` on both a clean SQLite in memory database and MySQL 8.4 creates all eight domain tables (`roles`, `users`, `settings`, `lobby_devices`, `lobby_device_sessions`, `customer_pins`, `transaction_logs`, `activity_logs`) with columns, nullability, `useCurrent()` defaults, and composite indexes matching `database.md` (with `users.name` kept at `varchar(255)` for `ProfileValidationRules` compatibility and unsigned integers tightened intentionally), while preserving nullable Fortify columns (`email_verified_at`, `two_factor_secret`, `two_factor_recovery_codes`, `two_factor_confirmed_at`, `remember_token`) and the `passkeys` table.
- **AC-2**: Enumerated columns (`termination_reason` on `lobby_device_sessions` and `transaction_type` on `transaction_logs`) are stored as `varchar` columns backed by PHP backed enums (`RoleCode`, `TerminationReason`, `TransactionType`, each providing Indonesian `label(): string`) and SQL `CHECK` constraints (`termination_reason IS NULL OR termination_reason IN ('remote_admin', 'kiosk_exit_modal', 'expired', 'system')`, `transaction_type IN ('deposit', 'withdrawal')`), and `transaction_logs.amount` enforces `CHECK (amount > 0)` via driver aware DDL working on both MySQL 8.4 and SQLite.
- **AC-3**: The `settings` table enforces a single row invariant (`id` as a non auto incrementing unsigned tiny integer primary key with `CHECK (id = 1)`), and the `Setting` model sets `$incrementing = false`, defines default `$attributes` (`id => 1` plus baseline defaults), exposes `Setting::current()` using `firstOrCreate(['id' => 1], ...)`, and throws `LogicException` in `creating` (when `id !== 1`) and `deleting` hooks.
- **AC-4**: Database foreign keys (`RESTRICT` on `users.role_id`, `lobby_devices.user_id`, `lobby_device_sessions.user_id`, and `transaction_logs.lobby_device_id`; `CASCADE` on `lobby_device_sessions.lobby_device_id`; `SET NULL` on creator, updater, terminator, resetter, session, and log actor references) and unique indexes (`roles.code`, `users.email`, `lobby_devices.user_id`, `lobby_devices.device_code`, `lobby_devices.active_session_id`, `lobby_device_sessions.session_id`, `customer_pins.cif`, `transaction_logs.idempotency_key`) are enforced by the database engine.
- **AC-5**: Every domain table has a typed Eloquent model (`Role`, `User`, `Setting`, `LobbyDevice`, `LobbyDeviceSession`, `CustomerPin`, `TransactionLog`, `ActivityLog`) using explicit `#[Fillable]`, `#[Hidden]` (hiding `pin_hash` and `temp_pin_hash` on `CustomerPin`, plus `password`, `two_factor_*`, and `remember_token` on `User`), explicit `casts()` (`decimal:2` on `amount`, `date` on `transaction_date`, `CarbonImmutable` PHPDocs), `SoftDeletes` on `User` and `LobbyDevice`, concrete relationship return types, a `creating` hook defaulting `LobbyDeviceSession.started_at ??= now()`, and `updating`/`deleting` hooks throwing `LogicException` on append only `TransactionLog` and `ActivityLog`.
- **AC-6**: All eight domain models have factories (`RoleFactory`, `UserFactory`, `SettingFactory`, `LobbyDeviceFactory`, `LobbyDeviceSessionFactory`, `CustomerPinFactory`, `TransactionLogFactory`, `ActivityLogFactory`), `UserFactory` auto resolves or creates a valid `Role` record by default and offers `superAdmin()`, `admin()`, `lobbyDevice()`, `inactive()`, and `mustChangePassword()` states, `CreateNewUser` resolves the default `admin` role for starter kit registration compatibility, and `ProfileUpdateTest` verifies soft deletion (`trashed()`) until Feature 6 removes public registration and self deletion.
- **AC-7**: Running `php artisan db:seed` executes idempotent seeders (`RoleSeeder`, `SettingSeeder`, `InitialSuperAdminSeeder`, plus `LocalDevelopmentSeeder` gated by environment and config, with the starter kit `test@example.com` seed removed from `DatabaseSeeder`) that populate all three roles (`super_admin`, `admin`, `lobby_device`), baseline `settings` defaults (`max_lobby_devices = 1`, `kiosk_idle_timeout_seconds = 120`, `pin_max_failed_attempts = 3`, `pin_lockout_minutes = 15`), and the initial `Super Admin` (`must_change_password = true`, `email_verified_at` populated) from `config/bpr.php` (`seed.super_admin_password` defaulting to `null`), throwing `RuntimeException` in production when no `super_admin` user exists (`withTrashed()`) and the password env key is empty, applying a local only fallback (`password`) outside production, and never overwriting existing rotated passwords or changed settings on repeat runs.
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
    - Columns: `id` (`bigint` PK, auto increment), `code` (`varchar(50)`, unique, required), `name` (`varchar(100)`, required), `description` (`varchar(255)`, nullable), `created_at` (`useCurrent`), `updated_at` (`useCurrent`).
    - Model contract: `#[Fillable(['code', 'name', 'description'])]`, casts `code` to `RoleCode::class`, `CarbonImmutable` timestamp PHPDocs.
    - Relationships: `hasMany(User::class)` and `hasMany(ActivityLog::class, 'actor_role_id')`.
2. **`users`** (`User`, alters existing starter kit table via a new two step migration)
    - Migration note: because SQLite cannot add a `NOT NULL` column with no default in one `ALTER TABLE` statement, the migration adds `role_id` as `nullable()` in a first `Schema::table` call and tightens it with `nullable(false)->change()` plus `foreign('role_id')->references('id')->on('roles')->restrictOnDelete()` in a second `Schema::table` call.
    - Added columns: `role_id` (`bigint` unsigned, required, FK `roles.id` `RESTRICT`), `is_active` (`boolean`, default `true`), `must_change_password` (`boolean`, default `false`), `password_changed_at` (`timestamp`, nullable), `last_login_ip` (`varchar(45)`, nullable), `last_login_at` (`timestamp`, nullable), `created_by` (`bigint` unsigned, nullable, FK `users.id` `SET NULL`), `deleted_at` (`timestamp`, nullable).
    - Preserved starter kit columns: `id`, `name` (`varchar(255)`, kept over `database.md` `varchar(150)` to match `ProfileValidationRules`), `email` (unique), `email_verified_at` (nullable), `password`, `two_factor_secret` (nullable), `two_factor_recovery_codes` (nullable), `two_factor_confirmed_at` (nullable), `remember_token` (nullable), `created_at`, `updated_at`.
    - Model contract: uses `SoftDeletes`, `#[Fillable(['role_id', 'name', 'email', 'password', 'is_active', 'must_change_password', 'password_changed_at', 'last_login_ip', 'last_login_at', 'created_by'])]` (while controller request validation in Features 6 and 15 gates who may set privileged columns), keeps existing `#[Hidden]`, casts `is_active` and `must_change_password` as `boolean` and timestamp fields as `datetime`, uses `CarbonImmutable` PHPDocs.
    - Indexes: `idx_users_role_active` on `(role_id, is_active)`.
    - Relationships: `belongsTo(Role::class)`, `belongsTo(User::class, 'created_by')`, `hasOne(LobbyDevice::class)`, `hasMany(LobbyDeviceSession::class)`.
3. **`settings`** (`Setting`)
    - Columns: `id` (`unsignedTinyInteger` PK, not auto incrementing, default `1`, `CHECK (id = 1)`), `max_lobby_devices` (`unsignedInteger`, default `1`), `kiosk_idle_timeout_seconds` (`unsignedInteger`, default `120`), `pin_max_failed_attempts` (`unsignedTinyInteger`, default `3`), `pin_lockout_minutes` (`unsignedTinyInteger`, default `15`), `updated_by` (`bigint` unsigned, nullable, FK `users.id` `SET NULL`), `updated_at` (`timestamp`, required, `useCurrent`).
    - Model contract: `CREATED_AT = null`, `$incrementing = false`, `$attributes` defaulted to `['id' => 1, 'max_lobby_devices' => 1, 'kiosk_idle_timeout_seconds' => 120, 'pin_max_failed_attempts' => 3, 'pin_lockout_minutes' => 15]`, `#[Fillable(['max_lobby_devices', 'kiosk_idle_timeout_seconds', 'pin_max_failed_attempts', 'pin_lockout_minutes', 'updated_by'])]`, casts integers (`integer`) and `updated_at` (`datetime`), `Setting::current()` running `firstOrCreate(['id' => 1], ...)` with baseline defaults, and `creating`/`deleting` hooks throwing `LogicException` on non `1` IDs or delete calls.
    - Relationships: `belongsTo(User::class, 'updated_by')`.
4. **`lobby_devices`** (`LobbyDevice`)
    - Columns: `id` (`bigint` PK, auto increment), `user_id` (`bigint` unsigned, required, unique, FK `users.id` `RESTRICT`), `device_code` (`varchar(50)`, required, unique), `device_name` (`varchar(150)`, required), `location` (`varchar(150)`, nullable), `is_active` (`boolean`, required, default `true`), `active_session_id` (`varchar(255)`, nullable, unique, unlinked string to avoid circular FK), `last_ip_address` (`varchar(45)`, nullable), `last_seen_at` (`timestamp`, nullable), `created_by` (`bigint` unsigned, nullable, FK `users.id` `SET NULL`), `created_at` (`useCurrent`), `updated_at` (`useCurrent`), `deleted_at` (`timestamp`, nullable).
    - Model contract: uses `SoftDeletes`, `#[Fillable(['user_id', 'device_code', 'device_name', 'location', 'is_active', 'active_session_id', 'last_ip_address', 'last_seen_at', 'created_by'])]`, casts `is_active` (`boolean`) and `last_seen_at` (`datetime`).
    - Relationships: `belongsTo(User::class)`, `belongsTo(User::class, 'created_by')`, `hasMany(LobbyDeviceSession::class)`, `hasMany(TransactionLog::class)`, `hasMany(ActivityLog::class)`.
5. **`lobby_device_sessions`** (`LobbyDeviceSession`)
    - Columns: `id` (`bigint` PK, auto increment), `lobby_device_id` (`bigint` unsigned, required, FK `lobby_devices.id` `CASCADE`), `user_id` (`bigint` unsigned, required, FK `users.id` `RESTRICT`), `session_id` (`varchar(255)`, required, unique), `ip_address` (`varchar(45)`, required), `user_agent` (`varchar(512)`, nullable), `started_at` (`timestamp`, required, `useCurrent`), `last_activity_at` (`timestamp`, nullable), `ended_at` (`timestamp`, nullable), `termination_reason` (`varchar(50)`, nullable, `CHECK (termination_reason IS NULL OR termination_reason IN ('remote_admin', 'kiosk_exit_modal', 'expired', 'system'))`), `terminated_by` (`bigint` unsigned, nullable, FK `users.id` `SET NULL`).
    - Model contract: `$timestamps = false`, `#[Fillable(['lobby_device_id', 'user_id', 'session_id', 'ip_address', 'user_agent', 'started_at', 'last_activity_at', 'ended_at', 'termination_reason', 'terminated_by'])]`, casts `started_at`/`last_activity_at`/`ended_at` (`datetime`) and `termination_reason` (`TerminationReason::class`), plus a `creating` hook defaulting `started_at ??= now()` so SQLite UTC `CURRENT_TIMESTAMP` never drifts behind `Asia/Jakarta`.
    - Indexes: `idx_lobby_sessions_device_ended` on `(lobby_device_id, ended_at)`.
    - Relationships: `belongsTo(LobbyDevice::class)`, `belongsTo(User::class)`, `belongsTo(User::class, 'terminated_by')`, `hasMany(TransactionLog::class, 'lobby_session_id')`.
6. **`customer_pins`** (`CustomerPin`)
    - Columns: `id` (`bigint` PK, auto increment), `cif` (`varchar(6)`, required, unique, exactly six digits), `pin_hash` (`varchar(255)`, nullable), `temp_pin_hash` (`varchar(255)`, nullable), `must_change_pin` (`boolean`, required, default `true`), `failed_attempts` (`unsignedTinyInteger`, required, default `0`), `locked_until` (`timestamp`, nullable), `pin_changed_at` (`timestamp`, nullable), `last_reset_by` (`bigint` unsigned, nullable, FK `users.id` `SET NULL`), `last_reset_at` (`timestamp`, nullable), `created_at` (`useCurrent`), `updated_at` (`useCurrent`).
    - Model contract: `#[Fillable(['cif', 'pin_hash', 'temp_pin_hash', 'must_change_pin', 'failed_attempts', 'locked_until', 'pin_changed_at', 'last_reset_by', 'last_reset_at'])]`, `#[Hidden(['pin_hash', 'temp_pin_hash'])]`, casts `cif` (`string`), `pin_hash` and `temp_pin_hash` (plain nullable strings hashed explicitly by PIN service), `must_change_pin` (`boolean`), `failed_attempts` (`integer`), and `locked_until`/`pin_changed_at`/`last_reset_at` (`datetime`).
    - Relationships: `belongsTo(User::class, 'last_reset_by')`.
7. **`transaction_logs`** (`TransactionLog`)
    - Columns: `id` (`bigint` PK, auto increment), `idempotency_key` (`varchar(64)`, required, unique), `lobby_device_id` (`bigint` unsigned, required, FK `lobby_devices.id` `RESTRICT`), `lobby_session_id` (`bigint` unsigned, nullable, FK `lobby_device_sessions.id` `SET NULL`), `account_owner_name` (`varchar(150)`, nullable), `initiator_phone_number` (`varchar(50)`, required), `cif` (`varchar(6)`, required, exactly six digits), `transaction_type` (`varchar(30)`, required, `CHECK (transaction_type IN ('deposit', 'withdrawal'))`), `transaction_date` (`date`, required), `account_number` (`varchar(50)`, required), `account_type` (`varchar(100)`, required), `source_of_funds` (`varchar(150)`, nullable), `amount` (`decimal(18,2)`, required, `CHECK (amount > 0)`), `remarks` (`varchar(500)`, nullable), `created_at` (`timestamp`, required, `useCurrent`).
    - Model contract: `UPDATED_AT = null` (append only), `#[Fillable(['idempotency_key', 'lobby_device_id', 'lobby_session_id', 'account_owner_name', 'initiator_phone_number', 'cif', 'transaction_type', 'transaction_date', 'account_number', 'account_type', 'source_of_funds', 'amount', 'remarks', 'created_at'])]`, casts `cif` and `account_number` (`string`), `transaction_type` (`TransactionType::class`), `transaction_date` (`date`), `amount` (`decimal:2`), and `updating`/`deleting` hooks throwing `LogicException`.
    - Indexes: `idx_tx_logs_cif_date` on `(cif, transaction_date)` and `idx_tx_logs_device_date` on `(lobby_device_id, transaction_date)`.
    - Relationships: `belongsTo(LobbyDevice::class)`, `belongsTo(LobbyDeviceSession::class, 'lobby_session_id')`.
8. **`activity_logs`** (`ActivityLog`)
    - Columns: `id` (`bigint` PK, auto increment), `actor_user_id` (`bigint` unsigned, nullable, FK `users.id` `SET NULL`), `actor_role_id` (`bigint` unsigned, nullable, FK `roles.id` `SET NULL`), `lobby_device_id` (`bigint` unsigned, nullable, FK `lobby_devices.id` `SET NULL`), `action` (`varchar(100)`, required), `target_type` (`varchar(100)`, nullable), `target_id` (`varchar(100)`, nullable), `ip_address` (`varchar(45)`, nullable), `user_agent` (`varchar(512)`, nullable), `metadata` (`json`, nullable), `created_at` (`timestamp`, required, `useCurrent`).
    - Model contract: `UPDATED_AT = null` (append only), `#[Fillable(['actor_user_id', 'actor_role_id', 'lobby_device_id', 'action', 'target_type', 'target_id', 'ip_address', 'user_agent', 'metadata', 'created_at'])]`, casts `metadata` (`array`), and `updating`/`deleting` hooks throwing `LogicException`.
    - Indexes: `idx_activity_logs_actor_created` on `(actor_user_id, created_at)`, `idx_activity_logs_action_created` on `(action, created_at)`, `idx_activity_logs_target` on `(target_type, target_id)`.
    - Relationships: `belongsTo(User::class, 'actor_user_id')`, `belongsTo(Role::class, 'actor_role_id')`, `belongsTo(LobbyDevice::class)`.

Note on intentional numeric diffs versus `database.md`: `settings` counters and `customer_pins.failed_attempts` use `unsignedTinyInteger` or `unsignedInteger` instead of signed columns (SQLite ignores `UNSIGNED`, while MySQL enforces non negative bounds). Driver aware migration DDL emits inline `CHECK` clauses inside `CREATE TABLE` when `DB::getDriverName() === 'sqlite'` and uses `Schema::create` plus `ALTER TABLE ... ADD CONSTRAINT` on MySQL 8.4. Any future SQLite migration using `Schema::table()` on `settings`, `lobby_device_sessions`, or `transaction_logs` must reapply those `CHECK` constraints because Laravel's SQLite table rebuild drops table level `CHECK` definitions.

**State transitions**:

No HTTP workflows live in this spec, though two model level state invariants are established here for Slices 1 to 3:

- `LobbyDeviceSession`: starts with `ended_at = null` while `lobby_devices.active_session_id` equals `session_id`; terminates once by setting `ended_at`, `termination_reason` (`TerminationReason`), and optional `terminated_by`, while clearing `lobby_devices.active_session_id` to `null`.
- `CustomerPin`: starts in forced change state (`must_change_pin = true`, `temp_pin_hash` set, `pin_hash = null`) until customer sets a permanent PIN (`must_change_pin = false`, `pin_hash` set, `temp_pin_hash = null`, `failed_attempts = 0`, `locked_until = null`); staff reset returns the row to forced change state (`last_reset_by`, `last_reset_at`).

**API surface**:

This feature introduces no HTTP routes or OpenAPI endpoints (API contract and BFF endpoints are owned by Features 4 to 17). Its programming interface is the Laravel schema, enums, models, factories, and seeders:

| Surface                                                                                                     | Type                | Purpose                                                                        | Key contract                                                                                                                                                                                                                                                                     |
| ----------------------------------------------------------------------------------------------------------- | ------------------- | ------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `App\Enums\{RoleCode,TerminationReason,TransactionType}`                                                    | Backed string enums | Canonical domain enum values, `label(): string`, and `RoleCode::description()` | `RoleCode`: `Super Admin`, `Admin`, `Perangkat Lobi`; `TerminationReason`: `Dihentikan Admin`, `Keluar dari Kios`, `Sesi Kedaluwarsa`, `Sistem`; `TransactionType`: `Slip Setoran`, `Slip Penarikan`                                                                             |
| `App\Models\{Role,User,Setting,LobbyDevice,LobbyDeviceSession,CustomerPin,TransactionLog,ActivityLog}`      | Eloquent models     | Typed relationships, casts, hidden attributes, and mutation guards             | `Setting::current()`, immutable logs, `started_at` hook, string `cif` and `account_number`                                                                                                                                                                                       |
| `Database\Factories\*Factory`                                                                               | Model factories     | Test data builders for all eight models                                        | `UserFactory` auto resolves `Role`; `RoleFactory` uses `firstOrCreate`; `SettingFactory` uses `updateOrCreate(['id' => 1], ...)`; `LobbyDeviceSessionFactory` syncs `user_id` from `LobbyDevice`; `CustomerPinFactory` provides `temporary()`, `active()`, and `locked()` states |
| `Database\Seeders\{DatabaseSeeder,RoleSeeder,SettingSeeder,InitialSuperAdminSeeder,LocalDevelopmentSeeder}` | Idempotent seeders  | Fresh bootstrap and repeatable seeding                                         | Removes starter `test@example.com`; production guard on empty `SEED_SUPER_ADMIN_PASSWORD` when no `super_admin` exists                                                                                                                                                           |

**Value sourcing**:

| Action                                                         | Value produced / displayed                                                                                                             | Source                                                                                                                                                                                                                                                                   |
| -------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Role lookup seeding (`RoleSeeder`)                             | `super_admin`, `admin`, `lobby_device` codes, names, and descriptions                                                                  | `App\Enums\RoleCode` cases, `label()`, and `description()` (`Pengelola penuh sistem dan konfigurasi`, `Staf operasional pengelola QR, saldo, dan reset PIN nasabah`, `Terminal kios lobi untuk cetak slip transaksi nasabah`)                                            |
| Singleton settings seeding (`SettingSeeder`)                   | `id = 1`, `max_lobby_devices = 1`, `kiosk_idle_timeout_seconds = 120`, `pin_max_failed_attempts = 3`, `pin_lockout_minutes = 15`       | Baseline defaults in `settings` migration, `Setting::$attributes`, and `SettingSeeder`                                                                                                                                                                                   |
| Initial `Super Admin` provisioning (`InitialSuperAdminSeeder`) | `name`, `email`, hashed `password`, `must_change_password`, `email_verified_at`                                                        | `config/bpr.php` (`bpr.seed.super_admin_*`); checks any existing `super_admin` user (`withTrashed()`); if none exists and `app()->isProduction()` with empty `super_admin_password`, throws `RuntimeException`; outside production falls back to `'password'` when empty |
| Local and testing sample accounts (`LocalDevelopmentSeeder`)   | Sample `Admin` (`admin@bprad.local`) and `Lobby Device` (`lobby-main@bprad.local`, device `LOBBY-01`, `Kios Lobi Utama`, `Lobi Utama`) | Seeded via `firstOrCreate` only when `app()->environment(['local', 'testing'])` and `config('bpr.seed.dev_samples')` is true; non production password defaults to `'password'` with `must_change_password = false`                                                       |
| PHP and Eloquent timestamps                                    | `+07:00` WIB `CarbonImmutable` timestamps matching MySQL                                                                               | `config('app.timezone')` reading `env('APP_TIMEZONE', 'Asia/Jakarta')`; `LobbyDeviceSession` `creating` hook sets `started_at ??= now()`                                                                                                                                 |
| Default `role_id` in `UserFactory` and `CreateNewUser`         | Valid `roles.id` foreign key                                                                                                           | `Role::query()->firstOrCreate(['code' => RoleCode::Admin->value], ...)`                                                                                                                                                                                                  |

**Key invariants**:

- `settings` never holds more than one row (`CHECK (id = 1)` at SQL level, `$incrementing = false` and `creating`/`deleting` model guards blocking extra inserts or deletion).
- `TransactionLog` and `ActivityLog` are strictly append only (`UPDATED_AT = null`, `updating` and `deleting` model hooks throwing `LogicException` if application code attempts mutation).
- Plain unique indexes stay on `users.email`, `lobby_devices.user_id`, and `lobby_devices.device_code` alongside `SoftDeletes`; routine staff or device retirement uses `is_active = false`, and only explicit soft delete operations that need identifier reuse suffix the deleted identifier beforehand.
- `cif` is a `varchar(6)` string of exactly six digits and `account_number` remains `varchar(50)`, both with `string` casts in Eloquent so leading zeros such as `"000655"` are never stripped.
- `transaction_logs.amount` uses `decimal(18,2)` with `CHECK (amount > 0)` so zero or negative slips fail at the database boundary.
- `InitialSuperAdminSeeder` and `SettingSeeder` never overwrite existing `Super Admin` passwords or operator updated `settings` rows when `db:seed` runs again.

**Security model**:

- **Credential and PIN isolation**: `CustomerPin` hides `pin_hash` and `temp_pin_hash` via `#[Hidden]`; `User` keeps `password`, `two_factor_secret`, `two_factor_recovery_codes`, and `remember_token` hidden. Seeders hash passwords with `Hash::make` (or `User` `hashed` cast).
- **Production seed protection**: `InitialSuperAdminSeeder` throws a runtime exception in `production` if `config('bpr.seed.super_admin_password')` is empty, preventing default credential deployment. Seeded `Super Admin` defaults to `must_change_password = true` unless explicitly configured otherwise.
- **Audit and ledger integrity**: Append only hooks on `TransactionLog` and `ActivityLog` plus `ON DELETE RESTRICT` on `lobby_devices` and `users` referenced by historical logs protect banking audit trails from silent erasure.
- **Compliance scope**: Handles internal Indonesian banking customer identifiers (`cif`, `account_number`, `account_owner_name`, `initiator_phone_number`) and secret PIN hashes; full PII filtering and log redaction rules live in Features 5, 6, 10, and 16.

**Configuration required**:

- `APP_TIMEZONE` (`Asia/Jakarta` default in `config/app.php` and `.env.example`; `.env.docker.example` already sets `APP_TIMEZONE=Asia/Jakarta`).
- `config/bpr.php` exposing `seed.*` keys (added to both `.env.example` and `.env.docker.example`):
    - `seed.super_admin_name` <- `SEED_SUPER_ADMIN_NAME` (default `Super Admin`)
    - `seed.super_admin_email` <- `SEED_SUPER_ADMIN_EMAIL` (default `superadmin@bprad.local`)
    - `seed.super_admin_password` <- `SEED_SUPER_ADMIN_PASSWORD` (default `null` in `config/bpr.php` so production empty checks cannot be bypassed; seeder uses `'password'` outside production only)
    - `seed.super_admin_must_change_password` <- `SEED_SUPER_ADMIN_MUST_CHANGE_PASSWORD` (default `true`)
    - `seed.dev_samples` <- `SEED_DEV_SAMPLES` (default `false` in `config/bpr.php` and `.env.docker.example`, `true` optional in `.env.example` for local dev)

**Critical test scenarios**:

- Happy path migration and seeding: `php artisan migrate:fresh --seed` creates all eight tables, `roles`, singleton `settings` row, and `Super Admin` with `must_change_password = true`, while `User::factory()->create()` still works for starter kit auth tests, verifies **AC-1**, **AC-6**, **AC-7**, **AC-8**.
- Database constraints and enum enforcement: inserting a second `settings` row (`id = 2`), deleting the `settings` row, inserting `transaction_logs.amount <= 0`, inserting an invalid `transaction_type` or `termination_reason`, inserting a duplicate `idempotency_key` or `active_session_id`, or hard deleting a referenced `Role` or `LobbyDevice` fails cleanly, verifies **AC-2**, **AC-3**, **AC-4**.
- Model immutability, serialization, and idempotent reseeding: `CustomerPin::toArray()` omits `pin_hash` and `temp_pin_hash`, updating or deleting `TransactionLog` or `ActivityLog` throws `LogicException`, `cif = "000655"` preserves leading zeros, and running `db:seed` twice keeps updated passwords and settings intact, verifies **AC-5**, **AC-7**.

## Build plan

Following the **Tracer Bullet** approach, lay down the foundational PHP enums, timezone and seed config, and portable migrations first so the schema stands up end to end, then wire typed Eloquent models and mutation guards, followed by factories, idempotent seeders, and Pest verification covering both schema constraints and starter kit compatibility.

1. Add `APP_TIMEZONE` support (`Asia/Jakarta`) in `config/app.php`, create `config/bpr.php` with `seed.*` keys (`super_admin_password` defaulting to `null`), update `.env.example` and `.env.docker.example`, and create backed enums `RoleCode`, `TerminationReason`, and `TransactionType` with `label(): string` and `RoleCode::description()`, satisfies **AC-2**, **AC-7**, **AC-8**.
2. Create portable migrations for `roles`, two step `users` domain alterations (adding `role_id` nullable then `nullable(false)->change()` + `RESTRICT` FK for SQLite compatibility while keeping Fortify columns nullable and `name` at `varchar(255)`), `settings` (`CHECK (id = 1)`), `lobby_devices`, `lobby_device_sessions`, `customer_pins`, `transaction_logs` (`CHECK (amount > 0)`), and `activity_logs` using driver aware SQLite inline `CHECK` DDL, exact foreign keys, and composite indexes from `database.md`, satisfies **AC-1**, **AC-2**, **AC-3**, **AC-4**.
3. Update `App\Models\User` (`SoftDeletes`, `#[Fillable]`, `#[Hidden]`, casts, `CarbonImmutable` PHPDocs, and relationships) and create typed models `Role`, `Setting` (`$attributes` defaults, singleton `current()`, and `LogicException` guards), `LobbyDevice`, `LobbyDeviceSession` (`started_at` `creating` hook), `CustomerPin` (hiding hashes and preserving string `cif`), `TransactionLog`, and `ActivityLog` (with `LogicException` append only update/delete guards), satisfies **AC-3**, **AC-5**.
4. Update `UserFactory` (auto resolving a default `Role` plus role, active, and forced password states), create factories for `Role`, `Setting`, `LobbyDevice`, `LobbyDeviceSession`, `CustomerPin`, `TransactionLog`, and `ActivityLog`, update `CreateNewUser` to assign the default `admin` role, and update `ProfileUpdateTest` to assert `trashed()` under `SoftDeletes`, satisfies **AC-6**.
5. Implement idempotent `RoleSeeder`, `SettingSeeder`, `InitialSuperAdminSeeder` (keyed on any existing `super_admin` user via `withTrashed()`, production empty password `RuntimeException` guard, non production `'password'` fallback, and non destructive reseeding), `LocalDevelopmentSeeder` (`admin@bprad.local` and `lobby-main@bprad.local` / `LOBBY-01`), and update `DatabaseSeeder` (removing `test@example.com`), satisfies **AC-7**.
6. Write Pest feature and unit tests verifying `migrate:fresh`, `CHECK` constraints, `RESTRICT`/`CASCADE`/`SET NULL` foreign keys, unique locks, hidden hash attributes, append only log hooks, `Setting::current()`, `LobbyDeviceSession.started_at` timezone, seeder idempotency, and `Asia/Jakarta` timezone, then run Pint, Larastan (`composer types:check`), and the full Pest suite, satisfies **AC-1**, **AC-2**, **AC-3**, **AC-4**, **AC-5**, **AC-6**, **AC-7**, **AC-8**.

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
