# Rationale: Single QR Generator and PDF Sheet

## Context

> ⚠️ Premise note: Generating without checking the CIF means a typo mints a valid token that fails only when the customer scans it at the kiosk, in front of staff. The failure is recoverable, because feature 10 still offers the account number path, but the paper is wasted and the row remains. If this turns into a real counter cost, the cheapest fix is an optional soft check that warns without ever blocking generation.

The lobby flow depends on paper. A customer arrives with a printed QR, holds it to the kiosk camera, and continues into the PIN gate. The sheet may live in a bag for months, so the token printed on it has to stay valid for as long as the bank chooses not to revoke it. That rules out anything with a short natural lifetime and makes silent invalidation a support incident.

The bank master API is the only source of customer identity, and it is a separate system on the LAN that can be slow or down. The scope row originally described validating each CIF through the BFF before printing. In practice staff need to print ahead of a queue, and a lookup outage must not stop paper from being produced. The decision here is to drop the lookup entirely and accept that a wrong CIF is discovered at the kiosk.

Customer identifiers are the sensitive part. The QR is public by design, held up to a camera in a lobby, and the paper travels home with the customer. A CIF in the QR or on the sheet is therefore a leak that cannot be undone, and a sequential identifier makes every other customer's token reachable by counting. The token must carry no identity and must not be guessable.

This spec sits between the existing master data bridge (spec 0004) and the kiosk PIN gate (feature 10), and its table is the seed for the bulk exporter (feature 12). The QR contract it fixes, a short URL ending in a random code, is what feature 10 will parse.

## Options considered

### Token identity: sequential id

Use `token_cifs.id` directly in the QR. Shortest payload and the least code.

**Pros**: Nothing to generate, trivially unique, easy to read over a phone.

**Cons**: Anyone at the lobby can walk `1`, `2`, `3`. Once feature 10 exposes a masked name and account count before the PIN, that walking becomes a customer enumeration oracle. Rejected.

### Token identity: signed id

Put `id` plus an HMAC signature in the QR. Tampering fails verification.

**Pros**: Forgery is detectable without a table lookup on the read path.

**Cons**: Roughly 40 characters, a secret to keep stable across deployments, and the table still has to exist for the CIF. The extra signature protects against a threat the PIN gate already covers. Rejected.

### Token identity: UUIDv7

Use a standard 36 character UUID.

**Pros**: Familiar, globally unique, sortable, no custom generator.

**Cons**: Noticeably denser QR for the same security as a shorter code, and harder to retype. Rejected.

### Token identity: short random code (chosen)

Keep the bigint id internal and add a 10 character Crockford base32 `code`, about 50 bits, drawn at random.

**Pros**: Short enough that the QR stays sparse and scans instantly, not guessable by hand, type friendly for a keyboard wedge, and the alphabet avoids look alike characters. Unique index plus bounded retry keeps it clean.

**Cons**: Collisions are theoretically possible and need a retry loop. The code is still a bearer secret, so anyone who sees the paper can use it, which is accepted.

### QR payload: bare token

Encode `ADQ-7K2M9XQ4` with no host.

**Pros**: Smallest QR and completely independent of deployment hostnames.

**Cons**: A phone camera shows raw text and opens nothing, and a wedge reader only works if an input is focused. It also gives feature 10 no stable way to tell its own codes from arbitrary typed text. Rejected.

### QR payload: direct kiosk URL

Encode `APP_URL/receipt-generator?token=CODE`.

**Pros**: Works with any camera and lands on a route that already exists.

**Cons**: Denser code and couples printed paper to the kiosk route name, which feature 10 may still change. Rejected.

### QR payload: short URL (chosen)

Encode `APP_URL/q/CODE`.

**Pros**: One short path segment, works in the lobby scanner, a wedge reader, and a phone camera, and the kiosk can read the token from the last segment regardless of host. Keeps printed sheets safe if the host or port changes.

**Cons**: The URL has no route in this slice, so a phone camera gets a `404` until feature 10 lands. Accepted on a private LAN.

### Persistence: stateless signed token

Skip the table and sign the CIF into the token.

**Pros**: No migration and no stored customer identifier.

**Cons**: Every regenerated sheet gets a new token unless the signature is deterministic, bulk export has nothing to list, and feature 10 would need to verify and decode cryptography on the kiosk path. Rejected.

### Persistence: one table with plain CIF (chosen)

Store `code` and `customer_cif` in `token_cifs`, one row per CIF.

**Pros**: Stable reprints, a real record of who minted what, a natural base for feature 12, and a direct join for feature 10. Matches the `token_cifs` draft already in `database.md`.

**Cons**: Customer identifiers persist, adding one more place CIFs live. Rows are never archived in this slice.

### Persistence: encrypted CIF

Same table with a Laravel encrypted cast on `customer_cif`.

**Pros**: Unreadable in the table or a database dump.

**Cons**: `APP_KEY` rotation silently invalidates every printed sheet, and any SQL report needs decryption. `customer_pins` already stores CIF in plaintext on the same LAN database, so this would be inconsistent protection. Rejected.

### Renderer: client side npm package

Draw the QR in the browser with the `qrcode` package.

**Pros**: No PHP dependency and an instant preview.

**Cons**: The PDF needs its own server side renderer, so two implementations must produce identical codes forever. Rejected.

### Renderer: `bacon/bacon-qr-code`

