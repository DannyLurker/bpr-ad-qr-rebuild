# Review, main, 2026-12-08

**Reviewed by**: Fresh AI reviewer (author model not recorded)
**Scope**: 92 files, branch vs base (`bd0fd77`…`9e3f869`, feature `ui foundation`, spec 0006)
**Verdict**: Changes requested

## Summary

The feature is a substantial, careful UI foundation: light-only BPR Agra Dhana tokens, self-hosted fonts, Indonesian starter-kit copy and framework messages, brand identity, back-office touch targets, formatter helpers, and an isolated `KioskLayout` replace the starter kit. All shipped checks are green (`composer ci:check`, `pnpm run check`, `pnpm run build`, `pnpm test`, and Pest), and the kiosk security boundary does not widen any route. The findings are accidental corruption in an unrelated migration, a real invalid-date gap in AC-7 formatters, and a small number of remaining accessibility / convention gaps.

## Major

### 🟠 Corrupted migration opening emits `<!-- #region -->`, `database/migrations/2026_12_03_000006_create_customer_pins_table.php:1`

**Problem**: Commit `bc127c0` replaced `<?php` with ` <!-- #region --><?php`, left `<!-- #region -->`, and mis-indented `use Illuminate\Database\Migrations\Migration;`. Because content before `<?php` is PHP output, running `php artisan migrate:fresh` on a scratch SQLite database prints `<!-- #region -->` in migration output; Pint, PHPStan, and Pest happen to remain green. The migration itself creates the table, but stray output can pollute terminal output, `Artisan::call()` output, deployment logs, and any consumer expecting clean migration output. This also contradicts spec 0006's statement that the feature introduces no migrations, and it adds an unrelated accidental change to an existing migration.
**Why it matters**: It is accidental corruption in a production migration path. The DB schema survives in local testing, but output-based tooling can fail or record spurious content, and the file differs from `main` base for no feature reason.
**Suggested fix**: Restore `<?php` as byte 1, restore the base file unchanged, and re-indent `use Illuminate\Database\Migrations\Migration;`. Re-run `php artisan migrate:fresh` and `vendor/bin/pint`, checking that no `<!--`, `#region`, or `#endregion` marker remains anywhere.

### 🟠 Invalid calendar dates are silently normalized instead of throwing `RangeError`, `resources/js/lib/formatters.ts:11`

**Problem**: `toDate()` only checks `Number.isNaN(date.getTime())`. JavaScript's permissive `Date` constructor normalizes overflow instead of rejecting it. Verified against the shipped implementation: `formatDateId('2026-02-30')` returns `02 Mar 2026`; `formatDateId('2027-02-29')` returns `01 Mar 2027`; `formatTimeWib('2027-02-29')` returns `00:00 WIB`; `formatTimeWib('2026-02-30T00:00:00Z')` returns `07:00 WIB`. Other malformed inputs do throw. This violates **AC-7**: invalid dates must throw `RangeError`, and silently moving a calendar date can print incorrect dates/times on bank output. Current tests use `not-a-date`, `new Date(NaN)`, and a timestamp with both invalid day and hour, but do not isolate invalid calendar dates.
**Why it matters**: Callers cannot trust invalid ISO input to fail closed. A typo such as February 30, or February 29 in a non-leap year, becomes a different real date instead of an error.
**Suggested fix**: Before constructing `Date`, validate `YYYY-MM-DD` components (including month 1-12, real leap years, and per-day month lengths); for timestamp strings, reject impossible calendar components before JS normalization; always verify constructed components round-trip in `Asia/Jakarta`/the input offset where applicable. Keep rejecting non-finite / unparseable input. Add tests for Feb 29 leap/non-leap years, Feb 30, April 31, month 13, day 32, and invalid date-only and timestamp forms for both `formatDateId` and `formatTimeWib`.

## Minor

### 🟡 English screen-reader labels remain in shared Indonesian UI, `resources/js/components/ui/sidebar/Sidebar.vue:45`

**Problem**: Reachable mobile-sidebar markup still renders `Sidebar` and `Displays the mobile sidebar.`. Related English leftovers include `DialogScrollContent.vue:54` `Close`. The source scan checks selected English words but not these strings. Spec 0006 AC-4/AC-6 and project rules require formal Indonesian for shared component static text and `aria-label`s; `SheetTitle` / `SheetDescription` are screen-reader content, not invisible implementation text.
**Why it matters**: Screen-reader users can hear English in an otherwise Indonesian interface. The mobile sidebar close button itself is hidden by `SheetContent`, but its sheet title and description are still exposed.
**Suggested fix**: Translate `Sidebar` and `Displays the mobile sidebar.` to clear Indonesian (for example `Panel navigasi` / `Menampilkan navigasi seluler.`), change `Close` to `Tutup`, and extend the Indonesian source scan. Re-run `pnpm run check` and the rendered mobile-sidebar check.

### 🟡 Shared dialog close control does not meet the 44px minimum, `resources/js/components/ui/dialog/DialogContent.vue:43`

**Problem**: `DialogClose` contains only a `size-4` `X`; its class has no `min-h-11 min-w-11`, `h-11`, `w-11`, padding equivalent, or label-wrapper minimum. The icon being 16px is separate from target size. `DialogContent` is rendered by `TwoFactorSetupModal`, and spec 0006's global rule says back-office interactive controls are at least `44px`, not merely the enumerated `SidebarTrigger` / `DropdownMenuItem` subset. `SheetContent` has the same issue at `resources/js/components/ui/sheet/SheetContent.vue:54`; `BreadcrumbLink` has no minimum height/width at `resources/js/components/ui/breadcrumb/BreadcrumbLink.vue:13`.
**Why it matters**: Keyboard focus can exist while the pointer / touch target remains too small, especially for the dialog close icon and breadcrumb links. This conflicts with the repo's `min-h-11 min-w-11`, `44px`, `2px` focus contract.
**Suggested fix**: Add `min-h-11 min-w-11` (with flex centering) to `DialogClose`, `SheetClose`-equivalent `DialogClose`, and breadcrumb links, keeping inner icons at `size-4`. Add computed-rendered target checks or browser verification at `1024x768`; do not rely on source scans for `min-h-11` on unrelated controls.

