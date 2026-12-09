# Docker, Nginx & LAN HTTPS Guide

This guide covers how to configure, run, and operate the BPR Agra Dhana QR application with Docker, Nginx, MySQL 8.4, and internal LAN HTTPS.

---

## 1. Architecture Overview

The Docker stack runs three core services on an isolated bridge network (`app_net`, default `172.28.0.0/24`):

| Service             | Image / Target                                        | Role                                                                        | Host Ports                                       |
| ------------------- | ----------------------------------------------------- | --------------------------------------------------------------------------- | ------------------------------------------------ |
| `mysql`             | `mysql:8.4`                                           | MySQL database (`utf8mb4_unicode_ci`, `+07:00` WIB timezone)                | None (internal only)                             |
| `app`               | `Dockerfile` (`app` target, `php:8.4-fpm-alpine`)     | Laravel PHP-FPM worker running as unprivileged `appuser`                    | None (internal `:9000`)                          |
| `nginx`             | `Dockerfile` (`nginx` target, `nginx:alpine`)         | TLS 1.2/1.3 reverse proxy, static `/build/` server, `:80` -> HTTPS redirect | `APP_HTTP_PORT` (`80`), `APP_HTTPS_PORT` (`443`) |
| `vite` _(dev only)_ | `Dockerfile` (`assets` target via `compose.dev.yaml`) | Vite Plus HMR dev server proxied over HTTPS by Nginx                        | None (internal `:5173`)                          |

---

## 2. Initial Environment Setup (`.env.docker`)

Docker uses `.env.docker`, keeping your host Laragon `.env` untouched.

1. Copy the template:

    ```bash
    cp .env.docker.example .env.docker
    ```

2. Generate an application encryption key and paste it into `.env.docker` (`APP_KEY=`):

    ```bash
    php artisan key:generate --show
    ```

3. Review and update required values in `.env.docker`:

    | Variable                           | Example / Default           | Notes                                                                                  |
    | ---------------------------------- | --------------------------- | -------------------------------------------------------------------------------------- |
    | `APP_KEY`                          | `base64:...`                | **Required.** Generate before booting `app`.                                           |
    | `APP_URL`                          | `https://qr.bprad.internal` | Must match the HTTPS URL browsers/kiosks open.                                         |
    | `LAN_HOSTNAME`                     | `qr.bprad.internal`         | Used in Nginx `server_name` and TLS cert SANs.                                         |
    | `LAN_IP`                           | `192.168.10.252`            | Server LAN IP used in Nginx `server_name` and TLS cert SANs.                           |
    | `APP_HTTP_PORT` / `APP_HTTPS_PORT` | `80` / `443`                | Host ports published by Nginx.                                                         |
    | `DOCKER_SUBNET`                    | `172.28.0.0/24`             | Internal Docker subnet (avoid colliding with branch LAN).                              |
    | `TRUSTED_PROXIES`                  | `172.28.0.0/24`             | Keep aligned with `DOCKER_SUBNET`. Never set to `*` or `192.168.0.0/16` in production. |
    | `DB_DATABASE` / `MYSQL_DATABASE`   | `bpr_qr`                    | Keep both identical.                                                                   |
    | `DB_USERNAME` / `MYSQL_USER`       | `bpr_app`                   | Non-root DB account; keep both identical.                                              |
    | `DB_PASSWORD` / `MYSQL_PASSWORD`   | _(strong secret)_           | Keep both identical.                                                                   |
    | `MYSQL_ROOT_PASSWORD`              | _(strong secret)_           | **Required.** `mysql:8.4` will refuse to start if empty.                               |
    | `BANK_API_CA_CERT`                 | _(commented out)_           | Optional path to internal bank root CA for `app` outbound HTTPS calls.                 |

