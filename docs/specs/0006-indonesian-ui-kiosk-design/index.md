# 0006. Indonesian UI and Kiosk Design System

**Date**: 2026-12-07
**Updated**: 2026-12-08
**Status**: In Progress

## Summary

This spec upgrades the starter kit interface into a cohesive visual system for BPR Agra Dhana using `design.md` as the single design source. It locks the whole application to light mode, bundles `Inter`, `Montserrat`, and `Archivo Black` font files locally so branch networks never depend on internet font servers, and translates all back office, login, and settings screens into formal Indonesian. It also establishes a shared `KioskLayout` with large touch targets (`56px`), keyboard and scanner support, and an isolated bottom left status region ready for the upcoming lobby device exit modal. After the RBAC layout refactor, `resources/js/lib/layoutResolver.ts` maps `kiosk/*` pages to `KioskLayout`, and `ReceiptGenerator.vue` renders only its page content inside that shell.

## Notes

1. Always use design.md as the guidance
2. I didn't create the form transaction for Deposit and withdrawal. However, I've exported previous project transaction form for deposit and withdrawal. Keep using it as a reference. And it's only available through Kiosk. other roles are forbidden to make a deposit / withdrawal

## Requirements

**User stories**:

- As an `Admin` or `Super Admin`, I want every back office screen, login page, and settings panel to use BPR Agra Dhana colors, typography, and natural Indonesian labels so staff can work quickly without confusing English starter kit leftovers.
- As a `Lobby Device` operator or bank customer, I want the `/receipt-generator` kiosk shell to enforce light high contrast surfaces, large `56px` touch targets, and clear focus rings without exposing any back office links or profile menus.
- As a system operator on a private branch LAN, I want all fonts, logo assets, and UI components (`shadcn-vue` and `Vue Bits`) stored directly inside the repository with zero external CDN requests or unverified packages.

**Acceptance criteria**:

