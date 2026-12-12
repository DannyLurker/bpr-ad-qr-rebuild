# 0010. Kiosk Entry and PIN Gate

**Date**: 2026-12-12
**Status**: Proposed

## Summary

The lobby kiosk accepts a printed QR code or a typed account number. A QR opens a six digit PIN gate, and after verification the customer sees balances and chooses Setor or Penarikan. An account number stays a deposit only path with no PIN and no balances. A first time customer starts from a temporary PIN made from the last six CIF digits and must set a new PIN, and five wrong PINs lock the customer for 15 minutes.

## Requirements

**User stories**:

- As a customer with a printed QR, I want to scan it and verify my PIN so I can see my balances and choose a transaction.
- As a customer without a QR, I want to type my account number and create a deposit slip without a PIN, with no balances exposed.
- As a first time customer, I want to set my own six digit PIN after the temporary PIN so my account is not left on the bank default.
- As a bank security officer, I want lockouts and an audit trail without any PIN, customer name, or balance in the logs.
- As a kiosk operator, I want the customer state to clear on finish, cancel, or inactivity so the next customer starts clean.

**Acceptance criteria**:

- **AC-1**: `POST /bff/kiosk/entry` with `entry_type=qr` accepts a printed QR URL, a bare 12 character Crockford base32 code, or a scanned string. A missing or non-string `entry_type` or `value`, or a `value` longer than 512 characters, returns `422 VALIDATION_ERROR`. Otherwise it trims the value, takes the last non-empty path segment when a URL is present, uppercases it, and requires the pattern `^[0-9A-HJKMNP-TV-Z]{12}$`; a value that fails the pattern returns the generic `404 NOT_FOUND`. A matching code resolves through `TokenCif` to a real CIF. It never navigates to or fetches the scanned URL, never accepts a typed CIF, and returns exactly `{step: 'pin', masked_name, account_count, last_activity_at, idle_timeout_seconds}`. An unknown, malformed, or customer-less code, including one whose bank response has zero accounts, returns a generic `404 NOT_FOUND` with no session state and no PIN row. The response contains no CIF, token code, full name, account number, or balance.
- **AC-2**: `POST /bff/kiosk/entry` with `entry_type=account_number` trims the value, preserves leading zeros, and uses the new `MasterDataLookupService::resolveKioskCustomerByAccountNumber` with `projectCustomer` under the lobby device `deposit_only` ceiling and a strict matched norek. It returns exactly `{step: 'deposit_only', matched_norek, kdunit, produk, produk_label, masked_name, allowed_transactions: ['deposit'], last_activity_at, idle_timeout_seconds}`, stores a deposit only session, and never asks for a PIN. It never returns a balance, CIF, sibling account, unmasked name, or withdrawal option. An unknown account returns a generic `404 NOT_FOUND` with no session state.
- **AC-3**: After a successful QR or account lookup, the kiosk creates at most one `customer_pins` row per CIF. The canonical CIF is `TokenCif.customer_cif` on the QR path and the internal `MasterDataCustomer->cif` before projection on the account path; a QR token whose bank CIF differs from `customer_cif` returns the generic `404`. A new row has `temp_pin_hash = Hash::make` over the last six digits of the CIF with non-digits stripped and zeros left padded, `pin_hash = null`, `must_change_pin = true`, `failed_attempts = 0`, and `locked_until = null`. Provisioning uses `firstOrCreate` and catches a unique violation by re-reading the row, so concurrent first entries produce one row. An existing row is never overwritten. Only two shapes are valid: a temp hash with `must_change_pin = true`, or a pin hash with `must_change_pin = false`. On the QR path, a CIF with no digits or any other row shape fails closed with `409 CONFLICT` and the Indonesian message `PIN nasabah belum dapat digunakan. Silakan hubungi petugas.`, without a PIN prompt. On the account path, provisioning is best effort: a CIF with no digits or a malformed existing row is left untouched and the deposit still proceeds, because the deposit path never uses the PIN. Provisioning runs only after the bank lookup succeeds, so a missing customer never creates a row.
- **AC-4**: `POST /bff/kiosk/pin` reads the pending CIF from the session, never from the request, and verifies the six digit PIN inside one transaction with a row lock. A correct temp PIN moves to `step: pin_change`. A correct permanent PIN moves to `step: verified`. A wrong PIN increments `failed_attempts`, returns `422 VALIDATION_ERROR` with `details.remaining_attempts`, and writes `kiosk.pin_failed` with the remaining attempts. The fifth wrong PIN sets `locked_until = now() + pin_lockout_minutes`, returns `423 LOCKED` with `details.lock_minutes` and `details.locked_until`, and writes both `kiosk.pin_failed` with `remaining_attempts: 0` and `kiosk.pin_locked`. A locked CIF returns `423` before hashing and an attempt made while locked writes `kiosk.pin_failed` with `reason: 'locked'` without incrementing the counter. Minutes use `ceil`, minimum 1. When the lock time passes, the next attempt clears the lock and the counter inside the same row lock, then verifies normally, and a wrong attempt after expiry counts as 1. A correct PIN clears `failed_attempts` and `locked_until` and writes `kiosk.pin_verified` with `via: 'temp_pin'` or `via: 'permanent_pin'`. The endpoint is limited to 10 attempts per minute per IP by the named `kiosk-pin` limiter.
- **AC-5**: `POST /bff/kiosk/pin/change` requires the temp verified session, accepts `pin` and `pin_confirmation`, and requires two matching six digit values. It rejects `^(\d)\1{5}$`, the sets `012345`, `123456`, `234567`, `345678`, `456789`, `987654`, `876543`, `765432`, `654321`, and `543210`, and a reuse of the temp PIN checked with `Hash::check` against `temp_pin_hash`, with `422 VALIDATION_ERROR` field errors: `Konfirmasi PIN tidak sama.` on `pin_confirmation`, `PIN terlalu mudah ditebak. Gunakan kombinasi angka yang berbeda.` and `PIN baru tidak boleh sama dengan PIN sementara.` on `pin`. The change re-locks the row and revalidates the temp state inside its transaction; a PIN already changed on another kiosk returns `409 CONFLICT` and clears the state. On success it sets `pin_hash`, clears `temp_pin_hash`, sets `must_change_pin = false`, `pin_changed_at = now()`, `failed_attempts = 0`, and `locked_until = null`, writes `kiosk.pin_changed`, and returns `step: verified` with the kiosk projection or `availability: 'unavailable'`. A rejected new PIN does not count as a failed login and leaves the temp verified state usable.
- **AC-6**: The kiosk projection is produced only server side, from the CIF in the session, through a new `MasterDataLookupService` method that calls the bank client and applies `MasterDataProjection::Kiosk`. The kiosk client never requests `kiosk`; staff keep their existing `Staff` path. A successful projection returns `{step: 'verified', customer: {cif, nama_cif, accounts, allowed_transactions: ['deposit', 'withdrawal']}, availability: 'available', last_activity_at, idle_timeout_seconds}` and writes `master_data.balance_viewed` with the lobby device id, actor, IP, and request id. If the projection call fails after a correct PIN, or the bank returns zero accounts, the verified state is kept and the client receives `step: 'verified'` with `customer: null` and `availability: 'unavailable'`. `GET /bff/kiosk/customer` returns the same wrapper, is allowed only in the `verified` or `transaction_form` stage, retries without asking for the PIN again, and returns `502` or `504` on failure.
- **AC-7**: After verification the kiosk shows a summary of the customer name, CIF, accounts, and balances using the existing rupiah formatter, with an internally scrolling account list, `Lanjutkan`, and `Selesai`. `Lanjutkan` is disabled while `customer` is null. It opens a modal with `Setor` and `Penarikan`. Choosing one calls `POST /bff/kiosk/transaction`, stores the type in the session, writes `kiosk.transaction_selected`, and returns `{step: 'transaction_form', transaction_type, last_activity_at, idle_timeout_seconds}` with the placeholder copy `Formulir {Setor|Penarikan} akan tersedia pada tahap berikutnya.` until feature 11 replaces it. The account number path shows the matched account chip, the note `Untuk penarikan tunai, silakan gunakan lembar QR atau hubungi petugas.`, and a deposit only placeholder with no transaction modal, and a withdrawal request returns `409 CONFLICT`. `Selesai`, `Batal`, and the idle reset clear the state.
- **AC-8**: The customer state lives in the Laravel session under `kiosk.customer` and holds exactly `cif`, `entry_mode`, `stage`, `masked_name`, `account_count`, `matched_account`, `transaction_type`, and `last_activity_at` as a Unix timestamp. It holds no balance, PIN, hash, full name, token code, or `identified_at`. Entry, a PIN outcome, a PIN change outcome, a transaction choice, and a page restore touch `last_activity_at`; the 30 second device heartbeat and `GET /bff/kiosk/customer` never touch or check it. Entry starts a new state before its lookup, and reset is idempotent `200 {step: 'idle'}`, so both skip the expiry check. Every other kiosk action checks the idle window and returns `409 CONFLICT` with error code `KIOSK_SESSION_EXPIRED` and `details.idle_timeout_seconds` after it passes. It is cleared on a new entry, reset, Selesai, 120 seconds of inactivity, and the end of the lobby device session. A page reload restores the current step from the session, and an expired state renders the entry screen with an Indonesian notice.
- **AC-9**: `GET /q/{code}` (`q.resolve`) is public, pattern checks `^[0-9A-HJKMNP-TV-Z]{12}$` as a plain string parameter with no model binding, and redirects to `/receipt-generator?qr={code}` without resolving the token or revealing whether it exists; a value that fails the pattern returns `404`. `GET /receipt-generator` uses a controller that passes exactly `{kiosk_state: {step, masked_name?, account_count?, transaction_type?}, customer, availability, qr_code, pin_max_failed_attempts, idle_timeout_seconds, last_activity_at, expired_notice}` in snake case, never a top level `kiosk` prop, because the shell already owns that shared prop. When `qr_code` is present and the step is idle, the page captures it once, calls `history.replaceState` to strip the query, and calls entry once. Every kiosk BFF route sits inside the existing BFF group with `role:lobby_device` narrowed, so it carries `auth`, `active`, `password.changed`, `lobby.lock`, and `throttle:60,1`. Both PIN routes add the named `kiosk-pin` limiter of 10 per minute per IP. `openapi/openapi.yaml` documents all six kiosk BFF paths, their exact step schemas, and the `409`, `422`, `423`, `429`, `502`, and `504` responses, the `ApiErrorCode` enum gains `KIOSK_SESSION_EXPIRED`, the handwritten `ApiErrorCode` consumer and the `apiClient` valid code whitelist are updated, `resources/js/types/open-api.d.ts` and Wayfinder stay current, and `pnpm run api:check` and `pnpm run types:check` pass.
- **AC-10**: The page follows `public/images/Kiosk Entry Screen.png` and `design.md` with Indonesian copy: the `Pindai QR` and `Nomor rekening` tabs, the camera viewport with `Arahkan QR ke area pemindai` and `Pemindai siap · data tetap terlindungi`, a visible manual code field, the account field `Nomor rekening nasabah`, and the `Lanjutkan` button. Camera scanning uses `@zxing/browser` with `facingMode: 'environment'`, stops on the first detection, on unmount, and on a step change, and never navigates to the scanned value. When the camera is denied the copy is `Kamera tidak dapat diakses. Gunakan kolom kode QR manual atau hubungi petugas.`; when unsupported it is `Perangkat ini tidak mendukung pemindaian kamera. Gunakan kolom kode QR manual.`; both keep the manual field and account tab working. Account input preserves leading zeros. All controls are at least 56 px, the screen is light only, and the keypad and primary action fit `1024x768` without scrolling.
- **AC-11**: After a QR entry the page shows the masked name and account count, six PIN dots, the keypad `1` to `9` plus `0`, `Hapus`, and `Kosongkan`, the hint `PIN salah {limit} kali akan mengunci akses sementara.` from the settings value, the `Verifikasi PIN` button, and `Batal`. The button submits only when six digits are present; Enter submits the same way; a global keydown listener is scoped to the active step; `Hapus` removes one digit and `Kosongkan` clears all. Physical keyboard digits work, the input is masked, and the PIN is cleared after every submit. A wrong PIN shows the remaining attempts in an alert and announces it, and a lockout shows the minutes. A `429` shows the envelope message without a countdown. The screen never renders an unmasked name, account number, CIF, or balance. `Batal` calls the reset endpoint and returns to entry.
- **AC-12**: After a correct temp PIN the page asks for a new six digit PIN and then a confirmation as two stages, shows the three rules in plain Indonesian, and keeps the keypad pattern from the gate. A mismatch, an obvious PIN, or a reuse of the temp PIN renders the AC-5 field message and keeps the customer in the change step. Success moves to the verified summary. The customer can cancel, which clears the state and returns to entry, and the temp PIN remains valid until the state expires. The screen never renders the old temp PIN.
- **AC-13**: Append only `activity_logs` rows record `kiosk.entry_accepted`, `kiosk.entry_rejected`, `kiosk.pin_verified`, `kiosk.pin_failed`, `kiosk.pin_locked`, `kiosk.pin_changed`, and `kiosk.transaction_selected`. Each row has the lobby device, the actor user and role, the IP, a truncated 512 character user agent, and the request id. Customer actions use `target_type = customer` and `target_id = cif` when the CIF is known; a rejected entry before resolution uses `target_type = null` and `target_id = null`. Metadata keys are `entry_mode`, `reason` (`unknown_code`, `malformed_code`, `customer_not_found`, `pin_unavailable`, `upstream_error`, `locked`), `remaining_attempts`, `lock_minutes`, `locked_until`, `via`, and `transaction_type` as applicable, plus a pinned Indonesian description. The balance audit takes `lobby_device_id` from `$actor->lobbyDevice` in one writer. No row or response ever contains a PIN, temp PIN, hash, token code, full name, account number, or balance. Every failed PIN attempt writes a row.
- **AC-14**: The effective `pin_max_failed_attempts` baseline becomes 5 in the model attributes, factory, and seeder, and a data migration updates an existing singleton row that still holds 3. The already-run settings migration keeps its historical 3 default, and `CoreDataModelTest` moves its assertion to 5. The PIN hint reads the setting, so the screen and the rule always match. `pin_lockout_minutes` stays 15 and `kiosk_idle_timeout_seconds` stays 120 from the settings row. `config/bpr.php` gains `kiosk.pin_rate_limit_per_minute` defaulting to 10, listed in `.env.example` and `.env.docker.example`, and a named `kiosk-pin` limiter keyed by `$request->ip()` applies it to both PIN routes.
- **AC-15**: Pest covers the QR parser boundary, the account path, provisioning on both paths including the unique race, the temp PIN derivation, the wrong PIN and remaining attempts, the fifth attempt lockout and both audit rows, lockout expiry, the forced change, the exact obvious and reused PIN sets, the stale change `409`, the verified projection and balance audit, the zero account guard, the stage guards, the session clear, the heartbeat non touch rule, the idle expiry, the `/q/{code}` redirect, role denials, the per-IP limiter, and the no secret assertions. Vitest covers the entry tabs, camera fallback, manual and account submit, keypad submit rules, change stages, summary, modal, unavailable retry, idle notice, and error states. `pnpm run build`, `vendor/bin/pint --dirty --format agent`, `composer ci:check`, `pnpm run check`, `pnpm run types:check`, and `pnpm run api:check` pass, and the manual `1024x768` camera check passes.

