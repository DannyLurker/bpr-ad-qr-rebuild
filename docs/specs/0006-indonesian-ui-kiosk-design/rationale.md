# 0006. Indonesian UI and Kiosk Design System Rationale

## Context

The repository currently runs the stock Laravel Vue starter kit visual shell (`Instrument Sans` loaded via `@fonts` Bunny Fonts, neutral grayscale colors in `resources/css/app.css`, light and dark theme switching in `useAppearance.ts` and `Appearance.vue`, Laravel logo marks in `AppLogo.vue`, English UI copy across auth, dashboard, settings, and navigation menus, and `PlaceholderPattern` cards in `Dashboard.vue`). Spec `0005` added an isolated `kiosk/ReceiptGenerator.vue` page in Indonesian, yet it still relies on `layout: null` without a reusable `KioskLayout` shell or standardized touch ergonomics.

At the same time, `design.md` already defines the BPR Agra Dhana brand system (white canvas `#FFFFFF`, primary `brand-red` `#C8000A`, hover `brand-red-dark` `#9E0008`, gold and orange gradient accents `#E6B800` to `#FF8A00`, `Inter` and `Montserrat` / `Archivo Black` typography, and `tabular-nums` for amounts), and `docs/scope/scope.md` mandates Indonesian user facing copy, source owned `shadcn-vue` and `Vue Bits` components, offline friendly branch LAN deployment (no internet dependency), and large touch targets for lobby stations.

Two operational constraints shape the decision further. First, Wonder Design MCP is not connected in this environment, so `design.md` and the current repository screens serve as the authoritative visual source without delaying Slice 1. Second, existing Feature tests (`RouteIsolationTest`) verify `GET /settings/appearance` (`appearance.edit`) isolation between `admin` and `lobby_device`, and Feature #9 (lobby device full screen lock and Admin Exit Modal) is not built yet, so breaking existing routes or removing the temporary kiosk `Keluar` button prematurely would disrupt local testing and green CI checks.

## Options considered

### Option 1: In place CSS v4 token replacement, static local fonts, shared `KioskLayout` shell, and full Indonesian UI pass

Upgrade `resources/css/app.css` (`@theme inline` CSS variables), `resources/views/app.blade.php`, `AppLayout`, `AuthLayout`, and all existing starter kit pages directly in place; commit static `.woff2` font files in `resources/fonts/`; enforce light mode across `HandleAppearance`, `useAppearance.ts`, and a read only `Appearance.vue` policy screen; add `KioskLayout.vue` and `resources/js/lib/formatters.ts`; and document `components/bits/` (`Vue Bits`) rules in `design.md` without installing new npm packages.

**Pros**:

- Keeps zero new npm or Composer dependencies, honoring the supply chain rule and working cleanly in offline branch LAN Docker builds.
- Preserves existing routes (`appearance.edit`) and Feature #6 test hooks (`kiosk-logout-button`) while delivering a unified Indonesian BPR Agra Dhana UI before Slice 1 begins.
- Leaves domain widgets (PIN pad, QR preview, slip forms) in Slice 1 specs where their API contracts live.

**Cons**:

- Committing static `.woff2` files adds binary assets to Git and increases the built Vite bundle slightly.
- Translating all starter kit auth and settings pages alongside layout shells creates a broader diff across Vue templates in this foundation slice.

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

Option 1 fits all context constraints directly. `design.md` specifies a clean white canvas (`#FFFFFF`) because the BPR Agra Dhana gold gradient (`#E6B800` to `#FF8A00`) fails contrast on dark surfaces, so locking the whole application to light mode (while keeping `GET /settings/appearance` alive as a read only `Tema Terang` policy screen) eliminates dark mode bugs and keeps `RouteIsolationTest` passing without extra code paths. Committing static `.woff2` font files in `resources/fonts/` solves the branch offline LAN constraint noted in `docs/scope/scope.md` without adding third party npm dependencies. Finally, setting the `components/bits/` (`Vue Bits`) convention now while deferring unused motion components and Slice 1 domain widgets prevents speculative abstractions and keeps every piece built in Tracer Bullet order aligned to real feature requirements.

## Inventory of starter kit files updated in this slice

| Area                                                                                     | Current state observed                                                                                 | Target state in this spec                                                                                                                    |
| ---------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------- |
| `resources/views/app.blade.php` & `resources/css/app.css`                                | `@fonts` (Bunny Fonts), `.dark` inline script and CSS tokens, neutral grayscale `--primary`            | `<html lang="id">`, static `@font-face` WOFF2 fonts, BPR Agra Dhana `@theme inline` tokens, light mode only                                  |
| `app/Http/Middleware/HandleAppearance.php` & `resources/js/composables/useAppearance.ts` | Reads `appearance` cookie / `localStorage` and toggles `.dark` class                                   | Always resolves `'light'` and strips `.dark`; `Appearance.vue` shows read only `Tema Terang` notice                                          |
| `resources/js/layouts/settings/Layout.vue`                                               | English titles and `Appearance` nav tab                                                                | Indonesian labels (`Profil`, `Keamanan`), `Tampilan` tab omitted                                                                             |
| `resources/js/components/AppLogo.vue` & `AppLogoIcon.vue`                                | Laravel starter kit SVG logo                                                                           | Inline SVG interlocking `AD` monogram + `BPR Agra Dhana` wordmark                                                                            |
| `resources/js/components/AppSidebar.vue` & `UserMenuContent.vue`                         | English `Dashboard`, `Repository`, `Documentation`, `Settings`                                         | Indonesian `Beranda`, `Pengaturan`, `Keluar`, zero starter kit external links                                                                |
| `resources/js/pages/Dashboard.vue`                                                       | `console.log(user.value)` and `PlaceholderPattern` boxes                                               | Clean Indonesian `Beranda` readiness view showing signed in user name and role                                                               |
| `resources/js/pages/auth/*` & `resources/js/pages/settings/*`                            | `Login.vue`, `TwoFactorChallenge.vue`, `ConfirmPassword.vue`, `Profile.vue`, `Security.vue` in English | Full formal Indonesian copy and `aria-label` strings                                                                                         |
| `resources/js/layouts/KioskLayout.vue` & `kiosk/ReceiptGenerator.vue`                    | `ReceiptGenerator.vue` uses `layout: null` inline header and footer                                    | Shared `KioskLayout` (`56px` touch targets, `brand-orange` focus ring, bottom left `#status` slot, temporary `Keluar` marked for Feature #9) |