- **AC-1**: `resources/fonts/` stores static `.woff2` files for `Inter` (400, 500, 600, 700), `Montserrat` (700, 800), and `Archivo Black` (400), with OFL license files and `@font-face` rules in `resources/css/app.css`; `resources/views/app.blade.php` removes the `@fonts` directive and `vite.config.ts` removes the Bunny Fonts `bunny(...)` import and `fonts` option; and `resources/css/app.css` defines the complete BPR Agra Dhana Tailwind CSS v4 token map, the `bg-brand-gradient` utility, and the font family tokens, aligned with `design.md`.
- **AC-2**: The entire application enforces light mode only: `App\Http\Middleware\HandleAppearance` shares `'light'`, `resources/views/app.blade.php` renders `lang="id"` through `app()->getLocale()` with `color-scheme: light` and without inline `.dark` detection scripts or `html.dark` CSS rules, `config/app.php` defaults `locale` to `id`, both env examples keep `APP_LOCALE=id`, `resources/js/composables/useAppearance.ts` always resolves `'light'` and removes any `.dark` class, and every `dark:` utility is removed from `resources/js`. `resources/js/layouts/settings/Layout.vue` omits the `Tampilan` tab, and `GET /settings/appearance` (`appearance.edit`) stays reachable for `super_admin` and `admin` rendering a read only Indonesian policy notice in `resources/js/pages/settings/Appearance.vue` with no theme controls.
- **AC-3**: `resources/js/components/AppLogoIcon.vue` renders a simplified inline SVG interlocking `AD` monogram based on `public/images/logo-ad-monochrome.png` with `currentColor`, `aria-hidden="true"`, and `focusable="false"`; `resources/js/components/AppLogo.vue` wraps the icon and a fixed `BPR Agra Dhana` wordmark in a single root element; `resources/js/lib/layoutResolver.ts` maps `kiosk/*` pages to `KioskLayout`; `resources/js/app.ts` sets `BPR Agra Dhana` as fallback app title and `#C8000A` for the Inertia progress indicator; and `APP_NAME`, `VITE_APP_NAME`, and the `config/app.php` default name are set to `BPR Agra Dhana`.
- **AC-4**: `AppSidebar.vue`, `AppSidebarLayout.vue`, `AuthSimpleLayout.vue` (wrapped by `AuthLayout.vue` with `AppLogo`), `settings/Layout.vue`, `UserMenuContent.vue`, `NavUser.vue`, `NavMain.vue`, and `AppSidebarHeader.vue` render formal Indonesian labels with `44px` (`min-h-11 min-w-11`) minimum interactive targets on the actual controls, including `SidebarTrigger`, `SidebarMenuButton`, `DropdownMenuItem`, and checkbox label wrappers. `AppSidebar.vue` removes the starter kit `Repository` and `Documentation` links and shows only `Beranda` at `/dashboard` and `Pengaturan` at `/settings/profile` for `admin` and `super_admin`; `settings/Layout.vue` shows only `Profil` and `Keamanan`; the unused `NavFooter.vue`, `AppHeader.vue`, and `layouts/app/AppHeaderLayout.vue` are removed; and `resources/js/pages/Dashboard.vue` renders the pinned `Beranda` readiness copy without `console.log` or `PlaceholderPattern`.
- **AC-5**: `resources/js/layouts/KioskLayout.vue` is a single root, responsive landscape first (`1024x768` and larger, graceful down to tablet widths) kiosk shell with white canvas, a header containing `AppLogo`, device identity, and the temporary `Keluar` button, a main default slot, a footer, and a fixed bottom left `#status` region. Kiosk action buttons use `56px` (`min-h-14 min-w-14`) minimum touch targets; focus is an effective `2px solid #ff8a00` indicator with `2px` offset that survives `focus-visible` overrides; `select-none` applies only to static chrome and buttons while inputs remain selectable; `@media (prefers-reduced-motion: reduce)` affects decorative motion only; and there is zero back office navigation or profile menu. `resources/js/lib/layoutResolver.ts` resolves `kiosk/*` to `KioskLayout`, `resources/js/pages/kiosk/ReceiptGenerator.vue` does not import or wrap `KioskLayout`, `AppLayout`, or `AppSidebar`, and the temporary `Keluar` button lives in `KioskLayout` with `data-test="kiosk-logout-button"`, `POST /logout`, `router.flushAll()`, and `TODO(feature-9)`.
- **AC-6**: All existing starter kit auth, settings, and shared UI components (`Login.vue`, `TwoFactorChallenge.vue`, `ConfirmPassword.vue`, `Profile.vue`, `Security.vue`, `ManageTwoFactor.vue`, `TwoFactorSetupModal.vue`, `TwoFactorRecoveryCodes.vue`, `PasswordInput.vue`, `AlertError.vue`, `UserInfo.vue`, `InputError.vue`) display formal Indonesian static text and Indonesian `aria-label` attributes. The already Indonesian `ForcePasswordChange.vue` is checked and aligned. The password toggle in `PasswordInput.vue` loses `tabindex="-1"`, gains `min-h-11 min-w-11`, and uses `Tampilkan kata sandi` / `Sembunyikan kata sandi`. `settings/Layout.vue` uses `aria-label="Pengaturan"`; shared primitives use `Memuat`, `Buka atau tutup sidebar`, and `Navigasi halaman`. Laravel validation and Fortify auth failure messages used by the login, confirm password, two factor, profile, and password update forms are translated through `lang/id/auth.php`, `lang/id/passwords.php`, and `lang/id/validation.php`.
- **AC-7**: `resources/js/lib/formatters.ts` exports `formatRupiah`, `formatDateId`, and `formatTimeWib` with exact, normalized output. `formatRupiah` produces `Rp 1.500.000`, `Rp 0`, and `-Rp 1.500.000` with regular spaces and whole rupiah rounding. `formatDateId` produces `07 Des 2026`. `formatTimeWib` produces `15:41 WIB` and `00:05 WIB` using `hourCycle: 'h23'`. Date only strings are parsed as `Asia/Jakarta` calendar dates, timestamp strings with `Z` or an offset are converted to `Asia/Jakarta`, and invalid dates or non finite amounts throw `RangeError`.
- **AC-8**: The test matrix passes: Pest covers the appearance, kiosk, and dashboard role matrices, `HandleAppearance` sharing `'light'`, `app.blade.php` `lang="id"`, config name and locale, the key Inertia page components and copy, and invalid login and profile update messages in Indonesian; Vitest covers `formatters.ts`, light mode `useAppearance`, `layoutResolver.ts` returning `KioskLayout`, and the closed auth page contracts; source scans prove no `dark:` utilities, no `@custom-variant dark`, no `.dark` block, no `@fonts`, no `bunny`, no `fonts.bunny.net`, no `Instrument Sans`, no `AppearanceTabs`, no `AppHeader`, no `NavFooter`, no `Repository`, no `Documentation`, no `Tampilan`, no `header-actions`, no `console.log` or `PlaceholderPattern` in `Dashboard.vue`, and that the focus overrides are present with no `tabindex="-1"` on the password toggle; manual checks cover `1024x768`, `1280x800`, tablet width, keyboard focus, scanner input, and reduced motion; and `composer ci:check` plus `pnpm run build` pass cleanly.

## Decision

**Chosen option**: Option 1: In place CSS v4 token replacement, static local fonts, shared `KioskLayout` shell, and full Indonesian UI pass grounded in `design.md`.

Upgrade `resources/css/app.css`, `resources/views/app.blade.php`, `vite.config.ts`, `config/app.php`, existing `AppLayout` and `AuthLayout` shells, and starter kit pages directly to BPR Agra Dhana tokens and formal Indonesian copy while adding `resources/js/layouts/KioskLayout.vue`, static `.woff2` fonts in `resources/fonts/`, Indonesian framework messages in `lang/id/`, and `resources/js/lib/formatters.ts` with zero new npm or Composer dependencies.

