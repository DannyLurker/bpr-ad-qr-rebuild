## Context

The lobby kiosk already verifies QR customers and resolves typed account numbers. It currently stops at a transaction placeholder. Customers need a paper deposit or withdrawal request that a bank employee processes separately. The application does not execute a bank transaction.

The existing database has append only `transaction_logs` fields for the account owner, phone, CIF, transaction type, date, account, amount, optional source, remarks, and an idempotency key. Kiosk sessions already have a 120 second customer idle window, and the container network allows PHP to reach a LAN printer on TCP port `9100` with a five second connect limit. The exact Epson model has not yet been supplied.

The typed account flow is deliberately deposit only and its entry response masks the owner name. A paper slip needs the account owner name. The new slip preview therefore needs a narrow bank projection for one strictly matched account, with no balance or sibling data, and the full name appears only after the customer opens a valid deposit slip review.

## Options considered

### Option 1: Synchronous BFF printing with `mike42/escpos-php` (chosen)

Laravel validates a preview, issues a signed short lived token and idempotency key, persists the slip submission before printer I/O, and sends one ESC/POS document synchronously through the library's network connector. The application records printer outcomes separately in `activity_logs`. (basis: scope feature 11, specs 0001 and 0002, current Mike42 package metadata)

**Pros**:

- It fits the existing PHP service boundary and the current single kiosk session model.
- The library provides printer commands, a network connector, and capability profiles without relying on the unclear ownership of the vendor ePOS SDK. Current v5 supports PHP 8.2 and later and its package checks include PHP 8.4. (basis: Mike42 Packagist metadata)
- The database idempotency key prevents concurrent repeated clicks from opening another printer write.

**Cons**:

- The app adds a Composer dependency plus `intl`, `json`, `zlib`, and `gfx-php` platform requirements.
- Network success cannot verify that paper physically printed, and an uncertain retry may create another copy.
- The exact Epson model is still required to select and verify the right capability profile.

### Option 2: Build the required ESC/POS commands over native PHP sockets

Use PHP `stream_socket_client` and build only the receipt text and commands needed by the current printer. (basis: official PHP socket documentation)

**Pros**:

- It avoids a new Composer dependency and uses a standard PHP TCP stream.
- The implementation could stay small if the feature remains text only and targets one confirmed printer.

**Cons**:

- The application would own character encoding, printer command correctness, width handling, and printer differences.
- It would repeat work already covered by the selected library and require more hardware specific maintenance.

### Option 3: Use the vendor ePOS SDK

Integrate through the printer vendor's ePOS SDK instead of raw ESC/POS over TCP.

**Pros**:

- A vendor SDK may expose printer specific capabilities and status when the chosen model supports them.
- It may reduce command level differences across that vendor's devices.

**Cons**:

- The engineer reported that the SDK ownership is unclear, and its integration does not match the existing raw TCP `ReceiptPrinterInterface` scope.
- It could introduce a separate runtime or protocol and still needs the exact printer model for compatibility.

## Rationale

Option 1 keeps the bank and printer boundary in Laravel, which already owns session validation, account projections, append only logs, and the BFF. The library is compatible with the project's PHP 8.4 runtime, while the existing network specification already permits TCP `9100`. The chosen synchronous flow avoids adding a queue and worker to a kiosk interaction that must complete before the customer leaves.

The review token and unique database key solve different problems. The token binds printing to the exact fields reviewed by the customer; the key prevents a repeated request from sending another copy. A successful full socket write is reported honestly as accepted by the printer. If the write result is uncertain, the app does not retry automatically and asks the customer to confirm before starting a new request.

The full owner name on a typed deposit slip is a deliberate, narrow exception to the masked entry response. The normal `deposit_only` entry contract remains unchanged. A separate server enforced projection returns one matched account's owner name only when building a slip preview, and the response never includes balances, CIF, or sibling accounts. Transaction records keep the name and account details because they represent the paper request; activity metadata does not repeat them.

## Amendment (2026-12-14): transaction rows only after an accepted print

The bank asked for a stricter rule than the original build: a failed print must not create a transaction log. The print flow now holds a cache lock keyed by the idempotency key while the send is unresolved, sends the receipt, and writes the transaction row with its start and accepted audit rows only after the printer accepts the complete payload. A failed send writes only a failure audit row with no transaction target.

Options weighed for keeping the duplicate guard without a pre written transaction row:

- **Insert the row before the send, then delete it on failure.** Rejected. Transaction rows are append only by model rule, so the delete is not allowed, and a transient row could be seen by log viewers in between.
- **A separate print attempt table with the unique key.** Workable, but it adds a table this feature deliberately avoided, and failed attempts would still leave records behind.
- **Cache lock per key, insert only on an accepted write (chosen).** The lock exists only during the send, needs no schema change, and a second request with the same key gets the unresolved conflict instead of a second send. The cost is two honest tradeoffs. The lock lives in the cache, which fits the single server LAN kiosk today and would need a shared store if the server ever scales out. And a direct API retry with the same key after a failure is no longer blocked server side, since nothing is recorded. The kiosk screen still forces a fresh preview and warns about duplicate paper before any retry, which is the path customers use.

With this change a transaction row means the printer accepted the slip. Failed sends are visible only in activity logs.

## References

**Project sources** (verifiable, in this repo):

- `AGENTS.md`, BFF guards, server enforced master data projections, Indonesian kiosk copy, privacy, and audit rules.
- `docs/scope/scope.md`, Feature 11 intent and existing slip fields.
- `docs/specs/0001-docker-nginx-lan-https/index.md`, TCP port `9100` and five second connect limit.
- `docs/specs/0002-core-data-model/index.md`, immutable `transaction_logs` schema and unique idempotency key.
- `docs/specs/0004-master-data-bff-bridge/index.md`, projection enforcement and master data boundary.
- `docs/specs/0010-kiosk-entry-pin-gate/index.md`, verified and deposit only kiosk session states.

**Practices & standards**:

- Idempotency keys for retryable external side effects.
- Minimize customer data in audit metadata and retain an explicit server side projection boundary.

**Links** (web verified only, `sources+links` level only):

- Mike42 `escpos-php` releases, v5 and its release details: https://github.com/mike42/escpos-php/releases
- Mike42 `escpos-php` package requirements and PHP test versions: https://packagist.org/packages/mike42/escpos-php
- PHP `stream_socket_client` manual: https://www.php.net/manual/en/function.stream-socket-client.php
