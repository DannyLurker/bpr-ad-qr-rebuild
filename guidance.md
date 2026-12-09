# BPR Agra Dhana QR Maintainer Guide

This guide is for a developer who will run, change, test, and release the BPR Agra Dhana QR application. It explains the moving parts, the rules that keep bank data safe, and the steps to make a change with confidence.

For AI agent rules, read `AGENTS.md` and the nearest nested `AGENTS.md`. This file is the human companion to those files.

## 1. What this application does

BPR Agra Dhana QR is an internal bank lobby application. It runs on a private LAN and is never exposed to the public internet.

Customers use a lobby kiosk to scan an encrypted QR code or type an account identifier, verify a six digit PIN, and print a deposit or withdrawal slip on a thermal printer. Bank staff use a secured back office to manage QR sheets, balances, PIN resets, lobby devices, and audit records.

The build follows a Tracer Bullet approach. Each slice is built end to end through the database, Laravel BFF routes, the OpenAPI contract, the Vue interface, and audit logs so the slice works as it lands.

## 2. First day setup

### Prerequisites

- PHP 8.4
- Composer 2
- Node.js 22
- pnpm 12
- MySQL 8.4 for production parity, or SQLite for a quick local start
- Docker Desktop if you want the full Nginx and MySQL stack

### Local setup

1. Install PHP dependencies.

    ```bash
    composer install
    ```

2. Create the environment file.

    ```bash
    cp .env.example .env
    ```

    On Windows Command Prompt, use `copy .env.example .env`.

3. Generate the application key.

    ```bash
    php artisan key:generate
    ```

4. Configure the database in `.env`, then create the schema and seed the baseline data.

    ```bash
    php artisan migrate --seed
    ```

5. Install frontend dependencies.

    ```bash
    pnpm install
    ```

6. Start the local development stack.

    ```bash
    composer dev
    ```

    If you prefer separate terminals, run `php artisan serve` and `pnpm run dev`.

7. Sign in with the seeded Super Admin. The default email is `superadmin@bprad.local`. The password comes from `SEED_SUPER_ADMIN_PASSWORD`. When that value is empty, the local seeder uses `password` and sets `must_change_password` to true.

Local sample Admin and Lobby Device accounts are created when `SEED_DEV_SAMPLES=true` in a local or testing environment. Their email addresses are `admin@bprad.local` and `lobby-main@bprad.local`, and their local password is `password`.

For the Docker stack, read `docs/guides/docker-nginx-https.md`. It covers `.env.docker`, LAN HTTPS certificates, trusted proxies, and the Nginx setup.

## 3. Daily commands

| Task                               | Command                                                              |
| ---------------------------------- | -------------------------------------------------------------------- |
| Start the local stack              | `composer dev`                                                       |
| Start only Vite                    | `pnpm run dev`                                                       |
| Run the full Pest suite            | `php artisan test --compact`                                         |
| Run one Pest file                  | `php artisan test --compact tests/Feature/Auth/AuthSecurityTest.php` |
| Run one Pest test                  | `php artisan test --compact --filter=testName`                       |
| Run Vitest                         | `pnpm test`                                                          |
| Check frontend lint and formatting | `pnpm run check`                                                     |
| Fix frontend lint and formatting   | `pnpm run check:fix`                                                 |
| Format changed PHP files           | `vendor/bin/pint --dirty --format agent`                             |
| Run PHPStan                        | `composer types:check`                                               |
| Run Vue TypeScript checks          | `pnpm run types:check`                                               |
| Check OpenAPI type sync            | `pnpm run api:check`                                                 |
| Regenerate OpenAPI types           | `pnpm run api:types`                                                 |
| Build production assets            | `pnpm run build`                                                     |
| Run the full CI gate               | `composer ci:check`                                                  |

`composer ci:check` runs the frontend check, OpenAPI check, TypeScript check, Vitest, then `composer test`. `composer test` clears config, runs the Pint check, runs PHPStan, then runs Pest. This is the gate to trust before a pull request or release.

The full Pest suite needs built assets. Run `pnpm run build` before `php artisan test --compact` on a clean checkout, because Inertia page tests read `public/build/manifest.json`. The CI workflow builds assets before it runs `composer ci:check`.

## 4. Architecture at a glance

