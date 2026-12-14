# 0011. Deposit and Withdrawal Slips

**Date**: 2026-12-13
**Status**: In Progress

## Summary

Customers can review and print one deposit or withdrawal slip from the lobby kiosk. The server checks the account and amount, sends an ESC/POS receipt (printer commands) to the configured Epson printer, and writes an immutable slip record only after the printer accepts the data. A failed print leaves no slip record. A successful network write means the printer accepted the data, not that paper physically came out.

## Requirements

**User stories**:

- As a customer with a QR code, I want to select an account, fill in a deposit or withdrawal slip, review it, and print it so staff can process the paper request.
- As a customer with only an account number, I want to print a deposit slip without a PIN, while the kiosk keeps balances and withdrawals unavailable.
- As an auditor, I want each slip submission and its printer result recorded without putting customer details in activity metadata.
- As a lobby operator, I want a clear printer error and a deliberate retry path so one accidental double click does not send two copies.

**Acceptance criteria**:

- **AC-1**: A PIN verified customer can choose `Setor` or `Penarikan` and select an account returned for the CIF in the active server session. A typed account number session can choose only `Setor`; it uses the account number already matched by the entry flow and never reaches a PIN gate, balance, or withdrawal. The transaction type comes from the server session, never from a client supplied value.
- **AC-2**: `POST /bff/kiosk/slips/preview` validates the active customer stage, account selection, and form fields, then returns the review fields and a short lived preview token plus a server generated idempotency key. It returns no CIF or balances. The preview token binds the normalized slip fields, the customer session, the transaction type, the matched account, and the current server date. A preview does not write a transaction log or contact the printer.
- **AC-3**: The amount is a whole number of rupiah and must be at least `config('bpr.kiosk.transaction_min_amount')`, default `1`. If `config('bpr.kiosk.transaction_max_amount')` is set, the amount must not exceed it. There is no maximum by default until the bank sets one. For a withdrawal, the amount must not exceed the matched account balance, rechecked from the bank response at preview and again at print. An over balance withdrawal fails validation on the amount field. The balance value itself is never returned to the slip UI, stored in the session, or written to activity logs. The server computes `terbilang` (the amount written in Indonesian words) from the validated integer amount. The initiator phone is required and accepts `8` to `15` digits, with an optional leading `+62` or `0`, and is at most 50 characters. Deposit source is optional free text up to 150 characters. Remarks are optional up to 500 characters. The customer name, account number, and account type are sourced from the matched bank account, not user input.
- **AC-4**: For a PIN verified customer, preview and print recheck that the selected account belongs to the CIF in the session. For a typed account session, they use the exact matched account from session state. The server gets a fresh owner name from the bank API for the preview. The typed account flow uses a new narrow `deposit_slip` projection that returns only the matched account's owner name and account details for this slip flow, with no CIF, balance, sibling account, or withdrawal data. The ordinary `deposit_only` entry response remains masked. A missing or mismatched account or owner name fails closed and produces no preview or print.
- **AC-5**: The review shows the owner name, selected account and account type, transaction type, date, amount, `terbilang`, the required initiator phone, optional deposit source, optional remarks, and the customer and staff signature lines. It uses one copy on the 80 mm paper roll with a 75 mm content width. Customer facing text is Indonesian. No customer name or form values are stored in the Laravel session; a page reload returns to a blank form and obtains a fresh preview.
- **AC-6**: `POST /bff/kiosk/slips/print` accepts the preview token, its idempotency key, and the normalized form fields. The server validates the token, reloads the account and owner details, and confirms the new values still match the reviewed slip. A cache lock keyed by the idempotency key guards the send while it is unresolved. The lock lasts 30 seconds and is released when the send finishes. A request that cannot take the lock at once gets the unresolved conflict and never reaches the printer, and a cache error while taking the lock fails closed the same way. Only after the printer accepts the complete payload does the server insert one `transaction_logs` row plus `kiosk.slip_print_started` and `kiosk.slip_print_accepted` activity rows in one database transaction. A failed send creates no transaction row and records no key, so the server cannot block a later direct API retry with the same key after a failure. The transaction row uses the existing `idempotency_key` unique index. Repeating the same key after a success returns the prior result and never sends another print. A deliberate customer retry requires a new preview and key, and the kiosk warns that duplicate paper may result.
- **AC-7**: The printer implementation uses `ReceiptPrinterInterface` and `mike42/escpos-php` v5 with a network connector over TCP port `9100`. It reports success only after the complete ESC/POS payload is accepted by the socket. The success screen says the slip was sent to the printer, then waits for `Selesai`; `Selesai` clears customer state and leaves the lobby device session active. The network acknowledgement is not represented as proof that paper physically printed.
- **AC-8**: A successful socket write appends `kiosk.slip_print_accepted` and creates the transaction row. A connection or write failure appends `kiosk.slip_print_failed` with a minimal result code, creates no transaction row, and its audit row carries no transaction target. Printer connect time is capped at five seconds, matching spec 0001. Printer errors retain the current customer stage and show an Indonesian retry warning. There is no automatic retry. A timeout after a partial write is presented as uncertain because paper may already have printed. If the database write fails after the printer accepted the payload, the slip is already out, the caller gets a server error, and no transaction row or accepted audit row is written. The duplicate warning before a retry covers this window. A duplicate idempotency key returns the prior result or a conflict while the first send is unresolved, and never starts another send.
- **AC-9**: Cancel calls the existing kiosk reset action. The existing 120 second customer idle timeout remains active and clears state. A successful print stores only the `slip_printed` stage, not slip fields, so reload restores a minimal success screen. All slip routes use the existing authenticated BFF guards for `lobby_device`, including `auth`, `active`, `password.changed`, `lobby.lock`, and `throttle:60,1`.
- **AC-10**: `transaction_logs` keeps its existing append only fields and associations. The row records the bank sourced owner name, CIF from server session, matched account, transaction type, Jakarta transaction date, amount, optional phone, optional source, optional remarks, device, optional lobby session, and idempotency key. Rows are retained append only until the bank sets a retention policy. A transaction row exists only for a slip the printer accepted, so a failed print never appears in `transaction_logs`. `activity_logs` records only the actor, device, action, request id, transaction log id when a transaction row exists, and a minimal outcome. It never records name, phone, CIF, account number, amount, preview token, or idempotency key.
- **AC-11**: The BFF routes are documented in `openapi/openapi.yaml`; generated OpenAPI types and Wayfinder helpers match. Feature tests cover both entry modes, account ownership, field and amount validation, the server computed `terbilang`, preview token mismatch and expiry, the unique idempotency race, no duplicate printer write, database and master data failures, printer timeout and partial write, audit metadata, role denial, idle expiry, and success and retry UI states. Manual verification on the exact Epson model confirms the 75 mm layout, text encoding, and printer behavior at `1024x768`.

