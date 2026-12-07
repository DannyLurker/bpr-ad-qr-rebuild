# 0006. Indonesian UI and Kiosk Design System

**Date**: 2026-12-07
**Status**: Proposed

## Summary

This spec upgrades the starter kit interface into a cohesive visual system for BPR Agra Dhana using `design.md` as the single design source. It locks the whole application to light mode, bundles `Inter`, `Montserrat`, and `Archivo Black` font files locally so branch networks never depend on internet font servers, and translates all back office, login, and settings screens into formal Indonesian. It also establishes a shared `KioskLayout` with large touch targets (`56px`), keyboard and scanner support, and an isolated bottom left status slot ready for the upcoming lobby device exit modal.

## Requirements

**User stories**:

- As an `Admin` or `Super Admin`, I want every back office screen, login page, and settings panel to use BPR Agra Dhana colors, typography, and natural Indonesian labels so staff can work quickly without confusing English starter kit leftovers.
- As a `Lobby Device` operator or bank customer, I want the `/receipt-generator` kiosk shell to enforce light high contrast surfaces, large `56px` touch targets, and clear focus rings without exposing any back office links or profile menus.
- As a system operator on a private branch LAN, I want all fonts, logo assets, and UI components (`shadcn-vue` and `Vue Bits`) stored directly inside the repository with zero external CDN requests or unverified packages.

**Acceptance criteria**:

- **AC-1**: `resources/fonts/` stores static `.woff2` files for `Inter`, `Montserrat`, and `Archivo Black` loaded via `@font-face` in `resources/css/app.css` (removing `@fonts` Bunny Fonts loading from `resources/views/app.blade.php`), and `resources/css/app.css` defines BPR Agra Dhana Tailwind CSS v4 `@theme inline` tokens (`--color-brand-red: #c8000a`, `--color-brand-red-dark: #9e0008`, `--color-brand-gold: #e6b800`, `--color-brand-orange: #ff8a00`, semantic status colors, `--brand-gradient`, `tabular-nums` helper utility, and `#ff8a00` focus ring styling) aligned with `design.md`.
- **AC-2**: The entire application enforces light mode only: `App\Http\Middleware\HandleAppearance` shares `'light'`, `resources/views/app.blade.php` sets `<html lang="id">` without inline `.dark` detection scripts or `html.dark` CSS rules, `resources/js/composables/useAppearance.ts` always resolves `'light'` and removes any `.dark` class, `resources/js/layouts/settings/Layout.vue` omits the `Tampilan` tab from settings navigation, and `GET /settings/appearance` (`appearance.edit`) stays reachable for `super_admin` and `admin` rendering a read only Indonesian `Tema Terang` policy notice in `resources/js/pages/settings/Appearance.vue` with no theme toggle.
- **AC-3**: `resources/js/components/AppLogoIcon.vue` and `resources/js/components/AppLogo.vue` replace the Laravel starter kit mark with a crisp inline SVG interlocking `AD` monogram and `BPR Agra Dhana` wordmark matching `design.md` (keeping `public/images/logo-ad-monochrome.png` for monochrome and print uses), and `resources/js/app.ts` sets `BPR Agra Dhana` as fallback app title, `#C8000A` for the Inertia progress indicator, and maps `kiosk/*` pages to `KioskLayout`.
- **AC-4**: `AppSidebar.vue`, `AppSidebarLayout.vue`, `AuthSimpleLayout.vue` (wrapped by `AuthLayout.vue` with `AppLogo`), `settings/Layout.vue`, `UserMenuContent.vue`, `NavUser.vue`, and `AppSidebarHeader.vue` render formal Indonesian labels with `44px` (`min-h-11`) minimum interactive targets; `AppSidebar.vue` removes the starter kit `Repository` and `Documentation` links and shows only implemented role accessible items (`Beranda` and `Pengaturan` for `admin` and `super_admin`); and `resources/js/pages/Dashboard.vue` removes `console.log` and `PlaceholderPattern` cards in favor of an Indonesian `Beranda` readiness panel showing the signed in staff member and role.
- **AC-5**: `resources/js/layouts/KioskLayout.vue` provides a responsive landscape first (`1024x768` and larger, graceful down to tablet widths) kiosk shell with white canvas, brand header, `56px` (`min-h-14`) minimum touch targets on kiosk action buttons, `2px` `brand-orange` focus rings (`2px` offset) supporting both keyboard or barcode scanner inputs during development and camera scanning later, `select-none` on static chrome and buttons while keeping inputs selectable, `@media (prefers-reduced-motion: reduce)` safety, zero back office navigation or user profile menus, a dedicated bottom left `#status` slot ready for Feature #9's Admin Exit Modal, and `resources/js/pages/kiosk/ReceiptGenerator.vue` wraps inside `KioskLayout` while keeping Feature #6's temporary `Keluar` button clearly marked for removal in Feature #9.
- **AC-6**: All existing starter kit auth, settings, and shared UI components (`Login.vue`, `TwoFactorChallenge.vue`, `ConfirmPassword.vue`, `Profile.vue`, `Security.vue`, `ManageTwoFactor.vue`, `TwoFactorSetupModal.vue`, `TwoFactorRecoveryCodes.vue`, `PasswordInput.vue`, `AlertError.vue`) display formal Indonesian text and Indonesian `aria-label` attributes; `resources/js/lib/formatters.ts` exports `formatRupiah`, `formatDateId`, and `formatTimeWib` utilities; and `design.md` documents the Tailwind v4 token map, `components/bits/` (`Vue Bits`) copy in convention with reduced motion rules, touch target rules, and the Indonesian UI copy glossary.
- **AC-7**: Automated tests (`RouteIsolationTest` keeping `appearance.edit` isolation, Vitest unit tests for `formatters.ts` and light mode `useAppearance`, and feature checks on Indonesian Inertia views) plus `composer ci:check` (`pint`, `phpstan`, `api:check`, `vp check`, `vue-tsc`, `vp test run`, `pest`) pass cleanly.

