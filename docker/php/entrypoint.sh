#!/bin/sh
set -eu

APP_DIR="/var/www/html"

# Ensure required writable directories exist (safe even with fresh named volumes)
mkdir -p \
    "${APP_DIR}/storage/app/public" \
    "${APP_DIR}/storage/framework/cache/data" \
    "${APP_DIR}/storage/framework/sessions" \
    "${APP_DIR}/storage/framework/testing" \
    "${APP_DIR}/storage/framework/views" \
    "${APP_DIR}/storage/logs" \
    "${APP_DIR}/bootstrap/cache"

# Prepare ownership and permissions for non-root appuser
chown -R appuser:appuser "${APP_DIR}/storage" "${APP_DIR}/bootstrap/cache"
chmod -R ug+rwx "${APP_DIR}/storage" "${APP_DIR}/bootstrap/cache"

# Optional bank internal CA trust hook when BANK_API_CA_CERT is mounted (AC-6)
if [ -s /etc/ssl/bank/bank-api-ca.crt ]; then
    cp /etc/ssl/bank/bank-api-ca.crt /usr/local/share/ca-certificates/bank-api-ca.crt
    update-ca-certificates
fi

# Deliberately do NOT run database migrations on container boot.
# Drop privileges from root to appuser and replace PID 1 with php-fpm.
exec su-exec appuser "$@"