## Decision

**Chosen option**: Option 1: synchronous BFF preview and print using `mike42/escpos-php` behind `ReceiptPrinterInterface`.

The existing Laravel BFF owns account checks, the review contract, idempotency, transaction and activity logs, and the printer connection. Preview data stays in the page memory, the server returns a short lived token for the reviewed fields, and the final action revalidates everything before printing. The printer uses a nullable per device IP override, with `KIOSK_PRINTER_IP=192.168.10.234` as the default.

**Implementation skills**: `laravel-best-practices` (`laravel/boost`, `.agents/skills/laravel-best-practices/`) · `testing-best-practices` (`laravel/boost`, `.agents/skills/testing-best-practices/`) · `wayfinder-development` (`laravel/boost`, `.agents/skills/wayfinder-development/`) · `inertia-vue-development` (`laravel/boost`, `.agents/skills/inertia-vue-development/`) · `tailwindcss-development` (`laravel/boost`, `.agents/skills/tailwindcss-development/`)

## Rationale

Reasoning and alternatives: see [rationale.md](rationale.md).

## Feature design

**Data model sketch**:

| Entity             | Fields and rules                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| ------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `lobby_devices`    | Add nullable `printer_ip` (`varchar(45)`) for an IPv4 or IPv6 override. If null, use `config('bpr.kiosk.printer_ip')`, defaulted from `KIOSK_PRINTER_IP`. The port remains fixed at TCP `9100`. Until device CRUD is built, operators provision this field manually.                                                                                                                                                                                                                                                                                                                                                                                      |
| `transaction_logs` | Reuse current schema without new transaction columns: unique required `idempotency_key` (`varchar(64)`), required `lobby_device_id`, nullable `lobby_session_id`, nullable `account_owner_name`, nullable `initiator_phone_number`, required `cif`, required `transaction_type`, required `transaction_date`, required `account_number`, required `account_type`, nullable `source_of_funds`, required `amount` (`decimal(18,2)`, validated as whole rupiah), nullable `remarks` (max 500), and required `created_at`. Append only. A row is written only after the printer accepts the payload, so a row means an accepted slip and never a failed send. |
| `activity_logs`    | Reuse current append only schema. Activity rows point to the actor and lobby device. Success rows use `target_type=transaction_log` with the transaction log id. Failure rows written before any transaction exists carry no target. Metadata contains the request id and minimal print outcome only.                                                                                                                                                                                                                                                                                                                                                     |

