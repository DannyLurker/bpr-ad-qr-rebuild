# Review, main, 2026-12-14

**Reviewed by**: Muse Ember inline (degraded review, author on Muse Ember family; the cross model subagent attempts on two different model families both stopped at the free usage limit, so this review shares the author blind spots)
**Scope**: 82 files, main range e376885..HEAD (commits f18977c through 3311851)
**Verdict**: Changes requested

## Summary
The feature builds the full deposit and withdrawal slip thread: server side preview with a signed token, idempotent TCP print over port 9100, transaction and activity records written only after the socket accepts the payload, and a Vue kiosk flow with retry warnings. The core flow is well guarded and well tested. Two major issues sit around the edges: the new NOT NULL phone column migration can fail on a database that already holds rows, and the printer capability profile is still the library default while the spec still lists the exact Epson model choice as open.

## Major
### 🟠 NOT NULL phone migration has no backfill for existing rows, `database/migrations/2026_12_03_000007_create_transaction_logs_table.php:61`
**Problem**: The migration changes `initiator_phone_number` from nullable to required with a plain column change and no data step. A database that already holds a slip row with a null phone (the local development database currently holds 10 rows and 1 of them has a null phone) will fail the migration on MySQL strict mode, or silently rewrite the value on a lenient mode.
**Why it matters**: The first deployment onto any database used during development or manual printer testing can stop at the migrate step, or worse, proceed with corrupted empty values that then print and export as blank phone data.
**Suggested fix**: Before the column change, decide the fate of null rows in the migration itself (fill a placeholder, or remove test rows by an explicit operator step documented in the migration), and add a migration test that seeds a null row on the old schema first. Alternatively keep the column nullable at the database level and let the form requests own the required rule, since the API already enforces it.

### 🟠 Capability profile is hardcoded to the library default, `app/Services/Kiosk/Printing/Mike42ReceiptPrinter.php:25`
**Problem**: `CAPABILITY_PROFILE` is fixed to `default` and loaded at line 47 on every print. The spec still carries an open item to provide the exact Epson model and confirm its capability profile, text encoding, and paper behavior (`docs/specs/0011-deposit-withdrawal-slip/index.md:152`), while `verify.md` marks the model and profile steps as done. No config key or device field selects a profile anywhere in the codebase.
**Why it matters**: The slip renders a raster logo through `EscposImage` and cuts the paper, both of which depend on profile support. On a printer model whose profile differs from the library default, the logo or cut can fail or render wrong, and the current tests cannot catch it because the fake connector bypasses real profile behavior.
**Suggested fix**: Record the exact Epson model, put its profile name in config (or state in the spec that the tested model runs correctly on the default profile, with the manual test evidence), and close or correct the contradicting checklist items in the spec and `verify.md` so they tell one story.

## Minor
### 🟡 Slip form shows account balances next to the radio cards, `resources/js/components/kiosk/KioskSlipForm.vue:145`
**Problem**: Each account card on the slip form renders a `Saldo` value from the verified customer projection. Spec 0011 AC-3 says the balance value is never returned to the slip UI. That sentence is written about the withdrawal recheck, and the balance here comes from the feature 10 verified projection after PIN entry, so this is a wording conflict rather than new exposure. Still, the slip screen is where a bystander is most likely to look over a shoulder.
**Why it matters**: A reader cannot tell from the spec whether showing balances on this screen is allowed, and future changes may copy the pattern into places the spec means to forbid.
**Suggested fix**: Either drop the balance from the slip form cards (account choice already happened, and the verified summary screen shows balances in its own step), or amend AC-3 to state that the verified projection balance may show while the recheck itself never returns a balance.

### 🟡 Failed branch in the existing result lookup can never run, `app/Services/Kiosk/SlipPrintService.php:387`
**Problem**: `existingResult` returns a printer failure result when the latest activity for the transaction is `kiosk.slip_print_failed`. But every failure activity is recorded with a null target (`recordActivity` at line 424 sets the target only when a transaction exists, and a transaction row exists only after an accepted print), so a failed activity pointing at a transaction log cannot occur.
**Why it matters**: Dead code in the idempotency heart of the feature invites a future editor to wire real behavior into a path that looks tested but is not, and readers must work out why it is there.
**Suggested fix**: Remove the unreachable branch, or if a real case exists, name it in a comment and add a test that reaches it.

