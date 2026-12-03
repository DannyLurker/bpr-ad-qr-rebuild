# 0001. Docker and Nginx LAN HTTPS Setup (Rationale)

## Context

This application serves three internal roles (`Super Admin`, `Admin`, and `Lobby Device`) strictly inside private bank branch networks connected over LAN cables, with no public internet hosting or public domain names. Standard public certificate services such as Let's Encrypt cannot reach or verify an isolated bank LAN server, yet modern kiosk browsers require a valid HTTPS origin before granting camera access (`getUserMedia`) for customer QR scanning. Running Nginx in plain HTTP would therefore break core kiosk scanning and expose customer tokens on the local network.

At the same time, every back office action, forced password update, and kiosk login depends on identifying the real client device IP address for audit trails and kiosk session security. Standard FastCGI passes the direct client IP in `REMOTE_ADDR`, and Symfony proxy middleware ignores `X-Real-IP`, trusts overly broad headers by default, and cannot read uncached `.env` calls once `php artisan config:cache` runs. Proxy forwarding between Nginx and PHP FPM must therefore be wired explicitly and locked against header spoofing and subnet collisions with branch networks.

Operational realities in bank branches also constrain the runtime design. Containers must connect outbound to separate LAN thermal printers on TCP port 9100 and the bank master data server (which may itself use an internal bank HTTPS CA), recover cleanly from branch power outages without database or Nginx startup races, bound disk usage from logs on persistent volumes, compile Wayfinder routes cleanly inside Docker images, and remain easy for developers to test locally alongside Laragon without corrupting host `.env` or `node_modules` binaries.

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

## Rationale

Branch deployments serve kiosk and staff stations over a controlled LAN where stateless PHP 8.4 FPM workers and existing MySQL 8.4 session/cache drivers avoid both Octane memory leakage risk and extra Redis infrastructure. Building Wayfinder and Vite inside an intermediate PHP plus Node stage and copying `/var/www/html/public` directly into the `nginx` image guarantees Vite asset hashes match Laravel manifests across container upgrades without stale static asset volumes.

Rewriting `REMOTE_ADDR` to `$server_addr`, `HTTP_X_FORWARDED_FOR` to `$remote_addr`, and clearing extra forwarded headers in Nginx closes the FastCGI trap where Laravel would otherwise reject proxy headers from real LAN IPs, while keeping `TRUSTED_PROXIES` in `config/trustedproxy.php` survives `php artisan config:cache` safely. Routing Vite dev traffic through Nginx on `APP_HTTPS_PORT`, isolating container `node_modules`, disabling hot SSR in `compose.dev.yaml`, and loading `.env.docker` keeps Laragon workflows completely intact on developer machines. Separating `ca.key` into `./docker/ca/` and omitting `Strict-Transport-Security` protect root key custody while allowing smooth certificate renewal on branch servers.
