# Rationale: Settings and Lobby Device Session Control

## Context

Spec `0002` created the `settings`, `lobby_devices`, and `lobby_device_sessions` tables, and spec `0009` built single session locking for kiosk terminals (`KioskSessionService` and `EnsureLobbyDeviceSession`). However, the application still has no back office screen to edit `settings`, onboard or retire `lobby_devices`, or view and terminate open kiosk sessions when a terminal crashes or needs a remote reset.

Three practical constraints shape this design. First, `lobby_devices` enforces a required `1:1` `user_id` foreign key (`RESTRICT` on delete) to a `lobby_device` user account, while general staff and password reset management belongs to Feature 15 later in Slice 3. Second, multiple Super Admin sessions or tabs could submit device provisioning at the same moment, risking exceeding `max_lobby_devices` unless checked under a row lock. Third, bank Admin staff work in the back office daily and need immediate visibility into which LAN client IP address holds each kiosk account so they can confirm and clear stuck terminals safely, while system configuration and device inventory remain Super Admin responsibilities.

## Options considered

### Option 1: Atomic device plus user provisioning with Inertia GET pages and OpenAPI documented `/bff/*` endpoints (chosen)

Render three dedicated Inertia GET pages (`/kiosk-sessions` in the main sidebar for Admin and Super Admin; `/settings/system` and `/settings/lobby-devices` under Pengaturan for Super Admin only) backed by `/bff/*` JSON endpoints documented in `openapi/openapi.yaml` and called via `apiRequest()`. Create each `lobby_devices` record and its linked `lobby_device` `User` atomically inside one transaction guarded by `lockForUpdate()` on the singleton `settings` row. Remotely close sessions through `KioskSessionService::end()` with `TerminationReason::RemoteAdmin` and destroy the stored Laravel session ID via `Session::getHandler()->destroy()`.

**Pros**:

- Unblocks Feature 14 end to end without waiting for Feature 15 user CRUD.
- Keeps every JSON mutation consistent with the repository's `ApiResponse` envelope, Wayfinder helpers, and `openapi/openapi.yaml` contract (`0003`).
- Prevents race conditions past `max_lobby_devices` by locking the single row `settings` record during creation.
- Synchronizes device deactivation and soft deletion onto the linked `User` account and closes any open session immediately.

**Cons**:

- Introduces temporary password input during device creation here, splitting kiosk account creation (Feature 14) from password reset and email updates (Feature 15).
- Requires maintaining both Inertia page routes and `/bff/*` OpenAPI schemas.

### Option 2: Wait for Feature 15 user creation and attach devices to pre existing `lobby_device` users

Require Super Admin to create a `lobby_device` user account in Feature 15 first, then select an unassigned user from a dropdown when creating a `lobby_devices` row in Feature 14.

**Pros**:

- Keeps all `users` table writes inside Feature 15.

**Cons**:

- Blocks Feature 14 behind Feature 15 or forces a two screen workflow for every new kiosk terminal.
- Leaves orphan `lobby_device` users without a device row if staff stop halfway through onboarding.

### Option 3: Pure Inertia controllers with `useForm` redirects instead of `/bff/*` endpoints

Handle settings updates, device CRUD, and remote session termination via standard Inertia `POST`/`PUT`/`DELETE` controllers and flash redirects, matching `ProfileController` and `SecurityController`.

**Pros**:

- Fewer OpenAPI schema definitions to maintain for back office forms.

**Cons**:

- Breaks uniformity with the rest of the application's `/bff/*` JSON surface (`0003`, `0007`, `0012`, `0013`) and typed `ApiErrorCode` handling (`MAX_LOBBY_DEVICES_REACHED`, `SESSION_ALREADY_ENDED`).
- Makes manual refresh (`Muat Ulang`) and in place modal error handling less explicit than `apiRequest()` calls.

## Rationale

Option 1 fits the repository's Tracer Bullet architecture and resolves every constraint directly. Atomic provisioning lets Super Admin register a working kiosk terminal in one step while keeping `email` and `password` rotation cleanly scoped to Feature 15. Using Inertia GET pages with `/bff/*` JSON endpoints keeps the `Sesi Kios` monitor lightweight for manual refresh and gives clear typed error codes (`MAX_LOBBY_DEVICES_REACHED` and `SESSION_ALREADY_ENDED`) via `ApiEnvelope` and `apiRequest()`. Locking the singleton `settings` row (`id = 1`) avoids complex distributed locks while guaranteeing strict enforcement of `max_lobby_devices`, and pairing `KioskSessionService::end()` with Laravel's session handler cleans up both domain locks and stored sessions in one operation.
