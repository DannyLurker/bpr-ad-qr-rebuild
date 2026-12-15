# Rationale: Bulk QR Upload and Batch PDF Export

## Context

> ⚠️ Premise note: Validating only the 6 digit CIF format without calling the bank master data service means a typo inside the `.txt` file (such as `001285` instead of `001284`) mints a valid looking QR token that only fails when the customer scans it at the lobby kiosk. The alternative, calling `MasterDataClientInterface` up to `200` times inside one HTTP request, would fail whenever the bank LAN API is slow or unreachable and contradicts the offline printing guarantee already accepted in spec `0007`. This spec intentionally preserves offline availability and recommends an explicit future toggle if staff later need live bank checking.

Bank staff regularly onboard or reissue lobby QR sheets for groups of customers at once. Typing CIFs one by one in the single QR screen (`0007`) and printing one A4 sheet per customer wastes paper and staff time when preparing dozens of cards ahead of busy lobby hours.

Two forces govern the design. First, the deployment runs on a private bank LAN without a background queue worker (`compose.yaml`), so upload parsing and PDF generation must finish cleanly inside one synchronous HTTP request without timing out or leaking temporary files onto disk. Second, customer identifiers are sensitive if printed on lobby paper, while staff still need to see exact `6` digit CIFs on their back office screen to fix typos in their source `.txt` file before exporting.

Both `docs/scope/scope.md` and `public/images/Bulk QR Upload.png` describe this workflow, with two differences settled during discovery: the `.txt` parser follows the UI instruction (`satu CIF per baris`, strict newline splitting) rather than comma separation, and validation verifies the `6` digit format locally rather than calling the bank master service.

## Options considered

### Batch persistence: stateless validation and POST export (chosen)

Keep validation completely free of `token_cifs` writes and server cache state, return the deduplicated `valid_cifs` list to the browser, prefetch existing `TokenCif` rows during `POST /bff/qr-tokens/bulk/pdf`, and mint only missing CIFs via independent short `QrTokenService::generate()` calls outside any outer transaction (after verifying `APP_URL` and logo readability).

**Pros**:

- Zero new database tables, zero cache expiration failures, and zero orphaned `token_cifs` rows if staff upload a file just to test or fix errors.
- Avoids MySQL 8.4 `REPEATABLE READ` stale snapshot failures under concurrent bulk exports and works identically across multi instance PHP FPM workers with no shared file storage.

**Cons**:

- The browser holds the validated `valid_cifs` array in memory until download, so refreshing the page requires reuploading the `.txt` file.
- Revalidates `cifs` on the download request (`max:200`, `distinct`, `/^\d{6}$/`) to keep the endpoint safe against direct API callers.

### Batch persistence: cache backed batch ID

Store the parsed CIF array in Laravel cache under a short lived UUID on validate and stream the PDF from a `GET` endpoint.

**Pros**:

- Download uses a plain `GET` request rather than posting a JSON list.

**Cons**:

- Adds cache TTL failure modes if staff pause between uploading and printing, while saving only ~1.8 KB of JSON payload.

### Batch persistence: database `qr_batches` and async queue worker

Persist uploaded batches to new MySQL tables and render large PDFs asynchronously in a queue worker.

**Pros**:

- Scales beyond `200` CIFs per file and keeps historical upload manifests.

**Cons**:

- Requires new migrations, a queue worker container, and file cleanup jobs for temporary PDFs, which adds operational weight absent any need for `> 200` cards per print run.

### Grid density on A4 portrait: 3 by 4 grid of 5 by 5 cm QRs (chosen)

Render `12` QR cards per A4 page (`3` columns by `4` rows) inside `@page { size: A4 portrait; margin: 18mm 15mm 16mm 15mm; }`, using a `174` mm wide HTML `<table>` (`54` mm cells holding `50` by `50` mm QRs with `2` mm dashed cut guide padding, separated by `6` mm horizontal and vertical spacer cells for `10` mm / `1` cm spacing between QR images) plus fixed monochrome bank header and footer inside the page margins.

**Pros**:

- Fits `200` QR codes onto `17` A4 pages instead of `200` single card pages, matching the staff cut size (`5` by `5` cm with `1` cm spacing) cleanly inside `180` mm printable width (`174` mm table) and `263` mm printable height (`234` mm table, leaving `29` mm buffer).

**Cons**:

- Slightly smaller QR physical size (`50` mm) than single QR sheets (`60` mm), so physical scan distance testing at the kiosk is listed as a post build follow up.

## Rationale

Reusing `token_cifs` and `QrTokenService` without adding queue infrastructure or cache state aligns with the project's simple LAN Docker topology (`0001`), preserves offline printing parity with single QR (`0007`), and guarantees that bad uploads leave zero database clutter. Bounding each batch to `5` MB and `200` unique valid CIFs keeps synchronous `endroid/qr-code` PNG generation and DomPDF `3` by `4` grid layout comfortably inside PHP memory and Nginx request timeouts, while enforcing strict `ceil(N / 12)` page count checks prevents partial page overflow bugs. Recording `qr_token.bulk_validated`, per new CIF `qr_token.created`, and `qr_token.bulk_pdf_downloaded` inside `activity_logs` satisfies banking traceability without exposing token codes or customer lists in audit metadata.