**Implementation skills**: `tailwindcss-development` (`laravel/boost`, `.agents/skills/tailwindcss-development/`) · `inertia-vue-development` (`laravel/boost`, `.agents/skills/inertia-vue-development/`) · `wayfinder-development` (`laravel/boost`, `.agents/skills/wayfinder-development/`) · `testing-best-practices` (`laravel/boost`, `.agents/skills/testing-best-practices/`)

## Rationale

Reasoning and options: see [rationale.md](rationale.md).

## Feature design

**Data model sketch**:

This feature introduces zero database tables, columns, or migrations. All state is presentation configuration, Inertia shared props already defined in spec `0005` (`auth.user`, `name`, `flash.toast`), static frontend assets, and Laravel language files.

**UI surface and layout architecture**:

| Surface / Layout                          | Target pages                                                                                                                                                                                        | Key visual & ergonomic rules                                                                                                                                                                                                              | Role scope                                  |
| ----------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------- |
| `AuthLayout.vue` (`AuthSimpleLayout.vue`) | `auth/Login`, `auth/ForcePasswordChange`, `auth/TwoFactorChallenge`, `auth/ConfirmPassword`                                                                                                         | White canvas (`#FFFFFF`), centered card (`max-w-sm`), `AppLogo` header, `brand-red` primary buttons (`44px` min height), `brand-orange` focus indicator                                                                                   | Public guest / staff auth                   |
| `AppLayout.vue` (`AppSidebarLayout.vue`)  | `Dashboard` (`Beranda`), future Slice 1 to Slice 3 staff pages                                                                                                                                      | Persistent sidebar (`Beranda`, `Pengaturan`), breadcrumbs header, `UserMenuContent` (`Pengaturan`, `Keluar`), `44px` min interactive height, `Toaster`                                                                                    | `super_admin`, `admin`                      |
| `settings/Layout.vue`                     | `settings/Profile`, `settings/Security` (and direct `settings/Appearance` policy page)                                                                                                              | Nested nav tabs (`Profil`, `Keamanan` only; `Tampilan` tab omitted) inside `AppLayout`                                                                                                                                                    | `super_admin`, `admin`                      |
| `KioskLayout.vue`                         | `kiosk/ReceiptGenerator` and future Slice 1 kiosk steps                                                                                                                                             | Landscape first (`1024x768+`, responsive down to tablet), light canvas, header with `AppLogo`, device identity, temporary `Keluar`, main default slot, footer, fixed bottom left `#status` region, `56px` min action size, no staff links | `lobby_device`                              |
| Shared shell and form components          | `AppLogo`, `AppSidebar`, `NavMain`, `NavUser`, `UserMenuContent`, `AppSidebarHeader`, `PasswordInput`, `AlertError`, `UserInfo`, `ManageTwoFactor`, `TwoFactorSetupModal`, `TwoFactorRecoveryCodes` | Formal Indonesian labels and `aria-label` text, `44px` min interactive height, brand tokens, no starter kit external links                                                                                                                | All roles (kiosk uses only safe components) |

**Kiosk layout contract**:

- `resources/js/lib/layoutResolver.ts` resolves `kiosk/*` to `KioskLayout`. `KioskLayout` is applied automatically by Inertia.
- `KioskLayout.vue` is a single root `flex min-h-dvh flex-col` shell. It renders the header (`AppLogo`, device identity, temporary `Keluar`), main `<slot />`, footer, and a fixed bottom left `#status` region (`bottom-4 left-4 z-40 pointer-events-none` in this slice).
- `ReceiptGenerator.vue` renders only its `<Head>` and page content. It does not import or wrap `KioskLayout`, `AppLayout`, or `AppSidebar`, and it does not render a header, footer, or logout button.
- The temporary `Keluar` button lives in `KioskLayout` with `data-test="kiosk-logout-button"`, `Link` to `logout()`, `method="post"`, `as="button"`, `@click="router.flushAll()"`, `min-h-14 min-w-14`, and a `TODO(feature-9)` comment.
- `#status` is an empty `pointer-events-none` region in this slice. Feature #9 owns its content and pointer events.
- `KioskLayout` never imports `AppLayout`, `AppSidebar`, `settings` routes, or `UserMenuContent`.

**Indonesian copy glossary**:

| Context                 | Pinned Indonesian copy                                                                                                          |
| ----------------------- | ------------------------------------------------------------------------------------------------------------------------------- |
| Sidebar and breadcrumbs | `Beranda`, `Pengaturan`, `Menu`, `Keluar`                                                                                       |
| Settings navigation     | `Pengaturan`, `Kelola profil dan keamanan akun Anda`, `Profil`, `Keamanan`                                                      |
| Appearance policy       | `Tema Terang`, `Aplikasi ini selalu menggunakan tema terang. Tidak ada pilihan tema gelap atau sistem.`                         |
| Dashboard               | `Beranda`, `Selamat datang, {nama}`, `Anda masuk sebagai {peran}.`, `Siap melayani transaksi nasabah.`                          |
| Auth and password forms | `Masuk`, `Kata sandi`, `Konfirmasi Kata Sandi`, `Kode Autentikasi`, `Kode Pemulihan`, `Lanjutkan`, `Kembali`                    |
| Common actions          | `Simpan`, `Batal`, `Tutup`, `Perbarui`, `Aktifkan`, `Nonaktifkan`                                                               |
| Accessibility labels    | `Memuat`, `Buka atau tutup sidebar`, `Navigasi halaman`, `Tampilkan kata sandi`, `Sembunyikan kata sandi`, `Terjadi kesalahan.` |
| Keep in original form   | `BPR Agra Dhana`, `WIB`, `Rp`, `PIN`, `CIF`, `QR`, `Super Admin`, `Admin`, `Perangkat Lobi`                                     |

