# 0006. Indonesian UI and Kiosk Design System Rationale

## Context

The repository currently runs the stock Laravel Vue starter kit visual shell. `Instrument Sans` is loaded through the `bunny()` font plugin in `vite.config.ts` and the `@fonts` directive in `resources/views/app.blade.php`. `resources/css/app.css` carries neutral grayscale tokens, a `@custom-variant dark` declaration, and a `.dark` token block. `resources/js` still contains 27 `dark:` utilities across 18 files, so removing the `.dark` class alone would not lock the app to light mode. `useAppearance.ts`, `AppearanceTabs.vue`, and `settings/Appearance.vue` still expose light, dark, and system switching. `AppLogo.vue` and `AppLogoIcon.vue` still render the Laravel mark, and `AppLogo.vue` reads the display name from `page.props.name`. English copy remains across auth, dashboard, settings, and navigation menus, `Dashboard.vue` still logs `user.value` and renders `PlaceholderPattern` cards, and `AppSidebar.vue` still carries the starter kit `Repository` and `Documentation` links through `NavFooter.vue`. `NavMain.vue` still labels its group `Platform`, and the unused `AppHeader.vue` and `layouts/app/AppHeaderLayout.vue` still contain starter kit links and dark mode classes.

Spec `0005` added an isolated `kiosk/ReceiptGenerator.vue` page in Indonesian, and the RBAC sync moved layout resolution into `resources/js/lib/layoutResolver.ts`. That resolver still returns `null` for `kiosk/*`, so the kiosk page keeps its own inline header and footer, a `min-h-11` logout button, and no reusable shell or standardized touch ergonomics. `ForcePasswordChange.vue` and `ReceiptGenerator.vue` are already Indonesian, while the rest of the starter kit pages are not. There is no official brand vector in the repository, only `public/images/logo-ad-monochrome.png`.

At the same time, `design.md` already defines the BPR Agra Dhana brand system (white canvas `#FFFFFF`, primary `brand-red` `#C8000A`, hover `brand-red-dark` `#9E0008`, gold and orange gradient accents `#E6B800` to `#FF8A00`, `Inter` and `Montserrat` / `Archivo Black` typography, and `tabular-nums` for amounts), and `docs/scope/scope.md` mandates Indonesian user facing copy, source owned `shadcn-vue` and `Vue Bits` components, offline friendly branch LAN deployment (no internet dependency), and large touch targets for lobby stations.

Several operational constraints shape the decision further. First, Wonder Design MCP is not connected in this environment, so `design.md` and the current repository screens serve as the authoritative visual source without delaying Slice 1. Second, existing Feature tests (`RouteIsolationTest`) verify `GET /settings/appearance` (`appearance.edit`) isolation between `admin` and `lobby_device`, and Feature #9 (lobby device full screen lock and Admin Exit Modal) is not built yet, so breaking existing routes or removing the temporary kiosk `Keluar` button prematurely would disrupt local testing and green CI checks. Third, Inertia v3 applies a page layout automatically and forwards only the default slot, so a page cannot pass named slots through the resolver, and explicitly wrapping the page in the same layout would create a double shell. Fourth, the installed `Intl` runtime emits a non breaking space in `Rp` output and a dot separator in short time output, so the formatters must normalize their output rather than trust raw `Intl` strings. Fifth, local and deployment `.env` files can override `APP_NAME`, `VITE_APP_NAME`, and `APP_LOCALE`, and Vite reads `VITE_*` values at build time.

## Options considered

### Option 1: In place CSS v4 token replacement, static local fonts, shared `KioskLayout` shell, and full Indonesian UI pass