Relationships: one `LobbyDevice` has many `TransactionLog` and `ActivityLog` rows. Each `TransactionLog` belongs to one lobby device and optionally one `LobbyDeviceSession`. Each `ActivityLog` points to the active actor and lobby device when present. No new print job table is added.

**State transitions**:

`identified_deposit` → deposit form → transient preview → `slip_printed` → `idle`.

`verified` → `transaction_selected` → deposit or withdrawal form → transient preview → `slip_printed` → `idle`.

A failed preview or print returns to the originating form state. Form values and preview data remain in page memory only. Idle expiry or cancel clears customer state. Only the `slip_printed` marker is stored after a successful socket write, so a page reload can restore the success screen without storing slip contents.

**API surface**:

| Endpoint                      | Method | Key inputs                                                                                                                                                                                  | Key outputs                                                                                                            | Auth                                                        | Key errors                                                                                                                                                                           |
| ----------------------------- | ------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `/bff/kiosk/slips/preview`    | POST   | `account_number` (required for verified sessions, ignored in favor of the session match for typed entry), `amount` integer, optional `initiator_phone_number`, `source_of_funds`, `remarks` | `step=slip_review`, review fields, server generated `idempotency_key`, short lived signed `preview_token`, idle fields | Authenticated `lobby_device` with the existing kiosk guards | `404` unmatched account or missing owner name, `409` invalid or expired kiosk stage, `422` invalid fields, `502` or `504` bank API failure                                           |
| `/bff/kiosk/slips/print`      | POST   | `idempotency_key`, `preview_token`, `account_number` where required, `amount`, optional phone, source, remarks                                                                              | `step=slip_printed`, `printer_status=write_accepted`, transaction log id, idle fields                                  | Authenticated `lobby_device` with the existing kiosk guards | `409` token mismatch, expired preview, or duplicate unresolved request; `422` invalid fields; `503` printer not configured; `502` printer connection or write failure; `504` timeout |
| `/bff/kiosk/reset` (existing) | POST   | None                                                                                                                                                                                        | `step=idle`                                                                                                            | Authenticated `lobby_device` with the existing kiosk guards | `401`, `403`, `429`                                                                                                                                                                  |

The preview token is an HMAC (a keyed signature) over a canonical representation of the session, transaction type, matched account, owner name, Jakarta date, amount, and optional fields. The print action re-fetches the account data and recomputes the signature before accepting the print request. The token expires with the 120 second kiosk customer window. The idempotency key is a server generated UUID returned by preview and stored in the existing 64 character column.

**Value sourcing**:

| Action         | Value produced or displayed       | Source                                                                                                                                                  |
| -------------- | --------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Select account | QR path account number            | User selection from the verified customer projection, revalidated against the session CIF and current bank response                                     |
| Select account | Typed entry account number        | Strict bank matched `matched_account` already held in kiosk session                                                                                     |
| Preview        | Transaction type                  | Server session after the verified selection; typed account sessions are always deposit                                                                  |
| Preview        | Full owner name and account type  | Fresh matched bank response. For typed deposit only, the `deposit_slip` projection exposes these values only on the slip preview path                   |
| Preview        | Amount and optional form values   | Validated request fields: whole rupiah amount, optional Indonesian phone, optional deposit source, optional remarks                                     |
| Preview        | Transaction date                  | Current server date in `Asia/Jakarta` from the app timezone                                                                                             |
| Preview        | `terbilang`                       | Server conversion from the validated integer amount, never client input                                                                                 |
| Preview        | Idempotency key and preview token | Server generated UUID and HMAC over normalized values plus active session and expiry                                                                    |
| Print          | Persisted slip values             | The validated preview request, server session CIF, and matched bank account details, written to `transaction_logs` only after an accepted printer write |
| Print          | Printer address                   | `lobby_devices.printer_ip`, falling back to `config('bpr.kiosk.printer_ip')` from `KIOSK_PRINTER_IP`                                                    |
| Print          | Printed bytes                     | Revalidated slip fields and current printer capability profile from `mike42/escpos-php`                                                                 |
| Print          | Print result and time             | Complete socket write result and `now()` in `Asia/Jakarta`; physical paper output is not observable                                                     |
| Audit          | Actor, device, and request id     | Authenticated kiosk user, its `LobbyDevice`, and `AssignRequestId`; outcome comes from printer service result                                           |

**Key invariants**:

- Preview and print only use an account belonging to the active kiosk customer. A typed account session can only submit a deposit.
- No balances, CIF, or sibling accounts are returned to the slip UI. Full owner name is returned only by the slip preview after a valid account match, under the narrow `deposit_slip` projection. The existing entry response remains masked.
- A cache lock keyed by the idempotency key guards the send while it is unresolved, so a repeated key never starts a second send. The lock lasts 30 seconds, a lock that cannot be taken at once conflicts without sending, and a cache error fails closed the same way. The `TransactionLog` row is inserted only after the printer accepts the payload, and its globally unique idempotency key remains the database guard for stored rows. A failed send creates no transaction row.
- A manual retry requires a fresh preview and key, and clearly warns that the earlier paper may already have printed.
- Database and activity log rows are append only. Activity metadata never carries slip PII or amount.
- The complete ESC/POS payload is sent synchronously. A successful socket write means accepted by the printer connection, not confirmed paper output.
- A `printer_ip` override is operator configuration, never customer input. The printer port stays fixed at `9100`.
- No slip form value or full name is stored in the Laravel session. The print guard lock stores only the idempotency key and no slip values.

**Security model**:

Only authenticated `lobby_device` sessions can use the slip BFF routes. Existing `auth`, `active`, `password.changed`, `lobby.lock`, and `throttle:60,1` middleware remains in force. The browser never calls the bank API or printer directly. The server uses the CIF from kiosk session state, binds account selection to that CIF, and sends only the permitted account fields to the preview. For typed account entry, the dedicated `deposit_slip` projection makes the matched owner name available for review, but never exposes balances, CIF, or sibling accounts. This is an explicit slip workflow exception to the standard masked entry response. Names, account identifiers, phone, and amount are present only in the paper request and append only `transaction_logs`; `activity_logs` metadata stays minimal. The records contain internal banking and customer data, but this feature does not transfer or post money to the bank. No external regulatory certification was specified. The printer IP is trusted operator configuration on the private LAN.

**Configuration required**:

