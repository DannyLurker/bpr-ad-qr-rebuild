# Verify: Kiosk Entry and PIN Gate · spec 0010 · updated 2026-12-12

_Steps derived from the spec 0010 acceptance criteria and value sourcing rules. `/check verify` runs these; `/test` locks the durable ones._

## UI / manual

- [ ] Sign in as a `lobby_device` and open `/receipt-generator` → the entry screen shows the `Pindai QR` and `Nomor rekening` tabs, the camera viewport with `Arahkan QR ke area pemindai` and `Pemindai siap · data tetap terlindungi`, a visible manual code field, the `Nomor rekening nasabah` field on the account tab, and the `Lanjutkan` button, and the shell mounts without `AppLayout` → AC-10
- [ ] Open `/receipt-generator` as a guest, then as Admin → the guest is redirected to `/login` and the Admin receives `403` → AC-9
- [ ] Scan the printed sheet for `000101` with the camera → the scanner stops on the first detection and the page moves to the PIN gate with the masked name and the account count, and the browser never navigates to or fetches the scanned URL (network panel shows only Laravel calls) → AC-1, AC-10
- [ ] Paste the full `APP_URL/q/CODE` URL, then the bare lowercase code, then a code with surrounding spaces into the manual field → each resolves to the same PIN gate, and a typed CIF or an account number in QR mode returns the generic Indonesian not found error → AC-1, AC-10
- [ ] Open a printed QR URL with `?qr=CODE` → the page submits entry once, strips the query from the address bar, and does not resubmit on reload or back navigation → AC-9
- [ ] Deny the camera permission, then open the page in a browser without camera support → `Kamera tidak dapat diakses. Gunakan kolom kode QR manual atau hubungi petugas.` and `Perangkat ini tidak mendukung pemindaian kamera. Gunakan kolom kode QR manual.` render, and the manual field and account tab still submit → AC-10
- [ ] Open the `Nomor rekening` tab, type `1001000101`, and submit → the deposit only pane shows the masked name, the matched account chip, and `Untuk penarikan tunai, silakan gunakan lembar QR atau hubungi petugas.`, with no PIN prompt, no balance, and no withdrawal option, and a leading zero test such as `01001000101` is preserved in the request → AC-2, AC-10
- [ ] Submit the unknown account `1009999999` → a generic Indonesian not found error renders and no session state or `customer_pins` row is created → AC-2
- [ ] On the PIN gate, enter four wrong PINs → each submit clears the dots, shows the remaining attempts in an alert that is announced, and the sixth dot never displays, and no unmasked name, account number, CIF, or balance appears in the DOM → AC-4, AC-11
- [ ] Confirm the keypad submits only through the enabled `Verifikasi PIN` button at six digits, Enter submits the same way, `Hapus` removes one digit, `Kosongkan` clears all, and typing on the account tab does not move the hidden PIN → AC-11
- [ ] Enter the fifth wrong PIN → the lockout message shows 15 minutes, the keypad stays disabled, and a second kiosk for the same CIF also reports the lock → AC-4
- [ ] Move `locked_until` into the past for the CIF, then submit the correct PIN → the attempt succeeds and `failed_attempts` and `locked_until` are cleared, proving the expiry path → AC-4
- [ ] Enter the temporary PIN `000101` → the change screen asks for the new PIN and then a confirmation as two stages, shows the three rules in Indonesian, and renders the same keypad pattern → AC-5, AC-12
- [ ] Submit `111111`, `123456`, `987654`, the temporary PIN `000101`, and a mismatched confirmation → each renders the exact AC-5 message, keeps the change step, and does not increment `failed_attempts` → AC-5, AC-12
- [ ] Submit a valid new PIN → the transaction choice dialog opens directly (no verified summary screen since the spec 0011 amendment), `temp_pin_hash` is empty, `pin_changed_at` is set, and the screen never renders the temporary PIN → AC-5, AC-12
- [ ] Press `Batal` on the change screen → the state clears and returns to entry, and the temporary PIN still works on the next attempt until the session expires → AC-12
- [ ] After PIN success, a modal offers `Setor` and `Penarikan` directly; choose `Setor` → the deposit slip form renders, `kiosk.transaction_selected` is written, and the chosen type is in the session → AC-7
- [ ] Press `Selesai`, then `Batal`, then reload and confirm entry → each clears `kiosk.customer` and returns to the entry screen → AC-7, AC-8
- [ ] Reload while on the PIN gate, the change step, and the verified stage → each reload restores the same step without re-entering the PIN, and the verified stage reopens the transaction choice dialog → AC-8
- [ ] Leave the kiosk idle for more than 120 seconds on the PIN gate and again on the summary, while the 30 second heartbeat keeps running → the customer state still expires, the Indonesian notice renders, and entry returns → AC-8
- [ ] Force the bank lookup to fail after a correct PIN → the dialog still opens, choosing a type lands on the slip form with `Data rekening belum dapat dimuat.` and `Coba lagi`, then restore the bank and press it → accounts load without a second PIN entry → AC-6
- [ ] Choose a transaction while `customer` is null → the slip form account fallback blocks preview until `Coba lagi` loads the accounts → AC-7
- [ ] Request `/q/CODE` for a printed code, then `/q/0123456789AB`, then `/q/not-a-code` → the first two return `302` to `/receipt-generator?qr=...` and the third returns `404`, with no database lookup and no existence disclosure → AC-9
- [ ] Open the kiosk at `1024x768` → the entry, PIN gate, change, summary, and modal fit without scrolling and every control is at least 56 px, with the light only palette → AC-10
- [ ] Inspect the Inertia props for the kiosk page → `kiosk_state`, `customer`, `availability`, `qr_code`, `pin_max_failed_attempts`, `idle_timeout_seconds`, `last_activity_at`, and `expired_notice` exist at the top level, and the shared `kiosk` prop is unchanged → AC-9
- [ ] Scan the change, summary, and modal screens for the temporary PIN, a PIN hash, a token code, or a balance in the page source or the session payload → none appear outside the approved verified projection → AC-8, AC-13