## Decision

**Chosen option**: Option 1: QR only PIN gate with a server side session state, a CIF derived temporary PIN, a 5 attempt lockout, and a deposit only account number path.

A printed QR is the only path to the PIN gate, the verified customer lives in the Laravel session for 120 seconds, and an account number stays a PIN less deposit only path.

**Implementation skills**: `laravel-best-practices` (`laravel/boost`, `.agents/skills/laravel-best-practices/`) · `testing-best-practices` (`laravel/boost`, `.agents/skills/testing-best-practices/`) · `wayfinder-development` (`laravel/boost`, `.agents/skills/wayfinder-development/`) · `inertia-vue-development` (`laravel/boost`, `.agents/skills/inertia-vue-development/`) · `tailwindcss-development` (`laravel/boost`, `.agents/skills/tailwindcss-development/`)

## Rationale

Reasoning and options: see [rationale.md](rationale.md).

## Feature design

**Data model sketch**:

This feature adds no table and no column. It uses existing storage:

| Store | Key | Fields used | Rules |
| --- | --- | --- | --- |
| `customer_pins` | `id` | `cif` unique, `pin_hash`, `temp_pin_hash`, `must_change_pin`, `failed_attempts`, `locked_until`, `pin_changed_at`, `last_reset_by`, `last_reset_at` | One row per CIF, created on the first valid entry. `last_reset_by` and `last_reset_at` stay untouched for kiosk provisioning. |
| `token_cifs` | `id` | `code` unique, `customer_cif` unique | Read only resolution from the printed QR to a CIF. No change. |
| `lobby_devices` and `lobby_device_sessions` | `id` | device identity, active session lock, IP, last seen | The customer state belongs to the active device session. No change. |
| `activity_logs` | `id` | actor, role, `lobby_device_id`, action, target, IP, user agent, metadata | New kiosk actions use `target_type = customer` and `target_id = cif` when the CIF is known, `null` for a rejection before resolution, and `lobby_device_id` set. Append only. |
| `settings` | `id = 1` | `pin_max_failed_attempts`, `pin_lockout_minutes`, `kiosk_idle_timeout_seconds` | Baseline becomes 5 attempts, 15 minute lockout, 120 second idle reset. A data migration updates an existing row still holding 3. |
| Laravel session | session id | `kiosk.customer` | Exactly `cif`, `entry_mode`, `stage`, `masked_name`, `account_count`, `matched_account`, `transaction_type`, and `last_activity_at` as a Unix timestamp. No balance, PIN, hash, full name, token code, or `identified_at`. |

