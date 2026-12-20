# BPR Agra Dhana QR — Use Case, Sequence, and Flowchart Diagrams

> Observed from the codebase: Laravel 13 + Inertia v3/Vue 3 BFF, Fortify closed auth with 3 roles (`super_admin`, `admin`, `lobby_device`), single/bulk QR generation, kiosk PIN gate, ESC/POS thermal printing, and append-only `activity_logs`/`transaction_logs` (`routes/web.php:45`, `routes/web.php:67`, `routes/web.php:76`). Diagrams are Mermaid — paste into any Markdown/GitHub/Mermaid renderer.

## 1. Use Case Diagram — Every Feature

```mermaid
flowchart LR
    SA(["Super Admin"])
    AD(["Admin"])
    LD(["Lobby Device Account (Kiosk Terminal)"])
    CU(["Customer (via Kiosk, No System Login)"])

    SA -.->|generalizes / inherits| AD

    subgraph SYS["BPR Agra Dhana QR — System Boundary"]
        subgraph AUTH["Authentication & Own Account"]
            UC01(["Login / Logout (closed auth, no public signup)"])
            UC02(["Force Change Password (must_change_password)"])
            UC03(["Edit Own Profile — name only, email immutable"])
            UC04(["Change Own Password (Security, confirm-password)"])
            UC05(["View Appearance Policy (read-only, light only)"])
        end
        subgraph STAFF["Back Office — Admin + Super Admin"]
            UC10(["View Dashboard (Beranda)"])
            UC11(["Generate Single QR for CIF + Preview"])
            UC12(["Download Single QR PDF Sheet (A4, QR only)"])
            UC13(["Bulk QR: Upload .txt, Validate CIFs, Show Valid/Missing"])
            UC14(["Download Bulk QR PDF Sheet"])
            UC15(["Lookup Customer by CIF (role projection)"])
            UC16(["Lookup Customer by Account Number (role projection)"])
            UC17(["View Customer PIN Status"])
            UC18(["Reset Customer PIN (forced temp = CIF)"])
            UC19(["Monitor Kiosk Sessions (IP, last activity)"])
            UC20(["Terminate Kiosk Session Remotely"])
        end
        subgraph SAONLY["Super Admin Only"]
            UC30(["Manage System Settings (single row)"])
            UC31(["Manage Users CRUD (Admin + Lobby Device accounts)"])
            UC32(["Reset User Password (revoke sessions, force change)"])
            UC33(["Manage Lobby Devices CRUD (+ printer_ip, max limit)"])
            UC34(["View Activity Logs (filterable)"])
            UC35(["View Transaction Logs (filterable)"])
            UC36(["View Diagnostics: Master API + Printer Health"])
            UC37(["Send Test Print to Thermal Printer"])
        end
        subgraph KIOSK["Lobby Kiosk — /receipt-generator"]
            UC40(["Kiosk Login (single active session per device)"])
            UC41(["Fullscreen Gate + 30s Heartbeat + Ended Overlay"])
            UC42(["Admin Exit Kiosk (hidden 3-click, staff credentials)"])
            UC43(["Resolve Public /q/{code} Redirect"])
            UC44(["QR Entry: Camera / Wedge / Manual Code or URL"])
            UC45(["Account-Number Entry (deposit-only, no PIN/balance)"])
            UC46(["Verify 6-Digit PIN (5 fails = 15 min lock)"])
            UC47(["Forced PIN Change on First Use"])
            UC48(["Select Transaction: Setor / Penarikan"])
            UC49(["Complete Slip Form (account, amount, phone, source, remarks)"])
            UC50(["Preview Slip (server token + idempotency key)"])
            UC51(["Print Slip — ESC/POS TCP 9100, Log Only After Accepted"])
            UC52(["Finish / Cancel / 120s Idle Reset (clear customer state)"])
        end
    end

    BANK(["Bank Master API (Mock/HTTP via BFF only)"])
    PRN(["Thermal Printer Epson TM-T82X (TCP 9100)"])

    AD --> UC01 & UC02 & UC03 & UC04 & UC05
    AD --> UC10 & UC11 & UC12 & UC13 & UC14 & UC15 & UC16 & UC17 & UC18 & UC19 & UC20
    AD --> UC42
    SA --> UC30 & UC31 & UC32 & UC33 & UC34 & UC35 & UC36 & UC37

    LD --> UC40 & UC41 & UC44 & UC45 & UC46 & UC48 & UC49 & UC50 & UC51 & UC52
    CU --> UC43 & UC44 & UC45 & UC46 & UC47 & UC48 & UC49 & UC50 & UC51 & UC52
    CU -.->|acts through| LD

    BANK -.->|lookup / projection / probe| UC15 & UC16 & UC46 & UC49 & UC50 & UC51 & UC36
    PRN -.->|ESC/POS payload| UC51 & UC37
```

