# Verify: Single QR Generator and PDF Sheet · spec 0007 · updated 2026-12-09

_Steps derived from spec 0007 acceptance criteria. `/check verify` runs these; `/test` locks the durable ones._

## UI / manual

- [x] Sign in as Admin and open `/qr-generator` → the page shows eyebrow `Operasional`, title `Buat QR Nasabah`, subtitle `Masukkan CIF, periksa kode QR, lalu unduh lembar PDF.`, cards `Data nasabah` and `Pratinjau QR`, empty preview copy `Pratinjau QR muncul setelah kode dibuat.`, and a disabled `Unduh PDF` button → AC-9
- [x] Check the sidebar as Admin and as Super Admin → `QR Nasabah` sits between `Beranda` and `Pengaturan`, focus is visible, and every control is at least 44 px → AC-2, AC-9
- [x] Enter `000655` and press `Buat QR` → the button disables with a busy state, the preview appears with badge `Siap diunduh`, a QR image, and `Dibuat {tanggal} · {waktu} WIB`, and `Unduh PDF` becomes active → AC-9
- [x] Decode the preview QR with a phone or scanner → the payload is `APP_URL/q/CODE` with a 10 character uppercase code, and no CIF, name, or account number appears in the payload or the data URL → AC-4
- [x] Press `Buat QR` again for `000655` → the same code and the same `Dibuat` timestamp come back, `token_cifs` still holds one row for that CIF, and `activity_logs` gained no second `qr_token.created` row → AC-5, AC-8
- [x] Reload `/qr-generator` → the preview is empty, `Unduh PDF` is disabled, and no token request fires on mount → AC-9
- [x] Generate for `000655`, then edit the field so the trimmed value becomes `000656` → the preview clears and `Unduh PDF` disables as soon as the value differs from the minted CIF → AC-9
- [x] Submit `abc` and then submit an empty field → an error renders under `NOMOR CIF` and the form stays usable → AC-7, AC-9
- [x] Submit a valid CIF, then submit again for a different CIF with the network blocked → an Indonesian alert appears and the previous preview stays visible → AC-7, AC-9
- [x] Press `Unduh PDF` → the button disables while in flight and the browser saves `lembar-qr-nasabah-CODE.pdf`, A4 portrait, with the bank header, the QR in a 60 mm box, the Indonesian instruction line, the footer, and no CIF or name anywhere → AC-6, AC-9
- [x] Temporarily rename `public/images/logo-ad-monochrome.png`, then press `Unduh PDF` → an Indonesian alert appears, the preview stays, no file is saved, and the failure is in `storage/logs/laravel.log`; restore the file afterwards → AC-6, AC-7, AC-9
- [x] Scan the QR printed on the downloaded PDF → the payload matches the preview exactly → AC-4, AC-6
- [x] Check `public/` and `storage/` after a download → no new PDF or QR file exists → AC-6
- [x] Sign in as a Lobby Device and request `/qr-generator` → `403`, and the page never mounts the staff layout → AC-2
- [x] Open `/qr-generator` as a guest → redirected to `/login` → AC-2
- [x] Open the page at 1024x768 and at tablet width → two columns collapse to one, there is no horizontal overflow, and the layout stays light only → AC-9

## API / behaviour

- [x] `POST /bff/qr-tokens` as Admin with `{"cif":"000655"}` → `201`, `message: 'Kode QR berhasil dibuat.'`, and `data` holding `code`, `cif`, `qr_payload`, `qr_png_data_url`, and `created_at` → AC-3
- [x] Repeat the same request → `200` with the message `Kode QR sudah tersedia.`, the same `code`, `qr_payload`, and a byte identical `created_at`, with no new row → AC-5
- [x] Send two create requests for one new CIF at the same time → exactly one `token_cifs` row exists afterwards and both responses carry the same code → AC-5
- [x] `POST /bff/qr-tokens` with a missing CIF, `abc`, a CIF that is not exactly six digits, a JSON number, a JSON array, and a JSON boolean → every case returns `422 VALIDATION_ERROR` with a field error and never a `500` → AC-3, AC-7
- [x] `POST /bff/qr-tokens` as a Lobby Device, then unauthenticated → `403 FORBIDDEN` then `401 UNAUTHENTICATED` → AC-7
- [x] `GET /bff/qr-tokens/UNKNOWNCODE/pdf`, `/bff/qr-tokens/abcdefghij/pdf`, and `/bff/qr-tokens/IIIIIIIIII/pdf` → each returns `404 NOT_FOUND` without touching the database → AC-6, AC-7
- [x] Inspect the `token_cifs` schema → `code` and `customer_cif` are unique, `created_by` deletes to `null`, there is no `updated_at`, and no foreign key on `customer_cif` → AC-1
- [x] Inspect `activity_logs` after one mint and one download → one `qr_token.created` and one `qr_token.pdf_downloaded`, both with the CIF as `target_id`, actor, IP, truncated user agent, and `metadata` limited to `request_id` and the pinned description, with no code, name, balance, or token id → AC-8
- [x] Force the PDF renderer to throw, then request the PDF → the API returns `500 INTERNAL_ERROR` with the fixed Indonesian message and the internal cause appears only in `storage/logs/laravel.log` → AC-7
- [x] Review `openapi/openapi.yaml` → both paths carry `QrTokenRequest`, `QrTokenData`, both examples, the code pattern, and the documented error responses, and the generated Wayfinder helpers exist under `resources/js/routes/bff/qr-tokens/` → AC-10

## Commands

- [x] `pnpm run build` → the production build succeeds and the new page bundles cleanly → AC-9, AC-10
- [x] `pnpm run api:check` → the committed `resources/js/types/open-api.d.ts` matches the OpenAPI document → AC-10
- [x] `pnpm run types:check` → `vue-tsc` passes with the handwritten `QrTokenData` types → AC-10
- [x] `pnpm run check` → linting, formatting, and Vitest pass, including the page state and blob download tests → AC-9
- [x] `composer ci:check` → `vp check`, OpenAPI check, `vue-tsc`, Vitest, Pint, PHPStan, and the full Pest suite pass, including `tests/Feature/QrTokenGeneratorTest.php` → AC-1 through AC-10
- [x] `docker compose exec app php artisan migrate:fresh --seed`, then create and repeat a token on the MySQL 8.4 container → one row per CIF, a clean unique violation on a forced conflict, a lowercase code returns `404`, and the `201` and `200` timestamps match byte for byte → AC-1, AC-5, AC-6

## Acceptance-criteria coverage

- AC-1: schema inspection step, the Pest suite, and the MySQL smoke.
- AC-2: sidebar step, lobby device step, guest step, and the full CI command.
- AC-3: create API steps, validation step, and the full CI command.
- AC-4: QR decode step, the printed PDF scan step, and the Pest suite.
- AC-5: repeat step, concurrent step, the MySQL smoke, and the Pest suite.
- AC-6: PDF download step, printed scan step, the missing logo step, the malformed code step, and the MySQL smoke.
- AC-7: validation and auth steps, the malformed code step, the missing logo step, the forced renderer failure step.
- AC-8: repeat audit step and the log inspection step.
- AC-9: every UI step, the stale preview step, the blob download failure step, the build command, and `pnpm run check`.
- AC-10: OpenAPI review step and the three contract commands.