The only migration is a data update for the settings baseline. The customer state needs no table.

**State transitions**:

| Stage | Entered by | Exit |
| --- | --- | --- |
| `idle` | Page load with no state, reset, Selesai, idle expiry, device session end | A valid QR or account entry |
| `identified_pin` | QR code resolved to a real CIF, pre PIN projection loaded, PIN row provisioned | Correct temp PIN, correct permanent PIN, wrong PIN, or cancel |
| `pin_change_required` | Correct temp PIN | Valid new PIN, cancel, or idle expiry |
| `verified` | Correct permanent PIN or a valid new PIN | Lanjutkan, Selesai, reset, or idle expiry |
| `transaction_selected` | Setor or Penarikan chosen in the modal | Placeholder form, reset, or idle expiry |
| `identified_deposit` | Account number resolved to a real matched account | Deposit placeholder, reset, or idle expiry |
| `locked` | Fifth wrong PIN sets `customer_pins.locked_until` | Lock time passes or staff reset in feature 13 |
| `expired` | 120 seconds pass without activity | Returns to `idle` with a notice |

The stored stage maps to the wire step as follows: `identified_pin` to `pin`, `pin_change_required` to `pin_change`, `verified` to `verified`, `transaction_selected` to `transaction_form`, and `identified_deposit` to `deposit_only`. `idle` is the absence of the session key, and `locked` and `expired` are derived from `customer_pins.locked_until` and the idle window rather than stored. The PIN gate only follows `identified_pin`. The account number path never enters `identified_pin`, `pin_change_required`, or `verified`.