Build the matrix and rasterize by hand.

**Pros**: Small dependency, full control.

**Cons**: Quiet zone and scaling bugs are easy and invisible until a kiosk camera struggles. `endroid/qr-code` wraps the same library with tested writers. Rejected.

### Renderer: `endroid/qr-code` server PNG (chosen)

Render the PNG once on the server and use it for both the preview data URL and the PDF.

**Pros**: One renderer, one payload, no drift between what staff see and what prints. GD is already installed in the Docker image.

**Cons**: One more Composer dependency and a base64 payload larger than a raw image URL, which is irrelevant at this size.

### PDF: browser print

Ship a print styled page and let the browser produce the PDF.

**Pros**: No dependency, perfect CSS fidelity.

**Cons**: Headers, margins, and paper size vary per machine, and the scope asks for a download, not a print dialog. Rejected.

### PDF: `spatie/laravel-pdf` with Browsershot

Render the sheet with headless Chrome.

**Pros**: Best CSS fidelity and a modern API.

**Cons**: A headless Chrome in the container is a heavy image and a new deployment concern for one static A4 page. Rejected.

### PDF: `dompdf/dompdf` (chosen)

Blade template plus inline CSS rendered in pure PHP.

**Pros**: Already the named renderer for feature 12, no browser in the image, GD present, and the sheet design is simple enough for its CSS support. Streams from memory, so nothing lands on disk.

**Cons**: Limited CSS support and a slower render than a native engine. Accepted, since the template is deliberately simple.

### Delivery: private storage plus signed URL

Write to `storage/app/private` and hand out a short lived link.

**Pros**: Survives slow clients and leaves a path to log.

**Cons**: Files to expire and clean, a signing secret in the chain, and a stray file risk for no benefit at one page. Rejected.

### Delivery: public file

Write to `public/` with a random name.

**Pros**: Simplest to serve.

**Cons**: Directly violates the scope requirement that no unauthenticated file ever sits in `public/`. Rejected.

### Delivery: streamed response (chosen)

Return DomPDF output directly from the controller.

**Pros**: Authenticated by the route, `no-store`, nothing to clean up, and no public artifact.

**Cons**: A slow client holds a PHP worker for the render duration, which is acceptable at lobby volume.

### Download URL: internal id

Route the PDF as `GET /bff/qr-tokens/{id}/pdf` so the token code never appears in a URL.

**Pros**: No bearer value in web server access logs, and the id is meaningless if copied from a log.

**Cons**: It puts the internal id in a browser address bar and contradicts the clean rule that only `code` leaves the server. Any authenticated staff member can already download any token, so the id buys no real protection. Rejected.

### Download URL: the token code (chosen)

Route the PDF as `GET /bff/qr-tokens/{code}/pdf`.

**Pros**: One identifier in the whole feature, the URL matches the thing on the paper, and authorization still gates every request.

**Cons**: The code lands in Nginx access logs. On a private LAN, with logs restricted to operators who already have database access, that is the same exposure as the printed sheet. Accepted and recorded.

### Download transport: plain navigation

Send the browser to the PDF route with a normal same origin navigation.

**Pros**: One line of code, the browser handles streaming, and the server filename becomes the saved filename with no client work.

**Cons**: When the route answers `404`, `403`, or `500` with JSON, the browser replaces the page with that raw envelope and the staff member loses the preview, with no busy state to stop a second click. Rejected.

### Download transport: fetch with blob (chosen)

Fetch the PDF with the existing session, build a blob URL, and save it through a temporary anchor.

**Pros**: A failure stays in the page as an Indonesian alert with the preview intact, the button can disable while in flight, and the download still carries the authenticated session and `no-store`.

**Cons**: The whole PDF sits in browser memory and the filename must be set on the client. At one A4 page both costs are trivial.

## Rationale

The binding forces are paper longevity, counter speed, and zero identity on the sheet. A persisted short random code satisfies all three. It is short enough that the QR stays easy to scan, it survives host changes because the kiosk only needs the last path segment, and reprinting returns the same row so a customer's sheet never silently changes underneath them. The bigint id stays internal because a counter readable identifier turns the lobby into an enumeration surface the moment feature 10 shows a masked name.

Server side rendering is the deciding factor for the preview and the PDF. The alternative, drawing in the browser and again on the server, is the classic path to a preview that does not match the printed code, and QR encoding is exactly the kind of detail nobody verifies by eye. One renderer removes that class of bug for the price of one dependency that the Docker image already supports through GD.

Three smaller calls follow the same reasoning. The download stays on `code` rather than the internal id, because authorization already gates it and the same code is printed in a public lobby, so hiding it from operator logs buys almost nothing. The browser fetches the PDF as a blob rather than navigating, so a failed download stays an Indonesian alert instead of replacing the page with a JSON envelope. Audit writes are ordered around the side effect they describe: the token row and its creation row commit together, and the download row is written only after the PDF renders, so a row never describes work that did not happen.

Dropping the master data check is the trade the engineer chose. It buys counter speed and independence from a LAN service that can fail, and it costs a wasted sheet whenever a CIF is mistyped. Because the kiosk still has the account number path and the PIN gate, the failure is visible and recoverable rather than dangerous. The remaining cost, no revocation, is recorded as a follow up item rather than solved now, since revocation without a real need would add a state machine to a table that is otherwise write once.