**Completeness check:** Super Admin inherits every Admin case plus settings/users/lobby-devices/logs/diagnostics (route guards in `routes/settings.php:25` and `routes/web.php:125-196`). Customer never authenticates — they act through the already-logged-in lobby device session. Deliberately **absent** (closed auth): public registration, self-service password reset, email verification, passkeys, profile deletion.

## 2. Sequence Diagram — Printing Feature End-to-End

From admin login → QR generation → customer at kiosk → printed slip → `transaction_logs` backend record for audit.

```mermaid
sequenceDiagram
    actor Staff as Admin / Super Admin
    actor Customer
    actor Auditor as Super Admin (auditor)
    participant BO as Back Office Vue
    participant Kiosk as Kiosk Browser (lobby_device)
    participant BF as Laravel BFF + Services
    participant DB as MySQL DB
    participant Bank as Bank Master API
    participant Printer as Thermal Printer TCP 9100
    participant Cache as Cache Lock

    rect rgb(235, 245, 255)
    Note over Staff,DB: PHASE A — Staff login and single QR generation
    Staff->>BF: POST /login (Fortify)
    BF->>DB: activity auth.login / auth.login_failed
    BF-->>Staff: /dashboard (or /password/force-change if must_change)
    Staff->>BO: Open /qr-generator, type 6-digit CIF
    BO->>BF: POST /bff/qr-tokens {cif}
    BF->>DB: Find token_cifs by customer_cif
    alt Token already exists
        DB-->>BF: existing row
        BF-->>BO: 200 reuse — same code, payload, PNG (no new audit)
    else New CIF
        BF->>BF: Generate 12-char Crockford code, payload APP_URL/q/code, render PNG
        BF->>DB: TX: insert token_cifs + activity qr_token.created
        BF-->>BO: 201 code + qr_payload + PNG (payload has NO CIF/PII)
    end
    BO-->>Staff: QR preview "Siap diunduh"
    Staff->>BO: Click Unduh PDF
    BO->>BF: GET /bff/qr-tokens/{code}/pdf
    BF->>BF: Render DomPDF A4 QR-only sheet in memory
    BF->>DB: activity qr_token.pdf_downloaded (after render, before stream)
    BF-->>BO: PDF attachment streamed (nothing written to disk)
    BO-->>Staff: Save/print paper sheet, hand to customer
    Note over Staff,BO: Bulk variant reuses same minting: upload .txt, validate each CIF, batch PDF
    end

    rect rgb(255, 248, 235)
    Note over Staff,DB: PHASE B — Kiosk device preparation (prerequisite + login)
    Staff->>BF: (Super Admin, beforehand) Create lobby device + account in /settings/lobby-devices
    Customer->>Kiosk: Open kiosk browser, login as lobby_device (once)
    Kiosk->>BF: POST /login (lobby_device)
    BF->>DB: Start single session — device active + no open session, else rejected
    BF-->>Kiosk: Redirect /receipt-generator
    Kiosk->>Kiosk: Fullscreen gate (interaction blocked until fullscreen)
    loop Every 30 seconds
        Kiosk->>BF: POST /bff/lobby-device/heartbeat
        BF->>DB: touch last_seen_at / last_activity_at (does NOT extend customer idle)
    end
    end

    rect rgb(235, 255, 245)
    Note over Customer,Bank: PHASE C — Customer entry and PIN gate
    Customer->>Kiosk: Scan printed QR (camera/wedge/manual) OR type account number
    alt QR path (only path to PIN + balances)
        Kiosk->>BF: POST /bff/kiosk/entry {qr, value}
        BF->>DB: Resolve token_cifs.code to CIF
        BF->>Bank: Lookup CIF (pre-PIN projection: masked name + count only)
        Bank-->>BF: Customer + accounts
        BF->>DB: firstOrCreate customer_pins (temp PIN = CIF hash, first time), session=identified_pin, activity kiosk.entry_accepted
        BF-->>Kiosk: step=pin, masked_name, account_count (no CIF/balance)
        Kiosk-->>Customer: PIN pad shown
        Customer->>Kiosk: Enter 6-digit PIN
        Kiosk->>BF: POST /bff/kiosk/pin (10/min/IP limiter)
        BF->>DB: Row-lock verify hash, lockout and attempt counters
        alt Correct permanent PIN
            BF->>Bank: Verified kiosk projection (accounts + balances)
            BF->>DB: activity pin_verified + master_data.balance_viewed
            BF-->>Kiosk: verified customer projection
        else Correct temp PIN (first use)
            BF-->>Kiosk: step=pin_change
            Customer->>Kiosk: Set new PIN + confirmation
            Kiosk->>BF: POST /bff/kiosk/pin/change (rejects obvious/reused PINs)
            BF->>DB: Set pin_hash, clear temp, activity pin_changed
            BF-->>Kiosk: verified projection
        else Wrong PIN / locked
            BF-->>Kiosk: 422 remaining attempts; 5th = 423 locked 15 minutes
        end
    else Typed account path (deposit-only shortcut)
        Kiosk->>BF: POST /bff/kiosk/entry {account_number, value}
        BF->>Bank: Lookup by account, strict matched account, deposit_only projection
        BF-->>Kiosk: step=deposit_only, matched account, allowed=[deposit] (no PIN, no balance)
    end
    end

    rect rgb(255, 240, 245)
    Note over Customer,Printer: PHASE D — Slip preview, thermal print, transaction log (core printing flow)
    Customer->>Kiosk: Choose Setor / Penarikan (typed account: Setor only)
    Kiosk->>BF: POST /bff/kiosk/transaction
    BF->>DB: session transaction_type + activity kiosk.transaction_selected
    BF-->>Kiosk: step=transaction_form
    Customer->>Kiosk: Pick account, amount, phone (required), Tunai/Non-Tunai, remarks
    Kiosk->>BF: POST /bff/kiosk/slips/preview
    BF->>Bank: Recheck account belongs to CIF/matched session, owner + type, withdrawal within balance
    BF->>BF: Server terbilang, HMAC preview_token, UUID idempotency_key (120s expiry)
    Note over BF,Kiosk: Preview writes NO transaction_log and contacts NO printer
    BF-->>Kiosk: slip_review fields + preview_token + idempotency_key (no CIF, no recheck balance)
    Kiosk-->>Customer: Review screen (Indonesian)
    Customer->>Kiosk: Confirm Cetak (print)
    Kiosk->>BF: POST /bff/kiosk/slips/print {preview_token, idempotency_key, fields}
    BF->>BF: Verify token signature, hashes, Jakarta date, session binding
    BF->>Bank: Refetch account/owner/type, recheck withdrawal balance
    BF->>Cache: Lock kiosk-slip-print:{idempotency_key} for 300s
    alt Token/account/balance mismatch or lock busy
        BF-->>Kiosk: 409 conflict — new preview required, NO print, NO transaction row
    else Revalidated, lock acquired
        BF->>BF: Resolve printer IP (device override else KIOSK_PRINTER_IP), build ESC/POS slip 80mm
        BF->>Printer: TCP 9100 — send complete payload + cut, close
        alt Printer accepted complete payload
            Printer-->>BF: All bytes accepted by socket (not proof paper physically exited)
            BF->>DB: TX: insert transaction_logs (unique idempotency_key) + activity slip_print_started + slip_print_accepted
            DB-->>BF: Committed transaction_log_id
            BF->>BF: Laravel session stage=slip_printed only (no slip fields stored)
            BF-->>Kiosk: step=slip_printed, printer_status=write_accepted, transaction_log_id
            Kiosk-->>Customer: Success — slip sent to printer
        else Connection / write failure / timeout / partial
            Printer-->>BF: Failed or uncertain (paper may already have printed)
            BF->>DB: activity kiosk.slip_print_failed (minimal code, NO transaction target, NO transaction_logs row)
            BF-->>Kiosk: 502/503/504 warning — retry needs NEW preview, duplicate paper possible
        end
    end
    Customer->>Kiosk: Tap Selesai (or Batal / 120s idle timeout)
    Kiosk->>BF: POST /bff/kiosk/reset
    BF->>DB: Clear kiosk.customer session state only
    BF-->>Kiosk: step=idle (lobby device stays logged in, heartbeat continues)
    end

    rect rgb(240, 240, 240)
    Note over Auditor,DB: PHASE E — Backend audit review
    Auditor->>BO: Open /logs (Super Admin only)
    BO->>BF: GET /bff/transaction-logs + /bff/activity-logs (date/actor/action/CIF/device filters)
    BF->>DB: Query append-only transaction_logs + activity_logs
    DB-->>BF: Rows
    BF-->>BO: Transaksi + Aktivitas tabs
    BO-->>Auditor: Transaction row = owner, CIF, account, type, amount, phone, source, remarks, device, session, date; Activity rows carry only ids/outcome (no slip PII in metadata)
    end
```

