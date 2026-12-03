# 0002. Core Data Model and Migrations (Rationale)

## Context

The project already includes Laravel 13 starter kit tables (`users`, `password_reset_tokens`, `sessions`, `cache`, `jobs`, `passkeys`, and Fortify `two_factor_*` columns on `users`), while the target domain model in `database.md` defines eight tables (`roles`, `users`, `settings`, `lobby_devices`, `lobby_device_sessions`, `customer_pins`, `transaction_logs`, and `activity_logs`) with strict relational integrity. Spec `0001` already fixes the production database engine to MySQL 8.4 LTS configured with `utf8mb4_unicode_ci` and a `+07:00` (`Asia/Jakarta`) offset, whereas `phpunit.xml` runs automated tests against SQLite in memory for speed.

Because this is an internal banking kiosk and back office application, the data layer must enforce single device session locks, idempotent thermal slip logging, single row system settings, hidden customer PIN hashes, append only audit trails, and safe initial `Super Admin` bootstrapping from day one. At the same time, breaking existing Fortify columns or `UserFactory` expectations would disrupt starter kit tests and deferred two factor or passkey features listed in `docs/scope/scope.md`.

## Options considered

### Option 1: Portable `varchar` enum columns with SQL `CHECK` constraints, incremental migrations preserving Fortify columns, and config backed idempotent seeders

Keep the starter kit migrations untouched and layer domain columns onto `users` plus the seven new tables through incremental migrations. Represent `termination_reason` and `transaction_type` as `varchar` columns constrained by SQL `CHECK` expressions and mapped to PHP 8.4 backed enums, enforce `CHECK (id = 1)` on `settings` and `CHECK (amount > 0)` on `transaction_logs`, keep plain unique indexes on soft deletable tables, guard log immutability and singleton settings in Eloquent hooks, and seed roles, settings, and the initial `Super Admin` idempotently from cached config (`config/bpr.php`).

**Pros**:

- Runs identically on MySQL 8.4 in Docker and SQLite in memory during Pest runs without requiring a live MySQL container for every unit test.
- Preserves starter kit Fortify auth, `passkeys`, and deferred two factor columns without rewriting deployed initial migrations.
- Adding new enum values or seed defaults later needs only a lightweight constraint update rather than MySQL table rebuild locks or credential leaks in git.

**Cons**:

- `varchar` enum columns take slightly more storage per row than native MySQL 1 byte `ENUM` values.
- Plain unique indexes paired with `SoftDeletes` require suffixing deleted `email` or `device_code` values if an administrator ever wants to reuse a soft deleted identifier.

### Option 2: Native MySQL `ENUM` columns and dedicated MySQL test database

Translate `database.md` into native MySQL `ENUM` columns and generated partial unique columns for soft deletes, and switch `phpunit.xml` from SQLite in memory to a dedicated MySQL 8.4 test database.

**Pros**:

- Uses native MySQL `ENUM` storage and allows database specific partial unique indexes on `deleted_at IS NULL` without application suffixing.
- Every automated test executes against the exact MySQL 8.4 query planner and constraint engine.

**Cons**:

- Slows down local test runs and breaks environments where MySQL is not running outside Docker, including fast CI or quick Pest checks.
- Alters starter kit assumptions in `phpunit.xml` and makes future enum extensions harder on populated MySQL tables.

### Option 3: Minimal clean slate rewrite dropping Fortify 2FA and passkeys and seeding via Artisan CLI only

Edit the initial `users` migration directly to drop `two_factor_*`, `email_verified_at`, and `passkeys`, omit factories or sample dev seeders, and provision the initial `Super Admin` exclusively through a manual Artisan command.

**Pros**:

- Produces the smallest `users` schema with zero unused columns in Version 1.
- Avoids storing any initial `Super Admin` fallback config in `.env` files.

**Cons**:

- Breaks existing starter kit `TwoFactorChallengeTest`, `EmailVerificationTest`, and deferred Version 2 passkey and 2FA scope items.
- Adds manual operator steps on every fresh container boot or local database reset, slowing Tracer Bullet slices.

## Rationale

Option 1 fits both the bank security constraints and the team's daily workflow. Keeping SQLite in memory compatibility in `phpunit.xml` while enforcing `CHECK` constraints, `RESTRICT`/`CASCADE`/`SET NULL` foreign keys, and `amount > 0` in portable SQL gives fast, reliable regression feedback on every commit without hiding real constraints until Docker deployment. Preserving Fortify's nullable columns in an additive migration keeps existing auth tests green and leaves the deferred staff 2FA and passkey roadmap intact.

Enforcing append only behavior on `TransactionLog` and `ActivityLog`, singleton protection on `Setting`, and `#[Hidden]` on `CustomerPin` hashes directly in Eloquent models ensures no future slice can accidentally expose PIN hashes or mutate audit records. Finally, sourcing initial `Super Admin` credentials from `config/bpr.php` (never raw `env()` calls in seeders, so `php artisan config:cache` works cleanly) with a production empty password guard and `must_change_password = true` prevents hardcoded production secrets while keeping local `migrate:fresh --seed` effortless.
