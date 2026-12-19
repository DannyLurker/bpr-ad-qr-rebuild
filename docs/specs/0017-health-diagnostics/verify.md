# Verify: Printer and master API health diagnostics · spec 0017 · updated 2026-12-18

_Steps derived from spec 0017 acceptance criteria. `/check verify` runs these; `/test` locks the durable ones._

## UI / manual

- [x] Sign in as Super Admin, open Diagnostik in the sidebar, and confirm the page loads with summary cards, both detail cards, and the recent checks list → AC-1, AC-6
- [x] Sign in as Admin, confirm the Diagnostik entry is absent from the sidebar, open `/diagnostics` directly, and expect a 403 page → AC-1
- [x] In mock mode, confirm Mode data bank reads Mock with Lingkungan pengujian, Koneksi master API reads Mode simulasi with a dash latency, and no bank server is contacted → AC-2, AC-6
- [x] Press Uji koneksi ulang and confirm a `diagnostics.master_checked` row with result Mode simulasi tops Pemeriksaan terbaru → AC-5, AC-6
- [x] Pick another lobby device in the printer picker and confirm the printer card rechecks that device and records a `printer_checked` row → AC-3, AC-5, AC-6
- [x] Press Cetak slip uji against a reachable printer and confirm a marked test slip prints (0 amounts, dash identifiers, slip uji remark), a success row appears in Pemeriksaan terbaru, and no transaction log row exists for it → AC-4, AC-5, AC-6
- [x] Go offline from a printer (wrong printer IP on a scratch device), recheck, and confirm Tidak terjangkau plus a failed history row; attempt the test print and confirm the error plus the partial paper warning when the write is uncertain → AC-3, AC-4, AC-6
- [x] Select a device with no printer IP and confirm Belum diatur with both printer buttons disabled → AC-3, AC-6

## Commands

- [x] `php artisan test --compact tests/Feature/HttpMasterDataClientTest.php tests/Feature/DiagnosticsBffTest.php` → all tests pass → AC-2 through AC-5, AC-7
- [x] `pnpm test` → all Vitest tests pass, including `useDiagnostics.test.ts` → AC-6
- [x] `pnpm run api:check` → generated OpenAPI types are current → AC-7
- [x] `pnpm run check` → format and lint clean → AC-7
- [x] `pnpm run types:check` and `composer types:check` → type checks clean → AC-7
- [x] `pnpm run build` → frontend build succeeds and the Vite manifest includes `diagnostics/Index` → AC-7
- [x] `composer ci:check` → full backend and frontend gate passes → AC-7

## Acceptance criteria coverage

- AC-1 covered by the open step, the Admin 403 step, and the Pest route tests · AC-2 covered by the mock mode step and the probe unit tests · AC-3 covered by the picker and offline steps and the Pest status tests · AC-4 covered by the test print step, the offline step, and the Pest test print tests · AC-5 covered by the recheck, picker and test print steps and the Pest audit tests · AC-6 covered by the UI steps and the Vitest composable tests · AC-7 covered by the command steps
