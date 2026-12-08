# Verify: Indonesian UI & kiosk design system · spec 0006 · updated 2026-12-08

_Steps derived from spec 0006 acceptance criteria. `/check verify` runs these; `/test` locks the durable ones._

## UI / manual

- [ ] Set the OS or browser to dark mode and add an `appearance=dark` cookie, then reload `/login` and `/dashboard` → the page stays on the white light canvas, `<html>` has no `.dark` class, and `/settings/appearance` still shows `Tema Terang` with no theme controls → AC-2
- [ ] View source on `/login` → `<html lang="id"`, `color-scheme: light`, the title ends with `BPR Agra Dhana`, and there are no external font links, `fonts.bunny.net` requests, or inline `.dark` scripts → AC-1, AC-2
- [ ] Open `/login` → the red `AD` monogram and the fixed `BPR Agra Dhana` wordmark render, and the decorative mark adds no spoken name for screen readers → AC-3
- [ ] Sign in as Super Admin and open `/dashboard` at 1024x768 and 1280x800 → heading `Beranda`, `Selamat datang, {nama}`, `Anda masuk sebagai {peran}.`, `Siap melayani transaksi nasabah.`, and the sidebar lists only `Beranda` and `Pengaturan` → AC-4
- [ ] Open `/settings/appearance` as Admin → `Tema Terang` and the pinned sentence `Aplikasi ini selalu menggunakan tema terang. Tidak ada pilihan tema gelap atau sistem.` render with no controls, while a Lobby Device account receives 403 → AC-2
- [ ] Tab through the sidebar trigger, `Beranda`, `Pengaturan`, the user menu, and the settings tabs `Profil` and `Keamanan` → every control is at least 44px, focus shows a `2px` orange indicator with `2px` offset, and no `Repository`, `Documentation`, or `Tampilan` entry appears → AC-4, AC-6
- [ ] Submit the login form with a wrong password → the Indonesian message `Email atau kata sandi yang Anda masukkan tidak sesuai.` appears and no session starts → AC-6
- [ ] Open `/settings/profile` and submit an empty name, then save a valid name → the inline error reads `Kolom nama wajib diisi.` and a successful save shows `Profil berhasil diperbarui.` → AC-6
- [ ] Open the confirm password and two factor challenge screens, and toggle password visibility → labels are Indonesian (`Lanjutkan`, `Tampilkan kata sandi`, `Sembunyikan kata sandi`), the toggle is at least 44px, and no English starter kit copy remains → AC-6
- [ ] Sign in as Lobby Device and open `/receipt-generator` at 1024x768, 1280x800, and tablet width → the header shows the device identity and role, the page shows `Cetak Slip Transaksi` content, the footer reads `BPR Agra Dhana · Terminal layanan nasabah`, no sidebar or staff links appear, and there is no horizontal overflow → AC-5
- [ ] Click `Keluar` in the kiosk header → the browser sends `POST /logout`, the session ends, and the login page loads → AC-5
- [ ] Inspect the kiosk `#status` region and exercise the kiosk controls → `#status` is an empty fixed bottom left `pointer-events-none` region, `Keluar` is at least 56px, keyboard focus stays visible with reduced motion enabled, and typed or scanner input remains selectable → AC-5
- [ ] Run the formatter helpers in the browser console → `formatRupiah(1500000)` returns `Rp 1.500.000`, `formatRupiah(0)` returns `Rp 0`, `formatRupiah(-1500000)` returns `-Rp 1.500.000`, `formatDateId('2026-12-07')` returns `07 Des 2026`, and `formatTimeWib('2026-12-06T17:05:00Z')` returns `00:05 WIB` → AC-7

## Commands

- [ ] `pnpm test` → 38 Vitest tests pass, covering formatters, `KioskLayout` resolution, light mode, and closed auth page contracts → AC-3, AC-5, AC-7, AC-8
- [ ] `pnpm run build` → the build succeeds, the bundled woff2 assets come from `resources/fonts`, and a search of `public/build` finds no `fonts.bunny.net` reference → AC-1, AC-8
- [ ] `composer ci:check` → `vp check`, OpenAPI types, `vue-tsc`, Vitest, Pint, PHPStan, and the full Pest suite (195 tests) pass, including the Indonesian login and profile messages plus the source scans → AC-1, AC-2, AC-4, AC-6, AC-8

## Acceptance-criteria coverage

- AC-1: documented shell step and the build command.
- AC-2: dark preference reload, document shell, appearance policy step, and the full CI command.
- AC-3: logo step, dashboard step, and the Vitest layout resolver command.
- AC-4: dashboard step, sidebar and settings target step, and the full CI command.
- AC-5: kiosk shell, kiosk exit, kiosk status and controls steps, plus the Vitest command.
- AC-6: sidebar labels, invalid login, profile messages, auth screens, and the full CI command.
- AC-7: formatter console step and the Vitest command.
- AC-8: every command above plus the source scans inside `composer ci:check`.