> [!NOTE]
> Always pass `--env-file .env.docker` to `docker compose` if you customize host-level settings (`APP_HTTP_PORT`, `APP_HTTPS_PORT`, `DOCKER_SUBNET`, `BANK_API_CA_CERT`, or `VITE_USE_POLLING`). Container runtime env vars are loaded automatically via `env_file: .env.docker`.

---

## 3. HTTPS & Certificate Setup

Lobby kiosk cameras (`getUserMedia`) require a browser-trusted HTTPS origin. Use the included OpenSSL script to create a private root CA and leaf server certificate:

```bash
./docker/scripts/generate-certs.sh
```

### Script Options

```bash
./docker/scripts/generate-certs.sh [--rotate-ca] [--ip <LAN_IP>] [--hostname <LAN_HOSTNAME>]
```

- Without flags, the script reads `LAN_IP` and `LAN_HOSTNAME` from `.env.docker` (or falls back to `127.0.0.1` and `localhost`).
- Windows Git Bash compatibility (`MSYS_NO_PATHCONV=1` and `cygpath -m`) is built in.
- **CA persistence**: `./docker/ca/ca.key` and `./docker/ca/ca.crt` are preserved across runs so kiosks do not have to re-import the root CA when rotating server certs. Only pass `--rotate-ca` if you intentionally want a new root CA.
- **Generated files**:
    - `./docker/ca/` — `ca.key`, `ca.crt`, `ca.srl` (**keep offline; never mount into containers**).
    - `./docker/certs/` — `server.crt`, `server.key`, and a public copy of `ca.crt` (mounted read-only into `nginx` at `/etc/nginx/certs:ro`).
- **X.509 v3 SANs**: Leaf certificates include `DNS:<LAN_HOSTNAME>`, `DNS:localhost`, `IP:<LAN_IP>`, and `IP:127.0.0.1` (`CA:FALSE`, `serverAuth`, SHA-256).

### Trusting `ca.crt` on Kiosks & Workstations

Import `./docker/certs/ca.crt` (never `ca.key`) once on each kiosk or staff machine:

- **Windows (Administrator PowerShell / CMD)**:

    ```powershell
    certutil -addstore -f "Root" .\docker\certs\ca.crt
    ```

- **Linux (Debian / Ubuntu system store)**:

    ```bash
    sudo cp ./docker/certs/ca.crt /usr/local/share/ca-certificates/bpr-internal-ca.crt
    sudo update-ca-certificates
    ```

    For Chromium/Chrome on Linux (uses NSS database):

    ```bash
    certutil -d sql:"$HOME/.pki/nssdb" -A -t "C,," -n "BPR Internal Root CA" -i ./docker/certs/ca.crt
    ```

---

## 4. Running the Stack

### Production / LAN Deployment (`compose.yaml`)

1. Ensure `.env.docker` and `./docker/certs/` are ready.
2. Build and start the stack:

    ```bash
    docker compose --env-file .env.docker up -d --build
    ```

3. Run database migrations explicitly (the container **never** runs migrations automatically on boot):

    ```bash
    docker compose --env-file .env.docker exec app php artisan migrate --force
    ```

4. Optionally cache Laravel config/routes for production:

    ```bash
    docker compose --env-file .env.docker exec app php artisan optimize
    ```

5. Verify health endpoints:
    - `http://<LAN_IP>:<APP_HTTP_PORT>/healthz` -> `200 ok` (pre-redirect Docker probe)
    - `http://<LAN_IP>:<APP_HTTP_PORT>/up` -> `301` redirect to `https://...`
    - `https://<LAN_HOSTNAME>:<APP_HTTPS_PORT>/healthz` -> `200 ok`
    - `https://<LAN_HOSTNAME>:<APP_HTTPS_PORT>/up` -> `200` Laravel health check

### Local Development with Vite HMR (`compose.dev.yaml`)

Run the base Compose file with the dev override to mount your local code, enable PHP OPcache timestamp checks (`dev-opcache.ini`), and proxy Vite HMR over the same HTTPS port:

```bash
docker compose -f compose.yaml -f compose.dev.yaml --env-file .env.docker up -d
```

What `compose.dev.yaml` changes automatically:

- Bind-mounts `.:/var/www/html` and `.env.docker` into `app` and `vite`.
- Mounts `docker/php/dev-opcache.ini` (`opcache.validate_timestamps = 1`, `revalidate_freq = 0`) so PHP edits take effect immediately without restarting `app`.
- Starts `vite` with an isolated Linux `vite_node_modules` volume (re-running `pnpm install --frozen-lockfile` automatically whenever `pnpm-lock.yaml` changes) and waits until port `5173` is healthy before `nginx` starts.
- Proxies `/__vite_hmr` (`wss://`), `/__vite_ping`, `/@vite/`, `/resources/`, and `/node_modules/` through Nginx via `docker/nginx/dev-vite.conf`.
- Sets `INERTIA_SSR_ENABLED=false`.

---

## 5. Important Things You Should Know

1. **No automatic migrations on startup**: `docker/php/entrypoint.sh` only prepares `storage/` and `bootstrap/cache/` permissions, installs `BANK_API_CA_CERT` if mounted, sets up the PHP-FPM log FIFO, and drops privileges to `appuser`. Always run `php artisan migrate --force` manually after deploys.
2. **No HSTS (`Strict-Transport-Security`)**: Nginx intentionally omits HSTS (`docker/nginx/security-headers.conf`) so internal IP/hostname certificate rotations or custom ports do not lock out branch browsers.
3. **Camera permission header**: `Permissions-Policy: camera=(self)` is included in both app responses and `/build/*` static asset locations (`docker/nginx/default.conf.template`).
4. **Reverse-proxy IP & HTTPS trust**:
    - Nginx sets `REMOTE_ADDR $server_addr`, `HTTP_X_FORWARDED_FOR $remote_addr`, `HTTP_X_FORWARDED_PROTO $scheme`, `HTTP_X_FORWARDED_PORT`, and `HTTPS on`, while clearing untrusted `X-Forwarded-Host`, `X-Forwarded-Prefix`, `X-Forwarded-Aws-Elb`, and `Forwarded` headers.
    - Laravel (`bootstrap/app.php` + `config/trustedproxy.php`) trusts only `FOR | PROTO | PORT` headers from `TRUSTED_PROXIES` (`172.28.0.0/24`), and works cleanly with `php artisan config:cache`.
5. **Upload & timeout limits**: Nginx enforces `client_max_body_size 20M` with `60s` proxy/FastCGI timeouts; PHP sets `upload_max_filesize = 20M`, `post_max_size = 22M`, `max_execution_time = 60`, `memory_limit = 256M`.
6. **Security & filesystem permissions**:
    - Production `app` image files (`app/`, `vendor/`, `public/build/`) are owned by `root`; `appuser` (`1000:1000`) only owns `storage/` and `bootstrap/cache/`.
    - `mysql` (`3306`) and `app` (`9000`) are not published to the host network.
7. **Outbound printer & bank API connectivity**:
    - `app` includes PHP `sockets` and `host.docker.internal:host-gateway` for reaching LAN thermal printers (TCP port `9100`) and local/internal test endpoints.
    - If the bank master API uses a private CA, uncomment `BANK_API_CA_CERT` in `.env.docker` and pass `--env-file .env.docker` so `app` trusts it via `update-ca-certificates`.
8. **Logs & persistence**:
    - Container stdout/stderr uses `json-file` rotation (`10m` max size, `5` files).
    - Persistent data lives in named volumes `mysql_data` and `app_storage` (`LOG_STACK=daily`, `LOG_DAILY_DAYS=14`).
9. **Air-gapped servers**: `docker build` still needs network access for Composer and pnpm package downloads, but the frontend fonts and assets are bundled locally, so the running application makes no font or CDN requests. For offline branch servers, build images on a connected workstation and transfer them with `docker save` and `docker load`.