- `KIOSK_PRINTER_IP`: default printer IPv4 or IPv6 address, default `192.168.10.234`; a non null `lobby_devices.printer_ip` overrides it.
- `KIOSK_TRANSACTION_MIN_AMOUNT`: minimum whole rupiah amount, default `1`.
- `KIOSK_TRANSACTION_MAX_AMOUNT`: optional maximum whole rupiah amount; empty means no maximum until bank policy supplies one.
- TCP port `9100` and a maximum five second connect timeout are fixed by the existing network design.
- `mike42/escpos-php:^5.0` is a new Composer dependency. Its current package metadata requires PHP `>=8.2`, `ext-intl`, `ext-json`, `ext-zlib`, and `mike42/gfx-php:^1`; confirm these platform extensions in the production PHP image during implementation.

**Critical test scenarios**:

- Happy path: a verified customer previews and prints one slip with the correct account, amount words, date, signature lines, log, and clear after `Selesai`, verifies **AC-1**, **AC-2**, **AC-3**, **AC-5**, **AC-6**, **AC-7**, **AC-9**, **AC-10**.
- Failure case: an invalid account, expired token, duplicate key, master data timeout, or printer partial write returns the correct envelope, creates no transaction row for the failed send and no duplicate printer write, and keeps the customer state usable for a warned manual retry, verifies **AC-4**, **AC-6**, **AC-8**, **AC-9**.
- Auth/permission: a guest or non kiosk role cannot preview or print, and a typed account session cannot request a withdrawal or balances, verifies **AC-1**, **AC-4**, **AC-9**.

## Build plan

1. Add the nullable lobby device printer IP migration and validated config fallback, add `ReceiptPrinterInterface` and the Mike42 network adapter with a fake connector for tests, and confirm PHP image extensions, satisfies **AC-7**, **AC-8**, **AC-10**.
2. Build the authenticated BFF preview vertical slice through the account resolvers, narrow `deposit_slip` projection, request validation, HMAC preview token, OpenAPI contract, Wayfinder, and Indonesian review UI, satisfies **AC-1**, **AC-2**, **AC-3**, **AC-4**, **AC-5**, **AC-9**, **AC-11**.
3. Add the idempotent print BFF action that validates the preview token, rechecks upstream account ownership, guards the send with a per key lock, sends the receipt, and only after the printer accepts it writes the immutable transaction row with its start and accepted audit rows, satisfies **AC-2**, **AC-4**, **AC-6**, **AC-7**, **AC-8**, **AC-10**, **AC-11**.
4. Complete kiosk retry, duplicate warning, success screen, reset, page reload, and 120 second idle behavior for both entry paths, satisfies **AC-1**, **AC-6**, **AC-7**, **AC-8**, **AC-9**.
5. Add Pest and Vitest coverage for request boundaries, projections, validation, `terbilang`, idempotency races, print failures, audit privacy, and UI states; run project checks and verify on the exact Epson model at `1024x768`, satisfies **AC-1** through **AC-11**.

## Consequences

**Positive**:

- The bank receives a consistent paper request with a server checked account, amount words, and a clear audit trail.
- Typed account customers can request a deposit slip without receiving balances or withdrawal access.
- Double clicks reuse one idempotency key, while an intentional retry is a visible customer action.

**Negative / tradeoffs**:

- A socket acknowledgement cannot prove the paper printed. If a connection fails partway through, a manual retry can produce a duplicate.
- The slip preview shows an unmasked owner name for a valid account before PIN verification. This is limited to the slip preview and does not change the ordinary masked entry response.
- The feature adds a Composer dependency and its required PHP extensions.
- The customer name, phone, account and amount remain in append only transaction records until the bank defines retention.

**Neutral**:

- Operators can provision a per device printer address manually now. Device editing can expose that field when Admin CRUD is implemented.
- Hardware verification remains dependent on the exact Epson printer model.

## Follow-up

- [ ] Provide the exact Epson model before manual printer verification, then confirm its capability profile, text encoding, and paper behavior.
- [ ] Ask the bank to set `KIOSK_TRANSACTION_MAX_AMOUNT` and the retention period for slip records. Until then the maximum stays unset and the existing append only policy applies.
- [ ] Run `/sync` to record the declined Agent Skill and MCP discovery for this printer dependency.