An out-of-order call from an existing state returns `409 CONFLICT` with `details.current_step`, except that entry starts a new state and reset is idempotent. A missing or expired state returns `409 CONFLICT` with `KIOSK_SESSION_EXPIRED` and `details.idle_timeout_seconds`. `GET /bff/kiosk/customer` is allowed only in `verified` and `transaction_selected`. The device heartbeat never reads or writes `kiosk.customer`, so it cannot extend the customer window.

**API surface**:

| Endpoint | Method | Key inputs | Key outputs | Auth | Key errors |
| --- | --- | --- | --- | --- | --- |
| `/q/{code}` (`q.resolve`) | `GET` | 12 character Crockford code | `302` to `/receipt-generator?qr={code}` | Public, pattern check only, no model binding | `404` malformed |
| `/receipt-generator` (`kiosk.receipt-generator`) | `GET` | Session, optional `qr` query | Inertia page with `kiosk_state`, `customer`, `availability`, `qr_code`, `pin_max_failed_attempts`, `idle_timeout_seconds`, `last_activity_at`, `expired_notice` | `auth`, `active`, `password.changed`, `role:lobby_device`, `lobby.lock` | `302` login, `403` staff |
| `/bff/kiosk/entry` (`bff.kiosk.entry`) | `POST` | `entry_type` (`qr` or `account_number`), `value` string | Exact `pin` or `deposit_only` step shape | Kiosk BFF group, `throttle:60,1` | `401`, `403`, `404`, `409`, `422`, `429`, `502`, `504` |
| `/bff/kiosk/pin` (`bff.kiosk.pin`) | `POST` | `pin` six digits | Exact `pin_change` or `verified` step shape | Kiosk BFF group, `throttle:60,1`, `kiosk-pin` | `401`, `403`, `409`, `422`, `423`, `429` |
| `/bff/kiosk/pin/change` (`bff.kiosk.pin.change`) | `POST` | `pin`, `pin_confirmation` | Exact `verified` step shape | Kiosk BFF group, `throttle:60,1`, `kiosk-pin` | `401`, `403`, `409`, `422`, `429` |
| `/bff/kiosk/customer` (`bff.kiosk.customer`) | `GET` | Session | Exact `verified` step shape with `KioskCustomerData` | Kiosk BFF group, `throttle:60,1` | `401`, `403`, `409`, `502`, `504` |
| `/bff/kiosk/transaction` (`bff.kiosk.transaction`) | `POST` | `type` (`deposit` or `withdrawal`) | Exact `transaction_form` step shape | Kiosk BFF group, `throttle:60,1` | `401`, `403`, `409`, `422`, `429` |
| `/bff/kiosk/reset` (`bff.kiosk.reset`) | `POST` | None | `{step: 'idle'}` | Kiosk BFF group, `throttle:60,1` | `401`, `403`, `429` |

`KioskCustomerData` is the existing kiosk projection: `cif`, `nama_cif`, `accounts`, and `allowed_transactions`. Every success envelope data payload carries `last_activity_at` and `idle_timeout_seconds` next to its step fields, so the client timer follows the server.

**Response contract**:

