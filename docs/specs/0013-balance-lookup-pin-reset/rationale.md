# Rationale: Customer Balance Lookup and PIN Reset

## Context

> ⚠️ Premise note: Using the six digit CIF as the temporary PIN after a reset means anyone who knows a customer's CIF can unlock the temporary PIN step on a lobby kiosk immediately after reset until the customer scans and sets a permanent six digit PIN. Because `docs/scope/scope.md` explicitly calls out `temp_pin is CIF value` and defers `Staff issued random temp PIN`, this spec adopts the CIF derived temporary PIN to match spec `0010` (`TempPinGenerator`) and keep staff out of handling secrets, while noting the risk for future compliance review.

Bank lobby customers who forget their six digit kiosk PIN or exceed the five attempt lockout need counter staff (`admin` or `super_admin`) to check their PIN lock state and restore kiosk access without exposing customer PINs. Only Super Admin may inspect customer balances, and every returned balance view must be logged.

Three constraints govern this design. First, the bank's master data API (`0004`) lives on a private LAN and can occasionally lag or fail (`502` or `504`), whereas `customer_pins` lives in local MySQL (`0002`) and must remain inspectable and resettable during brief upstream outages. Second, only Super Admin may receive bank data or balances; Admin lookup requests must return a clear success envelope with no data and must not reach the bank API. Every returned Super Admin balance view produces one accurate `master_data.balance_viewed` entry, while PIN resets must never store or return hashes or plaintext PINs. Third, the back office UI runs on desktop browsers inside `AppLayout` (`0006`) using Indonesian copy and light only `design.md` tokens.

## Options considered

### Option 1: Reuse existing `POST /bff/master-data/lookup-cif` plus dedicated `GET /bff/customer-pins/{cif}` and `POST /bff/customer-pins/{cif}/reset` endpoints (chosen)

Reuse spec `0004`'s audited `lookup-cif` endpoint for Super Admin. Have the BFF return a fixed `200` success envelope with `data: null` to Admin before making any bank call. Add two focused `customer-pins` BFF endpoints for local PIN status and atomic PIN reset using `TempPinGenerator`, and fire the role appropriate bank lookup request plus `customer-pins/{cif}` in parallel from `BalancePinLookup.vue`.

**Pros**:

- Super Admin balance lookup continues through `MasterDataLookupService` authorization, projection, and `master_data.balance_viewed` audit logic.
- Admin receives an explicit successful response without any bank lookup, customer data, balances, or balance view audit.
- Local PIN status and PIN reset stay fully available even when the bank master API returns `502`, `504`, or `404` (provided a `customer_pins` row exists).
- Refreshing the PIN card after a reset does not emit a second `master_data.balance_viewed` audit record.

**Cons**:

- Each initial customer search sends two concurrent HTTP requests from the browser instead of one.
- Requires keeping client error states clear when one request succeeds and the other fails.

### Option 2: Combined `POST /bff/customer-lookup` endpoint

Introduce a new composite BFF endpoint that calls `MasterDataLookupService` and queries `customer_pins` in one server request, returning balances and PIN status together.

**Pros**:

- Single HTTP round trip from the Vue page on search.

**Cons**:

- Couples local MySQL PIN inspection to upstream bank latency and failure handling, requiring partial failure payloads inside a `200` envelope and complicating OpenAPI types.
- Still requires a separate endpoint for PIN reset and post reset status reload.

### Option 3: Generate a one time random six digit temporary PIN on reset

Replace `TempPinGenerator` CIF derivation with a cryptographically random six digit temporary PIN shown once to staff in the reset confirmation result so the customer uses that secret at the kiosk.

**Pros**:

- Stronger protection against someone guessing the temporary PIN solely from knowing a customer's CIF.

**Cons**:

- Requires staff to read and verbally or physically hand a secret temporary PIN to the customer at the counter, and conflicts with the explicit project decision keeping `temp_pin` equal to the CIF (`docs/scope/scope.md` deferred list and spec `0010`).

## Rationale

Option 1 fits all three constraints in Context with minimal moving parts. Reusing `POST /bff/master-data/lookup-cif` preserves spec `0004`'s single audited path for Super Admin `Staff` balances without duplicating master data projections or inflating `master_data.balance_viewed` logs after a PIN reset. Returning a fixed successful, data free response to Admin avoids both balance exposure and ambiguity about whether a CIF exists in the bank. Isolating `GET /bff/customer-pins/{cif}` and `POST /bff/customer-pins/{cif}/reset` lets counter staff unlock or reset a customer's PIN during bank API outages (`502` or `504`) or stale `404` situations whenever a local `customer_pins` row exists.

Four supporting design calls follow directly from existing codebase patterns:

1. **Path regex `->where('cif', '[0-9]{6}')` on both PIN routes**: Matches `qr-tokens/{code}/pdf` in `routes/web.php` so malformed path segments fail early at routing (`404 NOT_FOUND`) without extra FormRequest boilerplate; alternative was a custom FormRequest returning `422`, unnecessary when the Vue search input already enforces six digits before dispatching.
2. **Dedicated `customer_pin.reset` audit action**: Distinguishes staff counter resets from customer self service changes (`kiosk.pin_changed` in spec `0010`) so Feature 16 log filters stay accurate; alternative was overloading `kiosk.pin_changed`, which would blur staff accountability.
3. **`max_failed_attempts` included in `CustomerPinStatusData`**: Reads `Setting::current()->pin_max_failed_attempts` once per status read so the BFF JSON payload is self contained without adding global Inertia shared props; alternative was passing an Inertia page prop only, which couples BFF component state to page props.
4. **Reset repairs recoverable rows while failing closed on non six digit CIFs**: Rejecting non six digit CIFs (`TempPinGenerator::generate($cif) === null`) with `409 CONFLICT` upholds spec `0010`'s invariant, while resetting any existing six digit CIF row (`active`, `locked`, `temp_pin`, or broken hash state) inside `DB::transaction()` with `lockForUpdate()` gives counter staff a deterministic recovery tool; alternative was blocking resets on broken rows with `409`, which would trap affected customers at the counter.
