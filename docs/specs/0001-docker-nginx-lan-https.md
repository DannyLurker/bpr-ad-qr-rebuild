# 0001. Docker and Nginx LAN HTTPS Setup

**Date**: 2026-12-03
**Status**: In Progress

## Summary

This spec defines how to package the Laravel application, Nginx web proxy (the gateway server that handles web traffic), and MySQL database inside Docker for private bank network deployment. Because bank lobby kiosk cameras only work over trusted encrypted HTTPS connections, an included helper script creates a private bank certificate authority (a trusted local root certificate stored safely offline on the provisioning machine) and leaf certificates covering the server LAN IP, internal hostname, and local development names. Nginx rewrites FastCGI proxy parameters cleanly so Laravel trusts forwarded client IP addresses strictly from the internal Docker network subnet via cached config. Developers also get a matching override file that proxies Vite live reload through Nginx over one HTTPS port.

## Context

This application serves three internal roles (`Super Admin`, `Admin`, and `Lobby Device`) strictly inside private bank branch networks connected over LAN cables, with no public internet hosting or public domain names. Standard public certificate services such as Let's Encrypt cannot reach or verify an isolated bank LAN server, yet modern kiosk browsers require a valid HTTPS origin before granting camera access (`getUserMedia`) for customer QR scanning. Running Nginx in plain HTTP would therefore break core kiosk scanning and expose customer tokens on the local network.

At the same time, every back office action, forced password update, and kiosk login depends on identifying the real client device IP address for audit trails and kiosk session security. Standard FastCGI passes the direct client IP in `REMOTE_ADDR`, and Symfony proxy middleware ignores `X-Real-IP`, trusts overly broad headers by default, and cannot read uncached `.env` calls once `php artisan config:cache` runs. Proxy forwarding between Nginx and PHP FPM must therefore be wired explicitly and locked against header spoofing and subnet collisions with branch networks.

Operational realities in bank branches also constrain the runtime design. Containers must connect outbound to separate LAN thermal printers on TCP port 9100 and the bank master data server (which may itself use an internal bank HTTPS CA), recover cleanly from branch power outages without database or Nginx startup races, bound disk usage from logs on persistent volumes, compile Wayfinder routes cleanly inside Docker images, and remain easy for developers to test locally alongside Laragon without corrupting host `.env` or `node_modules` binaries.

## Requirements

**User stories**:

- As a `Lobby Device` operator, I want the kiosk application served over a trusted LAN HTTPS address (supporting both fixed IP and internal hostname) so that camera QR scanning works immediately without browser security blocks.
- As an `Admin` or `Super Admin`, I want every request behind Nginx to preserve my real workstation IP and HTTPS scheme so that audit logs and generated links reflect the true client machine.
- As a `Super Admin` or system operator, I want the Docker stack to isolate MySQL and PHP from direct LAN access, avoid subnet collisions with branch networks, reach LAN thermal printers on TCP port 9100 and the bank master API reliably, and boot safely after a power loss.

**Acceptance criteria**:

