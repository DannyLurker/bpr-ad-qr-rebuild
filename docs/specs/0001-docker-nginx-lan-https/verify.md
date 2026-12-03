# Verify: Docker & Nginx LAN HTTPS setup · spec 0001 · updated 2026-12-03

_Steps derived from spec 0001 acceptance criteria. `/check verify` runs these; `/test` locks the durable ones._

## UI / manual

- [ ] Run `./docker/scripts/generate-certs.sh` twice → `ca.crt` serial stays identical across runs, `ca.key` stays in `./docker/ca/`, and `server.crt` includes `LAN_IP`, `LAN_HOSTNAME`, `localhost`, and `127.0.0.1` SANs → AC-3
- [ ] Run `docker compose -f compose.yaml -f compose.dev.yaml --env-file .env.docker up -d` and open `https://localhost:<APP_HTTPS_PORT>/` → Vite HMR HTTP and WebSocket (`wss://.../__vite_hmr`) update Vue changes live without touching host `.env` or firing SSR calls → AC-2
- [ ] Visit `http://<LAN_IP>:<APP_HTTP_PORT>/up` (including custom `APP_HTTPS_PORT`) → `301` redirects to `https://$host:<APP_HTTPS_PORT>/up`, while `https://<host>:<APP_HTTPS_PORT>/healthz` returns `200 ok` with no `Strict-Transport-Security` header → AC-4, AC-8
- [ ] Inspect response headers on `/build/*` assets and app pages → `Permissions-Policy: camera=(self)` is present on both → AC-4
- [ ] Confirm `mysql` (`3306`) and `php-fpm` (`9000`) are closed on host interfaces, `mysql_data` + daily logs in `app_storage` survive restarts with `+07:00` DB timezone and non root `bpr_app` user, and migrations do not run automatically on boot → AC-1, AC-6, AC-7, AC-8

## Commands

- [ ] `docker compose config` and `docker compose -f compose.yaml -f compose.dev.yaml config` → clean validation with `DOCKER_SUBNET`, `vite_node_modules`, `host.docker.internal`, `json-file` log rotation, and chained healthchecks → AC-1, AC-2, AC-6, AC-7, AC-8
- [ ] `docker compose exec app php artisan config:cache` + `php artisan test tests/Feature/TrustedProxyTest.php` → `$request->ip()` resolves client LAN IP, `$request->secure()` is `true`, spoofed headers are ignored, and blank `TRUSTED_PROXIES` falls back cleanly → AC-5
- [ ] `docker compose exec app php -r '$s=@fsockopen("host.docker.internal", 9100, $e, $s2, 5); var_dump((bool)$s);'` → outbound port `9100` socket connects within 5s and `BANK_API_CA_CERT` installs into system trust → AC-6

## Acceptance-criteria coverage

- AC-1 covered by manual step 5 and command step 1
- AC-2 covered by manual step 2 and command step 1
- AC-3 covered by manual step 1
- AC-4 covered by manual steps 3 and 4
- AC-5 covered by command step 2
- AC-6 covered by manual step 5 and command steps 1 and 3
- AC-7 covered by manual step 5 and command step 1
- AC-8 covered by manual steps 3 and 5 and command step 1