### 🟡 `InputError` uses Tailwind red instead of the `danger` design token, `resources/js/components/InputError.vue:9`

**Problem**: Errors use `text-red-600` (`#dc2626`) rather than `text-danger` (`--color-danger: #b91c1c`). Dark variants were removed, but the invariant token for `danger` errors was not applied. Explicit error text remains present, so this is not a color-alone failure.
**Why it matters**: A core shared form component diverges from `design.md`'s semantic palette and the spec's instruction to route status states through `success`, `warning`, `danger`, `info`; future theme corrections cannot update error color centrally. The current red still has contrast, so impact is consistency rather than an immediate legibility blocker.
**Suggested fix**: Replace `text-red-600` with `text-danger`, keep an icon or explicit message (already present), and extend the source scan to reject ad hoc Tailwind status colors in shared form components.

### 🟡 Unused `STITCH_API_KEY` was added to `.env.example`, `.env.example:94`

**Problem**: The feature adds `STITCH_API_KEY=` under `# for generating UI (Development)`, but no code, config, docs requirement, or build references `STITCH` anywhere. Spec 0006 requires zero external packages / CDN work, not a new UI-generation secret. The file also loses its trailing newline. An empty placeholder does not expose a secret, but it is accidental scope creep.
**Why it matters**: It suggests a development API key belongs to this closed private-LAN application and invites operators to provision a secret that nothing consumes. It also creates avoidable diff noise in a sensitive environment template.
**Suggested fix**: Remove `STITCH_API_KEY`, `# for generating UI (Development)`, and the trailing-newline change from `.env.example`, unless a separate approved spec wires and documents it. Restore EOF newline.

## Nits

- ⚪ `resources/js/pages/auth/Login.vue:68`, `Login` uses positive `tabindex` values; because the password visibility toggle has no explicit `tabindex`, keyboard order can place it after later fields. Consider removing explicit `tabindex` values and rely on DOM order; not blocking because the toggle is reachable.
- ⚪ `app/Http/Controllers/Settings/ProfileController.php:32`, `Profil berhasil diperbarui.` is hardcoded Indonesian instead of passing a key through `__()`. Existing controllers hardcode other Indonesian flash strings; project rules do not forbid it.

## Strengths

- `resources/css/app.css` supplies the complete BPR Agra Dhana light-only token map, local `@font-face`, `bg-brand-gradient`, focus-visible `2px solid var(--color-brand-orange)` + `2px` offset `!important`, and reduced-motion guards; all `dark:` / `.dark` / Bunny Fonts paths are removed.
- `KioskLayout.vue` correctly owns kiosk chrome, keeps `ReceiptGenerator` content-only, enforces `min-h-14 min-w-14`, uses `data-test="kiosk-logout-button"`, `POST /logout`, `router.flushAll()`, `#status`, and exposes no staff navigation; `layoutResolver` maps `kiosk/*` correctly. The kiosk page drops rendering `user.email`, and no route or projection widens.
- Indonesian pass is thorough across listed auth/settings/shared components, `PasswordInput` keeps its visibility toggle keyboard reachable at `44px` with Indonesian labels, Fortify and validation `id` messages are wired (`lang/id`, `lang/id.json`), `Dashboard` pinned copy matches spec 0006, branding `BPR Agra Dhana` / `AD` monogram / `#C8000A` matches AC-3, and `Appearance` is read-only `Tema Terang` for `super_admin` / `admin`, not `lobby_device`.
- `formatRupiah`, `formatDateId`, `formatTimeWib` match pinned outputs for the required samples, rounding, `Math.round`, negative zero, UTC / `+07:00`, Jakarta date-only handling, `hourCycle: 'h23'`, `WIB`, `Rp`, non-finite rejection; tests cover these plus layout lock, `useAppearance`, kiosk, and closed-auth contracts.
- Light lock is consistent end to end: `HandleAppearance` shares `light`, `app.blade.php` has `lang="id"`, `color-scheme: light`, no `@fonts`, no inline dark script, `config/app.php` uses `id` + `BPR Agra Dhana`, `app.ts` uses `BPR Agra Dhana` + `#C8000A`, and both env examples keep `APP_NAME`, `APP_LOCALE`, `VITE_APP_NAME`; no public auth/role/profile/security surface widens.

## Test coverage

`php artisan test`, `composer ci:check`, `pnpm run check`, `pnpm run build`, and `pnpm test` all pass on `HEAD`. `tests/Feature/DesignSystemFoundationTest.php`, `formatters.test.ts`, `useAppearance.test.ts`, `layoutResolver.test.ts`, and `closedAuthPages.test.ts` cover the pinned requirements. Gaps are noted above: invalid calendar-date rollover is not tested, migration output is not scanned, screen-reader English leftovers are not scanned, `DialogContent` / `SheetContent` / `BreadcrumbLink` target sizes are not rendered-measured, `InputError` color token is not enforced, and `STITCH_API_KEY` has no consumer. Manual verification in `docs/specs/0006-indonesian-ui-kiosk-design/verify.md` records `1024x768`, `1280x800`, tablet, keyboard, scanner, reduced-motion, dark-preference, and offline checks; this review did not re-run browser verification. No blockers.