## API / behaviour

- [ ] `POST /bff/kiosk/entry` with `entry_type=qr` and a URL containing query and fragment → `200` with exactly `step: pin`, `masked_name`, `account_count`, `last_activity_at`, and `idle_timeout_seconds`, and the response holds no `cif`, `exists`, `allowed_transactions`, token code, full name, account number, or balance → AC-1
- [ ] `POST /bff/kiosk/entry` with a missing field, a non-string field, and a 513 character `value` → each returns `422 VALIDATION_ERROR` with a field error → AC-1
- [ ] `POST /bff/kiosk/entry` with a bare lowercase code, then an unknown code, a malformed code, a typed CIF, and an account number in QR mode → the lowercase code succeeds, and every other case returns `404 NOT_FOUND` with no session state and no `customer_pins` row → AC-1
- [ ] Point the mock bank at a customer with zero accounts and submit a QR entry → the generic `404 NOT_FOUND` renders instead of a `500` → AC-1
- [ ] `POST /bff/kiosk/entry` with `entry_type=account_number` and `1001000101` → `200` with exactly `step: deposit_only`, `matched_norek`, `kdunit`, `produk`, `produk_label`, `masked_name`, `allowed_transactions: ['deposit']`, `last_activity_at`, and `idle_timeout_seconds`, and no balance, CIF, sibling account, unmasked name, or withdrawal → AC-2
- [ ] `POST /bff/kiosk/entry` with an account whose returned accounts do not contain the strict `norek` → `404 NOT_FOUND` and no session state → AC-2
- [ ] Inspect the provisioned `customer_pins` row after a first QR entry and after a first account entry → exactly one row per CIF, `temp_pin_hash` matches the stripped last six CIF digits left padded, `pin_hash` is null, `must_change_pin` is true, `failed_attempts` is 0, and `locked_until` is null → AC-3
- [ ] Run two first entries for one CIF concurrently → exactly one row exists and both responses succeed, proving the unique violation catch → AC-3
- [ ] Submit a QR token whose bank CIF differs from `customer_cif` → the generic `404`, no session, and no row → AC-3
- [ ] Submit a QR token for a CIF with no digits → `409`, and submit a QR token for a CIF shorter than six digits → a zero padded temp PIN is provisioned, proving the derivation and the QR fail closed branch → AC-3
- [ ] Submit an account entry whose CIF has no digits, then one whose row is malformed → the deposit succeeds in both cases, the row is left untouched, and no PIN prompt appears, proving account provisioning is best effort → AC-3
- [ ] Run a second entry for a CIF that already has a PIN → the existing row is unchanged, including a custom `pin_hash`, `failed_attempts`, and `locked_until` → AC-3
- [ ] Force a `customer_pins` row with both hashes null, then a row with `must_change_pin = false` and no `pin_hash`, and submit a QR entry → each returns `409 CONFLICT` with `PIN nasabah belum dapat digunakan. Silakan hubungi petugas.` and no PIN prompt → AC-3
- [ ] Send a CIF field in the PIN body, then change the session CIF in the database → the request body CIF is ignored and the PIN is checked against the session CIF only, proving the CIF source → AC-4
- [ ] `POST /bff/kiosk/pin` with four wrong PINs → `422 VALIDATION_ERROR` with `details.remaining_attempts` 4, 3, 2, and 1, four `kiosk.pin_failed` rows, and no `401` → AC-4, AC-13
- [ ] `POST /bff/kiosk/pin` with the fifth wrong PIN → `423 LOCKED` with `details.lock_minutes` 15 and `details.locked_until`, `locked_until` set, one `kiosk.pin_failed` with 0 remaining, one `kiosk.pin_locked`, and a further attempt returns `423` before hashing and writes `kiosk.pin_failed` with `reason: 'locked'` without incrementing → AC-4, AC-13
- [ ] Move `locked_until` less than one minute into the future, then submit a wrong PIN → `423` reports `details.lock_minutes: 1`, proving the `ceil` rule → AC-4
- [ ] Submit the correct PIN after the lock expires → `200` with `step: verified` or `step: pin_change`, `failed_attempts` reset, `locked_until` null, and one `kiosk.pin_verified` with the correct `via` → AC-4, AC-13
- [ ] Submit the correct temporary PIN → `step: pin_change` with `last_activity_at` and `idle_timeout_seconds`, and submit the correct permanent PIN → `step: verified` with the exact verified wrapper → AC-4, AC-6
- [ ] `POST /bff/kiosk/pin/change` with a mismatch, `111111`, each ascending and descending set value, and the temporary PIN → each returns `422` with the exact AC-5 field message and leaves `must_change_pin` true → AC-5
- [ ] Complete the temp verify on one kiosk, change the PIN on a second kiosk, then submit the change on the first → `409 CONFLICT`, the state clears, and the new PIN still works → AC-5
- [ ] `POST /bff/kiosk/pin/change` with a valid new PIN → `200` with `step: verified`, `pin_hash` set, `temp_pin_hash` null, `must_change_pin` false, `pin_changed_at` set, and one `kiosk.pin_changed` row → AC-5, AC-13
- [ ] Call `GET /bff/kiosk/customer` after verification → `200` with the exact verified wrapper, the full name, CIF, accounts, balances, and `allowed_transactions: ['deposit', 'withdrawal']`, and one `master_data.balance_viewed` row carrying `lobby_device_id`, the actor, IP, and request id → AC-6, AC-13
- [ ] Call `GET /bff/kiosk/customer` on the PIN gate and on the deposit only path → each returns `409 CONFLICT` with `details.current_step`, never a balance → AC-6, AC-8
- [ ] Request `kiosk` through the existing master data BFF as a `lobby_device`, then as staff → the lobby device receives `403`, proving the kiosk client cannot request the kiosk projection, and the staff path is unchanged → AC-6
- [ ] Fail the bank call after a correct PIN, then call `GET /bff/kiosk/customer` with the bank still down → the PIN response keeps `step: verified` with `customer: null` and `availability: unavailable`, and the read returns `502` or `504` without clearing the session → AC-6
- [ ] Point the mock bank at a customer with zero accounts for the post PIN read → `availability: unavailable`, not a `500` → AC-6
- [ ] `POST /bff/kiosk/transaction` with `deposit`, then `withdrawal`, then an invalid type → the two valid calls return the exact `transaction_form` shape, store the type in the session, and write `kiosk.transaction_selected`, and the invalid type returns `422` → AC-7, AC-13
- [ ] Call `POST /bff/kiosk/transaction` with `withdrawal` on the deposit only path, and from the `pin` stage → each returns `409 CONFLICT` with `details.current_step` → AC-7, AC-8
- [ ] `POST /bff/kiosk/reset` from the PIN gate, from the summary, and twice in a row → each returns `200` with `step: idle`, the second is idempotent, and `kiosk.customer` is gone → AC-7, AC-8
- [ ] Inspect `kiosk.customer` after each step → it holds exactly `cif`, `entry_mode`, `stage`, `masked_name`, `account_count`, `matched_account`, `transaction_type`, and `last_activity_at`, with no balance, PIN, hash, full name, token code, or `identified_at` → AC-8
- [ ] Stay on the PIN gate for 90 seconds while the heartbeat runs, then act → the state is still alive; stay 130 seconds → the state has expired, proving the heartbeat never extends the customer window → AC-8
- [ ] Enter a new customer while another is identified, end the lobby device session, and reload with an expired state → the new entry clears the old customer, the device session end clears the keys, and the expired state renders entry with the Indonesian notice → AC-8
- [ ] Call every kiosk BFF route after `last_activity_at` is older than the setting → each returns `409 CONFLICT` with `KIOSK_SESSION_EXPIRED` and `details.idle_timeout_seconds`, never a `500` and never `401`; entry and reset still work → AC-8
- [ ] Send the eleventh PIN request in one minute from one IP across two lobby device users → `429`, proving the limiter is keyed by IP, and the sixth `GET /bff/kiosk/customer` in a minute still succeeds under the 60 per minute BFF limit → AC-14
- [ ] Set `KIOSK_PIN_RATE_LIMIT_PER_MINUTE=2`, clear the cache, and send the third PIN request → `429`, proving the limiter reads the config → AC-14
- [ ] `php artisan route:list` → `q.resolve` is public and pattern checked with no model binding, `kiosk.receipt-generator` carries `auth`, `active`, `password.changed`, `role:lobby_device`, and `lobby.lock`, every kiosk BFF route carries the same stack plus `throttle:60,1`, and both PIN routes show `throttle:60,1` plus `throttle:kiosk-pin` → AC-9, AC-14
- [ ] Review `openapi/openapi.yaml` → all six kiosk BFF paths, the exact step schemas, `last_activity_at`, `idle_timeout_seconds`, the `KIOSK_SESSION_EXPIRED` enum case, the error detail schemas, and the `404`, `409`, `422`, `423`, `429`, `502`, and `504` responses are documented, the Wayfinder helpers exist, and the `apiClient` valid code whitelist includes `KIOSK_SESSION_EXPIRED` → AC-9
- [ ] Inspect `activity_logs` after one entry, one unresolved rejection, one resolved rejection, one wrong PIN, one lockout, one locked attempt, one verification, one change, and one transaction choice → the seven kiosk actions exist, each carries the lobby device, actor, role, IP, truncated user agent, and request id, resolved rows use `target_type = customer` and `target_id = cif`, the unresolved rejection uses null targets, the metadata keys match AC-13, and no row holds a PIN, temp PIN, hash, token code, full name, account number, or balance → AC-13
- [ ] Inspect `settings`, the model attributes, factory, and seeder → the effective `pin_max_failed_attempts` baseline is 5, an existing singleton row holding 3 was updated to 5, a custom value was preserved, the old settings migration still shows its historical 3 default, `CoreDataModelTest` asserts 5, `pin_lockout_minutes` is 15, and `kiosk_idle_timeout_seconds` is 120 → AC-14
- [ ] Review `config/bpr.php`, `.env.example`, and `.env.docker.example` → `KIOSK_PIN_RATE_LIMIT_PER_MINUTE` exists with default 10, and the named `kiosk-pin` limiter reads it and keys by `$request->ip()` → AC-14

