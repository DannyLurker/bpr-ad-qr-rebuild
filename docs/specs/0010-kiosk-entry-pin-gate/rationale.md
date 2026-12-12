# Rationale: Kiosk Entry and PIN Gate

## Context

Spec `0002` created `customer_pins` with `cif`, `pin_hash`, `temp_pin_hash`, `must_change_pin`, `failed_attempts`, `locked_until`, and `pin_changed_at`; it also created the singleton `settings` row with `pin_max_failed_attempts = 3`, `pin_lockout_minutes = 15`, and `kiosk_idle_timeout_seconds = 120`. Spec `0004` created `MasterDataProjection::PrePin`, `DepositOnly`, and `Kiosk`, and kept `Kiosk` server side only. Spec `0006` built the kiosk shell, and spec `0009` added `lobby.lock`, the one session guard, and the shared kiosk config.

Spec `0007` mints a random 12 character Crockford token per CIF and prints `APP_URL/q/CODE` as the QR. It deliberately did not resolve that URL, and its follow up handed the resolution to this feature. The kiosk page still renders the spec `0006` placeholder, and no customer entry, PIN check, or customer state exists yet.

A lobby customer walks up with a printed QR sheet or with only an account number. Balances and withdrawals are the sensitive outcome, so the bank wants possession (the sheet) plus knowledge (the PIN) before either is shown. First time customers have no PIN, the fallback is a temporary PIN made from the last six CIF digits, and a wrong PIN repeated a few times must stop guessing. The kiosk runs on a private LAN, so the threat model is a shared terminal, a curious customer, and a CIF that is known to bank staff and printed documents.

## Options considered

### Account number path: PIN gate for both entry types (rejected)

Typing a valid account number opens the same six digit PIN gate as a QR scan.

**Pros**: One entry flow, one set of screens, and balances available to every customer who can type an account number.

**Cons**: An account number is a low assurance identifier that appears on statements, slips, and transfer receipts. Anyone who sees one could start the PIN gate, and the temporary PIN is derived from the CIF, which is one more guessable step away. It also makes the hidden CIF the real credential again, which the QR possession factor exists to prevent. Rejected.

### Account number path: deposit only with no PIN (chosen)

A matched account number shows the masked name and the matched account chip, allows a deposit slip, and never shows a balance, a withdrawal, or a PIN prompt.

**Pros**: A deposit is the harmless transaction. The customer gets service without a secret, while balances and withdrawals stay behind the QR plus PIN gate. The deposit only projection already exists from spec `0004` and already enforces a strict matched `norek`.

**Cons**: A customer without the QR sheet cannot withdraw. That is the intended tradeoff, and the kiosk tells them to contact staff.

### Customer state: Laravel session keys (chosen)

Store the pending CIF, entry mode, masked display data, stage, transaction type, and timestamps under `kiosk.customer` in the database backed session.

**Pros**: The session is already tied to the authenticated device and the `lobby.lock` guard, so it ends with the session and needs no new table. It survives a page reload, which lets the kiosk restore the current step. Nothing sensitive is stored, because the CIF is the only identifier and balances are refetched from the bank.

**Cons**: The session row lives until the collector runs after a crash or idle expiry. That is acceptable because the state holds no balance, PIN, or full name.

### Customer state: a new kiosk customer table (rejected)

Persist the state in a dedicated table keyed by device and session.

**Pros**: Queryable, easy to inspect, and independent of session lifetime.

**Cons**: A new table and migration for short lived state that the session already models, plus extra cleanup and a second source of truth next to `lobby_device_sessions`. Rejected.

### Customer state: client side storage (rejected)

Keep the state in `sessionStorage` or a Pinia store and send the CIF back on each request.

**Pros**: No server storage and a trivial reload restore.

**Cons**: It puts the CIF, and possibly balances, in the browser, and it lets the client choose which customer to act on. It defeats the "client never sends a CIF" invariant. Rejected.

### Temporary PIN: last six CIF digits (chosen)

On the first valid entry for a CIF, provision one `customer_pins` row whose `temp_pin_hash` hashes the last six numeric CIF digits, left padded with zeros, with `must_change_pin = true`.

**Pros**: No staff step, no extra screen, and the value is deterministic, so a customer can be told it at the counter. It works for both entry paths and matches the scope wording. The forced change removes it after first use, and the lockout limits guessing.

**Cons**: Anyone who knows the CIF can derive the temporary PIN. The printed sheet is the possession factor and the 5 attempt lockout makes guessing expensive, but this is a known weakness. A staff issued random temporary PIN is the stronger model and is recorded as a follow up with the bank.

### Temporary PIN: staff issued random value (deferred)

Show a random six digit temporary PIN once to staff, and never derive it from the CIF.

**Pros**: A CIF alone is no longer enough to start first use.

**Cons**: It needs a staff reset screen and a delivery step, which belongs to feature 13. Deferred rather than rejected, and the schema already stores a hash so the later switch changes only the producer.

### Provisioning timing: after the bank confirms the customer (chosen)

Create the PIN row only after a QR resolves to a real `TokenCif` and the pre PIN lookup, or the account lookup, returns matching data.

