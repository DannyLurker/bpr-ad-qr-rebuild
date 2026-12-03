/scope
I am rebuilding a production-ready **QR Scanner & Banking Transaction Slip Application** for internal bank operations. This is a clean rebuild of an existing project with strict security, data-privacy, and zero-leakage requirements. Customer master data is retrieved from the bank's private internal server via API.

> **Note:** Exact database schemas and UI designs will be provided later. For now, focus on scoping requirements, system architecture, security boundaries, module contracts, and edge cases—respecting the specific structural constraints noted below.

---

### 1. Tech Stack, Contracts & Dependency Constraints

- **Backend:** Laravel (PHP) + MySQL
- **Frontend:** Vue 3 (with TypeScript, Vite, and `pnpm`)
- **UI Components:** **shadcn-vue** and **Vue Bits** as the primary UI component libraries (source-owned / copy-into-repo components for full auditability and visual control)
- **PDF Generation:** Laravel DomPDF (for downloadable QR code sheets and optional screen previews)
- **API Contract Standardization:** Maintain an **OpenAPI 3.x contract** as the single source of truth for all application endpoints, request/response schemas, enums, and error payloads—driving typed frontend API consumption and preventing backend/frontend contract drift.
- **Standardized Backend Responses:** Use a shared Laravel **`ApiResponse` trait** across all JSON controllers so every response follows one consistent envelope (success, created, validation error, domain error, unauthorized/forbidden) aligned 1-to-1 with the OpenAPI specification.
- **Strict Supply-Chain Security Rule:** Avoid unverified, unofficial, or opaque third-party packages/SDKs (especially untrusted NPM/Composer printer wrappers). Prefer native PHP/browser APIs, official vendor protocols, source-owned UI components (`shadcn-vue`, `Vue Bits`), or minimal, well-audited packages.
- **UI interface and Developer Experience:** For the UI interface we will use Indonesia as the main language, however for the developer terms, either writting code, test, documentation, and etc, we will be written on English

---

### 2. Master Data API Integration & `web.php` BFF Architecture

- **All Calls Routed Through Laravel `web.php`:** Even though customer master data originates from the bank's private API, the Vue frontend must **never call the master data API directly**. Every data request is routed through Laravel's **`web.php`** endpoints (using session + CSRF protection) so Laravel acts as a Backend-for-Frontend (BFF) layer to:
    - Keep bank API credentials, base URLs, and network access strictly server-side.
    - Customize, transform, and filter master data payloads per role and workflow step (e.g., stripping customer PII before PIN verification, exposing balances only to Admin/Super Admin, and merging local state such as `customer_pins`).
    - Enforce standardized JSON formatting through the `ApiResponse` trait and OpenAPI contract.
- **Swappable Dummy / Live Master Data Provider:**
    - Live access to the bank's master data API is not yet available, though the target payload structure is already known.
    - Abstract master data access behind a dedicated Laravel interface/service (e.g., `MasterDataClientInterface`) with two implementations toggled via `.env`/config (e.g., `MASTER_DATA_DRIVER=mock|http`):
        1. **Mock / Dummy Implementation (Active for Initial Build):** Returns realistic dummy responses matching the exact known master data structure (including edge cases: valid CIF, multiple accounts, not-found CIF, deposit/withdrawal account types, and sample balances).
        2. **Live HTTP Implementation (Ready for Cutover):** Uses Laravel's HTTP client with configured timeouts, retries, and error mapping once bank API credentials are provisioned—requiring zero changes to controllers or Vue code.

---

### 3. Roles & Access Control (RBAC)

The system strictly separates permissions across **3 roles**:

1. **Lobby Device**
    - Dedicated kiosk/terminal user account (e.g., `lobby-main@bprad.com`) used at bank lobby stations.
    - Customers do **not** have their own web login accounts; instead, customers interact with the kiosk **through an already authenticated Lobby Device account**, identifying themselves via QR (encrypted CIF) + 6-digit PIN.
    - Restricted exclusively to the kiosk receipt workflow (`/receipt-generator` and its required `web.php` endpoints).
    - **Cannot self-logout**—has no normal logout capability or access to back-office routes.
    - **Data & Capacity Constraints:**
        - Lobby devices have their own dedicated `lobby_devices` table linked to the `users` table (tracking which user account maps to a specific physical lobby device, active session lock, and device IP).
        - The maximum number of allowed lobby devices is enforced via a **single-row `settings` table** (singleton configuration row). Creating or activating a lobby device must fail if the configured cap is reached.

