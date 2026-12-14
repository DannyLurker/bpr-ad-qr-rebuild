# Verification: Deposit and Withdrawal Slips

## Automated

- [x] `php artisan test --compact tests/Feature/Kiosk/KioskSlipPreviewTest.php` verifies preview eligibility, both entry modes, account ownership, full name projection boundaries, required and optional fields, and amount validation.
- [x] `php artisan test --compact tests/Feature/Kiosk/KioskSlipPrintTest.php` verifies token binding and expiry, unique idempotency behavior, write accepted rows, failure activity rows with no transaction row on failed sends, and no second printer send on duplicate requests.
- [x] `php artisan test --compact tests/Feature/Kiosk/KioskSlipAuditTest.php` verifies actor and device attribution and that activity metadata contains no owner name, phone, CIF, account number, amount, token, or idempotency key.
- [x] `pnpm test --run kiosk` verifies review fields, `terbilang` display, typed account deposit only flow, duplicate warning, printer errors, success screen, and reset behavior. It also verifies the transaction dialog opening directly after PIN success (no early verified summary screen), quick-add amounts, the `Tunai` source default with a trimmed string phone, and the client `terbilang` helper matching the server conversion.
- [x] `php artisan test --compact tests/Feature/Kiosk/PrinterFoundationTest.php` also verifies the populated-database phone migration: on a nullable `transaction_logs` table holding null and empty phone rows, the migration removes those rows (and their targeted activity rows), keeps valid rows, and leaves the column NOT NULL.
- [x] `php artisan test --compact tests/Feature/KioskEntryFlowTest.php` verifies the typed deposit entry carries the unmasked matched `owner_name` while the generic `deposit_only` lookup stays masked, and that a `transaction_selected` session can reselect the transaction type from the slip form toggle.
- [x] `pnpm run api:types` then `pnpm run api:check` verifies the two slip BFF paths and error responses are represented in generated API types.
- [x] `php artisan test --compact tests/Feature/Kiosk/PrinterFoundationTest.php` verifies the printer IP migration, device override, validated config fallback, fail closed configuration, the Mike42 adapter write result, and uncertain partial writes with a fake connector.
- [x] `pnpm run types:check`, `pnpm run check`, `composer types:check`, and `composer ci:check` pass.

## Manual printer verification

- [x] Exact Epson model recorded: TM-T82X. It runs on the `mike42/escpos-php` `default` capability profile, now selected through `KIOSK_PRINTER_CAPABILITY_PROFILE` in `config/bpr.php` (`bpr.kiosk.printer_capability_profile`); an unknown configured profile fails the write before any payload bytes.
- [x] Print a deposit and withdrawal slip over TCP `9100` using the configured printer address. Confirm the 80 mm roll uses a 75 mm content width, the Indonesian text encoding is correct, and the customer and staff signature areas fit.
- [x] Disconnect the printer before preview and during a socket write. Confirm the app shows the right Indonesian error, does not retry automatically, and warns before a new idempotency key can send another copy.
- [x] Confirm a complete socket write is reported as sent to the printer, without claiming that the physical paper output was confirmed.
- [x] Verify the kiosk layout at `1024x768`, then confirm `Selesai` clears customer state while keeping the lobby device logged in.
- [x] Set `KIOSK_PRINTER_IP` to a valid LAN address, leave `lobby_devices.printer_ip` empty, and confirm the printed slip uses the configured address; then set a different valid `printer_ip` on the device and confirm the override wins on the next print.
- [x] Set `lobby_devices.printer_ip` to an invalid value and confirm the print fails with the printer not configured response instead of silently using the shared default.
- [x] Confirm the runtime PHP image has `intl`, `json`, `zlib`, `gd`, `zip`, and `sockets`; the Docker composer stage ignores only `ext-intl` because the runtime image compiles it.