- **AC-1**: Running `docker compose up -d` boots `mysql` (`mysql:8.4` with `utf8mb4` character set, `utf8mb4_unicode_ci` collation, and `--default-time-zone=+07:00`), `app` (three stage `Dockerfile` building Composer dependencies, Wayfinder routes, and Vite assets into a `php:8.4-fpm-alpine` runtime with `pdo_mysql`, `sockets`, freetype/jpeg `gd`, `zip`, `opcache`, `post_max_size=22M`, `upload_max_filesize=20M`), and `nginx` (`nginx:alpine` target image copying built `/var/www/html/public` assets) in chained healthcheck order so requests do not hit 502 errors during startup.
- **AC-2**: Running the development override (`docker compose -f compose.yaml -f compose.dev.yaml up`) adds a Node and `pnpm` Vite service (`vite`) with an isolated `/var/www/html/node_modules` container volume, mounts `.env.docker` cleanly without touching Laragon `.env`, disables Inertia hot SSR calls (`INERTIA_SSR_ENABLED=false`), and proxies Vite HMR HTTP and WebSocket traffic through Nginx on the single `APP_HTTPS_PORT`.
- **AC-3**: A host OpenSSL helper script (`./docker/scripts/generate-certs.sh`, setting `MSYS_NO_PATHCONV=1` for Windows Git Bash) stores `ca.key` and `ca.crt` in `./docker/ca/`, preserves any existing CA unless `--rotate-ca` is passed, and outputs only `server.crt`, `server.key`, and a copy of `ca.crt` into `./docker/certs/` with SHA 256 X.509 v3 extensions (`CA:FALSE`, `serverAuth`, plus `IP:<LAN_IP>`, `DNS:<LAN_HOSTNAME>`, `DNS:localhost`, and `IP:127.0.0.1` SANs), while `.dockerignore` excludes `.env`, `.env.docker`, `docker/ca/`, `docker/certs/*.key`, `node_modules`, and logs.
- **AC-4**: Nginx listens on configurable `APP_HTTP_PORT` (`80` default) and `APP_HTTPS_PORT` (`443` default), uses explicit `envsubst` variable filtering so runtime Nginx `$host` and `$remote_addr` variables remain intact, serves TLS 1.2 and TLS 1.3 only without `Strict-Transport-Security`, includes a shared security header snippet (`server_tokens off`, `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: camera=(self)`) wherever `add_header` is used, redirects HTTP `80` with `301` preserving non standard `APP_HTTPS_PORT`, allows `20 MB` bodies (`client_max_body_size 20M`), enforces `60s` timeouts plus FastCGI cookie buffers, and blocks hidden dotfiles except `.well-known`.
- **AC-5**: Nginx sets `fastcgi_param REMOTE_ADDR $server_addr`, `fastcgi_param HTTP_X_FORWARDED_FOR $remote_addr`, `fastcgi_param HTTP_X_FORWARDED_PROTO $scheme`, and clears untrusted forwarded host/prefix/ELB headers; Laravel stores `TRUSTED_PROXIES` in `config/trustedproxy.php` (handling empty values cleanly for non Docker Laragon runs) and wires `bootstrap/app.php` `trustProxies` with `Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT` so `$request->ip()` returns the client LAN IP, `$request->secure()` is `true`, `php artisan config:cache` preserves proxy trust, and untrusted spoofed headers are ignored.
- **AC-6**: PHP processes inside `app` reach LAN thermal printers on TCP port 9100 (application connect capped at 5 seconds) and the bank master API (with an optional bank internal CA certificate mount added to the container CA trust store), include `host.docker.internal:host-gateway` for host attached test endpoints, and run on an env configurable bridge subnet (`DOCKER_SUBNET`, default `172.28.0.0/24`), while `mysql` and `php-fpm` ports remain closed on host interfaces in `compose.yaml`.
- **AC-7**: Docker container `json-file` logs rotate (`10m` max size, `5` files), named volumes (`mysql_data`, `app_storage`) persist database files and daily Laravel logs (`LOG_STACK=daily`, `LOG_DAILY_DAYS=14`), MySQL uses a non root runtime user (`bpr_app`) and `restart: unless-stopped`, and `app` prepares `storage/` and `bootstrap/cache/` ownership as root before stepping down via `su-exec` to run `php-fpm` as `appuser`.
- **AC-8**: Docker healthchecks verify `mysql` (`mysqladmin ping`), `app` (TCP connect on FastCGI port `9000`), and `nginx` (`wget` against pre redirect HTTP `/healthz`), while HTTPS `/healthz` (`200 ok`) and Laravel `/up` (`200`) report healthy status and database migrations run strictly as explicit operator commands rather than automatically on boot.

## Options considered

### Option 1: Multi stage PHP 8.4 FPM Alpine, Nginx target image, MySQL 8.4 LTS, and internal OpenSSL CA script

Build one multi stage `Dockerfile` with a Composer stage, a combined PHP 8.4 and Node/`pnpm` stage (so Wayfinder runs cleanly during `pnpm run build`), a slim `php:8.4-fpm-alpine` `app` target, and a `nginx:alpine` `nginx` target carrying built `/var/www/html/public` assets. Run MySQL 8.4 LTS on an env configurable subnet, generate an offline bank root CA in `./docker/ca/` and leaf SAN certificates in `./docker/certs/`, and proxy Vite HMR through Nginx over HTTPS in `compose.dev.yaml`.

