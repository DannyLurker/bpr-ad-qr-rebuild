# Rationale: Lobby Device Lock, Full Screen and Admin Exit

## Context

Spec `0002` created the columns this feature needs: `lobby_devices.active_session_id` as a unique nullable string, `lobby_device_sessions` with `started_at`, `last_activity_at`, `ended_at`, `termination_reason`, and `terminated_by`, and the append only `activity_logs` table. Its follow up explicitly asked for the lock and the session end to change in one `DB::transaction()`.

Spec `0005` closed public authentication, added the `auth`, `active`, `password.changed`, and `role` stack, and deferred two things to this feature: blocking self logout for kiosk accounts and adding a credentialed Admin exit on the terminal. Spec `0006` built the shared kiosk shell with a placeholder `#status` region, a temporary `Keluar` button marked `TODO(feature-9)`, and no full screen behavior.

A lobby terminal runs unattended on a shared `lobby_device` account. If the same credential can be used on two terminals, two customers can share one device identity, and a session left open on a replaced terminal keeps working all day. The bank wants one active kiosk session per device account, full screen confinement against casual navigation, no self logout for customers, and a concealed way for staff to end a session locally. The kiosk stays on a private LAN, so the threat model is a shared credential and a curious customer, not a remote attacker.

## Options considered

### Session lock: reuse the existing device and session tables (chosen)

Store the current Laravel session id in `lobby_devices.active_session_id`, mirror it with one open `lobby_device_sessions` row, and compare both on every kiosk request.

**Pros**: No migration and no new dependency, because spec `0002` already designed these columns for this exact purpose. The session row gives auditors a start time, an end time, a reason, and an authorizing admin. The unique index on `active_session_id` and the `(lobby_device_id, ended_at)` index keep the checks cheap.

**Cons**: Two places have to stay in sync, the lock column and the open row. The design keeps both writes inside one transaction, and the request guard treats a missing row or a missing lock as a revoked session.

### Session lock: a new kiosk lock table or a cache lock

Add a dedicated table or a cache entry keyed by device id and session id.

**Pros**: Clear ownership and a natural expiry on the cache option.

**Cons**: A cache lock disappears on a cache flush or restart and cannot be audited, and a new table duplicates `lobby_device_sessions` and `active_session_id`. Both add a migration the existing schema already makes unnecessary. Rejected.

### Duplicate login: reject the second login (chosen)

A valid `lobby_device` login is rejected when the device already has an open session. The message names the conflict, no session row is written, and the existing kiosk keeps working.

**Pros**: Matches the scope requirement that duplicate logins are rejected. It never kicks a terminal that is in the middle of serving a customer, and the rejection is audited so staff can see who tried.

**Cons**: A terminal that crashed or lost power leaves an open lock, and the operator has to end the session remotely in feature 14, or through the Admin exit when the kiosk is still signed in.

### Duplicate login: last login wins

End the old session and let every new login take over.

**Pros**: The simplest login path and no rejection to explain.

**Cons**: It silently kicks a working terminal, which is exactly the shared credential problem this feature is meant to close. Rejected.

### Recovery: explicit end only (chosen)

The kiosk never ends an open session by age. A duplicate login is rejected while an open row exists, and the session ends only through the hidden Admin exit, the forced change self logout, or the remote termination in feature 14.

**Pros**: No clock and no heartbeat threshold can decide that a live terminal has lost its lock. A slow network or a paused browser tab cannot hand the session to a second terminal, and the rule is one sentence to operate.

**Cons**: A terminal that crashes or closes its browser leaves the account locked until staff end the session remotely in feature 14. Until that feature ships, the interim recovery is a database update. A time based expiry was considered and rejected because a network outage could hand a live session to a second terminal.

### Recovery: rely on the Laravel session lifetime (rejected)

End an open row only when `session.lifetime` has passed.

**Pros**: No heartbeat endpoint and no client timer.

**Cons**: The configured lifetime is nine hours for a staff work day. A crashed kiosk would block its account until the next day, and a live kiosk would be ended while still in use. Rejected.

### Exit transport: an Inertia web route (chosen)

The modal posts a normal Inertia form to `POST /kiosk/exit`. The route authenticates the kiosk, verifies the Admin credentials, ends the session, logs the kiosk out, and redirects to `/login` with a flash message.