- Entry QR success: `{step: 'pin', masked_name, account_count, last_activity_at, idle_timeout_seconds}`. No `cif`, `exists`, `allowed_transactions`, token, name, account number, or balance.
- Entry account success: `{step: 'deposit_only', matched_norek, kdunit, produk, produk_label, masked_name, allowed_transactions: ['deposit'], last_activity_at, idle_timeout_seconds}`.
- PIN temp success: `{step: 'pin_change', last_activity_at, idle_timeout_seconds}`. PIN permanent success and PIN change success: `{step: 'verified', customer: {cif, nama_cif, accounts, allowed_transactions} | null, availability: 'available' | 'unavailable', last_activity_at, idle_timeout_seconds}`.
- Transaction success: `{step: 'transaction_form', transaction_type: 'deposit' | 'withdrawal', last_activity_at, idle_timeout_seconds}`.
- Error details: wrong PIN `422` with `details.remaining_attempts`; lockout `423` with `details.lock_minutes` and `details.locked_until`; expired or missing state `409 KIOSK_SESSION_EXPIRED` with `details.idle_timeout_seconds`; wrong stage `409 CONFLICT` with `details.current_step`; validation errors `422` with field keyed `details`; bank failure `502 BAD_GATEWAY` or `504 GATEWAY_TIMEOUT`.
- Indonesian copy: `Sesi kios telah berakhir. Silakan mulai kembali.`, `PIN salah. Sisa {n} percobaan.`, `Akses terkunci sementara. Coba lagi dalam {n} menit.`, and `Data nasabah belum tersedia. Silakan coba lagi.`

**Value sourcing**:

| Action | Value produced or displayed | Source |
| --- | --- | --- |
| Entry request boundary | `422` for a missing or non-string input or a `value` over 512 characters | `KioskEntryRequest` rules; every other value reaches the parser |
| QR entry | Token code and CIF | `QrCodeParser` over the request value (trim, last path segment, uppercase, `^[0-9A-HJKMNP-TV-Z]{12}$`), then `token_cifs.code` and `token_cifs.customer_cif` |
| Entry lookup DTO | `MasterDataCustomer` for the CIF comparison, account count, masked name, and internal CIF | New `MasterDataLookupService::resolveKioskCustomerByCif` and `resolveKioskCustomerByAccountNumber` methods that authorize the lobby ceiling, call the bank client, enforce the strict match, and return the DTO before projection; the entry service then uses `projectCustomer` for the wire shape |
| QR entry | Bank CIF consistency | `TokenCif.customer_cif` compared with the `MasterDataCustomer->cif` returned by the bank; a mismatch maps to the generic `404` |
| Account entry | Matched account and masked name | `projectCustomer` with `MasterDataProjection::DepositOnly` over the resolver DTO, strict `matched_norek` |
| Account entry | Provisioning CIF | The internal `MasterDataCustomer->cif` before projection; the response never carries it |
| QR entry | Masked name and account count | `projectCustomer` with `MasterDataProjection::PrePin` over the resolver DTO, rebuilt into the explicit `pin` shape rather than passed through; a zero account response maps to `404` |
| Provisioning | Temp PIN and failure behavior | Last six digits of the canonical CIF with non-digits stripped, `str_pad` left with zeros, hashed by the Laravel hasher; a QR CIF with no digits or a malformed row fails `409`, while the account path leaves the row untouched and still deposits |
| Provisioning | One row per CIF under a race | `CustomerPin::firstOrCreate` on the unique `cif`, with a unique violation caught and the row re-read |
| PIN verify | PIN, attempts, lock time, hashes | Request body `pin` and the `customer_pins` row, locked for update |
| PIN verify | Maximum attempts and lock minutes | `Setting::current()->pin_max_failed_attempts` and `pin_lockout_minutes` |
| PIN verify | Remaining attempts | `pin_max_failed_attempts` minus the incremented `failed_attempts`, floored at 0 |
| PIN verify | Lock minutes and lock expiry | `ceil` of `locked_until` minus now in minutes, minimum 1; `locked_until` serialized as ISO 8601 |
| PIN verify | Verified state on bank failure | The PIN transaction commits before the projection call; a projection or zero account failure returns `availability: 'unavailable'` and keeps `verified` |
| PIN change | New PIN and confirmation | Request body, validated for six digits, match, the exact obvious sets, and `Hash::check` temp reuse |
| PIN change | Stale session detection | The row re-locked inside the change transaction; a changed `pin_hash` or cleared temp hash returns `409 CONFLICT` and clears the state |
| Verified projection | Full name, CIF, accounts, balances | New `MasterDataLookupService` verified kiosk method over the CIF in the session, `MasterDataProjection::Kiosk` |
| Verified projection audit | `lobby_device_id`, actor, IP, request id | `$request->user()->lobbyDevice`, `$request->user()`, `$request->ip()`, `AssignRequestId::resolve($request)` |
| Transaction choice | `deposit` or `withdrawal` and its response | Request body `type`, validated against the existing `TransactionType` enum, stored in `kiosk.customer.transaction_type`, and returned as `transaction_type` |
| Idle reset | 120 seconds and last activity | `Setting::current()->kiosk_idle_timeout_seconds` and `kiosk.customer.last_activity_at`; never touched by the heartbeat or `GET /bff/kiosk/customer` |
| Expired state | `409 KIOSK_SESSION_EXPIRED` and `details.idle_timeout_seconds` | New `ApiErrorCode` case and the session idle check; entry and reset skip the check |
| Page restore | Current step, masked data or projection, availability, `pin_max_failed_attempts`, idle seconds, expiry notice | `kiosk.customer` session state and the settings row, passed as the exact snake case props in AC-9 |
| PIN hint copy | `PIN salah {limit} kali akan mengunci akses sementara.` | `pin_max_failed_attempts` shared through the kiosk Inertia props |
| Rate limit | 10 PIN attempts per minute per IP | Named `kiosk-pin` limiter in the service provider, `Limit::perMinute(config('bpr.kiosk.pin_rate_limit_per_minute'))->by($request->ip())`, applied as `throttle:kiosk-pin` |
| Audit rows | Action, target, metadata | Request user, lobby device, known CIF or null, entry mode, reason enum, remaining attempts, lock fields, via, transaction type, request id, IP, truncated user agent |
| Error details | Remaining attempts, lock minutes, current step, idle seconds | The named controller and service values above, written through the standard `ApiErrorCode` envelope; `KIOSK_SESSION_EXPIRED` added to the OpenAPI enum and the `apiClient` whitelist |