**Pros**:

- Keeps production runtime images compact with built assets baked cleanly into both `app` and `nginx`, zero host Node version drift, and stateless PHP FPM workers for kiosk PIN isolation.
- Avoids mixed content and second port firewall problems in local dev by routing Vite WebSockets through Nginx on one HTTPS port.
- Eliminates kiosk camera blocks once the private bank root CA is imported on branch computers, while protecting `ca.key` outside mounted container paths.

**Cons**:

- Requires one time installation of `ca.crt` into the OS or browser trust store on branch kiosks and admin workstations.
- Building the frontend stage requires outbound HTTPS reachability to `fonts.bunny.net` (unless exported via `docker save` from a connected machine or later switched to bundled local font files).

### Option 2: Laravel Octane (FrankenPHP) behind Nginx with Redis session store

Run PHP 8.4 inside long lived FrankenPHP application workers managed by Laravel Octane behind Nginx, paired with an added Redis container for session locking and cache.

**Pros**:

- Reduces per request framework bootstrap overhead under high concurrency.
- Centralizes session and cache locking outside MySQL.

**Cons**:

- Introduces an extra Redis service to monitor and persist across branch power losses for modest internal bank lobby traffic.
- Long lived PHP worker memory requires strict state hygiene across customer PIN resets and kiosk transactions to avoid cross request data leaks.

### Option 3: Single stage host built deployment with Nginx auto generated self signed certificate

Install PHP 8.4 and Composer directly on a simpler single stage image, build Vite assets on the host machine before deploying, and let the Nginx container generate a generic self signed leaf certificate on first boot.

**Pros**:

- Fewest moving parts during initial provisioning with no external OpenSSL CA script to maintain.
- Simpler single stage `Dockerfile` when developers already build assets on the workstation.

**Cons**:

- Unmanaged self signed certificates trigger browser warning gates on every kiosk and risk blocking Chromium `getUserMedia` camera access after browser updates.
- Host built artifacts depend on developer workstation Node and PHP versions, drifting between development and LAN deployment.

## Decision

**Chosen option**: Option 1: Multi stage PHP 8.4 FPM Alpine, Nginx target image, MySQL 8.4 LTS, and internal OpenSSL CA script.

Use a shared Docker Compose baseline (`compose.yaml`) combining `mysql:8.4`, multi stage `php:8.4-fpm-alpine` (`app`), and `nginx:alpine` (`nginx`) on an env configurable internal subnet (`DOCKER_SUBNET`, default `172.28.0.0/24`), with separate `./docker/ca/` and `./docker/certs/` paths, explicit Nginx to FastCGI client IP forwarding into cached Laravel `trustedproxy` config, and `compose.dev.yaml` routing local Vite HMR cleanly over Nginx HTTPS.

## Rationale

Branch deployments serve kiosk and staff stations over a controlled LAN where stateless PHP 8.4 FPM workers and existing MySQL 8.4 session/cache drivers avoid both Octane memory leakage risk and extra Redis infrastructure. Building Wayfinder and Vite inside an intermediate PHP plus Node stage and copying `/var/www/html/public` directly into the `nginx` image guarantees Vite asset hashes match Laravel manifests across container upgrades without stale static asset volumes.

Rewriting `REMOTE_ADDR` to `$server_addr`, `HTTP_X_FORWARDED_FOR` to `$remote_addr`, and clearing extra forwarded headers in Nginx closes the FastCGI trap where Laravel would otherwise reject proxy headers from real LAN IPs, while keeping `TRUSTED_PROXIES` in `config/trustedproxy.php` survives `php artisan config:cache` safely. Routing Vite dev traffic through Nginx on `APP_HTTPS_PORT`, isolating container `node_modules`, disabling hot SSR in `compose.dev.yaml`, and loading `.env.docker` keeps Laragon workflows completely intact on developer machines. Separating `ca.key` into `./docker/ca/` and omitting `Strict-Transport-Security` protect root key custody while allowing smooth certificate renewal on branch servers.