Upgrade `resources/css/app.css` (`@theme inline` CSS variables), `resources/views/app.blade.php`, `vite.config.ts`, `config/app.php`, `AppLayout`, `AuthLayout`, and all existing starter kit pages directly in place; commit static `.woff2` font files and OFL licenses in `resources/fonts/`; enforce light mode across `HandleAppearance`, `useAppearance.ts`, and a read only `settings/Appearance.vue` policy screen while removing every `dark:` utility; add `KioskLayout.vue`, `resources/js/lib/formatters.ts`, and `lang/id/` framework messages; update `resources/js/lib/layoutResolver.ts` so `kiosk/*` resolves to `KioskLayout`; remove the unused `AppHeader.vue`, `AppHeaderLayout.vue`, `NavFooter.vue`, and `AppearanceTabs.vue`; and document `components/bits/` (`Vue Bits`) rules in `design.md` without installing new npm packages.

**Pros**:

- Keeps zero new npm or Composer dependencies, honoring the supply chain rule and working cleanly in offline branch LAN Docker builds.
- Preserves existing routes (`appearance.edit`) and Feature #6 test hooks (`kiosk-logout-button`) while delivering a unified Indonesian BPR Agra Dhana UI before Slice 1 begins.
- Leaves domain widgets (PIN pad, QR preview, slip forms) in Slice 1 specs where their API contracts live.
- Removes unused starter kit shells and `dark:` utilities that could leak English links or OS dark surfaces into future pages.

**Cons**:

- Committing static `.woff2` files adds binary assets to Git and increases the built Vite bundle slightly.
- Translating all starter kit auth and settings pages alongside layout shells creates a broader diff across Vue templates in this foundation slice.
- Adding `lang/id/` framework messages widens the slice beyond Vue templates.

### Option 2: Design tokens and layout shells only, deferring page translations and font bundling

Update `resources/css/app.css`, `design.md`, and empty layout shells (`AppLayout`, `KioskLayout`), while leaving `Login.vue`, `Profile.vue`, `Security.vue`, `Dashboard.vue`, and `@fonts` Bunny Fonts unchanged until each subsequent slice touches them.

**Pros**:

- Smaller initial diff in Vue page components.
- Avoids touching starter kit settings templates immediately.

**Cons**:

- Leaves English copy, `console.log`, and `PlaceholderPattern` boxes visible to staff logging into the app after Foundation finishes.
- Leaves offline Docker builds dependent on `fonts.bunny.net`, keeping the offline font gap unresolved.

### Option 3: Install `@fontsource` npm packages and scaffold `Vue Bits` components plus Slice 1 domain widgets up front

Install `@fontsource-variable/inter`, `@fontsource/montserrat`, and `@fontsource/archivo-black` via `pnpm`, copy initial `Vue Bits` motion components into `resources/js/components/bits/`, and build reusable PIN pads and data table wrappers inside this foundation slice.

**Pros**:

- Automates font updates through `pnpm` and pre builds reusable motion and domain widgets before Slice 1.

**Cons**:

- Adds external npm packages without an urgent need, widening the dependency audit surface.
- Designs PIN pad and data table component props before Feature #10 and Slice 3 specs define their real data contracts, risking rework.

## Rationale

Option 1 fits all context constraints directly. `design.md` specifies a clean white canvas (`#FFFFFF`) because the BPR Agra Dhana gold gradient (`#E6B800` to `#FF8A00`) fails contrast on dark surfaces, so locking the whole application to light mode eliminates dark mode bugs. The light lock must remove the `.dark` token block, the `.dark` custom variant, and every `dark:` utility. Removing only the custom variant is unsafe because Tailwind v4 then falls back to its built in `prefers-color-scheme: dark` variant and the existing `dark:` utilities would activate on an OS dark preference. Keeping `GET /settings/appearance` alive as a read only `Tema Terang` policy screen preserves `RouteIsolationTest` without extra code paths.

The kiosk shell must be owned by `KioskLayout`, not by `ReceiptGenerator`. Inertia v3 applies the resolver layout automatically and forwards only the default slot. If `ReceiptGenerator` also wrapped itself in `KioskLayout`, the page would render a double shell, and a named `header-actions` slot could never reach the outer layout. `KioskLayout` therefore owns the header, the temporary `Keluar` button, the footer, and the empty bottom left `#status` region. `ReceiptGenerator` owns only its page content. Feature #9 can add the Admin Exit Modal inside `KioskLayout` without changing the resolver contract.