Every other static string in the listed components follows formal Indonesian, uses `Anda` for the reader, and avoids English starter kit filler. Code identifiers, comments, tests, and developer terms stay in English.

**Design token and component conventions**:

1. **Tailwind CSS v4 token map (`resources/css/app.css`)**:
    - Brand: `--color-brand-red: #c8000a`, `--color-brand-red-dark: #9e0008`, `--color-brand-gold: #e6b800`, `--color-brand-orange: #ff8a00`.
    - Status: `--color-success: #15803d`, `--color-success-foreground: #ffffff`, `--color-warning: #d97706`, `--color-warning-foreground: #ffffff`, `--color-danger: #b91c1c`, `--color-danger-foreground: #ffffff`, `--color-info: #1d4ed8`, `--color-info-foreground: #ffffff`.
    - Core semantic: `--color-background: #ffffff`, `--color-foreground: #111827`, `--color-card: #ffffff`, `--color-card-foreground: #111827`, `--color-popover: #ffffff`, `--color-popover-foreground: #111827`, `--color-primary: #c8000a`, `--color-primary-foreground: #ffffff`, `--color-secondary: #f3f4f6`, `--color-secondary-foreground: #111827`, `--color-muted: #f9fafb`, `--color-muted-foreground: #6b7280`, `--color-accent: #fff7ed`, `--color-accent-foreground: #7c2d12`, `--color-destructive: #b91c1c`, `--color-destructive-foreground: #ffffff`, `--color-border: #e5e7eb`, `--color-input: #e5e7eb`, `--color-ring: #ff8a00`.
    - Sidebar: `--color-sidebar: #ffffff`, `--color-sidebar-foreground: #111827`, `--color-sidebar-primary: #c8000a`, `--color-sidebar-primary-foreground: #ffffff`, `--color-sidebar-accent: #f9fafb`, `--color-sidebar-accent-foreground: #111827`, `--color-sidebar-border: #e5e7eb`, `--color-sidebar-ring: #ff8a00`.
    - Chart tokens (`--color-chart-1` to `--color-chart-5`) and `--radius` keep their existing neutral values unless `design.md` specifies otherwise.
    - Font families: `--font-sans` to `Inter, ui-sans-serif, system-ui, sans-serif`, `--font-display` to `Archivo Black, 'Arial Black', sans-serif`, and `--font-label` to `Montserrat, Inter, sans-serif`.
    - Gradient: define `--brand-gradient: linear-gradient(180deg, #e6b800 0%, #ff8a00 100%)` and expose `bg-brand-gradient` through `@utility bg-brand-gradient { background-image: var(--brand-gradient); }`. Use it for decorative accents, top card borders, and badges only, never body text.
    - Numerals: use Tailwind's built in `tabular-nums` utility. Do not redefine it. Apply it to currency amounts, account numbers, CIFs, dates, and timestamps.
    - Remove `@custom-variant dark` and the `.dark` token block. Remove every `dark:` utility from `resources/js` so the built in `prefers-color-scheme: dark` variant has nothing to apply.
    - Provide `@media (prefers-reduced-motion: reduce)` guards that disable decorative transitions and animations only. Do not remove focus outlines or functional state.
2. **Self hosted typography (`resources/fonts/`)**:
    - Commit `inter-400.woff2`, `inter-500.woff2`, `inter-600.woff2`, `inter-700.woff2`, `montserrat-700.woff2`, `montserrat-800.woff2`, and `archivo-black-400.woff2` under `resources/fonts/` with `OFL-Inter.txt`, `OFL-Montserrat.txt`, and `OFL-ArchivoBlack.txt`.
    - Register one `@font-face` per file with `font-style: normal`, explicit `font-weight`, `font-display: swap`, and a relative Vite URL such as `url('../fonts/inter-400.woff2') format('woff2')`. Vite fingerprints and emits the assets.
    - Use `Archivo Black` only for the brand wordmark and major display headings, `Montserrat` for labels and taglines, and `Inter` for body and UI text.
3. **`shadcn-vue` and `Vue Bits` component conventions**:
    - Base interactive primitives stay under `resources/js/components/ui/` (`shadcn-vue` `new-york` style, `reka-ui`, `lucide` icons, excluded from `vp check` per `vite.config.ts`).
    - Source owned `Vue Bits` motion or decorative components go under `resources/js/components/bits/` only when a feature slice requires them (deferred from empty scaffolding in this slice), must include `@media (prefers-reduced-motion: reduce)` fallbacks, and must never block kiosk form submission or focus visibility.