## Feature design

**Data model sketch**:
This feature introduces no SQL tables or Eloquent migrations (owned by Feature 3). Persistence covers Docker named volumes and database runtime settings:

- `mysql_data`: named volume at `/var/lib/mysql` in `mysql` (`mysql:8.4`, `--character-set-server=utf8mb4`, `--collation-server=utf8mb4_unicode_ci`, `--default-time-zone=+07:00`).
- `app_storage`: named volume at `/var/www/html/storage` in `app` storing rotated daily Laravel logs (`LOG_STACK=daily`, `LOG_DAILY_DAYS=14`) and generated application files.
- `vite_node_modules` (in `compose.dev.yaml` only): anonymous volume at `/var/www/html/node_modules` isolating Linux container Rollup, Tailwind Oxide, and Vite Plus native binaries from Windows host folders.

**State transitions**:
Chained boot readiness (`condition: service_healthy`):

1. `mysql` starts (`restart: unless-stopped`) -> passes `mysqladmin ping -h 127.0.0.1 -u root -p$$MYSQL_ROOT_PASSWORD`.
2. `app` starts after `mysql` is healthy -> entrypoint runs briefly as root to ensure `storage/` subdirectories and `bootstrap/cache/` are owned by `appuser` (`UID/GID 1000:1000`), then executes `su-exec appuser php-fpm` -> passes TCP connect probe on port `9000` (`nc -z 127.0.0.1 9000`).
3. `nginx` starts after `app` is healthy -> runs restricted `envsubst` over `default.conf.template`, starts Nginx listening on ports `80` and `443` with `./docker/certs` mounted read only (`server.crt`, `server.key`, `ca.crt`), and passes local `wget` probe on `http://127.0.0.1:80/healthz`.

**API surface**:

| Endpoint                                  | Method      | Key inputs                      | Key outputs                                                                              | Auth               | Key errors                                               |
| ----------------------------------------- | ----------- | ------------------------------- | ---------------------------------------------------------------------------------------- | ------------------ | -------------------------------------------------------- |
| `http://<host>:<APP_HTTP_PORT>/healthz`   | `GET`       | None                            | `200 text/plain` body `ok` (local healthcheck exception before redirect)                 | Public LAN         | `502/503` if Nginx down                                  |
| `http://<host>:<APP_HTTP_PORT>/*`         | `GET, HEAD` | Host header, path, query        | `301` redirect to `https://$host` (or `https://$host:<APP_HTTPS_PORT>` when not `443`)   | Public LAN         | None                                                     |
| `https://<host>:<APP_HTTPS_PORT>/healthz` | `GET`       | None                            | `200 text/plain` body `ok` (Nginx direct, skips PHP)                                     | Public LAN         | `502/503` if Nginx down                                  |
| `https://<host>:<APP_HTTPS_PORT>/up`      | `GET`       | None                            | `200` Laravel health check (`bootstrap/app.php`)                                         | Public LAN         | `500` if app check fails                                 |
| `https://<host>:<APP_HTTPS_PORT>/*`       | `ALL`       | Body up to `20 MB`, TLS 1.2/1.3 | Static files in `/public`, dev Vite proxy (`compose.dev.yaml`), or FastCGI to `app:9000` | App auth per route | `404` dotfiles, `413` > 20M, `502` app down, `504` > 60s |
| `app -> <printer_ip>:9100`                | `TCP`       | Raw ESC/POS bytes               | Socket write acknowledgment                                                              | Container outbound | Connect timeout (5s max in PHP printer client)           |

**Value sourcing**:

