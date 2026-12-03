# Changelog

All notable changes to this project will be documented in this file.

## [0.1.0] - 2026-12-03

### Added

- Multi-stage Docker runtime (`Dockerfile`) with `composer`, `assets` (`pnpm@12` + Wayfinder + Vite), `app` (`php:8.4-fpm-alpine` with `su-exec` and `appuser`), and `nginx` (`nginx:alpine`) targets.
- Production and development Docker Compose orchestration (`compose.yaml`, `compose.dev.yaml`) with MySQL 8.4 (`utf8mb4_unicode_ci`, `+07:00`), chained healthchecks, isolated `vite_node_modules` volume, `docker/php/dev-opcache.ini`, and HTTPS Vite HMR proxy (`docker/nginx/dev-vite.conf`).
- Internal LAN TLS provisioning script (`docker/scripts/generate-certs.sh`) creating an offline root CA in `docker/ca/` and X.509 v3 SAN leaf certificates in `docker/certs/` with Windows Git Bash support.
- Nginx TLS 1.2/1.3 reverse-proxy configuration (`docker/nginx/default.conf.template`, `security-headers.conf`, `nginx-entrypoint.sh`) with FastCGI forwarding, header spoofing protection, `Permissions-Policy: camera=(self)`, and no HSTS.
- Laravel `TrustProxies` configuration (`config/trustedproxy.php`, `bootstrap/app.php`), Inertia SSR toggle (`config/inertia.php`), `.env.docker.example`, and automated Pest tests (`tests/Feature/TrustedProxyTest.php`, `tests/Feature/InertiaConfigTest.php`).
- Docker, Nginx & LAN HTTPS operations guide (`docs/guides/docker-nginx-https.md`).