**Pros**: Logout and CSRF regeneration are session operations, and a web route owns them cleanly. Wayfinder gives the modal a typed helper, Inertia handles the validation errors, and the redirect needs no client side branch. The route stays outside the BFF JSON contract, which is reserved for JSON data endpoints.

**Cons**: The exit is not a JSON API and cannot be called by another client. That is acceptable because the only caller is the kiosk modal in the same page.

### Exit transport: a BFF JSON endpoint

Post the credentials to `POST /bff/lobby-device/exit` and redirect from the client.

**Pros**: One JSON style for kiosk requests and a documented contract.

**Cons**: The action destroys the current Laravel session, which a web route expresses naturally and a JSON endpoint would have to fake with a manual redirect. It also puts a credential check into the envelope contract for no consumer. Rejected.

### Admin authorization: password only on the terminal (chosen)

The modal collects an active `admin` or `super_admin` email and password. The server uses `Hash::check`, the same lowercased email rule as Fortify, and no staff session is created. Accounts with two factor are accepted by password only.

**Pros**: One field pair staff already know, no dependency on a phone at the kiosk, and no staff session left behind on a shared terminal. The action runs on a physically controlled LAN.

**Cons**: A stolen staff password is enough to end a kiosk session. The damage is limited to a logout and an audit row, and the tradeoff is recorded for review.

### Admin authorization: password plus two factor

Require the six digit code from the staff account when two factor is enabled.

**Pros**: Stronger proof that the person at the kiosk is the account owner.

**Cons**: The kiosk may sit in a lobby without a staff phone, the modal needs a second step and a recovery path, and the action only ends a session rather than exposing data. Rejected for this feature and kept as a follow up if the bank asks for a stricter gate.

### Admin authorization: a separate staff session

Require staff to sign in on a back office terminal and use a remote action.

**Pros**: The kiosk never handles staff credentials.

**Cons**: It defeats the local recovery purpose and overlaps with feature 14. Rejected.

### Full screen: a tap gate (chosen)

The shell renders a blocking gate with `Aktifkan Layar Penuh`, and the tap calls the Fullscreen API. Leaving full screen restores the gate, and the kiosk content stays inert while it is up.

**Pros**: Browsers require a user gesture before entering full screen, so a gate is the only reliable path. It also explains the state to the operator instead of failing silently on load.

**Cons**: One extra tap before the first transaction, and full screen remains a deterrent rather than a security boundary.

### Full screen: request on page mount

Call `requestFullscreen()` as soon as the kiosk page loads.

**Pros**: No gate and no operator action.

**Cons**: Modern browsers reject the call without a gesture, so the kiosk would land in a blocked state with no way out. Rejected.

### Self logout: block for kiosk, except a forced password change (chosen)

`POST /logout` returns `403` for a `lobby_device` with `must_change_password = false`, and the shell renders no logout control. While a temporary password is still in force, logout stays available on `/password/force-change`.

**Pros**: Customers cannot end the session or hand the terminal back to login, while an operator who abandons a temporary password can still leave without trapping the account.

**Cons**: One exception rule to test and explain.

### Self logout: block everywhere

Reject `POST /logout` for every lobby device, including the forced change page.

**Pros**: One rule, no exception.

**Cons**: A printer or operator that cannot finish the password change leaves the account stuck on the force change page with no exit. Rejected.

## Rationale

Option 1 wins because it uses the schema spec `0002` already built, enforces the lock at login and on every request, and never ends a live session behind the operator's back. The Laravel session id is the one key both the server and the client session already share, so the comparison is exact and needs no token of its own.

Rejecting a duplicate login protects the terminal that is serving a customer, which is the behavior the scope asked for. Without a time based expiry, a crash needs a deliberate end, which keeps the decision with staff instead of a timer; feature 14 provides the remote path. The web exit route keeps logout, CSRF rotation, and the redirect in the layer that already owns them, while the BFF carries only the heartbeat, which is a pure JSON read. The password only Admin gate is a deliberate LAN tradeoff with a small blast radius, and the full screen gate is honest about what a browser can enforce. The result is one lock, one recovery path, and one staff exit, with every transition audited and no secret written to the log.