| Action                                                 | Value produced / displayed                                           | Source                                                                                                                                                                        |
| ------------------------------------------------------ | -------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Client IP resolution (`$request->ip()`)                | LAN kiosk or staff IPv4 address                                      | Nginx `fastcgi_param REMOTE_ADDR $server_addr` + `HTTP_X_FORWARDED_FOR $remote_addr`, read by Laravel `TrustProxies` against `config('trustedproxy.proxies')`                 |
| Scheme and HTTPS URL generation (`$request->secure()`) | `https` scheme and external host URL                                 | Nginx `HTTP_X_FORWARDED_PROTO $scheme` + `fastcgi_param HTTPS on`, paired with `APP_URL` in `.env` / `.env.docker`                                                            |
| Trusted proxy CIDRs after `config:cache`               | Normalized IP/CIDR array or `null` in local Laragon                  | `TRUSTED_PROXIES` env var parsed via `config/trustedproxy.php` (defaulting to `DOCKER_SUBNET`, returning `null` when blank)                                                   |
| HTTP to HTTPS redirect target port                     | Exact HTTPS URL (omitting `:443`, keeping custom ports like `:8443`) | Template variable `${HTTPS_REDIRECT_PORT}` set from `APP_HTTPS_PORT` via filtered `envsubst` in Nginx entrypoint                                                              |
| TLS SAN entries                                        | Server `IP` and `DNS` alternatives                                   | `LAN_IP` and `LAN_HOSTNAME` inputs plus default `localhost` and `127.0.0.1` inside `./docker/scripts/generate-certs.sh`                                                       |
| Vite client asset URL and SSR behavior                 | Built `/build/` manifest or proxied `/@vite` HMR                     | `public/build/manifest.json` in `nginx` and `app` images for `compose.yaml`; Nginx Vite WS proxy + `INERTIA_SSR_ENABLED=false` via `config/inertia.php` in `compose.dev.yaml` |
| Database engine timezone                               | `+07:00` numeric WIB offset                                          | `mysqld --default-time-zone=+07:00` flag in `compose.yaml` (no OS timezone table dependency) alongside `TZ=Asia/Jakarta`                                                      |

**Key invariants**:

- Only `nginx` publishes external LAN ports (`APP_HTTP_PORT`, `APP_HTTPS_PORT`) in `compose.yaml`; `mysql` (`3306`) and `app` (`9000`) stay confined to `app_net`.
- Laravel `trustProxies` never uses `*` in production and restricts `headers` strictly to `Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT`.
- Nginx explicitly clears untrusted FastCGI headers (`HTTP_X_FORWARDED_HOST`, `HTTP_X_FORWARDED_PREFIX`, `HTTP_X_FORWARDED_AWS_ELB`, `HTTP_FORWARDED`) and includes a shared security header snippet inside any static asset `location` block that sets `add_header` so `Permissions-Policy: camera=(self)` is never dropped.
- Built production images never contain `.env`, `.env.docker`, `docker/ca/`, `docker/certs/*.key`, `.git`, or `node_modules`.
- Image builds assume internet access for Composer and `vite.config.ts` `bunny()` fonts; air gapped bank servers receive prebuilt exported images (`docker save` and `docker load`) rather than building offline from source.

**Security model**:

- **Transport**: TLS 1.2 and TLS 1.3 only, `server_tokens off`, `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: camera=(self)`, dotfile blocking (`location ~ /\.(?!well-known).*`), and no `Strict-Transport-Security`.
- **CA key custody and bank API trust**: `ca.key` remains in `./docker/ca/` off container mounts; `./docker/certs/` holds only `server.crt`, `server.key`, and public `ca.crt` mounted read only at `/etc/nginx/certs:ro`. Optional `BANK_API_CA_CERT` can mount an internal bank CA into `app` system trust (`update-ca-certificates`) when the live master API uses private HTTPS.
- **Process and database isolation**: `app` steps down via `su-exec` to unprivileged `appuser` (`1000:1000`, aligned with `php-fpm` `www.conf`); MySQL application user uses `DB_USERNAME=bpr_app` (never `root`).

**Configuration required**:

