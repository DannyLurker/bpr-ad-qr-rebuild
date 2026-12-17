<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.4. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:

- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `pnpm run build` or ask the user to run `pnpm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
    - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== wayfinder/core rules ===

# Laravel Wayfinder

Use Wayfinder to generate TypeScript functions for Laravel routes. Import from `@/actions/` (controllers) or `@/routes/` (named routes).

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

=== inertia-vue/core rules ===

# Inertia + Vue

Vue components must have a single root element.

- IMPORTANT: Activate `inertia-vue-development` when working with Inertia Vue client-side patterns.

</laravel-boost-guidelines>

## Project

BPR Agra Dhana QR is an internal bank lobby application on a private LAN. Customers scan an encrypted QR code or type an account identifier, verify a six digit PIN, and print deposit or withdrawal slips on thermal printers. Staff manage QR sheets, balances, PIN resets, and kiosk sessions from a secured back office. The application is never deployed to the public internet and has no public sign up.

## Before you start

1. Read this file, then `guidance.md` for the human maintainer workflow.
2. Read the nearest nested `AGENTS.md` for the area you will change. Frontend work starts with `resources/js/AGENTS.md`.
3. Read the matching spec under `docs/specs/` and the feature row in `docs/scope/scope.md`. If a load bearing decision is missing, stop and use `/architect`.
4. Activate the matching skill from `.agents/skills/` before coding. Use `laravel-best-practices` for backend PHP, `testing-best-practices` for tests, `wayfinder-development` for route helpers, `inertia-vue-development` for Inertia and Vue, `fortify-development` for auth, and `tailwindcss-development` for UI work.
5. Run the narrowest test first, then the full gate before you finish.

## Stack

- **Language / Runtime**: PHP 8.4 (composer `^8.3`), TypeScript (`vue-tsc`)
- **Framework**: Laravel 13, Inertia v3, Vue 3, Laravel Fortify
- **Key dependencies**: `tailwindcss` v4, `reka-ui` (`shadcn-vue`), `laravel/wayfinder`, `larastan/larastan` (level 7), `pestphp/pest` v5, `laravel/pint`
- **Package manager**: `pnpm` (`pnpm-workspace.yaml`) and Composer

## Build approach

Tracer Bullet (vertical slices built end to end through database, BFF routes, OpenAPI contract, Vue interface, and audit logs so each slice works as it lands).

## Architecture map

- `routes/web.php` owns every Inertia page, Fortify entry point, and `/bff/*` JSON route. Keep BFF routes in this file.
- `app/Http/Controllers/Bff/` and `app/Services/` hold the server side BFF flow. The Vue client never calls the bank master API directly.
- `openapi/openapi.yaml` is the single API contract. `resources/js/types/open-api.d.ts` and Wayfinder helpers are generated; never hand edit them.
- `resources/js/pages/` holds Inertia pages. `resources/js/lib/layoutResolver.ts` maps page names to layouts.
- `app/Http/Middleware/` holds the auth and role guards. `bootstrap/app.php` registers aliases and the global `web` stack.
- `app/Listeners/AuthActivityAuditListener.php` and `app/Models/ActivityLog.php` own the append only audit trail.
- `docs/specs/` holds decisions, `docs/scope/scope.md` holds the plan, `docs/reviews/` holds review records, `docs/releases/` holds release notes, and `docs/guides/` holds operations guides.

## Security invariants

- Authentication is closed. Public registration, self service password reset, email verification, passkeys, and profile self deletion stay disabled. Do not add UI links or routes for them.
- Roles are `super_admin`, `admin`, and `lobby_device`. Staff use `/dashboard` and `/settings/*`; lobby devices use `/receipt-generator`; `/bff/*` is shared by all three roles. Never widen a route without a spec.
- Protected routes carry `auth`, `active`, `password.changed`, and a `role:` guard. BFF routes also carry `throttle:60,1`.
- `must_change_password` accounts may only reach `/password/force-change` and `POST /logout` until they set a different valid password.
- Deactivated, soft deleted, roleless, or invalid role accounts are revoked on their next request (`302 /login` on web, `401 UNAUTHENTICATED` on BFF). Treat a corrupted role code as invalid, never as a server error.
- Profile email is immutable in this slice. Validate only `name`; ignore submitted email values.
- Never log plaintext passwords, temporary passwords, PINs, recovery codes, two factor secrets, or customer PII. Audit metadata must stay minimal.
- Master data projections are enforced server side. Never request, render, cache, or persist balances or unmasked customer data outside the projection the server returned.
- Customer PIN status and reset use existing `customer_pins` records only; bank lookup availability never gates a reset, and a reset never provisions a missing PIN row.
- Customer balance lookups are not persisted locally; only Super Admin receives account and balance details, while Admin receives the CIF and customer name.
- `X-Forwarded-For` is trusted only through `config/trustedproxy.php` and Nginx. Do not trust arbitrary proxy headers.

## Workflow and definition of done

- Plan with `/scope`, design with `/architect`, build with `/develop`, prove with `/check verify`, lock with `/test`, review with `/check review`, write with `/document`, and close with `/sync`.
- A feature is done only when its spec acceptance criteria are met, its scope boxes are ticked, its tests pass, and its release or changelog entry exists.
- Behavior changes need a regression test. Copy, styling, and layout only changes do not.
- Run `pnpm run build` before the full Pest suite on a clean checkout; Inertia page tests need `public/build/manifest.json`.
- Before you finish, run the narrowest tests, then `composer ci:check` and `pnpm run check` when the change touches both backend and frontend. Fix formatting with `vendor/bin/pint --dirty --format agent` and `pnpm run check:fix`.
- Update `CHANGELOG.md` and `docs/releases/<version>.md` for a release. Update `docs/specs/` and `docs/scope/scope.md` through the owning skill, not by hand.

## Commands

```bash
# Install
composer install && pnpm install

# Dev server
composer dev

# Build
pnpm run build

# Lint, format & static checks
pnpm run check
pnpm run check:fix
pnpm run api:types
pnpm run api:check
pnpm run types:check
composer types:check
vendor/bin/pint --dirty --format agent

# Test
pnpm test
composer test
composer ci:check
```

Run `pnpm run build` before the full Pest suite on a clean checkout. Inertia page tests need `public/build/manifest.json`.

## Specs

Stored in `docs/specs/`. Format: `docs/specs/NNNN-title/index.md`, with `rationale.md` and `verify.md` beside it. A spec starts `Proposed`, moves to `In Progress` when build starts, and becomes `Accepted` when the feature is done. The feature plan and status live in `docs/scope/scope.md`.

## Rules

- User facing UI text must be in Indonesian; code, tests, docs, and developer terms must be in English.
- All frontend builds and checks use `pnpm` with Vite Plus (`pnpm run check` enforces `denyWarnings: true`, `typeAware: true`, and `vp fmt` formatting).
- PHP static analysis runs via `composer types:check` (`phpstan analyse` at level 7 across `app/`, `bootstrap/app.php`, `config/`, `database/`, `routes/`).
- Every `/bff/*` JSON endpoint lives in `routes/web.php` using `App\Http\Concerns\ApiResponse`, `App\Enums\ApiErrorCode`, and `openapi/openapi.yaml` (`pnpm run api:check` and `pnpm test` run inside `composer ci:check`).
- Closed auth and role isolation must stay in place. Do not add public signup, self service password reset, email verification, passkeys, or profile self deletion.
- The Vue frontend never calls the bank master API directly. Use the Laravel BFF and the server enforced projection.
- Never log or return plaintext passwords, PINs, recovery codes, two factor secrets, or customer PII outside the approved projection.
- Use Wayfinder helpers and `apiRequest()` for `/bff/*` calls. Never hand edit generated Wayfinder or OpenAPI files.
- Build UI to `design.md`. Kiosk pages use `kiosk/*` and never mount `AppLayout`.
- Don't use outline offset for styling
- For file like controllers, services, or even the files that are meant for frontend, don't make it across to 500 lines if it's not important, always try to put something into component.
- always differentiate the code position between UI and state. Put state on composables folder
- Just sse shadcn UI if there's a component of it instead of building with native syntax

## Agent skills

- [architect](.agents/skills/architect/), [develop](.agents/skills/develop/), [check](.agents/skills/check/), [test](.agents/skills/test/), [document](.agents/skills/document/), [sync](.agents/skills/sync/), [scope](.agents/skills/scope/), [audit](.agents/skills/audit/), and [debug](.agents/skills/debug/): the project workflow skills.
- [laravel-best-practices](.agents/skills/laravel-best-practices/): Laravel backend PHP, Eloquent models, migrations, and query conventions
- [testing-best-practices](.agents/skills/testing-best-practices/): Pest and Laravel test design, isolation, and review guidelines
- [wayfinder-development](.agents/skills/wayfinder-development/): Laravel Wayfinder typed controller and route functions
- [fortify-development](.agents/skills/fortify-development/): Fortify auth, login, two factor, and password flows
- [inertia-vue-development](.agents/skills/inertia-vue-development/): Inertia v3 and Vue client patterns
- [tailwindcss-development](.agents/skills/tailwindcss-development/): Tailwind v4 and UI work
- Declined: openapi-typescript / OpenAPI Agent Skills and MCP servers (per spec 0003)

## Documentation map

- `docs/scope/scope.md`: feature plan and status.
- `docs/specs/`: accepted decisions, rationale, and verification records.
- `docs/guides/`: operations guides for Docker and Nginx, master data, and related setup.
- `docs/reviews/`: independent review records.
- `docs/releases/`: user facing release notes.
- `design.md`: BPR Agra Dhana visual system.
- `guidance.md`: human maintainer guide for setup, architecture, testing, release, and operations.

## Context files

- [resources/js/pages/customers/AGENTS.md](resources/js/pages/customers/AGENTS.md): Customer lookup and local PIN support pages
- [resources/js/AGENTS.md](resources/js/AGENTS.md) (Frontend Inertia v3, Vue 3, `shadcn-vue`, and Wayfinder conventions)
- [guidance.md](guidance.md) (Human maintainer guide)

_Drafted by /audit from the repo, worth a quick human pass. Edit freely: once a line stops matching this draft, later runs treat it as curated and will flag rather than overwrite it._