**Key invariants**:

- One `customer_pins` row exists per CIF, enforced by the unique index, and the kiosk never overwrites an existing row.
- The client never sends a CIF. The pending CIF lives only in the session, and the entry response never contains it.
- A printed QR is the only path to the PIN gate. The manual field accepts a URL or a bare token, never a CIF.
- The account number path never reaches a balance, a withdrawal, or the PIN gate.
- The temp PIN is exactly six digits derived from the CIF digits, hashed, and must be changed on first use.
- The fifth wrong PIN locks the CIF for 15 minutes on every kiosk. A correct PIN or the lock expiry clears the counter.
- The PIN routes return `422` for a wrong PIN, `423` for a lockout, and `409 KIOSK_SESSION_EXPIRED` for an expired customer state. They never return `401`, so the device session overlay stays quiet.
- Every success data payload uses the exact step shape in the response contract and carries `last_activity_at` and `idle_timeout_seconds`; no endpoint passes a projection array through unchanged.
- An out-of-order call returns `409 CONFLICT` with `details.current_step`, and a customer read before verification is refused.
- The device heartbeat never touches or checks the customer idle window.
- The kiosk projection is built server side only, after PIN verification, and every successful build writes the balance view audit with the lobby device id.
- The customer state holds no balance, PIN, hash, full name, or token code.
- The customer state is cleared on a new entry, reset, Selesai, 120 seconds idle, and the end of the lobby device session.
- The public `/q/{code}` route does not resolve the token or reveal whether it exists.
- A page reload restores the step from the session, and an expired session renders entry with a notice.
- The kiosk page and all six kiosk BFF routes are lobby device only, and the IP keyed `kiosk-pin` limiter is the only PIN throttle.

**Security model**:

- **Roles**: the page and every kiosk BFF route are `lobby_device` only. Staff receive `403`, guests receive the login redirect on the page and `401 UNAUTHENTICATED` on BFF. The existing `lobby.lock` and single session guard stay in force.
- **Possession plus knowledge**: the printed QR from spec 0007 is the possession factor, and the six digit PIN is the knowledge factor. A typed account number is treated as low assurance and stays deposit only with no balance or withdrawal.
- **No typed CIF**: a CIF in the manual field is rejected, so the printed QR sheet remains the only CIF path. This stops a customer who knows a CIF from starting the PIN gate without the sheet.
- **PIN storage**: PINs use the Laravel hasher, live only in `pin_hash` and `temp_pin_hash`, are hidden by the model, and are never returned, logged, placed in a URL, or stored in the session. The temp hash is derived from CIF digits, never stored in plaintext.
- **Brute force**: five failures lock the CIF for 15 minutes across every kiosk, and the named `kiosk-pin` limiter allows 10 attempts per minute keyed by IP, because the default authenticated throttle would key by user and let one kiosk account spend a shared budget. The existing BFF throttle still allows 60 requests per minute. The counter uses a row lock, so two simultaneous attempts cannot both slip through.
- **Projection**: the pre PIN response is rebuilt into an explicit masked shape, the entry response strips the CIF, and the kiosk projection only exists after PIN verification. The kiosk client never requests `kiosk` directly; staff keep their existing path.
- **Stage guard**: every kiosk action validates the stored stage before touching data. A customer read before verification and a withdrawal on the deposit only path return `409 CONFLICT`, so a stale or tampered client cannot reach a balance.
- **Session isolation**: the customer state is tied to the device session and the `lobby.lock` guard. A new entry clears the old customer, the end of the device session clears the state, and the device heartbeat never extends the customer window.
- **Audit**: every entry, PIN failure, lockout, verification, PIN change, and transaction choice writes an append only row. The CIF is the target id when known, and an unresolved rejection uses a null target. The balance audit takes the lobby device from the actor in one writer, matching spec 0004. No secret or balance reaches a row.
- **Camera**: the browser reads the QR and sends the text to Laravel. The page never navigates to or fetches the scanned URL, and only Laravel parses the code. The scanner stops on the first detection, on unmount, and on a step change.
- **Public redirect**: the `/q/{code}` route checks the pattern as a plain string parameter with no model binding and redirects without a database lookup, so it cannot be used to test whether a token exists.
- **CIF derived temp PIN risk**: anyone who knows a CIF can guess its temporary PIN. The QR sheet limits who holds the CIF, the 5 attempt lockout limits guessing, and the forced change removes the temp PIN after first use. A staff issued random temp PIN is the stronger model and is recorded as a follow up with the bank.
- **Transport**: the kiosk runs on the LAN HTTPS setup from spec 0001, which also provides the camera permission origin.

**Configuration required**:

- `KIOSK_PIN_RATE_LIMIT_PER_MINUTE`: PIN attempts allowed per IP per minute, default `10`, exposed as `bpr.kiosk.pin_rate_limit_per_minute`, listed in `.env.example` and `.env.docker.example`, and read by the named `kiosk-pin` limiter keyed by `$request->ip()`.
- `pin_max_failed_attempts`: baseline becomes `5` in the model attributes, factory, and seeder, with a data migration that updates an existing singleton row still holding `3`. The old settings migration is not edited, and `CoreDataModelTest` is updated. No new environment variable.
- `pin_lockout_minutes`: stays `15` from the settings row.
- `kiosk_idle_timeout_seconds`: stays `120` from the settings row.
- `@zxing/browser`: new frontend dependency for camera QR decoding. No credential or environment variable.
- `SESSION_DRIVER=database`: already in use, and now carries the short lived customer state. No change.

**Critical test scenarios**:

- QR happy path: a printed URL resolves to `000101`, the entry returns the exact `pin` shape with the masked name and account count and no CIF, the temp PIN `000101` moves to the change step, a valid new PIN moves to `verified`, the summary shows accounts and balances, Setor stores the type and shows the placeholder, verifies **AC-1**, **AC-3**, **AC-4**, **AC-5**, **AC-6**, **AC-7**.
- Account path: `1001000101` returns the exact `deposit_only` shape with the matched account and masked name, no PIN gate, no balance, no CIF, no withdrawal, and a withdrawal request returns `409`, verifies **AC-2**, **AC-7**.
- Entry boundary: a missing field, a non-string field, and a 513 character value return `422`; a malformed code, an unknown code, a typed CIF, an account number in QR mode, and a zero account customer return `404` with no state and no PIN row, verifies **AC-1**.
- Provisioning: both paths create one row whose temp hash matches the padded last six CIF digits, a concurrent first entry still creates one row, a QR token whose bank CIF differs returns `404`, a QR CIF with no digits and a malformed QR row return `409`, while the same conditions on the account path still deposit, and an existing row is untouched, verifies **AC-3**.
- Lockout: five wrong PINs return `422` with 4, 3, 2, and 1 remaining then `423` with 15 minutes, the fifth writes both `kiosk.pin_failed` with 0 remaining and `kiosk.pin_locked`, an attempt while locked is audited without increment, and a correct PIN after expiry clears the counter, verifies **AC-4**, **AC-13**.
- Forced change: `111111`, the full ascending and descending sets, and the temp PIN are rejected with the exact messages, a mismatch is rejected, a PIN changed on another kiosk returns `409`, and a valid new PIN clears `temp_pin_hash` and sets `pin_changed_at`, verifies **AC-3**, **AC-5**, **AC-12**.
- QR parsing: a URL with query and fragment, a bare lowercase code, an unknown code, a typed CIF, and an account number in QR mode, verifies **AC-1**, **AC-10**.
- Projection and audit: a correct PIN returns the exact verified wrapper and writes `master_data.balance_viewed` with the lobby device id, a direct lobby client request for `kiosk` is refused, a zero account response returns `availability: unavailable`, and a failed bank call keeps the verified state and retries through `GET /bff/kiosk/customer`, verifies **AC-6**, **AC-13**.
- Stage guards: a customer read before verification, a transaction from the wrong stage, and a withdrawal on the deposit path each return `409 CONFLICT` with `current_step`; a missing state returns `409 KIOSK_SESSION_EXPIRED`; entry and reset remain callable from any state, verifies **AC-8**.
- Session and idle: a reload restores the step and touches `last_activity_at`, the 30 second heartbeat does not, 120 seconds of inactivity clears the state with `409 KIOSK_SESSION_EXPIRED`, a new entry clears the old customer, and the device session end clears the state, verifies **AC-8**, **AC-9**.
- Auth and limits: a guest gets the login redirect or `401`, staff get `403`, a lobby device is allowed, the 11th PIN attempt in a minute from one IP returns `429` even across two users, and the named limiter follows the config value, verifies **AC-9**, **AC-14**.
- UI: entry tabs, manual field, account tab, camera fallback copy, masked chip, keypad submit at six digits, physical keyboard, two stage change, summary, modal, unavailable retry, idle notice, and `1024x768` fit, verifies **AC-10**, **AC-11**, **AC-12**.
- Gates: OpenAPI, generated types, Wayfinder, `apiClient` error code whitelist, Pint, PHPStan, Pest, Vitest, and the production build pass, verifies **AC-9**, **AC-15**.

## Build plan

Tracer Bullet: make one QR to PIN to summary thread work end to end first, then thicken it with the account path, first use change, lockout, camera, and polish.