**Pros**: A wrong, deleted, or stale QR, or an account typo, never creates a PIN row for a CIF that does not exist or does not match. No funds or locks attach to the wrong customer.

**Cons**: Provisioning depends on the bank API being up. That is already required to display the masked name, so the dependency adds no new failure mode.

### Provisioning timing: at QR mint time (rejected)

Create the PIN row when spec `0007` mints the token.

**Pros**: The PIN exists before the customer arrives.

**Cons**: Spec `0007` deliberately does not call the bank, so it would create PIN rows for unverified CIFs, including typos. Rejected.

### Lockout: per CIF across every kiosk (chosen)

Count failures on the `customer_pins` row and set `locked_until` on the fifth failure. Any kiosk sees the same lock, and a correct PIN or the lock expiry clears the counter.

**Pros**: A customer cannot walk to the next terminal to get five more attempts. The counter follows the credential, not the device, which is what a brute force control should do. The row lock keeps two simultaneous attempts from both passing.

**Cons**: A malicious customer can lock a known CIF for 15 minutes. The scope accepts this, staff reset in feature 13 is the recovery, and the lock is audited.

### Lockout: per device session (rejected)

Count failures in the session only.

**Pros**: No cross device lock and no denial of service on a known CIF.

**Cons**: A customer can rotate terminals, or reload, to reset the count, which makes the limit meaningless. Rejected.

### Failure responses: 422 and 423 (chosen)

A wrong PIN returns `422 VALIDATION_ERROR` with the remaining attempts, and a lockout returns `423 LOCKED` with the minutes.

**Pros**: The client can show the exact remaining attempts and the exact lock message, and neither code triggers the device session overlay, which is reserved for `401`. It keeps a wrong PIN visibly different from a revoked device session.

**Cons**: Two status codes to handle, and `423` is less common. Both are already understood by the envelope and the interceptor.

### Failure responses: 401 for every failure (rejected)

Treat a wrong PIN or lockout as an authentication failure.

**Pros**: One code.

**Cons**: The `apiClient` treats `401` as an ended device session and raises the blocking `Sesi Kios Berakhir` overlay, which would strand the kiosk. Rejected.

### Post PIN projection: a new server side verified method (chosen)

Add `MasterDataLookupService::lookupVerifiedKioskByCif` that takes the CIF from the session, calls the bank, applies `MasterDataProjection::Kiosk`, and writes `master_data.balance_viewed` with the lobby device id.

**Pros**: The projection is built only after the server has seen a correct PIN, so the client can never ask for `kiosk`. It fixes the current gap where the balance audit leaves `lobby_device_id` null. It keeps the projection rules in one service and the balance audit in one place.

**Cons**: A new method beside `lookupByCif`, and the lobby device ceiling must stay closed so a direct `kiosk` request is still refused.

### Post PIN projection: let the client request `kiosk` after a PIN check (rejected)

Keep one lookup method and pass `kiosk` from the client once the PIN succeeds.

**Pros**: No new service method.

**Cons**: The client would hold the CIF and ask for the most sensitive projection, so any client bug or replay becomes a balance leak. It also contradicts the spec `0004` invariant. Rejected.

### Master data failure after a correct PIN: keep the verified state (chosen)

Return `availability: unavailable` on the PIN response, keep the session verified, and let `GET /bff/kiosk/customer` retry without another PIN.

**Pros**: A bank outage does not force the customer to re-enter the PIN or lose the sheet flow, and the retry is a cheap read. The PIN was correct, so throwing that proof away is wasted work.

**Cons**: One extra client state, and the retry needs its own `502`/`504` handling. Both are already in the BFF envelope.

### Master data failure after a correct PIN: clear the state (rejected)

Drop the session and return to entry on any projection failure.

**Pros**: No half verified state.

**Cons**: The customer re-enters the PIN for a transient bank timeout, and the kiosk looks broken. Rejected.

### QR transport: camera scanner plus a visible manual field (chosen)

Use `@zxing/browser` to decode the camera stream, stop at the first detection, and keep a visible field for a pasted URL, a bare code, or a keyboard wedge scanner.

**Pros**: The camera is the expected kiosk interaction and the manual field covers a denied camera, an unsupported browser, and a dirty lens. It sends the scanned text to Laravel, which owns parsing, and never navigates to the scanned URL.

**Cons**: A frontend dependency and a lifecycle to stop the camera on success, cancel, and unmount. `@zxing/browser` is the maintained browser build of the reference decoder, and the fallback keeps the page usable if it fails.

### QR transport: manual field only (rejected for this slice)

Skip the camera and accept only a pasted or wedged code.

**Pros**: No dependency and no camera permission.

**Cons**: The design asset shows a camera viewport, and a customer with a phone QR has no path. Rejected, with the fallback covering unsupported devices.

### Public QR URL: a thin redirect (chosen)

`GET /q/{code}` pattern checks the code and redirects to `/receipt-generator?qr={code}` without a lookup.

**Pros**: The printed URL becomes real, a phone that opens it lands on the kiosk, and the route cannot be used to test whether a token exists. The code is short, so the redirect does not leak anything the sheet does not already show.

