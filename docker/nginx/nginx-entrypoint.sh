#!/bin/sh
set -eu

APP_HTTPS_PORT="${APP_HTTPS_PORT:-443}"
LAN_HOSTNAME="${LAN_HOSTNAME:-localhost}"
LAN_IP="${LAN_IP:-127.0.0.1}"

if [ "${APP_HTTPS_PORT}" = "443" ]; then
    HTTPS_REDIRECT_PORT=""
else
    HTTPS_REDIRECT_PORT=":${APP_HTTPS_PORT}"
fi

export APP_HTTPS_PORT HTTPS_REDIRECT_PORT LAN_HOSTNAME LAN_IP

if [ ! -f /etc/nginx/certs/server.crt ] || [ ! -f /etc/nginx/certs/server.key ]; then
    echo "ERROR: Missing TLS certificate files in /etc/nginx/certs (server.crt / server.key)." >&2
    echo "Run ./docker/scripts/generate-certs.sh before starting nginx." >&2
    exit 1
fi

# Filtered envsubst: ONLY replace template vars, leaving Nginx $host/$remote_addr untouched
envsubst '${APP_HTTPS_PORT} ${HTTPS_REDIRECT_PORT} ${LAN_HOSTNAME} ${LAN_IP}' \
    < /etc/nginx/templates/default.conf.template \
    > /etc/nginx/conf.d/default.conf

# Fail fast if rendered Nginx config has any syntax issue
nginx -t

exec "$@"