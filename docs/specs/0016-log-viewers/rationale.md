# Rationale: Activity and Transaction Log Viewers

## Context

Specs 0009 through 0015 record a rich operational trail: every kiosk login and PIN attempt, every printed slip, every balance view, QR mint, settings change, device session and staff account mutation lands in `activity_logs` or `transaction_logs`, both append only tables from Spec 0002. Nothing in the back office can read them back today. The only way to answer "who reset this PIN" or "which device printed this slip" is a raw database query, which in practice means incidents wait on whoever holds database access.

The forces shaping this feature are the ones that govern the rest of the system. Auth is closed and role isolated (Spec 0005): staff roles are `super_admin`, `admin` and `lobby_device`, and customer data exposure is graded by role everywhere else, most sharply in the balance lookup (Spec 0013), where Super Admin sees account details and Admin sees only the CIF and name. Transaction rows are customer PII and financial records by construction: CIF, account number, owner name, initiator phone, amount and remarks, written once at print time by the slip service. Activity rows are safer but not clean: their `target_id` carries CIFs for customer actions and their `description` strings embed CIFs and staff emails, although no current writer stores a PIN, password or credential value in metadata. Scale is small and fixed: one bank lobby on a private LAN, a nine hour staff day, `15` rows per page everywhere else, and an existing BFF plus OpenAPI pattern (Specs 0003 and 0014) that every JSON list already follows. The scope row for this feature (row 16) already fixes the audience (Super Admin only) and the invariants (Indonesian tables, zero secrets ever shown) before the design began.

## Options considered

### Option 1: One Super Admin only page with two tabs over two BFF list endpoints

One `/logs` page with Aktivitas and Transaksi tabs, backed by `GET /bff/activity-logs` and `GET /bff/transaction-logs` with server side filters, fixed `15` per page pagination, a newest/oldest sort toggle, expandable rows, filter options returned in each list response meta, one index migration, and a page open audit row.

**Pros**:

- Matches the scope intent and the Spec 0014 session history pattern (BFF list, envelope meta pagination, composable held state), so the build reuses shapes the team already operates.
- Two endpoints keep two very different row shapes honest; each contract names exactly the filters its table supports.
- One sidebar entry with two tabs keeps back office navigation short and shares the date, device, email and IP filter chrome across both log types.
- Returning `filter_options` in the list meta guarantees the dropdowns include soft deleted actors and devices, which history rows still reference.

**Cons**:

- The page open audit row lands in the Aktivitas tab people are reading, adding a small amount of self referential noise.
- Two endpoints and two composables mean two of everything to keep in sync when a shared filter changes.

### Option 2: Two separate pages with separate sidebar entries

Standalone `/logs/activity` and `/logs/transactions` pages, each with its own navigation entry and filter set.

**Pros**:

- Each page is simpler to reason about in isolation and deep links can point at one log type.
- Filter divergence between the tabs needs no shared chrome decisions.

**Cons**:

- Two sidebar entries for one job crowds the back office navigation and splits the date, device, email and IP filters that staff apply to both tables during one hunt.
- More routes, more page scaffolding, and two places to keep the Indonesian empty and error states consistent.

### Option 3: One merged timeline endpoint and feed

A single endpoint returning activity and transaction rows interleaved in one time ordered feed, with a type switch in the filters.

**Pros**:

- One contract to build and one list to paginate.
- A single chronological story of a device or a CIF across both tables.

**Cons**:

- The row shapes share almost nothing beyond time and device, so the contract becomes a union with most fields null per row, and the filter semantics (actor and action groups versus type and search) fight inside one parameter set.
- Reconciling a slip dispute needs transaction fields front and centre; a merged feed buries them between activity noise.

### Option 4 considered inside Option 1: Admin access with masked fields

Open the same tables to `admin` with phone and account number masked per field, keeping full values for Super Admin.

**Pros**:

- Admin staff could self serve simple lookups without escalating to Super Admin.

**Cons**:

- Masking rules would differ per column and per role, doubling the projection and test surface for a two role back office, and it contradicts the scope row, which confines both viewers to Super Admin because the rows are customer financial records.

## Rationale

Option 1 resolves the core problem with the least new machinery. The tables, writers, factories and append only guards already exist (Specs 0002, 0009 to 0015); what is missing is purely a read path, and the cheapest correct read path is the one the project already runs for session history: a Super Admin gated BFF list in the shared envelope through `apiRequest()` and Wayfinder types, with state in composables and Indonesian UI to `design.md`. Two endpoints beat the merged feed because the value sourcing tables show almost no shared produced values; forcing one parameter set over both would hide, not solve, that divergence. One page with two tabs beats two pages because the scope filters (date, lobby device, device email, IP) are identical on both tables and staff hunts move between them within minutes.

Access settles at Super Admin only, per the scope row and the Spec 0013 precedent that balances, the closest analogue to transaction amounts, are Super Admin only. Option 4 (Admin with masking) was offered in the conversation and declined. On display, the engineer chose full values including phone number over my recommendation to mask the phone while showing CIF and account in full. The spec honours that choice: the audience is a single trusted role on a private LAN, and the operational need (settling a slip dispute by phone) was judged to outweigh shoulder surfing risk. The tradeoff is recorded in Consequences and the Follow up keeps masking one policy change away, since the role gate already confines exposure.

Three supporting calls were settled at write time. First, dropdown data rides in each list response `meta.filter_options`, resolved `withTrashed()`, rather than reusing the user and lobby device list endpoints: those lists exclude soft deleted rows by design, and an audit viewer must keep filtering by the very actors and devices that history rows still reference (the alternative, reusing the existing endpoints, was the runner up and loses on that deleted row case; the cost is a small payload on a deployment with handfuls of accounts and devices). Second, opening the page writes one `log_viewer.page_viewed` row fail closed, following the balance lookup precedent that sensitive customer data views are themselves audited (Spec 0013), while filter and fetch traffic writes nothing, which keeps the table readable; logging every fetch was the runner up and loses on noise. Third, metadata protection is a server side denylist strip on key names containing `pin`, `password`, `secret`, `token` or `credential`, applied recursively at serialization and locked by poison row tests: an allowlist of known safe keys was the runner up and loses because writers keep adding keys (every spec since 0009 has), so an allowlist would silently demote new metadata to invisibility or force a code change per writer, whereas the denylist plus tests fails loudly when a poison key appears. Date filtering runs on `created_at` for activity rows and on `transaction_date` for transaction rows, since those are the business timestamps staff reconcile against, while sorting runs on `created_at` for both, and `idempotency_key` plus the lobby session `session_id` stay out of every payload because reconciliation needs the printed fields, not internal join keys.