Committing static `.woff2` font files and OFL licenses in `resources/fonts/` solves the branch offline LAN constraint noted in `docs/scope/scope.md` without adding third party npm dependencies. The fonts must be referenced through relative Vite URLs so the build fingerprints and emits them. The formatters normalize `Intl` output because the runtime can emit a non breaking space and a dot separator, which would break the pinned `Rp 1.500.000` and `15:41 WIB` contracts. Finally, setting the `components/bits/` (`Vue Bits`) convention now while deferring unused motion components and Slice 1 domain widgets prevents speculative abstractions and keeps every piece built in Tracer Bullet order aligned to real feature requirements.

## Light mode decision

The application is light only. `HandleAppearance` shares `'light'`, `app.blade.php` sets `lang="id"` and `color-scheme: light`, `useAppearance.ts` always returns `'light'` and removes `.dark`, and `initializeTheme()` never adds `.dark`. The `.dark` token block, the `.dark` custom variant, and every `dark:` utility are removed. The source scan and the test matrix prove that no dark class survives and that an OS dark preference cannot change rendered surfaces.

## Kiosk layout decision

`layoutResolver.ts` maps `kiosk/*` to `KioskLayout`. `KioskLayout` is a single root shell that renders the header, temporary `Keluar`, main default slot, footer, and fixed bottom left `#status` region. `ReceiptGenerator.vue` renders only its page content and never imports or wraps `KioskLayout`, `AppLayout`, or `AppSidebar`. The temporary `Keluar` button carries `data-test="kiosk-logout-button"`, `POST /logout`, `router.flushAll()`, `min-h-14 min-w-14`, and `TODO(feature-9)`. The `#status` region is empty and `pointer-events-none` until Feature #9. This avoids a double shell and keeps the layout resolver as the single mapping point.

## Formatter decision

`resources/js/lib/formatters.ts` owns exact output. `formatRupiah` normalizes the non breaking space and `Rp` spacing with `formatToParts` or an equivalent explicit normalization, rounds to whole rupiah, normalizes `-0` to `Rp 0`, and returns `Rp 1.500.000`, `Rp 0`, or `-Rp 1.500.000`. `formatDateId` treats date only strings as `Asia/Jakarta` calendar dates and returns `07 Des 2026`. `formatTimeWib` uses `hourCycle: 'h23'`, normalizes the separator with `formatToParts` or an equivalent explicit normalization, and appends ` WIB`, returning `15:41 WIB` or `00:05 WIB`. Invalid dates and non finite amounts throw `RangeError`.

## Inventory of starter kit files updated in this slice