4. **Indonesian formatting helpers (`resources/js/lib/formatters.ts`)**:
    - `formatRupiah(amount: number): string` uses `Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0, maximumFractionDigits: 0 })`, rounds with `Math.round`, normalizes the non breaking space to a regular space, normalizes `Rp` spacing, and normalizes `-0` to `Rp 0`. Output is `Rp 1.500.000`, `Rp 0`, or `-Rp 1.500.000`. Use `formatToParts` or an equivalent explicit normalization. Throw `RangeError` for `NaN` or `Infinity`.
    - `formatDateId(input: Date | string): string` accepts a `Date` or ISO 8601 string. Date only strings are parsed as `Asia/Jakarta` calendar dates. Timestamp strings with `Z` or an offset are converted to `Asia/Jakarta`. Output is `07 Des 2026`. Throw `RangeError` for invalid dates.
    - `formatTimeWib(input: Date | string): string` accepts the same inputs and uses `Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })`, normalizes the separator to `:` with `formatToParts` or an equivalent explicit normalization, and appends ` WIB`. Output is `15:41 WIB` or `00:05 WIB`. Throw `RangeError` for invalid dates.
5. **Layout resolution (`resources/js/lib/layoutResolver.ts`)**:
    - `auth/*` resolves to `AuthLayout`, `kiosk/*` resolves to `KioskLayout`, `settings/*` resolves to `[AppLayout, SettingsLayout]`, and every other page resolves to `AppLayout`.
    - `resources/js/app.ts` does not map layouts. It only sets the Inertia title fallback, progress color, directives, and initialization calls.
6. **Focus and touch rules**:
    - Back office interactive controls use `min-h-11 min-w-11` on the actual control or its label wrapper. Kiosk action controls use `min-h-14 min-w-14`.
    - Focus is an effective `2px solid #ff8a00` indicator with `2px` offset. Override shadcn `outline-none` and ring defaults where they conflict.
    - `PasswordInput.vue` removes `tabindex="-1"` from the visibility toggle, gives the toggle `min-h-11 min-w-11`, and uses Indonesian `aria-label` text.
    - `SidebarTrigger` and `SidebarMenuButton` get at least `min-h-11 min-w-11`. `DropdownMenuItem` gets `min-h-11`. Checkbox labels wrap the control in a `min-h-11` label.
    - Apply `select-none` only to static chrome and buttons. Inputs and textareas keep `select-text` and `user-select: text`.

**Value sourcing**:

| Action                                        | Value produced / displayed                                                                  | Source                                                                                                                                                         |
| --------------------------------------------- | ------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Theme state on SSR and client hydration       | `'light'` class state                                                                       | Hardcoded `'light'` in `HandleAppearance.php` and `useAppearance.ts` (ignoring dark mode cookies and OS media query)                                           |
| Document `<html lang>` and `<title>`          | `lang="id"` and `<Title> - BPR Agra Dhana`                                                  | `config/app.php` (`locale` and `name` defaults), `resources/views/app.blade.php` (`app()->getLocale()`), and `resources/js/app.ts` fallback `'BPR Agra Dhana'` |
| App logo wordmark                             | `BPR Agra Dhana`                                                                            | Fixed string in `resources/js/components/AppLogo.vue`, not `page.props.name`                                                                                   |
| Dashboard greeting and readiness copy         | `Selamat datang, {nama}`, `Anda masuk sebagai {peran}.`, `Siap melayani transaksi nasabah.` | Fixed Indonesian strings in `resources/js/pages/Dashboard.vue`, with `auth.user.name` and `auth.user.role.name` interpolated                                   |
| Appearance policy copy                        | `Tema Terang` and the pinned policy sentence                                                | Fixed Indonesian strings in `resources/js/pages/settings/Appearance.vue`                                                                                       |
| Signed in staff summary on `Dashboard.vue`    | User name and role label                                                                    | Inertia shared prop `page.props.auth.user` (`name`, `role.name`) defined in spec `0005`, with role names seeded from `RoleCode::label()`                       |
| Formatted currency, dates, and WIB times      | `Rp 1.500.000`, `07 Des 2026`, `15:41 WIB`                                                  | `resources/js/lib/formatters.ts` using normalized `Intl` output in `id-ID` and `Asia/Jakarta`                                                                  |
| Kiosk device identity in `KioskLayout` header | Device name and role label                                                                  | Inertia shared prop `auth.user.name` and `auth.user.role.name` (fallback `'Perangkat Lobi'`)                                                                   |
| Kiosk header actions                          | Temporary `Keluar` button                                                                   | `KioskLayout.vue` using `useAuth()`, `logout()`, `router.flushAll()`, and `data-test="kiosk-logout-button"`, marked `TODO(feature-9)`                          |
| Kiosk bottom status                           | Empty until Feature #9                                                                      | `KioskLayout` fixed bottom left `#status` region with `pointer-events-none` in this slice                                                                      |

