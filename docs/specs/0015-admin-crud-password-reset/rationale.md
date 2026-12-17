# Rationale: Admin CRUD and Forced Password Reset

## Context

This bank lobby application runs inside a private local area network with no public internet access and no outgoing email service. Under Spec 0005 (`0005-rbac-closed-auth`), public signup, email verification, and self service password reset links are completely disabled. Staff and kiosk accounts rely on an administrator to create accounts, issue temporary credentials in person or over internal channels, and force a password change on the user's first login via `must_change_password`.

The application enforces strict separation across three roles (`super_admin`, `admin`, and `lobby_device`). Spec 0014 (`0014-settings-session-control`) already built `Perangkat Kios` (`/settings/lobby-devices`) so Super Admin staff can create, edit, deactivate, and soft delete `lobby_devices` alongside each device's paired `lobby_device` login account while enforcing the `max_lobby_devices` cap. However, no back office screen currently manages `admin` staff accounts, and no endpoint lets Super Admin reset a forgotten password or revoke active sessions for an existing Admin or Lobby Device user.

A core business invariant also governs role governance: only one `super_admin` account may exist in the system, created by database seeding. Creating new Super Admin accounts, promoting an Admin to Super Admin, or demoting, deactivating, or deleting the Super Admin account must remain impossible so administrative governance stays unambiguous and never locks out the bank.

## Options considered

### Option 1: Unified account view inside Pengaturan with Perangkat Kios reset parity

Keep `admin` account lifecycle management (create, edit, deactivate, soft delete) inside a new Super Admin tab (`Pengguna`, `/settings/users`), keep `lobby_device` creation and deletion inside `Perangkat Kios` (`/settings/lobby-devices`), and allow device details to be edited from either screen through the same existing lobby device endpoint and form. Expose one shared forced password reset endpoint (`POST /bff/users/{user}/reset-password`) callable from both screens. Show all three roles in `Pengguna` (`Super Admin` as read only, `Admin` with full lifecycle controls, and `Lobby Device` with editable device details and password reset), while enforcing the single `super_admin` rule and immediate database session revocation inside locked database transactions.

**Pros**:

- Preserves the single source of truth for `lobby_devices` metadata and `max_lobby_devices` quota checks in Spec 0014 without duplicating device forms.
- Lets Super Admin inspect all active accounts and reset forgotten passwords for both Admin staff and Lobby Devices from one familiar Settings layout, plus reset a kiosk password directly from `Perangkat Kios`.
- Requires zero new database migrations or external packages because `users`, `sessions`, `lobby_devices`, `lobby_device_sessions`, and `activity_logs` already hold every required column.

**Cons**:

- Adds a small dependency between `LobbyDeviceData` (`user_id` field) and the `/bff/users/{user}/reset-password` endpoint.
- Editing Lobby Device details from `Pengguna` uses the existing device update endpoint, which synchronizes the paired user's name and active state in one transaction. Creation and deletion remain in `Perangkat Kios`.

### Option 2: Manage every role including Lobby Device CRUD inside Pengguna

Consolidate creation, editing, deactivation, deletion, and password reset for `super_admin`, `admin`, and `lobby_device` into `/settings/users`, either duplicating or removing account actions from `Perangkat Kios`.

**Pros**:

- Gives one screen for all user mutations regardless of role.

**Cons**:

- Breaks or duplicates the `1:1` atomic provisioning between `lobby_devices` and `users` established in Spec 0014, risking orphaned `lobby_device` users without `device_code` or bypassing `max_lobby_devices` quota enforcement.

### Option 3: Admin only screen without Lobby Device password reset

Restrict `/settings/users` and `/bff/users*` exclusively to `admin` accounts and defer `lobby_device` password rotation to a separate future change.

**Pros**:

- Keeps `/settings/users` completely isolated from `lobby_devices` and `KioskSessionService`.

**Cons**:

- Leaves kiosk accounts with no way to recover from a forgotten password or rotate compromised kiosk credentials without direct database intervention.

## Rationale

Option 1 directly resolves the closed LAN credential lifecycle while honoring every boundary established in Specs 0005 and 0014. Because `Perangkat Kios` already owns atomic device plus user creation under a locked `settings` row (`max_lobby_devices`), creation and soft deletion stay there. Both settings screens can edit a Lobby Device through the existing `PATCH /bff/lobby-devices/{lobbyDevice}` transaction, which synchronizes the paired user name and active state and handles active kiosk session termination. Sharing `POST /bff/users/{user}/reset-password` for both `admin` and `lobby_device` accounts gives Super Admin a single atomic backend flow that hashes the temporary password, sets `must_change_password = true`, deletes database `sessions` rows, and closes any active `LobbyDeviceSession` via `KioskSessionService::end()`.

Protecting the single `super_admin` account inside `DB::transaction()` using row locks (`lockForUpdate()`) on the `super_admin` `Role` and target `User` rows works cleanly on both MySQL 8.4 in production and SQLite in automated tests without database specific partial index syntax. Allowing password resets on inactive accounts without automatically setting `is_active = true` lets Super Admin prepare replacement credentials safely before reactivating a suspended operator. Keeping `two_factor_secret` untouched during forced password reset avoids silently downgrading an Admin's second factor when only their password was forgotten.