| Area                                                                                                                                    | Current state observed                                                                                                               | Target state in this spec                                                                                                                                                                             |
| --------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `vite.config.ts`, `resources/views/app.blade.php` & `resources/css/app.css`                                                             | Bunny Fonts plugin and `@fonts`, `.dark` inline script, `.dark` token block, 27 `dark:` utilities, neutral grayscale `--primary`     | Local `@font-face` WOFF2 fonts and OFL licenses, complete BPR Agra Dhana token map, `bg-brand-gradient`, light only with no `dark:` utilities                                                         |
| `config/app.php`, `.env.example` & `.env.docker.example`                                                                                | `config/app.php` `locale` default `en`; app name values do not match the brand; both env examples already set `APP_LOCALE=id`        | `locale` default `id`, `name` default `BPR Agra Dhana`, aligned `APP_NAME` and `VITE_APP_NAME`; local and deployment env files updated outside Git                                                    |
| `app/Http/Middleware/HandleAppearance.php` & `resources/js/composables/useAppearance.ts`                                                | Reads `appearance` cookie / `localStorage` and toggles `.dark` class                                                                 | Always resolves `'light'`, strips `.dark`, ignores cookie, `localStorage`, and OS media query                                                                                                         |
| `resources/js/pages/settings/Appearance.vue` & `AppearanceTabs.vue`                                                                     | English appearance page with light, dark, and system tabs                                                                            | Read only `Tema Terang` policy notice with the pinned sentence, `AppearanceTabs.vue` removed                                                                                                          |
| `resources/js/layouts/settings/Layout.vue`                                                                                              | English titles, `Appearance` nav tab, `aria-label="Settings"`                                                                        | Indonesian labels (`Profil`, `Keamanan`), `Tampilan` tab omitted, `aria-label="Pengaturan"`                                                                                                           |
| `resources/js/components/AppLogo.vue` & `AppLogoIcon.vue`                                                                               | Laravel starter kit SVG logo, display name from `page.props.name`, two root nodes                                                    | Single root `AppLogo`, simplified inline `AD` monogram using `currentColor`, fixed `BPR Agra Dhana` wordmark                                                                                          |
| `resources/js/components/AppSidebar.vue`, `NavMain.vue`, `NavFooter.vue`, `UserMenuContent.vue`, `NavUser.vue` & `AppSidebarHeader.vue` | English `Dashboard`, `Repository`, `Documentation`, `Settings`, `Platform` group label                                               | Indonesian `Beranda`, `Pengaturan`, `Keluar`, `Menu` group label, zero starter kit external links, `NavFooter.vue` removed                                                                            |
| `resources/js/components/AppHeader.vue` & `resources/js/layouts/app/AppHeaderLayout.vue`                                                | Unused starter kit header layout with `Repository`, `Documentation`, and dark mode classes                                           | Removed because the application standardizes on `AppSidebarLayout`                                                                                                                                    |
| `resources/js/lib/layoutResolver.ts` & `resources/js/app.ts`                                                                            | `kiosk/*` resolves to `null`; `app.ts` sets title and `#4B5563` progress color                                                       | `kiosk/*` resolves to `KioskLayout`; `app.ts` sets `BPR Agra Dhana` fallback title and `#C8000A` progress color                                                                                       |
| `resources/js/pages/Dashboard.vue`                                                                                                      | `console.log(user.value)` and `PlaceholderPattern` boxes                                                                             | Pinned Indonesian `Beranda` readiness view with greeting, role, and readiness sentence                                                                                                                |
| `resources/js/pages/auth/*`, `resources/js/pages/settings/*` & shared form components                                                   | English copy, English `aria-label` values, `PasswordInput` toggle has `tabindex="-1"`                                                | Formal Indonesian copy and `aria-label` values, keyboard reachable 44px password toggle, `lang/id/` auth and validation messages                                                                      |
| `resources/js/layouts/KioskLayout.vue` & `kiosk/ReceiptGenerator.vue`                                                                   | `layoutResolver` returns `null` for `kiosk/*`; `ReceiptGenerator.vue` has an inline header and footer and a `min-h-11` logout button | `KioskLayout` owns header, temporary `Keluar`, footer, and `#status`; `ReceiptGenerator` is content only; kiosk actions use `min-h-14 min-w-14`                                                       |
| `resources/js/lib/formatters.ts`                                                                                                        | Missing                                                                                                                              | `formatRupiah`, `formatDateId`, and `formatTimeWib` with normalized exact output and `RangeError` for invalid input                                                                                   |
| `lang/id/`                                                                                                                              | Missing                                                                                                                              | `auth.php` and `validation.php` messages for the enabled login, confirm password, two factor, profile, and password forms, plus `passwords.php` for framework completeness while reset stays disabled |
| `design.md`                                                                                                                             | Brand colors, typography, print guidance, and a Tailwind v3 config example                                                           | Tailwind v4 token map, font weight table and licenses, `components/bits/` conventions, focus and touch rules, Indonesian copy glossary                                                                |