- `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL`, `SESSION_SECURE_COOKIE` (`true` over HTTPS), `LOG_STACK` (`daily`), `LOG_DAILY_DAYS` (`14`), `INERTIA_SSR_ENABLED` (`false` in Docker dev override, configurable in `config/inertia.php`).
- `APP_HTTP_PORT` (`80`), `APP_HTTPS_PORT` (`443`), `DOCKER_SUBNET` (`172.28.0.0/24`), `TRUSTED_PROXIES` (`172.28.0.0/24`).
- `LAN_IP`, `LAN_HOSTNAME` (used for Nginx `server_name` and `./docker/scripts/generate-certs.sh` SAN output).
- `DB_HOST` (`mysql`), `DB_PORT` (`3306`), `DB_DATABASE`, `DB_USERNAME` (`bpr_app`), `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `TZ` (`Asia/Jakarta`).
- `.env.docker` / `.env.docker.example`, `.dockerignore`, and `docker/` configs and scripts (`nginx/`, `php/`, `scripts/generate-certs.sh`).

**Critical test scenarios**:

- Happy path proxy resolution: request arriving from a `TRUSTED_PROXIES` IP with `X-Forwarded-For` and `X-Forwarded-Proto: https` resolves `$request->ip()` to the client IP and `$request->secure()` to `true`, even after `php artisan config:cache`, verifies **AC-5**.
- Spoofing and Laragon fallback: untrusted source IP sending forged `X-Forwarded-For` or `X-Forwarded-Host` is ignored (`$request->ip()` equals peer IP), and empty `TRUSTED_PROXIES=` in non Docker dev leaves direct client IP untouched, verifies **AC-5**.
- Docker image and static checks: multi stage `Dockerfile` builds both `app` and `nginx` targets cleanly (Wayfinder routes + Vite manifest included), `app` starts as root and runs `php-fpm` as `appuser`, and `.dockerignore` excludes `.env`, `docker/ca/`, keys, and `node_modules`, verifies **AC-1**, **AC-3**, **AC-7**.
- Compose and Nginx validation: `docker compose config` and `docker compose -f compose.yaml -f compose.dev.yaml config` validate subnet, healthchecks, `host.docker.internal`, log rotation, named volumes, isolated `node_modules`, and `vite` proxy; `nginx -t` validates TLS 1.2/1.3, `301` redirect with port handling, `20M` body size, `60s` timeout, security headers across static locations, no HSTS, and `/healthz` `200`, verifies **AC-1**, **AC-2**, **AC-4**, **AC-6**, **AC-7**, **AC-8**.
- OpenSSL SAN and CA idempotency: running `./docker/scripts/generate-certs.sh` twice preserves the initial `ca.crt` serial and creates a leaf `server.crt` containing `LAN_IP`, `LAN_HOSTNAME`, `localhost`, and `127.0.0.1` in X.509 SANs with `ca.key` kept in `./docker/ca/`, verifies **AC-3**.
- Outbound printer reachability and `/up`: running `php` inside `app` opens a TCP socket to a reachable port `9100` mock endpoint (`host.docker.internal` or LAN host), and `https://localhost/up` returns HTTP `200` without auto running migrations on startup, verifies **AC-6**, **AC-8**.

## Build plan

Following the **Tracer Bullet** approach, wire a complete thin HTTPS path (`Nginx` -> `PHP FPM` -> `MySQL` with `TrustProxies` and `nginx` asset target) first, then lock in OpenSSL CA provisioning, harden headers/timeouts/logging/healthchecks, layer the dev HMR proxy override, and finish with automated verification.

