# Rationale: Printer and Master API Health Diagnostics

## Context

Two external dependencies decide whether this application works at opening time, and neither has a status surface today. The bank master API sits behind `MasterDataClientInterface` (Spec 0004), bound at boot to a deterministic mock client or to the live http client from `bpr.master_data` config. The only existing ping, `GET /bff/contract-ping`, answers local facts (status, timezone, request id) and probes nothing upstream, so when lookups fail at the counter nobody can tell from the UI whether the driver is still mock, the base URL was never set, DNS or TLS is broken, or the bank server is down. The thermal printer path (Spec 0011) resolves each lobby device `printer_ip` through `PrinterAddressResolver` with a global config fallback, connects over TCP port `9100` with a `5` second timeout inside the Mike42 adapter, and only reveals itself when a customer slip fails to print. A printer fault is therefore discovered by the first customer in the queue.

The forces here are operational and security shaped. This is a private LAN deployment with a single Super Admin account (Spec 0015 makes exactly one possible), a handful of lobby devices (`max_lobby_devices` defaults to `1` and is editable up to `100`), and an existing closed role model (Spec 0005) under which diagnostics detail such as driver mode, internal hostnames and printer IPs belongs with the top role. Scale is tiny and interactive: checks are occasional staff acts, not monitoring traffic, so synchronous probes with short timeouts fit and no background job, cache or polling loop earns its complexity. The scope row already fixes the audience tension to resolve (its first sentence names Admin and Super Admin, its last sentence confines the feature to Super Admin) and the two capabilities to deliver (master driver mode plus connectivity, printer reachability plus a safe test print).
Mock mode is the default configuration, which forces an honesty question: a health page that reports `Terhubung` in mock mode would be reporting on a server that does not exist.

## Options considered

### Option 1: Top level Diagnostik page over one scoped status endpoint plus a test print endpoint

A Super Admin only `/diagnostics` page (sidebar entry hidden for other roles) with summary cards, a Layanan bank card, a Printer termal card with a device picker, and a Pemeriksaan terbaru list. `GET /bff/diagnostics` takes a `probe` scope (`all` on load, `master` or `printer` from the buttons and the picker) and returns fresh probe results with no caching; `POST /bff/diagnostics/test-print` sends the marked test slip to the selected device printer IP only. The master probe is a new method on the existing client interface: no network call in mock mode, one token free `GET` to the base URL root in http mode. Deliberate checks and test prints write diagnostics rows to `activity_logs`, which also feed the recent checks list.

**Pros**:

- One status shape serves load, both recheck buttons and picker changes, so the composable stays small and the unprobed section simply keeps its last values.
- Probing only the selected printer bounds page load latency regardless of device count, where probing every printer would scale linearly with `max_lobby_devices`.
- History in `activity_logs` reuses the append only trail and the log viewers from Spec 0016, with no new table, retention rule or query surface.
- Addressing test prints by device IP only removes the surprise of paper coming out of the global fallback printer when a picker choice was meant.

**Cons**:

- Load probes block on the slowest dead target (up to about `5` seconds combined), so first paint waits on skeletons when the bank server or printer is down, exactly when staff need answers.
- A single status endpoint means a slow master probe delays the printer section in the same response on full loads; scoped buttons mitigate this after first paint only.
- Probe timeout constants in code need a deploy to tune, where config keys would allow env adjustment.

### Option 2: Separate endpoint per area, including page props probing

Independent master status, printer status and recent checks endpoints (or probes run during the Inertia render and passed as props), each loading and failing separately.

**Pros**:

- Each card can fail, retry and refresh entirely on its own schedule.
- Props probing removes one client fetch on first load.

**Cons**:

- Four routes and four schemas (or probes embedded in the page controller) triple the contract surface for two numbers and a list, against the grain of the Spec 0014 single list response pattern.
- Page props probing holds the whole page render hostage to the slowest dead target before anything paints, and recheck buttons still need BFF endpoints, so the split saves nothing.
- Picker changes would need cross endpoint coordination that the single scoped response handles by construction.