```text
Browser
  |
  | Inertia v3 page visit or apiRequest()
  v
Laravel routes/web.php
  |-- Inertia pages
  |-- Fortify auth routes
  |-- /bff/* JSON routes
        |
        v
  FormRequest -> Controller -> Service
        |                       |
        |                       v
        |                 MasterDataClientInterface
        |                   |-- MockMasterDataClient
        |                   `-- HttpMasterDataClient
        |
        v
  ApiResponse envelope + ActivityLog
        |
        v
  Vue page with Wayfinder helpers and generated OpenAPI types
```

### Main directories

| Path                                            | What lives there                                                      |
| ----------------------------------------------- | --------------------------------------------------------------------- |
| `routes/web.php`                                | Every Inertia page, Fortify entry point, and `/bff/*` JSON route      |
| `routes/settings.php`                           | Staff profile, security, and appearance routes                        |
| `app/Http/Controllers/`                         | Page controllers and BFF controllers                                  |
| `app/Http/Requests/`                            | Validation and input normalization                                    |
| `app/Http/Middleware/`                          | Auth, active account, forced password, and role guards                |
| `app/Http/Responses/`                           | Login, logout, role redirect, and API envelope responses              |
| `app/Listeners/`                                | Authentication audit events                                           |
| `app/Models/`                                   | Eloquent models, casts, hidden fields, and append only guards         |
| `app/Services/`                                 | Master data bridge, password audit, and domain services               |
| `config/bpr.php`                                | Bank specific configuration, including master data and seed settings  |
| `openapi/openapi.yaml`                          | The single API contract                                               |
| `resources/js/pages/`                           | Inertia pages                                                         |
| `resources/js/lib/`                             | API client, auth guard, layout resolver, and shared helpers           |
| `resources/js/components/`                      | Shared Vue components, including source owned `shadcn-vue` components |
| `resources/js/actions/`, `resources/js/routes/` | Generated Wayfinder helpers                                           |
| `resources/js/types/open-api.d.ts`              | Generated OpenAPI TypeScript definitions                              |
| `resources/js/types/api.ts`                     | Handwritten frontend wrapper types                                    |
| `tests/Feature/`                                | Pest feature tests, including auth, BFF, settings, and core data      |
| `tests/Unit/`                                   | Pest unit tests                                                       |
| `docs/`                                         | Scope, specs, guides, reviews, and release notes                      |
| `design.md`                                     | The BPR Agra Dhana visual system                                      |

### Frontend layout resolution

`resources/js/lib/layoutResolver.ts` maps page names to layouts:

- `auth/*` uses `AuthLayout`.
- `kiosk/*` uses `KioskLayout`, so the kiosk never mounts the back office sidebar.
- `settings/*` uses `[AppLayout, SettingsLayout]`.
- Every other page uses `AppLayout`.

If you add a new area, add an explicit branch in `layoutResolver.ts`. Do not rely on the default for kiosk or auth pages.

## 5. Authentication, roles, and sessions

### Closed authentication

Authentication is closed. The application does not allow public sign up, self service password reset, email verification, passkeys, or profile self deletion.

The closed pages return `404`. `DELETE /settings/profile` returns `405` because `GET` and `PATCH` still exist on that path. The login and profile pages must not show links or controls for the removed flows.

Accounts are provisioned by the bank. Until Feature 15 ships account management, a Super Admin creates or resets accounts through a database update or a seeder.

### Roles and workspaces

| Role         | Code           | Workspace                   | Can use                                   |
| ------------ | -------------- | --------------------------- | ----------------------------------------- |
| Super Admin  | `super_admin`  | `/dashboard`, `/settings/*` | Staff pages, BFF, staff Fortify endpoints |
| Admin        | `admin`        | `/dashboard`, `/settings/*` | Staff pages, BFF, staff Fortify endpoints |
| Lobby Device | `lobby_device` | `/receipt-generator`        | Kiosk page and BFF                        |

Staff cannot open `/receipt-generator`. Lobby devices cannot open `/dashboard`, `/settings/*`, or Fortify `/user/*` endpoints. The BFF is shared by all three roles, but each service still enforces its own projection and role ceiling.

### Route middleware

The main groups in `routes/web.php` are:

```php
Route::middleware(['auth', 'active', 'password.changed', 'role:super_admin,admin'])->group(...);
Route::middleware(['auth', 'active'])->group(...); // forced password change
Route::middleware(['auth', 'active', 'password.changed', 'role:lobby_device'])->group(...);
Route::prefix('bff')->middleware([
    'auth',
    'active',
    'password.changed',
    'role:super_admin,admin,lobby_device',
    'throttle:60,1',
])->group(...);
```

The aliases are registered in `bootstrap/app.php`:

- `active` runs `EnsureActiveUser`.
- `password.changed` runs `EnsurePasswordChanged`.
- `role` runs `EnsureUserRole`.
- `staff.fortify` runs `EnsureStaffOnlyFortifyAccess`.

Do not add a protected route without the full stack that matches its area. A missing `active` or `password.changed` guard is a security regression.

### Forced password change

When `must_change_password` is true, the account may only reach `/password/force-change` and `POST /logout`. The backend middleware blocks every other page and returns `403 FORBIDDEN` on `/bff/*`. The frontend `authGuard.ts` also blocks client side navigation away from the page.

`PUT /password/force-change` requires a valid new password that is different from the temporary password. On success it clears the flag, sets `password_changed_at`, regenerates the session, writes `auth.password_forced_change`, and redirects to the role home.

### Active account revocation

`EnsureActiveUser` runs on every authenticated request. It rejects accounts that are inactive, soft deleted, roleless, or have an invalid stored role code. The session is invalidated, the user is signed out, and the request gets `302 /login` on web or `401 UNAUTHENTICATED` on `/bff/*`.

A corrupted role code must never cause a server error. `App\Models\Role` treats an unknown stored value as `null`, and the guards treat that as an invalid role.

### Login redirects

`RoleRedirectResolver` decides where a user goes after login and when an authenticated user visits `/login`:

1. `must_change_password` goes to `/password/force-change`.
2. A compatible intended URL is honored only when it stays on the same host and inside the user's allowed paths.
3. Otherwise the user goes to `/receipt-generator` for `lobby_device` or `/dashboard` for staff.

Do not trust a raw `url.intended` value. Keep the same host and role path checks.

### Sessions

`config/session.php` defaults `SESSION_LIFETIME` to 540 minutes, which is the 9 hour operating day from 8 AM to 5 PM. The cookie is HTTP only and uses `SameSite=Lax`. The Docker and example environment files keep the same default.

### Authentication audit trail

`AuthActivityAuditListener` writes these actions to `activity_logs`:

- `auth.login`
- `auth.login_failed`
- `auth.logout`
- `auth.session_revoked_inactive`
- `auth.password_forced_change`
- `auth.password_changed`

Each row records the actor, role, optional lobby device, client IP, truncated user agent, request ID, and minimal metadata. Plaintext passwords, temporary passwords, PINs, recovery codes, and two factor secrets are never written.

## 6. Security and data handling rules

These rules are not optional. They protect customer data and bank operations.

1. **Keep authentication closed.** Do not add public sign up, self service password reset, email verification, passkeys, or profile self deletion. Do not add UI links for them.
2. **Keep role boundaries.** Staff and kiosk routes stay separate. Do not widen a role group without a spec and tests.
3. **Never expose bank data directly.** The Vue client never calls the bank master API. Every lookup goes through the Laravel BFF.
4. **Enforce projections on the server.** The browser may request a projection, but the server decides what the role may see. Never render balances or unmasked customer data outside the projection the server returned.
5. **Do not cache sensitive data.** BFF responses use `Cache-Control: no-store, private`. Do not add browser or intermediary caching to customer data.
6. **Do not log secrets.** Passwords, temporary passwords, PINs, recovery codes, two factor secrets, API tokens, and raw upstream errors must not reach logs or audit metadata.
7. **Trust proxies carefully.** Client IPs come from `$request->ip()` through `config/trustedproxy.php` and Nginx. Never trust `X-Forwarded-For` from arbitrary peers.
8. **Keep audit logs append only.** `ActivityLog` and `TransactionLog` reject updates and deletes at the model and database layers. Do not add a bypass.
9. **Use CSRF and rate limits.** BFF routes live in the `web` middleware group, so they use the session cookie and CSRF protection. Keep `throttle:60,1` unless a spec sets a different limit.
10. **Use HTTPS in production.** The production Docker template requires HTTPS for the bank API and serves the application over LAN TLS.

## 7. How to make a change

### 7.1 Choose the work and read the record

1. Find the feature in `docs/scope/scope.md`.
2. Read its spec under `docs/specs/`.
3. Read the nearest `AGENTS.md` and the matching skill in `.agents/skills/`.
4. If the feature has a load bearing decision that is not recorded, stop and run `/architect`.
5. If the work is a bug, reproduce it with a failing test before you change code.

A feature is done only when its acceptance criteria are met, its scope boxes are ticked, its tests pass, and its release or changelog entry exists.

### 7.2 Add a BFF endpoint

Follow the existing master data endpoints as the pattern.

1. **Update the contract first.** Add the path, request schema, response schema, and error responses to `openapi/openapi.yaml`.
2. **Add the route.** Put it in `routes/web.php` under the correct group. Use the full `auth`, `active`, `password.changed`, role, and throttle stack.
3. **Add a FormRequest.** Trim string inputs in `prepareForValidation()` and validate with explicit rules. Return `422 VALIDATION_ERROR` through the shared envelope.
4. **Add a controller.** Use `App\Http\Concerns\ApiResponse` and `App\Enums\ApiErrorCode`. Do not invent a second response shape.
5. **Put business logic in a service.** Keep controllers thin. Use constructor injection and explicit return types.
6. **Write the audit row.** If the endpoint exposes balances or changes customer state, write an `ActivityLog` row with minimal metadata.
7. **Generate the frontend types.** Run `pnpm run api:types`, then update `resources/js/types/api.ts` if the handwritten wrapper types need a new union or alias.
8. **Use Wayfinder and `apiRequest()`.** Do not hardcode URLs or use raw `fetch` in a page.
9. **Add Pest coverage.** Cover authentication, role denial, validation, success envelope, error envelope, and the audit row. Add a test for any security boundary you touched.
10. **Run the gates.** Run the narrowest tests first, then `composer ci:check` and `pnpm run check`.

### 7.3 Add an Inertia page

1. Create the page under `resources/js/pages/`.
2. Add a layout branch in `resources/js/lib/layoutResolver.ts` if the page starts a new area.
3. Use Wayfinder helpers from `@/routes` or `@/actions` for links and form targets.
4. Use `apiRequest()` from `@/lib/apiClient` for `/bff/*` calls.
5. Use `useAuth()` for role and `must_change_password` checks.
6. Write user facing text in Indonesian. Keep code identifiers, types, comments, and tests in English.
7. Use the shared `shadcn-vue` components before you create a new one.
8. Add Vitest coverage for pure logic, guards, and copy contracts. Add a Pest page test when the page depends on server state or middleware.
9. Run `pnpm run check`, `pnpm run types:check`, and `pnpm test`. Run `pnpm run build` before the Pest page tests.

### 7.4 Change the database

1. Record the decision in the spec first. Do not add a table or column without a spec.
2. Create the migration with `php artisan make:migration`.
3. Update the model casts, fillable fields, hidden fields, and relationships.
4. Add or update a factory and seeder. Use factories in tests, not hand built rows.
5. Keep the SQLite test schema and MySQL production schema in parity.
6. Add a regression test for constraints, defaults, and append only behavior.
7. Run `php artisan migrate:fresh --seed` locally, then the full Pest suite.

`DB::prohibitDestructiveCommands()` blocks destructive database commands in production. Do not remove that guard.

### 7.5 Change authentication or roles

Authentication changes carry the highest risk. Read spec 0005 first.

1. Decide the rule in the spec. Write the acceptance criteria and the failure behavior.
2. Update the middleware, route group, or Fortify provider.
3. Update `AuthActivityAuditListener` if a new auth event needs an audit row.
4. Update the Inertia shared props and `resources/js/types/auth.ts` if the frontend needs a new field.
5. Add tests for the happy path, the denied path, the inactive account, the roleless account, the invalid role code, and the forced password state.
6. Run the full `composer ci:check` gate.

Do not add a second auth system. Fortify remains the login, throttle, and optional staff two factor pipeline.

## 8. Testing and quality gates

### Test layers

- **Pest feature tests** cover HTTP routes, middleware, validation, auth, BFF envelopes, database behavior, and Inertia page responses.
- **Pest unit tests** cover pure classes and enums.
- **Vitest tests** cover frontend guards, layout resolution, copy contracts, and pure helpers.
- **PHPStan level 7** covers `app/`, `bootstrap/app.php`, `config/`, `database/`, and `routes/`.
- **Pint** enforces PHP formatting.
- **Vite Plus `vp check`** enforces frontend lint and formatting with warnings denied and type aware rules.
- **`pnpm run api:check`** proves the generated OpenAPI types match the contract.

### Test data

Use model factories and their named states. Do not create rows by hand when a factory exists. Keep test data deterministic. Use `RefreshDatabase` for database tests and `Http::fake()` for outbound HTTP.

### What to test

Test the changed behavior and its important failure modes. For security work, test the denial path, not only the success path. For copy or layout only changes, a new test is usually not needed unless the copy is a contract.

### Common gate failures

| Symptom                                  | Fix                                                                 |
| ---------------------------------------- | ------------------------------------------------------------------- |
| `Unable to locate file in Vite manifest` | Run `pnpm run build`                                                |
| OpenAPI types are out of date            | Run `pnpm run api:types`                                            |
| Wayfinder helper is missing              | Run `pnpm run build` or `pnpm run dev` so the plugin regenerates it |
| `vp check` reports formatting            | Run `pnpm run check:fix`                                            |
| Pint reports formatting                  | Run `vendor/bin/pint --dirty --format agent`                        |
| PHPStan reports a type error             | Fix the type, do not widen the baseline                             |
| Pest fails only on a clean checkout      | Build assets first, then rerun                                      |
| Vitest fails on a guard or layout        | Read the test contract before changing the implementation           |

## 9. Release process

The project uses `0.x.y` versions. Add a minor version for a feature release and a patch version for fixes.

1. Confirm the feature is done in `docs/scope/scope.md` and its spec is `Accepted`.
2. Add an entry to `CHANGELOG.md`. Match the existing sections: Added, Changed, Fixed, Security, and Upgrade notes.
3. Write a user facing release note in `docs/releases/<version>.md`. Lead with what users can do, then improvements, fixes, breaking changes, upgrade notes, and known follow ups.
4. Tick the `Document it` box for the feature in the scope.
5. Run `pnpm run build`, `composer ci:check`, and `pnpm run check`.
6. Record the test counts and any deployment prerequisite in the release note.
7. Commit the release documentation with the code. The repository does not use git tags yet. If you introduce tags, tag the release commit only after CI passes.

The latest documented release is `v0.5.0`. It covers the Indonesian visual system, the light only interface, offline fonts, the shared kiosk shell, and the formatter helpers.

## 10. Operations and deployment

### Production environment checklist

- `APP_ENV=production`
- `APP_DEBUG=false`
- A strong `APP_KEY`
- The production database credentials
- `SESSION_LIFETIME=540`
- `TRUSTED_PROXIES` set to the Docker subnet, never `*`
- `MASTER_DATA_DRIVER=http`
- A valid `MASTER_DATA_HTTP_BASE_URL` over HTTPS
- `MASTER_DATA_HTTP_VERIFY_TLS=true`
- `BANK_API_CA_CERT` when the bank uses a private CA
- `SEED_SUPER_ADMIN_PASSWORD` set before the first production seed
- `SEED_DEV_SAMPLES=false`
- LAN TLS certificates trusted by the kiosks and staff workstations

### Deploy steps

1. Build the frontend assets with `pnpm run build`.
2. Build the Docker images.
3. Run `php artisan migrate --force`.
4. Run the seeders only when you need the baseline roles, settings, or the first Super Admin.
5. Run `php artisan optimize` to cache config, routes, and views.
6. Check `/up` for the readiness probe.
7. Sign in as a staff user, open `/dashboard`, and make one BFF call.
8. Sign in as a lobby device, open `/receipt-generator`, and confirm the back office sidebar is absent.
9. Confirm a failed login and a successful login both write an `activity_logs` row.

### Backups and recovery

Back up the database before a migration or a release. Keep the private CA key offline. Do not mount the CA key into the application or Nginx containers. Test the restore path before you need it.

## 11. Troubleshooting

| Symptom                                          | Likely cause                                                                 | Action                                                                               |
| ------------------------------------------------ | ---------------------------------------------------------------------------- | ------------------------------------------------------------------------------------ |
| Login succeeds but the page bounces to `/login`  | The account is inactive, soft deleted, roleless, or has an invalid role code | Check `users.is_active`, `users.deleted_at`, and the role code                       |
| Staff gets `403` on `/receipt-generator`         | Staff are not allowed on the kiosk route                                     | Use `/dashboard` for staff                                                           |
| Lobby device gets `403` on `/dashboard`          | Lobby devices are not allowed on staff routes                                | Use `/receipt-generator`                                                             |
| A temporary password user is stuck               | `must_change_password` is true                                               | Complete `/password/force-change` or clear the flag through the provisioning process |
| BFF returns `401 UNAUTHENTICATED`                | Session expired, account invalid, or CSRF token missing                      | Sign in again and use `apiRequest()`                                                 |
| BFF returns `403 FORBIDDEN`                      | Role or projection is not allowed, or the password change is incomplete      | Check the route middleware and the requested projection                              |
| BFF returns `419`                                | CSRF token mismatch                                                          | Refresh the page and retry through `apiRequest()`                                    |
| BFF returns `502` or `504` on master data        | Bank API configuration, TLS, timeout, or upstream failure                    | Check `config/bpr.php`, the base URL, the CA, and the bank API health                |
| Master data returns no balances for a kiosk      | The kiosk projection is `pre_pin` or `deposit_only`                          | That is expected before PIN verification                                             |
| `pnpm run check` reports `.agents` files         | The Vite Plus ignore list changed                                            | Keep `.agents/**` in the `lint` and `fmt` ignore lists                               |
| `php artisan test` fails with a missing manifest | Assets were not built                                                        | Run `pnpm run build`                                                                 |
| `php artisan migrate` refuses to run             | Production destructive command guard                                         | Use the correct production migration path, not a destructive command                 |

## 12. Where to look

| Question                          | File                                                                                                      |
| --------------------------------- | --------------------------------------------------------------------------------------------------------- |
| What are we building next?        | `docs/scope/scope.md`                                                                                     |
| Why was a feature built this way? | `docs/specs/<feature>/rationale.md`                                                                       |
| How was a feature verified?       | `docs/specs/<feature>/verify.md`                                                                          |
| What did the last review find?    | `docs/reviews/`                                                                                           |
| What changed in a release?        | `CHANGELOG.md` and `docs/releases/`                                                                       |
| How do I run the Docker stack?    | `docs/guides/docker-nginx-https.md`                                                                       |
| How does master data work?        | `docs/guides/master-data-bridge.md`                                                                       |
| What are the UI rules?            | `design.md`                                                                                               |
| What are the AI agent rules?      | `AGENTS.md` and `resources/js/AGENTS.md`                                                                  |
| How is auth wired?                | `routes/web.php`, `bootstrap/app.php`, `app/Providers/FortifyServiceProvider.php`, `app/Http/Middleware/` |
| How are BFF responses shaped?     | `app/Http/Concerns/ApiResponse.php`, `app/Enums/ApiErrorCode.php`, `openapi/openapi.yaml`                 |
| How are audit rows written?       | `app/Listeners/AuthActivityAuditListener.php`, `app/Models/ActivityLog.php`                               |

## 13. Change checklist

Use this before you open a pull request.

- [ ] The feature or fix has a spec or a recorded decision.
- [ ] I read `AGENTS.md`, the nearest nested `AGENTS.md`, and the matching skill.
- [ ] The route group has the full `auth`, `active`, `password.changed`, and `role:` stack.
- [ ] The BFF contract is updated in `openapi/openapi.yaml`.
- [ ] The generated OpenAPI types and Wayfinder helpers are current.
- [ ] The frontend uses `apiRequest()` and Wayfinder helpers.
- [ ] User facing copy is in Indonesian.
- [ ] Kiosk pages do not mount `AppLayout`.
- [ ] No public sign up, reset, verification, passkey, or self deletion link was added.
- [ ] No secret, PIN, password, or customer PII is logged or returned outside the approved projection.
- [ ] Behavior changes have a regression test, including the denial path.
- [ ] `pnpm run build` ran before the full Pest suite.
- [ ] `composer ci:check` passes.
- [ ] `pnpm run check` passes.
- [ ] `CHANGELOG.md` and the release note are updated when this is a release.
- [ ] The scope and spec statuses are current.

## 14. Current boundaries and next work

The current release covers closed auth, role isolation, forced password change, the master data bridge, and the Indonesian interface foundation. The rest of the product is still planned.

- Feature 7 is done. The Indonesian visual system and shared kiosk shell are in place, and Feature 9 will replace the temporary kiosk `Keluar` button with the Admin Exit Modal.
- Feature 8 will add the single QR generator and PDF sheet.
- Feature 9 will add lobby device single session locking, full screen enforcement, disabled self sign out, and the hidden Admin Exit Modal. Until then, a lobby device can still use `POST /logout`.
- Feature 10 will add the kiosk QR scan, account entry, and PIN gate.
- Feature 11 will add the deposit and withdrawal slip and thermal print flow.
- Feature 15 will add Super Admin account management and password resets that revoke active sessions. Until then, account provisioning and password resets are manual.
- The live bank API cutover still needs the final endpoint paths, request body keys, auth scheme, token, and private CA configuration.

When a feature moves, update `docs/scope/scope.md` through the owning skill. Do not let the plan drift from the code.