**Key sequencing rules visible in code:** QR minting does no master-data lookup (`app/Services/Qr/QrTokenService.php:29`), so it works even if the bank API is down. The printer is contacted only at print time, and the `transaction_logs` insert happens strictly **after** the socket accepts the full payload (`app/Services/Kiosk/SlipPrintService.php:196`, `app/Services/Kiosk/SlipPrintService.php:218`) — a failed print never creates a transaction row, and a repeated idempotency key returns the prior result instead of printing twice.

## 3. Flowchart — Printing Feature

```mermaid
flowchart TD
    subgraph P1["PHASE 1 — Admin Login + QR Generation"]
        A1["Start: POST /login (Fortify, closed auth)"] --> A2{"Account active<br/>+ role valid?"}
        A2 -->|"No"| A3["Reject: auth.login_failed audit<br/>or session revoked (302 / 401)"]
        A2 -->|"Yes"| A4{"must_change_password?"}
        A4 -->|"Yes"| A5["Force /password/force-change only"] --> A6["Set new password, audit, redirect by role"]
        A4 -->|"No"| A7{"Role?"}
        A7 -->|"super_admin / admin"| A8["Redirect /dashboard"]
        A7 -->|"lobby_device"| A9["Redirect /receipt-generator"]
        A8 --> B1["Open QR Generator, enter 6-digit CIF"]
        B1 --> B2{"Valid CIF<br/>(exactly 6 digits)?"}
        B2 -->|"No"| B3["422 field error, stay on page"]
        B3 --> B1
        B2 -->|"Yes"| B4{"Token already exists<br/>for this CIF?"}
        B4 -->|"Yes (200)"| B6["Reuse same code + payload + PNG<br/>No new audit row"]
        B4 -->|"No (201)"| B5["Mint 12-char Crockford code<br/>Payload = APP_URL/q/code (no PII)<br/>DB TX: token_cifs + qr_token.created audit"]
        B5 --> B6
        B6 --> B7["Preview QR (Siap diunduh)"]
        B7 --> B8["Download PDF: render DomPDF A4 in memory<br/>Audit qr_token.pdf_downloaded, then stream"]
        B8 --> B9["Staff prints paper sheet, hands to customer"]
    end

    subgraph P2["PHASE 2 — Kiosk Entry + PIN Gate"]
        C0["Prerequisite: Super Admin provisioned lobby device<br/>+ lobby_device account (optional printer_ip)"] --> C1["Lobby device login on kiosk browser"]
        C1 --> C2{"Device active +<br/>no open session?"}
        C2 -->|"No"| C3["Rejected: device_locked / inactive<br/>Staff must terminate old session"]
        C2 -->|"Yes"| C4["Create lobby_device_session<br/>Fullscreen gate ON"]
        C4 -.-> C4H["Heartbeat every 30s (touch only,<br/>does NOT extend 120s customer idle)"]
        C4H -.-> C4
        C4 --> D1{"Entry mode?"}
        D1 -->|"QR scan / manual code"| D2["Parse 12-char code, resolve token_cifs to CIF"]
        D2 --> D3{"Bank lookup: CIF matches<br/>+ has accounts?"}
        D3 -->|"No"| D4["Generic 404, no session, no PII<br/>Back to entry screen"]
        D4 --> D1
        D3 -->|"Yes"| D5["Provision customer_pins if first time<br/>(temp PIN = CIF, hashed, must change)<br/>Session: identified_pin, masked name only"]
        D5 --> D6{"PIN locked_until<br/>in future?"}
        D6 -->|"Yes"| D7["423 locked — wait 15 min<br/>or staff resets PIN in back office"]
        D6 -->|"No"| D8["Verify PIN (row lock, 10/min/IP)"]
        D8 --> D9{"Result?"}
        D9 -->|"Wrong, attempts left"| D10["422 wrong PIN + remaining attempts<br/>Audit pin_failed"] --> D6
        D9 -->|"Wrong, 5th attempt"| D11["423 locked 15 minutes<br/>Audit pin_failed + pin_locked"] --> D7
        D9 -->|"Temp PIN correct"| D12["Forced PIN change<br/>(reject obvious/reused/mismatch)"] --> D14
        D9 -->|"Permanent PIN correct"| D14["Verified projection from bank:<br/>accounts + balances (after PIN only)"]
        D1 -->|"Typed account number"| E1["Strict matched-account lookup<br/>deposit_only projection<br/>No PIN, no balance, no withdrawal"]
        E1 --> E2["Session: identified_deposit<br/>Go straight to deposit form"]
        D14 --> E3{"Choose transaction"}
        E2 --> E3
        E3 -->|"QR: Setor / Penarikan"| E4["Session transaction_type saved<br/>Audit transaction_selected"]
        E3 -->|"Typed + Penarikan"| E4X["409 conflict — deposit only"]
        E4X --> E3
    end

    subgraph P3["PHASE 3 — Slip Preview, Thermal Print, Transaction Log + Audit"]
        F1["Slip form: account dropdown (QR) or matched chip (typed)<br/>Amount whole rupiah + live terbilang, phone required<br/>Deposit source Tunai/Non-Tunai, remarks optional"] --> F2["POST /bff/kiosk/slips/preview"]
        F2 --> F3{"Server recheck: account belongs to CIF,<br/>owner/type fresh, withdrawal ≤ balance?"}
        F3 -->|"No: 404/409/422/502"| F1
        F3 -->|"Yes"| F4["Issue HMAC preview_token + UUID idempotency_key<br/>Server terbilang + Jakarta date<br/>NO transaction log, NO printer yet"]
        F4 --> F5["Customer reviews slip on screen"] --> F6["Confirm print: POST /bff/kiosk/slips/print"]
        F6 --> F7{"Token signature + field hashes<br/>+ date + session still match?<br/>Account/balance refetched OK?"}
        F7 -->|"No"| F8["409 preview conflict<br/>New preview required, no print, no log"] --> F1
        F7 -->|"Yes"| F9{"Stage already slip_printed<br/>with same idempotency_key?"}
        F9 -->|"Yes"| F15["Return prior result<br/>Never send second print"]
        F9 -->|"No"| F10{"Cache lock acquired<br/>for idempotency_key (300s)?"}
        F10 -->|"Busy / cache error"| F8
        F10 -->|"Acquired"| F11{"Printer configured?<br/>device printer_ip else KIOSK_PRINTER_IP"}
        F11 -->|"No"| F12A["503 not configured<br/>Audit slip_print_failed, NO transaction row"] --> F1
        F11 -->|"Yes"| F12["Render ESC/POS 80mm slip<br/>Logo, fields, terbilang, signature table<br/>Send TCP 9100 to Epson TM-T82X"]
        F12 --> F13{"Complete payload<br/>accepted by socket?"}
        F13 -->|"No: connect/write/timeout"| F13A["502/504 uncertain warning<br/>Audit slip_print_failed only, NO transaction row<br/>Retry = NEW preview (duplicate paper possible)"] --> F1
        F13 -->|"Yes"| F14["DB TX: insert transaction_logs<br/>(unique idempotency_key, owner/CIF/account/<br/>type/amount/phone/source/remarks/device/session/date)<br/>+ activity slip_print_started + slip_print_accepted"]
        F14 --> F14D{"DB result?"}
        F14D -->|"Unique key exists"| F15
        F14D -->|"DB fails after print"| F14E["500 — paper already out<br/>Warn customer, check printer/log before retry"]
        F14D -->|"Committed"| F15["Session stage = slip_printed (fields NOT stored)<br/>Success screen: slip sent to printer"]
        F15 --> F16{"Customer finishes?"}
        F16 -->|"Selesai / Batal / 120s idle"| F17["POST /bff/kiosk/reset<br/>Clear kiosk.customer state only<br/>Lobby device session STAYS logged in"] --> D1
        F16 -->|"Idle 120s at any step"| F17
        F17 --> G1["Super Admin opens /logs<br/>Filter transaction_logs + activity_logs<br/>(date, actor, action, CIF, device)"]
        G1 --> G2["Audit complete: transaction row proves<br/>accepted slip; activity rows prove<br/>started/accepted/failed with minimal metadata"]
    end

    B9 --> C1
    E4 --> F1
    E2 --> F1
    G2 --> Z(["End"])
    F14E --> F1
```

**How to read the failure paths:** Preview failures loop back to the form with state intact. Print failures (printer down, timeout, token mismatch) create **no** `transaction_logs` row — only a minimal `kiosk.slip_print_failed` activity row — and any deliberate retry demands a fresh preview + new idempotency key with an explicit duplicate-paper warning, because a partial socket write may already have produced paper. Successful prints are append-only (`app/Models/TransactionLog.php:57` blocks update/delete), the customer session retains only the `slip_printed` stage marker (no slip fields), and `Selesai`/idle-reset wipes customer state while the lobby device heartbeat keeps the terminal logged in for the next customer.