1. **Baseline and PIN domain**: change the settings baseline to 5 in the model, factory, and seeder, add the data migration, update `CoreDataModelTest`, add `KIOSK_PIN_RATE_LIMIT_PER_MINUTE` to `config/bpr.php` and both env examples, register the IP keyed `kiosk-pin` limiter in the provider, add `ApiErrorCode::KioskSessionExpired` with status `409` and the matching `openapi` enum plus `apiClient` whitelist, add the `KioskEntryMode` and `KioskCustomerStage` enums, reuse the existing `TransactionType` enum, and build `TempPinGenerator` (strip non-digits, last six, left pad) and `CustomerPinService` with `firstOrCreate`, verify, change, lockout arithmetic, row lock, exact obvious PIN sets, and audit hooks. Refactor `KioskActivityLogger` with a `recordCustomerAction` method for known or null CIF targets, and move the balance audit device id onto the actor path. Satisfies **AC-3**, **AC-4**, **AC-5**, **AC-13**, **AC-14**.
2. **Entry and session core**: build `QrCodeParser` with the `422` boundary and Crockford pattern, `KioskCustomerSession` with read, write, touch, clear, stage map, and idle check that skips entry and reset, and the `MasterDataLookupService` resolver methods that return the customer DTO for both entry paths. Build `KioskEntryService` for QR and account resolution with the canonical CIF, the bank CIF mismatch check, provisioning, the explicit step shapes, and the deposit only session, plus the `CustomerNameMasker` zero account guard. Add `MasterDataLookupService::lookupVerifiedKioskByCif` with the projection and balance view audit. Satisfies **AC-1**, **AC-2**, **AC-3**, **AC-6**, **AC-8**.
3. **Thin end to end QR thread**: add the six kiosk BFF routes with their form requests and controllers, the stage guards and error details, the `ReceiptGeneratorController` with the exact props, and the `/q/{code}` plain string redirect, then build the minimal page with the QR manual field, PIN keypad, verified summary, and the one-time `?qr=` auto submit with `replaceState`. Satisfies **AC-1**, **AC-4**, **AC-6**, **AC-7**, **AC-9**.
4. **Contract and types**: add the OpenAPI paths, exact step schemas, error detail schemas, and `409`, `422`, `423`, `429`, `502`, and `504` responses, regenerate `resources/js/types/open-api.d.ts` and Wayfinder, export the matching handwritten types, and make `api:check` and `types:check` pass. Satisfies **AC-9**, **AC-14**.
5. **First use, lockout, account path, and state**: add the forced PIN change screen with new then confirm stages and exact messages, the wrong PIN and lockout states with server details, the stale change `409`, the account number tab and deposit only placeholder, the session restore and idle reset, and the transaction modal with the placeholder copy. Satisfies **AC-2**, **AC-4**, **AC-5**, **AC-7**, **AC-8**, **AC-11**, **AC-12**.
6. **Camera and entry polish**: add the `@zxing/browser` scanner component with `facingMode: 'environment'` and stop on detection, unmount, and step change, the visible manual code field, the exact denied and unsupported copy, the masked customer chip, the submit at six digits and scoped keyboard rules, accessibility, and the `1024x768` layout. Satisfies **AC-10**, **AC-11**.
7. **Verification**: add Pest and Vitest coverage for every AC, including the parser boundary, provisioning race, zero accounts, stage guards, heartbeat non touch, stale change, per-IP limiter, error details, and no secret scans; run the manual camera and `1024x768` check, and run Pint, PHPStan, `composer ci:check`, `pnpm run check`, `pnpm run types:check`, `pnpm run api:check`, and `pnpm run build`. Satisfies **AC-1** through **AC-15**.

## Consequences

**Positive**:

- A printed QR plus PIN is the only route to balances and withdrawals, while account numbers stay a low risk deposit path.
- First use forces a personal PIN, so the CIF temp PIN does not stay in use.
- The 5 attempt lockout and the 10 per minute per IP limiter make scripted guessing expensive.
- The server side session state gives feature 11 a clean handoff and keeps the client from ever sending a CIF.
- The balance view audit now records the lobby device.
- No new table, no new column, and no schema migration for the customer state.

**Negative / tradeoffs**:

- The CIF derived temp PIN is guessable by anyone who knows the CIF. The QR sheet is the possession factor, but a customer who shares a CIF weakens first use. A staff issued random temp PIN is stronger and is a follow up.
- The account number path is deposit only and shows no balance, so a customer who wants a withdrawal must hold the QR sheet.
- The 120 second idle reset can clear a slow customer mid flow.
- The placeholder transaction and deposit forms ship until feature 11, and they are temporary.
- A locked customer has no self service unlock in this slice. They wait 15 minutes or staff reset in feature 13.
- The camera depends on HTTPS, a supported browser, and a working device. The manual field and account tab are the fallback.
- A page reload restores a customer state from the database backed session. It is cleared on idle, but a crashed kiosk can leave a session row until the collector runs.
- `@zxing/browser` adds a frontend dependency and a scanner lifecycle to test.

**Neutral**:

- The settings baseline moves from 3 to 5, and the data migration updates the singleton row. Spec 0002's historical value stays in that record, and this spec owns the new baseline.
- The pre PIN projection still includes `cif` for other callers, but the kiosk entry response rebuilds it into the explicit masked shape.
- The account number path provisions a PIN row it does not use, so the customer is ready for a later QR scan. This follows the confirmed decision to provision on both paths.
- Every verified reload and every customer retry writes another `master_data.balance_viewed` row, because balances may not be cached in the session. The audit volume is accepted.
- The named `kiosk-pin` limiter is keyed by IP, not by the authenticated user, so one kiosk account cannot spend a shared budget across terminals.
- Feature 11 will read the same session keys and replace both placeholders.
- The `/q/{code}` route makes the printed URL real. A phone that opens it lands on the kiosk page and then login.
- The kiosk page moves from `Route::inertia` to a controller.

## Follow-up

- [ ] Feature 11: read `kiosk.customer`, build the Setor and Penarikan forms, enforce deposit only for the account path, print, and clear the state. Replace the placeholders.
- [ ] Feature 13: reset a PIN to a random temp PIN, clear `failed_attempts` and `locked_until`, and keep the kiosk forced change flow.
- [ ] Feature 14: remote termination ends the lobby device session. Confirm the customer session keys are gone with it.
- [ ] Feature 16: include the seven kiosk actions in the log viewer and confirm no PIN, token, name, account number, or balance appears.
- [ ] Ask the bank whether the CIF derived temp PIN is acceptable, or whether every first use should start from a staff issued random temp PIN.
- [ ] Confirm the kiosk camera hardware and browser support at `1024x768` before the manual verification.
- [ ] Consider a staff PIN unlock action in feature 13 so a locked customer does not have to wait 15 minutes.
- [ ] Consider a separate PIN attempt table if `activity_logs` grows too quickly from every failed attempt.
- [ ] Update the Kiosk Entry Screen copy from 3 to 5 attempts in the design asset, or rely on the dynamic hint.
- [ ] Consider QR token expiry or revocation in a later slice, from spec 0007.
- [ ] Confirm the placeholder forms are acceptable in the interim lobby build.