**Key invariants**:

- Light mode is invariant across every route. No `.dark` class is ever applied, no `.dark` token block exists, and no `dark:` utility remains in `resources/js`.
- `brand-gold` (`#e6b800`) and `brand-orange` (`#ff8a00`) are never used as body or small label text color on white backgrounds (WCAG contrast requirement from `design.md`).
- `danger` (`#b91c1c`) error states always pair color with an icon or explicit error text so meaning never relies on color alone.
- `KioskLayout` never renders `AppSidebar`, settings links, or staff profile dropdowns; only `lobby_device` pages (`kiosk/*`) resolve to `KioskLayout`.
- `resources/js/lib/layoutResolver.ts` is the single source of page layout mapping. `resources/js/app.ts` never maps layouts.
- `KioskLayout` is applied automatically. `ReceiptGenerator.vue` never wraps itself in `KioskLayout` and never imports `AppLayout` or `AppSidebar`.
- `KioskLayout` never intercepts or traps keyboard scanner input. Scanner and camera behavior stays a page concern.
- Every touched Vue component uses a single root element.
- Focus indicators stay visible under `prefers-reduced-motion: reduce`. Reduced motion removes decorative transitions only.
- Zero external CDN font or script calls are emitted in `resources/views/app.blade.php`, and `vite.config.ts` contains no `bunny(...)` font plugin.

**Security model**:

- Role isolation defined in spec `0005` (`super_admin` and `admin` -> `AppLayout` + `settings/Layout`, `lobby_device` -> `KioskLayout`, guest -> `AuthLayout`) remains strictly enforced on both Laravel routes and Inertia layout resolution.
- `GET /settings/appearance` stays gated behind `['auth', 'active', 'password.changed', 'role:super_admin,admin']` so `lobby_device` continues receiving `403`.
- `KioskLayout` uses `useAuth()` only to display the device name and role. It must not render staff navigation, settings links, or profile menus.
- Temporary `Keluar` logout lives inside `KioskLayout`, marked `TODO(feature-9)`, so Feature #9 removes self logout cleanly and replaces it with the 3 click bottom left Admin Exit Modal in `#status`.
- Closed authentication stays closed. No signup, forgot password, email verification, passkey, or profile self deletion link is added or left in any translated auth or settings page. `lang/id/passwords.php` is included for framework message completeness only and does not re enable self service password reset. The existing closed auth page test stays green.
- Framework messages added in `lang/id/` cover only the enabled auth and settings forms. They must not expose credentials, PINs, recovery codes, or customer data.

**Critical test scenarios**:

- Light theme and tokens: `HandleAppearance` shares `'light'`; `useAppearance()` resolves `'light'` with `localStorage`, cookie, and OS dark preferences set; `app.blade.php` renders `lang="id"` with no `.dark` script; `vite.config.ts` has no Bunny Fonts plugin; and the source scan finds no `dark:` utility, `@custom-variant dark`, `.dark` block, `@fonts`, `bunny`, `fonts.bunny.net`, or `Instrument Sans`. Verifies **AC-1**, **AC-2**.
- Branding and back office copy: `AppLogoIcon` is decorative and uses `currentColor`; `AppLogo` has one root and the fixed wordmark; `Dashboard` renders `Beranda` and the pinned greeting without `console.log` or `PlaceholderPattern`; `AppSidebar` has only `Beranda` and `Pengaturan`; `settings/Layout` has only `Profil` and `Keamanan`; the actual interactive controls meet `44px`. Verifies **AC-3**, **AC-4**, **AC-6**.
- Kiosk shell and exit bridge: `layoutResolver.test.ts` returns `KioskLayout` for `kiosk/*`; `KioskLayout` is the only shell for `ReceiptGenerator`; the temporary `Keluar` button lives in `KioskLayout` with `data-test="kiosk-logout-button"` and `TODO(feature-9)`; `ReceiptGenerator` does not import `KioskLayout`, `AppLayout`, or `AppSidebar`; the focused controls meet `56px`; and `#status` is empty and `pointer-events-none`. Verifies **AC-5**.
- Formatters: `formatRupiah` returns exactly `Rp 1.500.000`, `Rp 0`, and `-Rp 1.500.000`; `formatDateId` returns `07 Des 2026`; `formatTimeWib` returns `15:41 WIB` and `00:05 WIB`; date only, UTC, `+07:00`, midnight, negative epoch, and invalid inputs follow the pinned contract. Verifies **AC-7**.
- Auth and route isolation: `GET /settings/appearance` returns `200` for `super_admin` and `admin`, and `403` for `lobby_device`; `GET /receipt-generator` returns the kiosk page for `lobby_device` and does not expose staff pages; `GET /dashboard` stays staff only; `ForcePasswordChange.vue` stays Indonesian; an invalid login returns the pinned Indonesian auth failure message; and no signup or password reset link appears. Verifies **AC-2**, **AC-4**, **AC-6**, **AC-8**.

