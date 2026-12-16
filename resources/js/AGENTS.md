# Frontend (resources/js)

## Overview

Client side Inertia v3 and Vue 3 TypeScript application bundled with Vite Plus (`vp`). Uses source owned `shadcn-vue` components (`new-york` style, `lucide` icons), Tailwind CSS v4, and Wayfinder generated route helpers.

## Key files

| File                                       | Owns                                                                                             |
| ------------------------------------------ | ------------------------------------------------------------------------------------------------ |
| `resources/js/app.ts`                      | Inertia boot, auth guard wiring, `v-focus` directive, theme and flash toast setup                |
| `resources/js/lib/layoutResolver.ts`       | Global page layout resolver, including the `kiosk/*` `KioskLayout` mapping                       |
| `resources/js/layouts/KioskLayout.vue`     | Shared lobby kiosk shell with device identity, temporary logout, and the `#status` region        |
| `resources/js/lib/formatters.ts`           | Indonesian rupiah, date, WIB time, and file size formatters for kiosk and back office output     |
| `resources/js/lib/authGuard.ts`            | Blocks client navigation away from `/password/force-change` while `must_change_password` is true |
| `resources/js/lib/flashToast.ts`           | Subscribes to Inertia `flash` events for `flash.toast` and shows `vue-sonner` toasts             |
| `resources/js/lib/apiClient.ts`            | Typed `fetch` wrapper for Laravel `/bff/*` endpoints with XSRF, request ID, and error handling   |
| `resources/js/types/open-api.d.ts`         | Generated OpenAPI 3.1 TypeScript definitions from `openapi/openapi.yaml`                         |
| `resources/js/layouts/AppLayout.vue`       | Default persistent sidebar shell wrapping authenticated pages                                    |
| `resources/js/layouts/AuthLayout.vue`      | Layout for `auth/*` pages                                                                        |
| `resources/js/layouts/settings/Layout.vue` | Nested settings navigation layout paired with `AppLayout`                                        |
| `components.json`                          | `shadcn-vue` aliases and Tailwind CSS configuration                                              |

## Conventions

- Global layouts are resolved in `resources/js/lib/layoutResolver.ts` by page name (`auth/*` uses `AuthLayout`, `kiosk/*` uses `KioskLayout`, `settings/*` uses `[AppLayout, SettingsLayout]`, and all other pages default to `AppLayout`). Never mount `AppLayout` inside a kiosk page.
- The interface is light only. Never add dark variant utilities, a `.dark` token block, or a theme switcher; `/settings/appearance` is a read only policy page.
- Design system: build all UI to `design.md`; token values live in `resources/css/app.css` and fonts are served from `resources/fonts/`.
- Pages pass layout props such as `breadcrumbs` via `defineOptions({ layout: { ... } })`.
- Source owned UI components live under `resources/js/components/ui/` and use `reka-ui` with `@/lib/utils`.
- Wayfinder generates typed route and controller helpers under `resources/js/actions/`, `resources/js/routes/`, and `resources/js/wayfinder/`.
- Use `apiRequest()` from `@/lib/apiClient` with Wayfinder `RouteDefinition` helpers for `/bff/*` JSON requests (and `apiBlobRequest()` for authenticated binary downloads such as bulk PDF exports) rather than `useHttp`, and regenerate `resources/js/types/open-api.d.ts` with `pnpm run api:types` whenever `openapi/openapi.yaml` changes. Run `pnpm run api:check` to verify the generated definitions are current.
- Master data lookups go through `POST /bff/master-data/*` and return a server enforced projection. Use the exported `MasterDataLookupData` union, and never request or render balances outside the projection the server returned.
- Keep customer balance lookup data in composable memory only, and render account and balance fields only when returned by the Super Admin BFF projection.
- Authentication is closed. Do not add signup, forgot password, email verification, passkey, or self deletion links. Login and profile pages must stay free of those controls.
- Use `useAuth()` from `@/composables/useAuth` for role and `must_change_password` checks. The global `authGuard` already blocks navigation away from `/password/force-change`.
- User facing UI text in new features uses Indonesian, while code identifiers, types, comments, and tests stay in English.
- use antislop skill for generating UI

## Gotchas

- `vite.config.ts` excludes `resources/js/components/ui/*`, `resources/js/actions/**`, `resources/js/routes/**`, `resources/js/wayfinder/**`, and `resources/js/types/open-api.d.ts` from `vp check` linting and formatting; do not hand edit generated Wayfinder or OpenAPI declaration files (`resources/js/types/api.ts` holds handwritten wrapper types separately to avoid filename module collisions).
- The light mode source scan in `DesignSystemFoundationTest` reads every file under `resources/js`, including this one. Never write a Tailwind dark variant prefix anywhere in this tree, even in prose.
- `vp check` enforces `denyWarnings: true` and `typeAware: true` linting plus `vp fmt` formatting (4 space tabs, single quotes, semicolons, Tailwind class sorting in `clsx`, `cn`, `cva`), and `pnpm test` runs Vitest unit tests via `vp test run`.
- When adding lobby kiosk pages such as `/receipt-generator`, add an explicit branch in `resources/js/lib/layoutResolver.ts` so they do not inherit the back office sidebar from `AppLayout`.

_Drafted by /audit from the repo, worth a quick human pass. Edit freely: once a line stops matching this draft, later runs treat it as curated and will flag rather than overwrite it._