**Cons**: A phone user then meets the kiosk login, because the page is lobby device only. That is acceptable on a private LAN and is recorded as neutral.

### Public QR URL: resolve the token on the public route (rejected)

Look up the token on `/q/{code}` and pass the CIF to the page.

**Pros**: One less round trip.

**Cons**: It turns a public route into a token oracle and puts the CIF in a public redirect. Rejected.

### PIN change rules: reject obvious and reused PINs (chosen)

Reject all same digits, ascending and descending sequences, a mismatch, and a reuse of the temporary PIN, with Indonesian field errors.

**Pros**: Removes the most common weak choices and guarantees the temporary PIN stops working once changed. Validation happens server side, so the client cannot skip it.

**Cons**: A few legitimate combinations are refused, and the rules are one more list to keep. The list is short and the error copy explains it.

### PIN change rules: length only (rejected)

Accept any six digits.

**Pros**: The simplest rule.

**Cons**: The first PIN most customers pick is `123456` or `111111`, which is the guess an attacker tries first. Rejected.

### PIN rate limit: a named IP keyed limiter (chosen)

Register a `kiosk-pin` limiter in the service provider with `Limit::perMinute(config('bpr.kiosk.pin_rate_limit_per_minute'))->by($request->ip())` and apply `throttle:kiosk-pin` to both PIN routes.

**Pros**: It matches the requirement, which is per IP, and it reads the config value. Laravel's default `throttle:10,1` keys an authenticated request by user id, so one kiosk account would share one budget across terminals. The named limiter also keeps the PIN budget separate from the 60 per minute BFF budget.

**Cons**: One more provider registration and a named throttle to remember in `route:list`. The shared LAN NAT is not a concern inside the bank.

### PIN rate limit: the route throttle `10,1` (rejected)

Apply the built in `throttle:10,1` to both PIN routes.

**Pros**: No registration.

**Cons**: The key is the authenticated user, not the IP, so the limit does not follow the requirement, and the literal 10 ignores the config key. Rejected.

### Wire contract: explicit per step shapes (chosen)

Each endpoint returns exactly the fields its step needs, with `last_activity_at` and `idle_timeout_seconds` beside them, and error `details` carry the remaining attempts, lock minutes, current step, or idle seconds.

**Pros**: The response is an allowlist, so the pre PIN projection's `cif`, `exists`, and empty `allowed_transactions` cannot leak by accident, and the client has one stable shape per step. The error details give the screen the exact values it must announce.

**Cons**: A few more schemas to keep in the OpenAPI contract, and the projection array cannot be passed through unchanged.

### Wire contract: return the projection array (rejected)

Let the entry and verified responses pass the `MasterDataLookupService` payload through.

**Pros**: Less mapping code.

**Cons**: The pre PIN payload carries `cif` and `exists`, which the entry must not expose, and the verified payload would mix projection concerns with the step contract. Rejected.

### Idle handling: 120 second server checked window (chosen)

Touch `last_activity_at` on every kiosk action, and return `409 KIOSK_SESSION_EXPIRED` once the setting window passes, then render entry with a notice.

**Pros**: The server owns the rule, so a stalled client cannot keep a state alive, and the setting already exists. The client timer only mirrors the server value for the countdown.

**Cons**: A slow customer can be reset mid flow. The window is a setting, and 120 seconds matches the scope baseline.

## Rationale

Option 1 wins because it puts the possession factor and the knowledge factor in front of the only sensitive outcomes, balances and withdrawals, while keeping the common deposit path free of secrets. The account number is treated as the low assurance identifier it is, and the printed QR stays the only route to the PIN gate.

The Laravel session holds the state because the kiosk already authenticates a device session and already clears on idle, so no new table earns its keep, and the client never has to send a CIF. Provisioning waits for the bank lookup because a PIN row is a durable artifact and must not attach to a typo. The per CIF lockout with a row lock is the only counter a customer cannot reset by walking to another terminal, and the 422 and 423 responses keep a wrong PIN distinct from a revoked device, which protects the blocking overlay.

The new verified projection method closes the one real gap in spec `0004`: today the balance audit records no lobby device, and the `kiosk` projection has no post PIN caller. Building it server side from the session CIF makes the projection and the audit a single act. Keeping the verified state across a bank outage turns a transient failure into a retry instead of a lost PIN entry, and the thin `/q/{code}` redirect makes the spec `0007` sheet real without turning a public route into an oracle. The camera plus manual field combination meets the design asset while staying usable on a browser that cannot scan.

The explicit step shapes are the allowlist that keeps the pre PIN `cif` and `exists` keys out of the entry response, and the error `details` put the remaining attempts, lock minutes, current step, and idle seconds where the screen can announce them. The named IP keyed limiter matches the requirement and keeps the PIN budget off the authenticated user key. The stage guards and the rule that the device heartbeat never touches the customer window close the two ways a stale client could otherwise reach a balance or keep a customer alive forever. The result is one entry surface, one gate, one counter, and one audited projection, with the temporary PIN weakness recorded openly for the bank to accept or replace.