**Test matrix**:

| Layer        | Required checks                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| ------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Pest         | `appearance.edit` role matrix (`super_admin` 200, `admin` 200, `lobby_device` 403); `receipt-generator` role matrix; `dashboard` role matrix; `HandleAppearance` shares `'light'`; `app.blade.php` `lang="id"` and no `@fonts`; `config('app.name')` and `config('app.locale')`; Inertia components and pinned page copy for Dashboard, Appearance, and ReceiptGenerator; invalid login and profile update messages in Indonesian                                                                |
| Vitest       | `formatters.test.ts` exact outputs for zero, negative, large, fractional, `NaN`, and `Infinity`, plus date only, UTC, `+07:00`, midnight, negative epoch, and invalid inputs; `useAppearance.test.ts` light lock with dark `localStorage`, cookie, and OS preference; `layoutResolver.test.ts` `KioskLayout`; `closedAuthPages.test.ts` no signup or reset links, no `AppLayout`, no double kiosk shell                                                                                          |
| Source scans | No `dark:` in `resources/js`; no `@custom-variant dark`, `.dark` block, `@fonts`, `bunny`, `fonts.bunny.net`, `Instrument Sans`, `AppearanceTabs`, `AppHeader`, `NavFooter`, `Repository`, `Documentation`, `Tampilan`, `header-actions`, `console.log` in `Dashboard.vue`, or `PlaceholderPattern` in `Dashboard.vue`; `KioskLayout` has the temporary exit hook; `ReceiptGenerator` has no shell import; the focus override classes are present and `PasswordInput.vue` has no `tabindex="-1"` |
| Manual       | `1024x768`, `1280x800`, and tablet width; no horizontal overflow; keyboard focus visible; scanner wedge input works; reduced motion keeps focus and form usable; offline `pnpm run build` contains no `fonts.bunny.net` reference                                                                                                                                                                                                                                                                |
| Commands     | `composer ci:check` and `pnpm run build` pass cleanly                                                                                                                                                                                                                                                                                                                                                                                                                                            |

## Build plan

Ordered in vertical Tracer Bullet slices across styling, layouts, Indonesian pages, and automated checks:

1. **Slice 1 (Offline fonts, Tailwind v4 tokens, light mode lock, and `design.md` update)**: Add the WOFF2 files and OFL license files under `resources/fonts/` with one `@font-face` per file. Update `resources/css/app.css` with the complete token map, `bg-brand-gradient`, font family tokens, and reduced motion guards. Remove `@custom-variant dark`, the `.dark` token block, and every `dark:` utility from `resources/js`. Update `resources/views/app.blade.php` (`lang="id"`, `color-scheme: light`, remove `@fonts` and dark mode script). Remove the `bunny(...)` import and `fonts` option from `vite.config.ts`. Set `config/app.php` `locale` to `id` and `name` to `BPR Agra Dhana`, align `APP_NAME` and `VITE_APP_NAME` in both env examples, and update local and deployment env files outside version control. Lock `HandleAppearance.php`, `useAppearance.ts`, and `settings/Appearance.vue` to the pinned `Tema Terang` policy. Remove `AppearanceTabs.vue`. Update `design.md` with the Tailwind v4 token map, font weight table, `components/bits/` convention, touch rules, and Indonesian copy glossary. Satisfies **AC-1**, **AC-2**.
2. **Slice 2 (Brand identity, `AppLayout`, `AuthLayout`, and `Dashboard` Indonesian upgrade)**: Replace the starter kit icon in `AppLogoIcon.vue` with the simplified inline `AD` monogram and rebuild `AppLogo.vue` as a single root with the fixed wordmark. Update `resources/js/app.ts` for the title fallback and progress color. Update `AppSidebar.vue` (only `Beranda` and `Pengaturan`), `NavMain.vue` (`Menu` label), remove `NavFooter.vue`, remove unused `AppHeader.vue` and `layouts/app/AppHeaderLayout.vue`, and update `UserMenuContent.vue`, `NavUser.vue`, `AppSidebarHeader.vue`, `AuthSimpleLayout.vue` (add `AppLogo`), and `settings/Layout.vue` (only `Profil` and `Keamanan`). Replace `Dashboard.vue` with the pinned `Beranda` readiness view. Apply the back office focus and `44px` control overrides. Satisfies **AC-3**, **AC-4**.
3. **Slice 3 (Shared `KioskLayout` shell and `ReceiptGenerator` integration)**: Create `resources/js/layouts/KioskLayout.vue` as the single root kiosk shell that owns the header, device identity, temporary `Keluar`, main default slot, footer, and fixed bottom left `#status` region. Apply `56px` action sizing, the effective `2px` brand orange focus indicator, `select-none` only on chrome and buttons, and reduced motion guards. Update `resources/js/lib/layoutResolver.ts` to resolve `kiosk/*` to `KioskLayout`. Reduce `resources/js/pages/kiosk/ReceiptGenerator.vue` to page content only, with no shell import, header, footer, or logout button. Update `resources/js/lib/layoutResolver.test.ts` and `resources/js/lib/closedAuthPages.test.ts` for the new shell and the no double wrap contract. Satisfies **AC-3**, **AC-5**.
4. **Slice 4 (Remaining Indonesian copy, framework messages, `formatters.ts`, and full CI verification)**: Translate the remaining auth, settings, and shared component strings and `aria-label` values using the pinned glossary. Remove the password toggle `tabindex="-1"`, add its Indonesian label and `44px` target, and translate the shared primitive labels. Add `lang/id/auth.php` and `lang/id/validation.php` for the enabled forms, plus `lang/id/passwords.php` for framework completeness while self service reset stays disabled. Implement `resources/js/lib/formatters.ts` with the normalized contract. Add the Pest and Vitest matrix, run the source scans, perform the manual viewport, keyboard, scanner, reduced motion, and offline checks, and run `composer ci:check` plus `pnpm run build`. Satisfies **AC-6**, **AC-7**, **AC-8**.