### 🟡 Optional phone handling survives in layers below the new required rule, `app/Services/Kiosk/SlipPrintService.php:60`
**Problem**: The request rules now require the phone, but the layers below still treat it as optional: `SlipDocument` accepts a null phone (`app/Services/Kiosk/Printing/Data/SlipDocument.php:25`), the renderer skips the phone line when empty, the composable still sends `phoneNumberInput.value.trim() || null` (`resources/js/composables/useKioskReceiptGenerator.ts:804`), and both services convert empty values to null. If any future caller reaches `SlipPrintService` without the form request, the slip prints first and the transaction insert then fails on the NOT NULL column after paper is already out, which is the exact uncertain window the spec warns about.
**Why it matters**: The safety of the required phone rule currently rests on one layer. A bypass produces the worst outcome in this feature: printed paper with no transaction row and no accepted activity row.
**Suggested fix**: Make the phone non nullable in `SlipDocument` and in the services, send the trimmed string from the composable without the null fallback, and tighten the renderer field call accordingly.

### 🟡 Session and CIF token claims compare with plain equality, `app/Services/Kiosk/SlipPreviewTokenService.php:105`
**Problem**: The signature check uses `hash_equals`, but the session id hash and CIF hash checks on lines 105 and 109 use `!==`. The payload carries HMAC hashes rather than raw values, so the practical risk is low.
**Why it matters**: Inconsistent comparison style in security code is easy to copy into a place where the compared value is secret in clear text.
**Suggested fix**: Use `hash_equals` for both claim comparisons to match the signature check directly above them.

### 🟡 Thirty second print lock can expire before a slow send finishes, `app/Services/Kiosk/SlipPrintService.php:138`
**Problem**: The cache lock that stops a second send for the same idempotency key lasts 30 seconds. The connector timeout is five seconds per write call, and a stalling printer can stretch a send across many slow writes. If the lock expires mid send, a duplicate request can take a fresh lock and print a second copy; its insert then hits the unique key and returns the first result quietly, with no duplicate warning to the customer.
**Why it matters**: Duplicate paper is the exact harm the lock and the warning flow exist to prevent. The window needs a stalling printer, so it is unlikely on a healthy LAN, but the failure is silent when it happens.
**Suggested fix**: Either extend the lock past the worst case print duration, or record a warning level activity when the unique conflict path returns an existing result after a second send actually reached the printer.

## Nits
- ⚪ `docs/specs/0011-deposit-withdrawal-slip/index.md:52`, the data model sketch still lists `initiator_phone_number` as nullable, and the endpoint table at line 69 still calls it optional, after AC-3 changed it to required.
- ⚪ `config/bpr.php:42`, the fallback printer address hardcodes one LAN address when the env value is missing, so a misconfigured deploy silently targets that address instead of failing closed. Documented as intentional, worth a conscious yes.

## Strengths
- The preview token binds session, CIF, account, owner, amount, date, and every form value as HMAC hashes, so no person data rides in the token in clear text.
- Print ordering is right: socket accept first, then one database transaction writes the transaction row plus started and accepted activity rows, and the unique idempotency key plus cache lock stop double sends.
- Withdrawal balance rechecks run at preview and at print without ever returning the balance, and the typed account path uses a narrow projection that exposes only the matched account details.
- Printer address resolution fails closed on an invalid device override instead of falling back to the shared address, which matters because slips carry customer data.
- Activity metadata stays minimal (request id and printer result only), and the audit test proves no owner name, phone, CIF, account, amount, or token reaches the activity log.

## Test coverage
The suite is configured and strong: the `/test` gate ran `composer ci:check` green with 366 Pest tests, 79 Vitest tests, Pint, PHPStan level 7, `vp check`, `vue-tsc`, and `api:check`. Preview eligibility, token binding and expiry, print idempotency, failure rows with no transaction row, audit metadata hygiene, printer outcomes, and the composable retry flow all have real behavior tests. Gaps worth knowing: no test migrates a database that already holds a null phone row (the schema test runs on a fresh database), no Vue component test renders `KioskSlipForm` so the new `required` attribute itself is unasserted, the fake connector cannot exercise real capability profile behavior, and the older `PrinterFoundationTest` case that prints with a null phone now exercises a path the required rule makes unreachable through the API.