## Decision

**Chosen option**: Option 1: In place CSS v4 token replacement, static local fonts, shared `KioskLayout` shell, and full Indonesian UI pass grounded in `design.md`.

Upgrade `resources/css/app.css`, `resources/views/app.blade.php`, existing `AppLayout` and `AuthLayout` shells, and starter kit pages directly to BPR Agra Dhana tokens and formal Indonesian copy while adding `resources/js/layouts/KioskLayout.vue`, static `.woff2` fonts in `resources/fonts/`, and `resources/js/lib/formatters.ts` with zero new npm or Composer dependencies.

**Implementation skills**: `tailwindcss-development` (`laravel/boost`, `.agents/skills/tailwindcss-development/`) · `inertia-vue-development` (`laravel/boost`, `.agents/skills/inertia-vue-development/`) · `wayfinder-development` (`laravel/boost`, `.agents/skills/wayfinder-development/`) · `testing-best-practices` (`laravel/boost`, `.agents/skills/testing-best-practices/`)

## Rationale

Reasoning and options: see [rationale.md](rationale.md).

## Feature design

**Data model sketch**:

This feature introduces zero database tables, columns, or migrations. All state is presentation configuration, Inertia shared props already defined in spec `0005` (`auth.user`, `name`, `flash.toast`), and static frontend assets.

**UI surface and layout architecture**:

| Surface / Layout                          | Target pages                                                                                | Key visual & ergonomic rules                                                                                                                                                                                                                                        | Role scope                |
| ----------------------------------------- | ------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------- |
| `AuthLayout.vue` (`AuthSimpleLayout.vue`) | `auth/Login`, `auth/ForcePasswordChange`, `auth/TwoFactorChallenge`, `auth/ConfirmPassword` | White canvas (`#FFFFFF`), centered card (`max-w-sm`), `AppLogo` header, `brand-red` primary buttons (`44px` min height), `brand-orange` focus ring                                                                                                                  | Public guest / staff auth |
| `AppLayout.vue` (`AppSidebarLayout.vue`)  | `Dashboard` (`Beranda`), future Slice 1 to Slice 3 staff pages                              | Persistent sidebar (`Beranda`, `Pengaturan`), breadcrumbs header, `UserMenuContent` (`Pengaturan`, `Keluar`), `44px` min interactive height, `Toaster`                                                                                                              | `super_admin`, `admin`    |
| `settings/Layout.vue`                     | `settings/Profile`, `settings/Security` (and direct `settings/Appearance` policy page)      | Nested nav tabs (`Profil`, `Keamanan` only; `Tampilan` tab omitted) inside `AppLayout`                                                                                                                                                                              | `super_admin`, `admin`    |
| `KioskLayout.vue`                         | `kiosk/ReceiptGenerator` and future Slice 1 kiosk steps                                     | Landscape first (`1024x768+`, responsive down to tablet), light canvas, top bar with `AppLogo` and temporary `Keluar` slot (flagged for Feature #9 removal), `56px` min button height, bottom left `#status` slot, `select-none` on static chrome, zero staff links | `lobby_device`            |

**Design token and component conventions**:

1. **Tailwind CSS v4 tokens (`resources/css/app.css`)**:
    - Map `@theme inline` colors so `shadcn-vue` semantic tokens (`--primary` -> `#c8000a`, `--primary-foreground` -> `#ffffff`, `--destructive` -> `#b91c1c`, `--border` -> `#e5e7eb`, `--ring` -> `#ff8a00`, `--background` -> `#ffffff`, `--foreground` -> `#111827`, `--muted` -> `#f9fafb`, `--muted-foreground` -> `#6b7280`, `--sidebar-primary` -> `#c8000a`) match `design.md` while keeping custom `brand-red`, `brand-red-dark`, `brand-gold`, and `brand-orange` utility classes available.
    - Define `--brand-gradient: linear-gradient(180deg, #e6b800 0%, #ff8a00 100%)` for decorative accents, top card borders, and badges only (never body text).
    - Provide `@media (prefers-reduced-motion: reduce)` guards disabling decorative transitions and animations.
2. **Self hosted typography (`resources/fonts/`)**:
    - Commit `.woff2` font files for `Inter` (400, 500, 600, 700), `Montserrat` (700), and `Archivo Black` (400/800 display) under `resources/fonts/` and register `@font-face` rules with `font-display: swap` in `resources/css/app.css`.
    - Enforce `font-variant-numeric: tabular-nums` (`tabular-nums`) for all currency amounts, account numbers, CIFs, dates, and timestamps.
3. **`shadcn-vue` and `Vue Bits` component conventions**:
    - Base interactive primitives stay under `resources/js/components/ui/` (`shadcn-vue` `new-york` style, `reka-ui`, `lucide` icons, excluded from `vp check` per `vite.config.ts`).
    - Source owned `Vue Bits` motion or decorative components go under `resources/js/components/bits/` only when a feature slice requires them (deferred from empty scaffolding in this slice), must include `@media (prefers-reduced-motion: reduce)` fallbacks, and must never block kiosk form submission or focus visibility.
4. **Indonesian formatting helpers (`resources/js/lib/formatters.ts`)**:
    - `formatRupiah(amount: number): string` formats Indonesian Rupiah using `id-ID` grouping (for example `Rp 1.500.000`, zero decimals by default with explicit negative sign handling).
    - `formatDateId(input: Date | string): string` formats dates in Indonesian short month style (for example `07 Des 2026`).
    - `formatTimeWib(input: Date | string): string` formats 24 hour time in `Asia/Jakarta` with `WIB` suffix (for example `15:41 WIB`).

**Value sourcing**:

| Action                                        | Value produced / displayed                 | Source                                                                                                                               |
| --------------------------------------------- | ------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------ |
| Theme state on SSR and client hydration       | `'light'` class state                      | Hardcoded `'light'` in `HandleAppearance.php` and `useAppearance.ts` (ignoring dark mode cookies and OS media query)                 |
| Document `<html lang>` and `<title>`          | `lang="id"` and `<Title> - BPR Agra Dhana` | `resources/views/app.blade.php` (`lang="id"`) and `resources/js/app.ts` fallback `'BPR Agra Dhana'`                                  |
| Signed in staff summary on `Dashboard.vue`    | User name and Indonesian role name         | Inertia shared prop `page.props.auth.user` (`name`, `role.name`) defined in spec `0005`                                              |
| Formatted currency, dates, and WIB times      | `Rp ...`, `DD MMM YYYY`, `HH:mm WIB`       | `resources/js/lib/formatters.ts` using `Intl.NumberFormat('id-ID')` and `Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Jakarta' })` |
| Kiosk device identity in `KioskLayout` header | Device name and role label                 | Inertia shared prop `auth.user.name` and `auth.user.role.name` (fallback `'Perangkat Lobi'`)                                         |

**Key invariants**:

- Light mode is invariant across every route; `.dark` CSS variables and OS `prefers-color-scheme: dark` listeners never activate dark surfaces.
- `brand-gold` (`#e6b800`) and `brand-orange` (`#ff8a00`) are never used as body or small label text color on white backgrounds (WCAG contrast requirement from `design.md`).
- `danger` (`#b91c1c`) error states always pair color with an icon or explicit error text so meaning never relies on color alone.
- `KioskLayout` never renders `AppSidebar`, settings links, or staff profile dropdowns; only `lobby_device` pages (`kiosk/*`) resolve to `KioskLayout`.
- Zero external CDN font or script calls are emitted in `resources/views/app.blade.php`.

**Security model**:

- Role isolation defined in spec `0005` (`super_admin` and `admin` -> `AppLayout` + `settings/Layout`, `lobby_device` -> `KioskLayout`, guest -> `AuthLayout`) remains strictly enforced on both Laravel routes and Inertia layout resolution.
- `GET /settings/appearance` stays gated behind `['auth', 'active', 'password.changed', 'role:super_admin,admin']` so `lobby_device` continues receiving `403`.
- Temporary `Keluar` logout link on `kiosk/ReceiptGenerator.vue` stays isolated inside a dedicated header slot marked `TODO(feature-9)` so Feature #9 removes self logout cleanly and replaces it with the 3 click bottom left Admin Exit Modal in `#status`.

**Critical test scenarios**:

- Happy path (light theme & tokens): `HandleAppearance` shares `'light'`, `useAppearance()` always resolves `'light'` even if `localStorage` contains `'dark'`, and `app.blade.php` renders `lang="id"` without `.dark` inline scripts, verifies **AC-1**, **AC-2**.
- Happy path (formatters & branding): `formatRupiah`, `formatDateId`, and `formatTimeWib` format valid, zero, and negative inputs in Indonesian `Asia/Jakarta` locale, and `AppLogo` / `Dashboard` render Indonesian BPR Agra Dhana identity without `PlaceholderPattern`, verifies **AC-3**, **AC-4**, **AC-6**.
- Kiosk layout & temporary exit bridge: `KioskLayout` wraps `kiosk/ReceiptGenerator` with `56px` (`min-h-14`) button sizing, `#status` bottom left slot, zero staff sidebar links, and preserves `data-test="kiosk-logout-button"` until Feature #9, verifies **AC-3**, **AC-5**.
- Auth & route isolation: `RouteIsolationTest` passes with `GET /settings/appearance` returning `200` for `admin`/`super_admin` (`settings/Appearance` light policy notice) and `403` for `lobby_device`, and `composer ci:check` passes cleanly, verifies **AC-2**, **AC-4**, **AC-7**.

## Build plan

Ordered in vertical Tracer Bullet slices across styling, layouts, Indonesian pages, and automated checks:

1. **Slice 1 (Offline fonts, Tailwind v4 tokens, light mode lock, and `design.md` update)**: Add static `.woff2` files for `Inter`, `Montserrat`, and `Archivo Black` under `resources/fonts/`; update `resources/css/app.css` with `@font-face`, BPR Agra Dhana `@theme inline` tokens, `--brand-gradient`, `tabular-nums`, and `prefers-reduced-motion` guards (removing `.dark` variables); update `resources/views/app.blade.php` (`lang="id"`, remove `@fonts` and dark mode script); lock `HandleAppearance.php`, `useAppearance.ts`, and `settings/Appearance.vue` to read only `Tema Terang`; and update `design.md` with Tailwind v4 tokens, `components/bits/` convention, touch rules, and Indonesian copy glossary, satisfies **AC-1**, **AC-2**, **AC-6**.
2. **Slice 2 (Brand identity, `AppLayout`, `AuthLayout`, and `Dashboard` Indonesian upgrade)**: Replace starter kit icons in `AppLogoIcon.vue` and `AppLogo.vue` with the inline SVG `AD` monogram and `BPR Agra Dhana` wordmark (keeping `public/images/logo-ad-monochrome.png`); update `resources/js/app.ts` (`BPR Agra Dhana` fallback title, `#C8000A` progress bar, `KioskLayout` resolver for `kiosk/*`); update `AppSidebar.vue` (remove `Repository` and `Documentation`, keep `Beranda` and `Pengaturan`), `UserMenuContent.vue`, `NavUser.vue`, `AppSidebarHeader.vue`, `AuthSimpleLayout.vue` (add `AppLogo`), and `settings/Layout.vue` (remove `Tampilan` tab); and replace `Dashboard.vue` `PlaceholderPattern` boxes and `console.log` with an Indonesian `Beranda` readiness view, satisfies **AC-3**, **AC-4**.
3. **Slice 3 (Shared `KioskLayout` shell and `ReceiptGenerator` integration)**: Create `resources/js/layouts/KioskLayout.vue` implementing the landscape first (`1024x768+`) light canvas shell, `56px` (`min-h-14`) kiosk button ergonomics, `2px` `brand-orange` focus rings compatible with keyboard and scanner input, `select-none` on static chrome, bottom left `#status` slot for Feature #9, and zero staff links; and update `resources/js/pages/kiosk/ReceiptGenerator.vue` to render inside `KioskLayout` while retaining the temporary `Keluar` button marked for removal in Feature #9, satisfies **AC-3**, **AC-5**.
4. **Slice 4 (Remaining Indonesian translations, `formatters.ts`, and full CI verification)**: Translate `Login.vue`, `TwoFactorChallenge.vue`, `ConfirmPassword.vue`, `Profile.vue`, `Security.vue`, `ManageTwoFactor.vue`, `TwoFactorSetupModal.vue`, `TwoFactorRecoveryCodes.vue`, `PasswordInput.vue`, and `AlertError.vue` to formal Indonesian; implement `resources/js/lib/formatters.ts` (`formatRupiah`, `formatDateId`, `formatTimeWib`); add Vitest unit tests (`formatters.test.ts`, `useAppearance.test.ts`) and Pest feature assertions verifying `settings/Appearance` light policy and Indonesian pages; and run `composer ci:check`, satisfies **AC-2**, **AC-6**, **AC-7**.

## Consequences

**Positive**:

- Branch deployments work completely offline with zero external CDN requests for fonts or UI assets.
- All subsequent slices (QR generator, kiosk PIN gate, deposit/withdrawal slips, back office tables) inherit verified Indonesian tokens, `formatters.ts`, and touch target rules instead of inventing styles per page.
- Kiosk and back office layouts stay cleanly separated at the Inertia layout resolver level.

**Negative / tradeoffs**:

- Committing `.woff2` font binaries increases repository and Vite build asset size slightly compared to system fonts.
- Removing dark mode switching means back office staff cannot toggle a dark theme even in dim rooms, though `design.md` white canvas contrast remains intact.
- Keeping the temporary `Keluar` button on `ReceiptGenerator.vue` leaves a small cleanup dependency that Feature #9 must remove.

**Neutral**:

- `TwoFactorSetupModal.vue` loses its `resolvedAppearance === 'dark'` branch and renders QR setup on the light surface only.
- `AppearanceTabs.vue` is no longer rendered by `Appearance.vue` and can be removed or kept unused without breaking routes.

## Migration plan

**Strategy**: Fix in place across existing starter kit layouts and `resources/css/app.css` (zero database changes or multi deploy coordination required).
**Phases**:

1. Apply offline font assets, CSS v4 tokens, light mode lock, and `design.md` updates while existing pages keep working.
2. Swap layout shells (`AppLayout`, `AuthLayout`, `KioskLayout`), translate pages, and verify `composer ci:check`.
   **Rollback**: Revert the feature branch or commit cleanly via `git` (no data migrations to roll back).
   **Risks**: Missing font weights or stale Tailwind v3 utility classes from `design.md`; mitigated by checking built asset loading and running `vp check` + `vp build` in `composer ci:check`.

## Follow-up

- [ ] `tailwindcss-development` conventions are not yet referenced in root `AGENTS.md` `## Rules` or `resources/js/AGENTS.md`; add a pointer in the appropriate `AGENTS.md` once this feature is built.
- [ ] `inertia-vue-development` conventions are not yet listed in `resources/js/AGENTS.md` `## Agent skills`; add a pointer there alongside `wayfinder-development`.
- [ ] Verify the exact `.woff2` license files and weights for `Inter`, `Montserrat`, and `Archivo Black` when adding them to `resources/fonts/` during Slice 1.
- [ ] Remove the temporary `Keluar` header slot button from `KioskLayout.vue` / `ReceiptGenerator.vue` when implementing Feature #9 (`Lobby device lock, full screen & admin exit`).
- [ ] Reconcile the deferred "Self hosted offline Instrument Sans font" note in `docs/scope/scope.md` once this spec ships (superseded by self hosted `Inter`, `Montserrat`, and `Archivo Black`).