## Consequences

**Positive**:

- Branch deployments work completely offline with zero external CDN requests for fonts or UI assets.
- All subsequent slices (QR generator, kiosk PIN gate, deposit/withdrawal slips, back office tables) inherit verified Indonesian tokens, `formatters.ts`, and touch target rules instead of inventing styles per page.
- Kiosk and back office layouts stay cleanly separated at the Inertia layout resolver level, and the kiosk shell owns its own chrome so pages cannot leak staff navigation.

**Negative / tradeoffs**:

- Committing `.woff2` font binaries increases repository and Vite build asset size slightly compared to system fonts.
- Removing dark mode switching means back office staff cannot toggle a dark theme even in dim rooms, though `design.md` white canvas contrast remains intact.
- Keeping the temporary `Keluar` button in `KioskLayout` leaves a small cleanup dependency that Feature #9 must remove.
- Adding `lang/id/` framework messages widens this foundation slice beyond Vue templates.

**Neutral**:

- `TwoFactorSetupModal.vue` loses its `resolvedAppearance === 'dark'` branch and renders QR setup on the light surface only.
- `AppearanceTabs.vue` is deleted because `Appearance.vue` no longer renders it.
- `AppHeader.vue` and `layouts/app/AppHeaderLayout.vue` are removed because the application standardizes on `AppSidebarLayout`.
- `AppLogo.vue` stops reading `page.props.name` and always renders the fixed `BPR Agra Dhana` wordmark.
- `AuthCardLayout.vue` and `AuthSplitLayout.vue` remain unused starter kit variants and are handled as a follow up.
- The inline `AD` mark is a simplified UI monogram, not the official brand vector. The monochrome PNG stays available for exact brand and print use.

## Migration plan

**Strategy**: Fix in place across existing starter kit layouts and `resources/css/app.css` (zero database changes or multi deploy coordination required).
**Phases**:

1. Apply offline font assets, the complete token map, light mode lock, `dark:` cleanup, locale and app name defaults, and `design.md` updates while existing pages keep working.
2. Swap branding, `AppLayout`, `AuthLayout`, sidebar navigation, and `Dashboard` to Indonesian.
3. Add `KioskLayout`, reduce `ReceiptGenerator` to content only, and update the layout resolver and closed auth tests.
4. Translate the remaining auth and settings pages, add `lang/id/` messages, add the formatters, add the Pest and Vitest matrix, and run `composer ci:check` plus `pnpm run build`.

**Rollback**: Revert the feature branch or commit cleanly via `git` (no data migrations to roll back).

**Risks**: Missing font weights or licenses; stale `dark:` utilities that re-enable OS dark mode; a stale `layoutResolver.test.ts` expectation for `kiosk/*`; a local `.env` that overrides `APP_NAME`, `VITE_APP_NAME`, or `APP_LOCALE`; Vite variables are build time so a rebuild is required; mitigated by source scans, the test matrix, and building with the target env values.

## Follow-up

- [x] `tailwindcss-development` and `inertia-vue-development` are now referenced in root `AGENTS.md`.
- [ ] Verify the exact `.woff2` license files and weights for `Inter`, `Montserrat`, and `Archivo Black` when adding them to `resources/fonts/` during Slice 1.
- [ ] Remove the temporary `Keluar` header button from `KioskLayout.vue` when implementing Feature #9 (`Lobby device lock, full screen & admin exit`).
- [ ] Reconcile the deferred "Self hosted offline Instrument Sans font" note in `docs/scope/scope.md` once this spec ships (superseded by self hosted `Inter`, `Montserrat`, and `Archivo Black`).
- [ ] Update the `resources/js/AGENTS.md` layout resolver note from `kiosk/*` `null` to `KioskLayout` when this spec ships.
- [ ] Remove unused `AuthCardLayout.vue` and `AuthSplitLayout.vue` if no future spec needs them.
- [ ] Confirm `APP_NAME`, `VITE_APP_NAME`, and `APP_LOCALE=id` are set in local and deployment env files, and rebuild Vite after changing them.
