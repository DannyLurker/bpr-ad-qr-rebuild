# Review, main (health diagnostics, spec 0017), 2026-12-19

**Reviewed by**: DeepSeek V4.1 Flash 1214 Free (fresh reviewer, author on a different model)
**Scope**: 30 files, main vs merge-base a4a6cae51e901a28dfee18da1de3e2402ebc8623 (working tree clean; the added Pest/Vitest tests are in HEAD and included)
**Verdict**: Approve with nits

## Summary

The feature delivers the Super Admin-only `/diagnostics` page, both BFF endpoints, the probe seam on the master client, the zero-byte TCP printer probe, the marked test slip path, and OpenAPI/Wayfinder contracts exactly as spec 0017 describes. Access control, audit metadata hygiene, no-fallback device addressing, and the "never writes `transaction_logs`" invariant are all implemented correctly and well tested, and the frontend keeps state in `useDiagnostics` with spec-matching Indonesian copy and accessible states. No blockers or majors were found; the findings are a small config edge case, a benign cross-card request race, two uncovered probe branches, one stale verification command, and a few nits.

## Minor

### 🟡 Overlapping probe actions can race across the two cards, `resources/js/composables/useDiagnostics.ts:94`

**Problem**: `recheckMaster()` only guards `isMasterChecking || isTestPrinting` (line 95), and `recheckPrinter()` / `selectDevice()` / `printTestSlip()` do not guard against `isMasterChecking`. The UI disables only the requesting card's buttons (`MasterDiagnosticsCard.vue:122`, `PrinterDiagnosticsCard.vue:268`), so a master recheck can be fired while a printer recheck or test print is in flight, and vice versa. Both `fetchStatus` calls then write `devices`, `recent_checks`, and `pageError` from whichever response finishes last.
**Why it matters**: Outcomes are benign today (both server requests succeed and both audit rows are written), but `recent_checks` or `pageError` can visibly regress to an older snapshot, and this is the kind of race that becomes a real bug once more state is added.
**Suggested fix**: Serialize the four actions behind one shared busy flag (or add the missing cross-guards to each function and disable both cards' buttons while any request runs), and add a Vitest case asserting the second action is a no-op while the first is pending.

### 🟡 `host_display` disagrees with the probe on whitespace-padded `base_url`, `app/Services/Diagnostics/DiagnosticsService.php:249`

**Problem**: `HttpMasterDataClient::probe()` trims `base_url` before validation and probing (`HttpMasterDataClient.php:34-36`), and `validatedConfig()` trims it for lookups too, so a config value like `" https://bank.internal/api "` probes successfully. `masterHostDisplay()` reads the raw config value and runs `filter_var($baseUrl, FILTER_VALIDATE_URL)`, which fails on surrounding whitespace, returning `host_display = null` for a `reachable` probe.
**Why it matters**: The summary card would read "Alamat server belum diatur" while "Koneksi master API" reads Berhasil in exactly the live cutover scenario the page exists to diagnose.
**Suggested fix**: Normalize the configured base URL the same way the client does (trim, then validate and parse) before deriving the host, ideally through a shared helper so the rules cannot drift.

### 🟡 Verification checklist cites a test file that does not exist, `docs/specs/0017-health-diagnostics/verify.md:18`

**Problem**: The checked command is `php artisan test --compact tests/Unit/MasterDataProbeTest.php tests/Feature/DiagnosticsBffTest.php`, but `tests/Unit/MasterDataProbeTest.php` has never existed; the probe unit tests were added to `tests/Feature/HttpMasterDataClientTest.php` instead.
**Why it matters**: The verification record claims a command passed that cannot be run as written, and the next verifier will hit a missing-path failure before trusting the checklist.
**Suggested fix**: Point the command at `tests/Feature/HttpMasterDataClientTest.php` (or move the probe tests to the claimed path) and re-run it.

### 🟡 The probe's production HTTPS guard is untested, `app/Services/MasterData/HttpMasterDataClient.php:47`

**Problem**: `probe()` duplicates the production plain-HTTP rejection branch (lines 47-55) from `validatedConfig()`, but `HttpMasterDataClientTest` only covers that rule for lookups (line 390). No probe test runs under `production` environment with an `http://` base URL, and no test asserts that `verify_tls` or the `2`/`3` second probe timeouts are forwarded to the HTTP client.
**Why it matters**: This is a security-relevant branching path in new code; a future refactor of `probe()` could drop the production guard or the TLS override without any test failing.
**Suggested fix**: Add one probe test switching the environment to production with an `http://` base URL (asserting `not_configured` and no request sent), and cover TLS verification/timeout options through a Guzzle handler or middleware assertion if practical.

### 🟡 `TcpPrinterProbe` unreachable path is untested, `app/Services/Diagnostics/TcpPrinterProbe.php:35`

**Problem**: The loopback socket test covers only the `reachable` branch; the `unreachable` return when `stream_socket_client()` fails has no direct test (feature tests mock `PrinterProbeInterface`).
**Why it matters**: The failure branch is the primary reason the probe exists and is where timeout/error handling lives; an exception or wrong state string there would slip past the suite.
**Suggested fix**: Add a loopback test connecting to a just-closed loopback port (or a bound-then-closed ephemeral port) and assert `state === 'unreachable'` with a non-negative latency.

## Nits

- ⚪ `resources/js/composables/useDiagnostics.ts:187`, `isTestPrinting` stays `true` across the follow-up `fetchStatus('all')` refresh, so "Cetak slip uji" can read "Mengirim slip…" for up to ~5 seconds after the POST has already returned; consider clearing the pending flag once the test-print request settles.
- ⚪ `resources/js/pages/diagnostics/components/PrinterDiagnosticsCard.vue:231`, for an uncertain failure the server message (`TestPrintController.php:32-34`) is identical to the fixed warning paragraph below it, so the same sentence renders twice; a distinct generic failure message plus the partial-paper warning would read better.
- ⚪ `app/Services/Diagnostics/DiagnosticsService.php:243`, base URL trimming, URL validation, and production scheme rules are now duplicated across `HttpMasterDataClient::probe()`, `validatedConfig()`, and `masterHostDisplay()`; extracting one small base-URL helper would keep them from drifting (and was the root of the whitespace mismatch above).

## Strengths

- The security model is enforced end to end: the master probe sends a token-free `GET` with assertions on the outgoing request and on audit metadata, and test prints go straight to `ReceiptPrinterInterface` with the selected device's `PrinterAddress`, proven against a different global `bpr.kiosk.printer_ip` value and with `transaction_logs` asserted empty on every outcome.
- The Pest suite is genuinely behavioral and thorough across role denial, validation matrices, device resolution fallbacks, audit row contents, and recent-check history mapping; `useDiagnostics` cleanly separates state from the page components with Vitest coverage of scoped retention, failure rollback, and pending flags.
- UI copy matches the spec text, status states pair icons with labels, controls meet the 44 px target, and no dark-mode or out-of-system styling slipped in.

## Test coverage

Covered well: AC-1 through AC-7 as listed in the spec (mock zero-network probe, http probe 200/404 reachable, connection failure unreachable, blank/invalid base URL `not_configured`, no auth header, zero-byte loopback printer connect, all device-resolution fallbacks, explicit-check audit rows versus zero rows for load probes and validations, test print success and three failure outcomes with `transaction_logs` untouched, role/guest denial, OpenAPI + regenerated types, and the composable suite). Gaps: `TcpPrinterProbe` unreachable branch, `HttpMasterDataClient::probe()` production HTTP guard and TLS/timeout options, and cross-action concurrency guards in `useDiagnostics`.