### Option 3: Probe and test print every lobby device printer

A card or table row per lobby device, each probed on load and each with its own test print.

**Pros**:

- Matches the per device `printer_ip` reality of Spec 0011 with nothing hidden behind a picker.
- A dead printer for a rarely selected device still surfaces at page open.

**Cons**:

- Load latency grows with device count at up to `2` seconds per dead printer, unbounded up to the `100` device settings cap, for a page staff open to catch the printer they are about to use.
- The staff job (is the thing in front of the customer about to work) is per device and momentary, so the picker answers it directly; the all devices view mostly displays printers nobody asked about.

### Option 4: Open the page to Admin alongside Super Admin

Both staff roles can view status and run checks and test prints, following the scope row first sentence.

**Pros**:

- Counter staff with Admin accounts can self check a printer without hunting the single Super Admin account.

**Cons**:

- Driver internals, internal hostnames and printer IPs become visible to a second role, and test printing, a physical side effect on lobby hardware, becomes available to every Admin login.
- The scope row last sentence confines the feature to Super Admin, and the balance lookup precedent (Spec 0013) already grades this class of operational detail to the top role.

## Rationale

Option 1 resolves both opening time questions with the smallest surface that stays honest. The master probe joins the existing client interface instead of growing a parallel HTTP path, because only the http client holds the validated config (base URL rules, TLS toggle, production HTTPS forcing) and only the mock client can truthfully answer `simulation` with zero network calls; a diagnostics service replicating config reads outside the client would drift from the lookup path it claims to describe. A single token free `GET` to the base URL root proves the bank process and port answer without inventing a test CIF, without moving customer data, and without writing lookup audit rows through `MasterDataLookupService`; any HTTP status therefore counts as reachable, with the code recorded so a `500` is visible rather than hidden. Mock mode reports `simulation` with dash latency: the engineer declined the simulated success reading from the earlier mock image, and a health page that fabricates reachability in the default configuration would mislead exactly at cutover review time, when the mode card must make mock versus live unmissable.

The picker plus single printer card, rather than an all devices table, bounds every fetch to one printer probe and one master probe, so load cost stays constant while `max_lobby_devices` grows. Test prints address the device IP only, deliberately diverging from production slip printing: the fallback resolver exists so a misconfigured device still prints customer slips, but a diagnostic act must prove the selected device path itself, and paper appearing on an unselected printer would be a confusing and untrustworthy result. Trusting the existing `ReceiptPrinterInterface` and slip renderer for the test document keeps one render path to maintain, and the fixed test fields (zero amount, dash identifiers, `Slip uji diagnostik` remark with device code and WIB timestamp) make stray test paper identifiable on sight while the no transaction log rule keeps the financial trail pure.

History records deliberate acts only. Load probes paint live state fast and stay out of `activity_logs`, mirroring the stance settled for the log viewers in Spec 0016 where browsing writes nothing beyond the audited page open; here even the page open is unaudited because the page itself is the audit tool. Explicit rechecks, picker changes and test prints write one diagnostics row each, and Pemeriksaan terbaru reads the latest five back through the same table admins already browse. Scope items settled at write time: `host_display` carries scheme plus host plus optional port only, never the base URL path (runner up was the full configured URL, rejected because internal routing detail adds nothing to a reachability answer); `driver_label` shows the bound client class basename because support conversations about mock versus live are otherwise ambiguous in screenshots (runner up was hiding it behind the mode label); the status endpoint tolerates unknown or inactive device ids by falling back to the default selection while the test print endpoint refuses them with `422`, on the principle that reads degrade gracefully but physical acts stay strict (runner up was uniform `422`); probe timeouts are service constants (`2` second master connect, `3` second master total, `2` second printer connect) separate from lookup timeouts (runner up was new `bpr` config keys, rejected as tunables nobody needs before first measurement); and sidebar presence follows Spec 0016, hidden for non Super Admin roles with route enforcement behind it.