## Commands

- [ ] `php artisan test --compact tests/Feature/Kiosk/QrCodeParserTest.php` → URL, bare, lowercase, query, fragment, unknown, malformed, over length, non-string, typed CIF, and account number cases pass → AC-1
- [ ] `php artisan test --compact tests/Feature/Kiosk/KioskEntryTest.php` → QR and account entry, the exact step shapes, the strict match, the 404 cases, zero accounts, the bank CIF mismatch, provisioning on both paths, the unique race, the non-digit CIF, and the no leak assertions pass → AC-1, AC-2, AC-3
- [ ] `php artisan test --compact tests/Feature/Kiosk/KioskPinGateTest.php` → temp and permanent PIN, remaining attempt details, the fifth failure and both audit rows, the locked attempt audit, lock expiry, the `ceil` minute, the row lock, the session CIF source, the stage guard, and the per IP and config driven limiter pass → AC-4, AC-8, AC-14
- [ ] `php artisan test --compact tests/Feature/Kiosk/KioskPinChangeTest.php` → mismatch, the full obvious sets, temp reuse, the stale change `409`, success fields, and the non counting rejection pass → AC-5
- [ ] `php artisan test --compact tests/Feature/Kiosk/KioskProjectionTest.php` → the exact verified wrapper, the balance audit with the lobby device id, the refused direct `kiosk` request, the staff path, zero accounts, the retry after a bank failure, and the stage guard pass → AC-6, AC-13
- [ ] `php artisan test --compact tests/Feature/Kiosk/KioskSessionTest.php` → the exact session keys, step restore, the new entry clear, the heartbeat non touch, the idle `409` details, the reset idempotency, the wrong stage `409`, and the device session clear pass → AC-7, AC-8
- [ ] `php artisan test --compact tests/Feature/Kiosk/QrRedirectTest.php` → `302` for a valid pattern, `404` for a malformed code, no model binding, and no token lookup pass → AC-9
- [ ] `php artisan test --compact tests/Feature/Kiosk/KioskAuditTest.php` → all seven actions, the null target on unresolved rejection, the minimal metadata, and the no secret scans pass → AC-13
- [ ] `php artisan test --compact tests/Feature/Kiosk/KioskSettingsBaselineTest.php` → the model, factory, seeder, the 3 to 5 data migration, the preserved custom value, the `CoreDataModelTest` assertion, and the config keys pass → AC-14
- [ ] `php artisan test --compact tests/Feature/Kiosk/KioskContractTest.php` → the exact step shapes, the error detail keys, the page props, `KIOSK_SESSION_EXPIRED` in the envelope and enum, and the `apiClient` whitelist pass → AC-9
- [ ] `pnpm test --run kiosk` (Vitest) → entry tabs, camera fallback copy, manual and account submit, the `?qr=` auto submit, keypad submit rules, physical digits, the two stage change, exact messages, summary, modal, unavailable retry, idle notice, and error states pass → AC-9, AC-10, AC-11, AC-12
- [ ] `pnpm run api:types` then `pnpm run api:check` → the generated `open-api.d.ts` matches the six kiosk paths and the error schemas → AC-9
- [ ] `vendor/bin/pint --dirty --format agent` → PHP formatting is clean → AC-15
- [ ] `composer types:check` → PHPStan level 7 reports no errors → AC-15
- [ ] `pnpm run types:check` → `vue-tsc` reports no errors, including the Wayfinder helpers and the new error code → AC-9, AC-15
- [ ] `pnpm run check` → Vite Plus lint, formatting, and Vitest pass → AC-15
- [ ] `pnpm run build` → the production Vite bundle builds and the scanner component resolves → AC-10, AC-15
- [ ] `composer ci:check` → OpenAPI sync, Vitest, Pint, PHPStan, and the full Pest suite pass → AC-1 through AC-15
- [ ] On a clean checkout, `pnpm run build` then `php artisan test --compact` → the full Pest suite passes with `public/build/manifest.json` present → AC-15
- [ ] Run the manual front camera check on the kiosk hardware at `1024x768`, with a printed sheet and with camera access denied → the scan, the fallback, the auto submit, and the layout all pass → AC-10, AC-15