1. Create `.dockerignore`, three stage `Dockerfile` (`composer` -> `assets` with PHP 8.4 + Node/`pnpm` running `wayfinder:generate` and `vite build` -> `app` runtime on `php:8.4-fpm-alpine` plus `nginx` static target copying `/var/www/html/public`), PHP `ini`/`www.conf` tuning (`22M` post max, `20M` upload, `60s` max exec, `opcache`, `appuser`), and root entrypoint preparing `storage/` + `bootstrap/cache/` permissions before `su-exec appuser php-fpm` without running migrations, satisfies **AC-1**, **AC-7**, **AC-8**.
2. Create `config/trustedproxy.php`, wire `config('trustedproxy.proxies')` and `Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT` into `bootstrap/app.php`, update `config/inertia.php` to read `env('INERTIA_SSR_ENABLED', true)`, and create `.env.docker.example` plus `.env.example` logging/proxy updates (`LOG_STACK=daily`, non root `DB_USERNAME`), satisfies **AC-2**, **AC-5**, **AC-7**.
3. Create modular Nginx configs (`docker/nginx/default.conf.template`, `security-headers.conf`, and `nginx-entrypoint.sh` using filtered `envsubst`) implementing `:80` pre redirect `/healthz`, `301` HTTPS redirect preserving custom `APP_HTTPS_PORT`, `:443` TLS 1.2/1.3 without HSTS, `20M`/`60s`/FastCGI buffer tuning, dotfile denial, FastCGI `REMOTE_ADDR $server_addr` + `HTTP_X_FORWARDED_FOR $remote_addr` + header clearing, and shared security headers (`Permissions-Policy: camera=(self)`), satisfies **AC-4**, **AC-5**, **AC-8**.
4. Create `compose.yaml` orchestrating `mysql` (`mysql:8.4`, `utf8mb4`, `--default-time-zone=+07:00`, `bpr_app` user), `app`, and `nginx` over env configurable `app_net` (`DOCKER_SUBNET`), named volumes (`mysql_data`, `app_storage`), `json-file` log rotation (`10m` x `5`), `host.docker.internal`, optional `BANK_API_CA_CERT` trust hook, and chained healthchecks (`mysqladmin ping` -> `nc -z 127.0.0.1 9000` -> `wget http://127.0.0.1:80/healthz`), satisfies **AC-1**, **AC-6**, **AC-7**, **AC-8**.
5. Create `./docker/scripts/generate-certs.sh` (with `MSYS_NO_PATHCONV=1`, idempotent `./docker/ca/` CA creation unless `--rotate-ca`, SHA 256 X.509 v3 SAN leaf certificates in `./docker/certs/`, `.gitignore` rules protecting private keys), and create `compose.dev.yaml` adding the `vite` container, isolated `node_modules` volume, `.env.docker`, `INERTIA_SSR_ENABLED=false`, and Nginx HTTPS HMR proxy routing, satisfies **AC-2**, **AC-3**.
6. Add Pest feature tests covering `TrustProxies` (trusted CIDR resolution, `config:cache` compatibility, header spoofing rejection, empty Laragon fallback, `/up` probe) and run full verification (`docker compose config`, `nginx -t`, live HTTPS `/healthz` & `/up`, OpenSSL SAN check, and PHP outbound TCP 9100 test), satisfies **AC-1**, **AC-2**, **AC-3**, **AC-4**, **AC-5**, **AC-6**, **AC-7**, **AC-8**.

## Consequences

**Positive**:

- Lobby kiosks get trusted LAN HTTPS URLs on fixed IP and internal hostname with camera access unblocked and clean FastCGI client IP resolution behind cached Laravel config.
- Production images bundle matching Vite manifests inside both `app` and `nginx` while keeping Node, secrets, and `ca.key` completely out of runtime containers.
- Developers gain local HTTPS parity through `compose.dev.yaml` without risking mixed content, Windows binary conflicts in `node_modules`, or Laragon `.env` overrides.

**Negative / tradeoffs**:

- Branch IT must import `ca.crt` once into each lobby kiosk and staff browser trust store.
- Air gapped branch servers cannot run `docker build` directly because Vite fetches fonts from `fonts.bunny.net`; builds must happen on a connected workstation and transfer via `docker save` and `docker load` until fonts are self hosted.
- Schema upgrades require an explicit `docker compose exec app php artisan migrate --force` command rather than automatic boot execution.

**Neutral**:

- Container runtime uses `.env.docker` (`DB_HOST=mysql`, `DB_USERNAME=bpr_app`, `TRUSTED_PROXIES=172.28.0.0/24`) while host Laragon keeps `.env` untouched.

## Follow-up

- [ ] Record the engineer's declined Docker and Nginx Agent Skill and MCP discovery in root `AGENTS.md` (via `/sync`) so future runs do not offer them again.
- [ ] Align `config/app.php` `timezone` (`UTC` vs `env('APP_TIMEZONE', 'Asia/Jakarta')`) during Feature 3 (`Core data model & migrations`) so PHP timestamps match the `+07:00` database offset.
- [ ] Consider bundling `Instrument Sans` locally instead of `vite.config.ts` `bunny()` if fully offline `docker build` inside branch networks is needed later.
- [ ] Document kiosk Windows and Linux `ca.crt` certificate installation steps during branch rollout (`/document`).
