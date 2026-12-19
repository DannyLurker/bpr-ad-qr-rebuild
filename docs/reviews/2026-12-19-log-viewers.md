# Review, main (log viewers, spec 0016), 2026-12-19

**Reviewed by**: Muse Ember 1.1 Free (fresh reviewer, author on a different model)
**Scope**: 18 files, main vs merge-base 023ac7e079cc2b62cdd114d7a26ac4ca612d7764
**Verdict**: Changes requested

## Summary

The feature implements the Super Admin-only `/logs` page and both BFF list endpoints from spec 0016 with correct route gating, fail-closed page-open audit, recursive metadata secret stripping, snapshot/withTrashed resolution, and thorough Pest/Vitest coverage. Two issues should be fixed before merge: an error state that can hide the very filters needed to recover from a validation error, and two near-duplicate 700-line tab components (against the project's 500-line/component rule) whose duplication has already produced divergent behaviour. Several smaller spec deviations remain: the Aktivitas debounce is 1000 ms instead of the specified 300 ms, device dropdowns are labelled with name instead of account email, and transaction search does not escape LIKE wildcards.

## Major

### 🟠 Error state hides filters when rows are empty, trapping invalid-filter recovery, `resources/js/pages/logs/ActivityLogsTab.vue:158`

**Problem**: When `pageError !== null && rows.length === 0`, both tabs replace the whole filter UI with an alert and a retry button (`ActivityLogsTab.vue:158`, same pattern at `resources/js/pages/logs/TransactionLogsTab.vue:148`). The composables deliberately preserve empty rows on a failed fetch, so this branch is reachable after a successful-but-empty load followed by a debounced invalid free-text filter (malformed IP, overlong search). The user then cannot correct the IP/CIF/search input, and "Coba Lagi" reloads the same invalid query into the same error. The sibling kiosk-sessions page uses this pattern safely because it has no validatable free-text filter input; the log tabs do.
**Why it matters**: A Super Admin who mistypes an IP on an empty result set is stuck on that tab (short of a full page reload, which also writes another page-open audit row) with a retry loop that can never succeed.
**Suggested fix**: Keep the filter controls mounted in the error branch (show the alert above the filters, as the rows-present branch already does), reserving the filters-hidden layout only for failures that did not come from user filter input, and add a composable/component test for empty-rows-plus-422 recovery.

### 🟠 Two near-duplicate 700-line tab components exceed the project size rule and have already diverged, `resources/js/pages/logs/ActivityLogsTab.vue:1`

**Problem**: `ActivityLogsTab.vue` (735 lines) and `resources/js/pages/logs/TransactionLogsTab.vue:1` (705 lines) duplicate the preset/save bar, filter card, device-email derivation, timestamp formatting, expand state, visible-page window, and pagination markup almost verbatim; the composables likewise duplicate `todayInWib`/`shiftYmd`/`presetRange` (`resources/js/composables/useActivityLogs.ts:15` and `resources/js/composables/useTransactionLogs.ts:15`). Root `AGENTS.md` requires keeping frontend files under 500 lines by extracting components and separating UI from state, and the sibling sessions page sits at 445 lines. The duplication has already bitten: the two composables use different debounce delays (1000 ms vs 300 ms, see Minor below).
**Why it matters**: Every future filter/pagination/accessibility fix must be made twice, and the two copies demonstrably drift, so behaviour differs per tab for no product reason.
**Suggested fix**: Extract the shared pieces (preset date-range helpers in the composables layer, shared filter-bar/pagination/expand-row components under the page or components folder) so each tab keeps only its tab-specific filters and columns.

## Minor

### 🟡 Aktivitas debounce is 1000 ms, spec AC-6 requires 300 ms, `resources/js/composables/useActivityLogs.ts:88`

**Problem**: `scheduleDebouncedLoad` waits 1000 ms for CIF/IP changes on the Aktivitas tab, while the Transaksi composable and spec AC-6 ("the search box and IP input debounce by 300 ms") require 300 ms. The Vitest case at `resources/js/composables/useActivityLogs.test.ts:166` locks in the wrong value (advance 999 ms, then 1 ms).
**Why it matters**: Filter feedback on the default tab lags a full second behind the other tab and contradicts the accepted spec; the test now enforces the deviation.
**Suggested fix**: Change the Aktivitas debounce to 300 ms and update the test timings to match.

### 🟡 Device dropdowns are labelled with device name, not account email, `resources/js/pages/logs/ActivityLogsTab.vue:347`

**Problem**: Spec AC-6 requires "a lobby device dropdown labelled with device code and account email", but both tabs render `device_code · device_name` (`ActivityLogsTab.vue:347`, `resources/js/pages/logs/TransactionLogsTab.vue:320`) and never mark soft-deleted devices in the dropdown despite receiving `is_deleted`.
**Why it matters**: Staff identifying a specific kiosk during an incident cannot confirm which account a device belongs to from this dropdown (the separate email dropdown only helps in the other direction), and deleted devices are indistinguishable from active ones when filtering history.
**Suggested fix**: Label device options with device code and account email (with a deleted marker when `is_deleted`), matching AC-6.

### 🟡 Transaction search does not escape LIKE wildcards, `app/Services/Logs/LogViewerService.php:130`

**Problem**: The search pattern is built as `'%'.strtolower(trim($search)).'%'` and bound to `LOWER(...) LIKE ?` with no escaping of `%`, `_`, or `\`. The query is parameterised (no SQL injection), but a literal `%` or `_` in a search term acts as a wildcard instead of matching literally, so e.g. searching `_` matches nearly every row.
**Why it matters**: Search is the slip-dispute lookup path (AC-3); wrong matches for punctuation-bearing terms undermine trust in the exact-record hunt, even though only Super Admin can call it.
**Suggested fix**: Escape `%`, `_`, and `\` in the search term and add an `ESCAPE` clause that works on both MySQL and SQLite, with a Pest case searching a literal `%`/`_` term.

### 🟡 Debounce timers are never cleared when the composable scope is disposed, `resources/js/composables/useActivityLogs.ts:84`

**Problem**: Neither composable registers `onScopeDispose`/`onUnmounted` cleanup for `debounceTimer`. Switching tabs unmounts the tab component and stops its watchers, but a pending timer still fires `load(1)` afterwards, issuing a wasted BFF request (and consuming the 60/min throttle budget) for a tab nobody is viewing.
**Why it matters**: Minor wasted traffic and a confusing late error/loading state on a remount; it also makes the composables leak timers in tests that stop the scope without advancing timers.
**Suggested fix**: Clear the debounce timer on scope disposal in both composables.

### 🟡 No test covers a soft-deleted device account user behind a device, `tests/Feature/LogViewersBffTest.php:21`

**Problem**: The deleted-references tests soft-delete the device itself while its user stays alive. Nothing asserts the nested `lobbyDevice.user` withTrashed resolution (`app/Services/Logs/LogViewerService.php:40` and `:106`) or the email filter (`deviceIdsForEmail`, line 268) when the device's user account is the soft-deleted record, so removing those closures would keep every current test green while silently blanking device emails in rows and filter options.
**Why it matters**: AC-2/AC-3 explicitly require history to stay readable and filterable after account deletion; that specific path is currently unlocked.
**Suggested fix**: Add an activity (and ideally transaction) case with a soft-deleted device user asserting the row email and the `lobby_device_email` filter result.

## Nits

- ⚪ `resources/js/pages/logs/ActivityLogsTab.vue:30`, lucide imports are split into two import statements (`ChevronsLeft/ChevronsRight` separate from the other icons); same at `resources/js/pages/logs/TransactionLogsTab.vue:28`.
- ⚪ `resources/js/pages/logs/ActivityLogsTab.vue:100`, `expandedIds` is never reset on filter/page/sort changes, so a previously expanded row reappears expanded in a new result set; same at `resources/js/pages/logs/TransactionLogsTab.vue:84`.
- ⚪ `tests/Feature/LogViewersBffTest.php:438`, the sidebar test greps source text between string markers instead of asserting rendered behaviour, so it is brittle to formatting and would not catch a logic inversion in the computed.
- ⚪ `docs/specs/0016-log-viewers/verify.md:57`, stale unchecked boxes at lines 57 and 66 contradict the checked AC-8 command steps at lines 20-24 of the same file.

## Strengths

- Authorisation is layered exactly as specced (page route, both BFF routes inside the shared `bff` stack, sidebar branch) and locked by Pest cases for guest/admin/lobby_device on page and endpoints.
- The page-open audit is genuinely fail-closed (written before render, forced-failure trigger test) and writes nothing on BFF fetches.
- Recursive metadata denylist stripping is proven by whole-body poison-value assertions, and snapshot role, withTrashed actor/device, sessionless-IP exclusion, and constant query counts as rows grow are all covered.
- Composables guard against stale responses with a latest-load id and preserve rows on failure; OpenAPI, generated types, and Wayfinder helpers are consistent with the implementation.

## Test coverage

Configured signal (Pest + Vitest): `tests/Feature/LogViewersBffTest.php` thoroughly covers both endpoints' filters, validation 422s, role denial, poison strip, pagination at 15, snapshot role, filter options, query counts, indexes, and the audit/fail-closed behaviour; both Vitest suites cover filter-to-query mapping, WIB presets, page reset, debounce, and failure-preserves-rows. Gaps: the Aktivitas debounce test encodes 1000 ms against the spec (see Minor), no literal-wildcard search case, no soft-deleted device-user case, and no component-level test for the empty-rows error branch or dropdown labelling (manual verify steps cover these only loosely).