## Acceptance-criteria coverage

- AC-1: QR manual steps, QR parsing and boundary API steps, zero accounts, the no leak assertions, the redirect scan, and `KioskEntryTest` plus `QrCodeParserTest`.
- AC-2: account tab step, unknown account step, account API steps, and `KioskEntryTest`.
- AC-3: provisioning inspection steps, the concurrent and mismatch steps, the non-digit step, the second entry step, the corrupt row step, and `KioskEntryTest`.
- AC-4: wrong PIN, fifth failure and audit, locked attempt, `ceil`, lock expiry, and body CIF steps, the PIN API steps, `KioskPinGateTest`, and the limiter tests.
- AC-5: change screen step, the full rejected set, the valid change step, the stale change step, the cancel step, the change API steps, and `KioskPinChangeTest`.
- AC-6: verified summary step, unavailable and retry steps, customer API steps, stage guard steps, the direct `kiosk` refusal step, and `KioskProjectionTest`.
- AC-7: modal step, placeholder copy step, disabled `Lanjutkan`, Selesai and Batal step, transaction API steps, the deposit only withdrawal `409`, reset, and `KioskSessionTest`.
- AC-8: reload steps, heartbeat non touch step, idle steps, session key inspection, clear steps, wrong stage steps, expired step, and `KioskSessionTest`.
- AC-9: role steps, `/q/{code}` steps, `?qr=` step, Inertia props step, `route:list`, OpenAPI review, generated types, `apiClient`, `KioskContractTest`, and `QrRedirectTest`.
- AC-10: entry screen step, camera steps, account field step, layout step, the scanner network scan, the Vitest kiosk suite, and the manual camera check.
- AC-11: PIN gate steps, keypad submit and keyboard steps, the remaining attempts step, the DOM scan, and the Vitest keypad tests.
- AC-12: change stages, the rejected PIN step, the valid change step, the cancel step, exact messages, and the Vitest change tests.
- AC-13: audit inspection step, PIN API audit steps, projection audit step, transaction audit step, null target step, and `KioskAuditTest`.
- AC-14: per IP and config limiter steps, `route:list` throttle step, settings inspection step, config and env review, and `KioskSettingsBaselineTest`.
- AC-15: every command in the Commands section, the no secret scans, and the manual `1024x768` camera check.