2. **Admin**
    - Operational staff role with access to back-office tools.
    - Can generate single and bulk customer QR codes (preview & PDF download).
    - Can **view customer balances** (read-only, fetched via Laravel `web.php` from the master data service).
    - Can **reset customer PINs** (clearing the customer's active PIN/lockout so they revert to the `temp_pin` flow), but **cannot generate, manually set, or view customer PINs**.
    - Can monitor and **terminate active Lobby Device sessions** (both remotely from the admin panel and physically on a lobby device via the hidden Admin Exit Modal).
    - Can view transaction logs and operational activity logs within their scope.
    - Cannot create/edit/delete Admin accounts or alter system-wide settings.

3. **Super Admin**
    - Full system governance role inheriting all Admin capabilities (including read-only **customer balance viewing** and the same strict rule that **Super Admin cannot generate, manually set, or view customer PINs**).
    - Exclusive access to **Admin CRUD** (create, read, update, deactivate/delete Admin accounts) and Lobby Device account/device provisioning.
    - Exclusive ability to update the **single-row `settings` table** (including the maximum allowed Lobby Device limit).
    - Can **reset/change another system user's login password** (Admin / Lobby Device), which must **force that user to change their password immediately upon their next login** (enforced via backend middleware and frontend route guard so they cannot access any other page or endpoint until the password is updated).
    - Protected against accidentally deleting or demoting the last active Super Admin.

---

### 4. Core Functional Scope (Version 1)

#### Module 1: QR Code Generator (Encrypted CIF Redirect URL) — _Admin & Super Admin_

- Stateless generation flow (no dedicated QR batch/history tables; log generation and PDF download events in `activity_logs`).
- Validates **Customer CIF** through Laravel `web.php` against the master data service (mock or live) before encoding.
- **QR Payload Format & Security:**
    - Each QR code encodes a **redirect URL pointing to `/receipt-generator`** carrying an **encrypted CIF value** (e.g., `/receipt-generator?token=<encrypted_cif>` using authenticated server-side encryption such as AES-256-GCM / Laravel `Crypt`).
    - Never embed plaintext CIF or raw customer PII (name, phone, account balance, etc.) inside the QR payload.
    - Because the payload is a URL, if scanned outside an authenticated Lobby Device session (e.g., by a personal phone), the route must **reject access** and never expose customer data.
- **Two generation modes:**
    1. **Single Manual Input:** Enter one CIF -> validate against master data -> generate QR.
    2. **Bulk Upload (`.txt`):** Upload a comma-separated `.txt` file of CIFs -> validate file size/format, sanitize entries, deduplicate, and report valid vs. invalid/not-found CIFs.
- **Preview & Export:** Display generated QR code(s) in an authenticated preview view and allow downloading as a formatted PDF. Do not leave unauthenticated temporary PDFs or QR images in `public/`.

#### Module 2: Lobby Kiosk Controls & Receipt Generator (`/receipt-generator`) — _Lobby Device_

##### A. Lobby Device Session Lock, Full-Screen & Admin Exit

- **Strict Single-Session Lock:** Only **one active session** is permitted per Lobby Device account. If `lobby-main@bprad.com` is already logged in on one device, any subsequent login attempt using that same account from another device **must be rejected** (do not silently kick the active session). The account can only be used again after an Admin/Super Admin explicitly terminates the active session.
- **Mandatory Full-Screen Enforcement:**
    - Whenever an authenticated **Lobby Device** is on the `/receipt-generator` path, the app must enforce browser **full-screen mode** (`document.documentElement.requestFullscreen()`).
    - Listen to `fullscreenchange` events and display a blocking overlay/gate whenever the page is not in full-screen (e.g., on initial load before user gesture or after pressing `Esc`), preventing access to the scanner/form until full-screen is re-engaged.
- **No Self-Logout & Hidden Admin Exit Modal:**
    - Standard logout routes/buttons are disabled/rejected for Lobby Device accounts on their own.
    - Display a subtle **status indicator at the bottom-left corner** of the screen (e.g., connection/session status).
    - Clicking this bottom-left indicator **3 times** (within a short click window, e.g., 2 seconds) opens an **Admin Exit Modal** prompting for **Admin or Super Admin credentials** (verified server-side).
    - Upon successful Admin/Super Admin verification, the backend revokes the Lobby Device session, unlocks the single-session lock, logs the termination in the activity log (recording which Admin authorized the exit), exits full-screen, and returns the device to the login screen.

##### B. Customer QR Input, Auto-PIN Gate & Printing Flow

1. **QR Scan & URL Redirect Handling**
    - **Primary Input:** Device **camera QR scanner** (requires HTTPS / secure context on the LAN).
    - **Secondary / Development-Friendly Inputs:** Keep support for both a **hardware QR/barcode scanner** (keyboard-wedge input) and **manual URL input** (pasting or entering the QR redirect URL directly) to make development and testing easier (can be feature-flagged/hidden in production if needed).
    - **Auto-Open PIN Gate on Load:** When `/receipt-generator` loads with the encrypted CIF redirect URL—or after the camera, barcode scanner, or manual URL input submits that URL—the frontend extracts the encrypted CIF, validates the token via Laravel `web.php` (decrypting and confirming the CIF exists without leaking customer PII before PIN verification), and **immediately opens the PIN gate**.
    - **URL Hygiene:** Once the encrypted CIF token is captured in frontend state on page load, strip it from the browser address bar (`history.replaceState`) so it does not linger in browser history or re-trigger on refresh.
2. **PIN Authentication Gate**
    - Customer must verify a **6-digit numeric PIN** before accessing transaction options or viewing account details.
    - **First-Time / Temporary PIN Flow:** New or reset customers start with a `temp_pin`. After entering the valid `temp_pin`, immediately force a **Change PIN modal** requiring them to set a new 6-digit numeric PIN (with confirmation, rejecting reuse of `temp_pin`) before proceeding.
    - **PIN Security:** Hash both `pin` and `temp_pin` server-side (Argon2id/Bcrypt—never store or log plaintext PINs). Enforce rate limiting / temporary lockout after consecutive failed attempts.
3. **Transaction Form & Validation**
    - After passing the PIN gate, user chooses between **Deposit (_Slip Setoran_)** and **Withdrawal (_Slip Penarikan_)**, each with distinct required fields:
        - **Shared fields:** Transaction Date, Account Number (_Nomor Rekening_), Account Owner Name (_Nama Pemilik Rekening_), Initiator Phone Number, Account Type (_Jenis Rekening_), Amount, Amount in Words (_Terbilang_), Remarks (_Keterangan_), and a 3-column signature section (Applicant, Teller, Supervisor).
        - **Deposit-specific fields:** Source of Funds (_Sumber Dana_) and Deposit Amount (_Jumlah Setoran_).
        - **Withdrawal-specific fields:** Withdrawal Amount (_Jumlah Penarikan_).
    - Validate all fields server-side before allowing print execution.
4. **Receipt Printing (Extensible Architecture)**
    - Design printing behind a clean backend abstraction/driver interface (e.g., `ReceiptPrinterInterface`) so multiple printer types can be supported cleanly:
        - **Version 1 (Active Focus) — Thermal Printer:** Target hardware is **Epson TM-T82X** (80mm roll width, ~72mm printable width, target 75mm slip cut height, auto-cutter). Print directly from the Laravel backend using **raw ESC/POS byte streams over TCP Socket (Port 9100)** via native PHP (`stream_socket_client` / `fsockopen`) with connection timeouts and error handling—zero third-party printer SDKs.
        - **Version 2 (Deferred) — Dot Matrix Printer:** Architecture must be ready to plug in a raw-text Dot Matrix driver (ESC/POS or ESC/P, avoiding slow raster/PDF printing) once exact hardware specs are confirmed.
    - Keep printer connection configuration outside the core domain DB tables (via environment/config) and omit `receipt_print_logs`.
    - Prevent duplicate prints on double-submit (idempotency key / loading lock) and handle print failures gracefully.
5. **Transaction Logging & Customer Session Hygiene**
    - Write a **transaction log** record after printing succeeds (linked to the active Lobby Device and session, guarded by `idempotency_key`).
    - Immediately clear customer data (encrypted CIF token, account details, form inputs, PIN gate state) from frontend memory/state after printing completes or after an inactivity timeout—while keeping the underlying **Lobby Device** logged in and locked in full-screen for the next customer.

#### Module 3: Lobby Device Management & Session Control — _Admin & Super Admin_

- **Super Admin:** Configure the single-row `settings` table (`max_lobby_devices`, idle timeout, PIN lockout thresholds) and manage the `lobby_devices` table linked to `users`.
- **Admin & Super Admin:** View active Lobby Device sessions (device name, linked account, login IP, login time, last activity) and **remotely terminate** any active session—essential both for shift-end shutdown and recovering from a crashed/disconnected kiosk browser without leaving the account permanently locked.

#### Module 4: Customer Balance Lookup & PIN Reset — _Admin & Super Admin_

- **View Customer Balance (Read-Only):** Admin and Super Admin can look up and view a customer's account balance via Laravel `web.php` backed by the master data service (every balance view is recorded in the activity log).
- **Reset Customer PIN (No PIN Generation by Staff):**
    - Admin and Super Admin **cannot generate, manually input, or view** a customer's PIN.
    - Resetting a PIN only clears the customer's custom PIN and any active PIN lockout, returning the account to the bank/system `temp_pin` state so the customer is forced to set a new 6-digit PIN themselves on their next kiosk scan.

#### Module 5: Admin CRUD & Forced Password Change — _Super Admin_

- Full create, read, update, deactivate/delete management for Admin (and Lobby Device) user accounts.
- **System User Password Reset by Super Admin:**
    - Super Admin can change/set a temporary password for another system user (Admin / Lobby Device).
    - Doing so immediately flags the user account (`must_change_password = true`) and invalidates that user's existing active sessions.
    - On the user's next login, backend middleware and frontend router guards **block all other endpoints/pages** until the user sets a new personal password (rejecting reuse of the temporary password), then clears the flag.

---

### 5. Security, Network & Audit Logging Requirements

- **Zero Customer Data Leakage:**
    - Strict role-based middleware separating Lobby Device, Admin, and Super Admin endpoints on `web.php`.
    - Return only minimum customer fields needed per step—do **not** return customer PII on QR token validation before the 6-digit PIN is verified; keep customer balances restricted to authorized Admin/Super Admin lookups; never cache customer PII in browser `localStorage`/`sessionStorage`.
    - Strict CORS, CSRF/session security, and automatic customer-state wipe after print or idle timeout.
- **Comprehensive Activity Log:**
    - Log every critical action: logins, rejected duplicate lobby logins, logouts, remote and on-device (3-click modal) lobby session terminations (including the authorizing Admin ID), settings updates, QR single/bulk generation, PDF downloads, **customer balance views**, customer PIN verifications/failures/changes/resets, transaction validations, receipt prints, Admin CRUD, and Super Admin password resets + forced password changes.
    - Never record sensitive secrets (passwords, raw PINs, `temp_pin`, Admin exit modal passwords) in activity logs or Laravel error logs.
    - Capture **client device IP address** on login and logged actions via Laravel `$request->ip()` stored as `VARCHAR(45)` (with Laravel `trustProxies` and Nginx `X-Forwarded-For` / `X-Real-IP` properly configured for the local LAN environment).
- **Deployment & LAN Context:**
    - Runs on the bank's private local network (LAN) over **HTTPS** (required for browser camera QR scanning).
    - Printer communication happens server-to-printer over LAN TCP Port 9100, avoiding browser Mixed-Content issues, client-side Windows USB driver conflicts, and client certificate pop-ups.
