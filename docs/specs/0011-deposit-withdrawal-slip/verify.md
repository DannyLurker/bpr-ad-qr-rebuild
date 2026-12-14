# Verification: Deposit and Withdrawal Slips

## Automated

- [ ] `php artisan test --compact tests/Feature/Kiosk/KioskSlipPreviewTest.php` verifies preview eligibility, both entry modes, account ownership, full name projection boundaries, required and optional fields, and amount validation.
- [ ] `php artisan test --compact tests/Feature/Kiosk/KioskSlipPrintTest.php` verifies token binding and expiry, unique idempotency behavior, write accepted rows, failure activity rows with no transaction row on failed sends, and no second printer send on duplicate requests.
- [ ] `php artisan test --compact tests/Feature/Kiosk/KioskSlipAuditTest.php` verifies actor and device attribution and that activity metadata contains no owner name, phone, CIF, account number, amount, token, or idempotency key.
- [ ] `pnpm test --run kiosk` verifies review fields, `terbilang` display, typed account deposit only flow, duplicate warning, printer errors, success screen, and reset behavior.
- [ ] `pnpm run api:types` then `pnpm run api:check` verifies the two slip BFF paths and error responses are represented in generated API types.
- [ ] `php artisan test --compact tests/Feature/Kiosk/PrinterFoundationTest.php` verifies the printer IP migration, device override, validated config fallback, fail closed configuration, the Mike42 adapter write result, and uncertain partial writes with a fake connector.
- [ ] `pnpm run types:check`, `pnpm run check`, `composer types:check`, and `composer ci:check` pass.

## Manual printer verification

- [ ] Provide the exact Epson model and select its `mike42/escpos-php` capability profile.
- [ ] Print a deposit and withdrawal slip over TCP `9100` using the configured printer address. Confirm the 80 mm roll uses a 75 mm content width, the Indonesian text encoding is correct, and the customer and staff signature areas fit.
- [ ] Disconnect the printer before preview and during a socket write. Confirm the app shows the right Indonesian error, does not retry automatically, and warns before a new idempotency key can send another copy.
- [ ] Confirm a complete socket write is reported as sent to the printer, without claiming that the physical paper output was confirmed.
- [ ] Verify the kiosk layout at `1024x768`, then confirm `Selesai` clears customer state while keeping the lobby device logged in.
- [ ] Set `KIOSK_PRINTER_IP` to a valid LAN address, leave `lobby_devices.printer_ip` empty, and confirm the printed slip uses the configured address; then set a different valid `printer_ip` on the device and confirm the override wins on the next print.
- [ ] Set `lobby_devices.printer_ip` to an invalid value and confirm the print fails with the printer not configured response instead of silently using the shared default.
- [ ] Confirm the runtime PHP image has `intl`, `json`, `zlib`, `gd`, `zip`, and `sockets`; the Docker composer stage ignores only `ext-intl` because the runtime image compiles it.
