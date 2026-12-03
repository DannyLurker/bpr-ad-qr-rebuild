#!/usr/bin/env bash
set -euo pipefail

# Prevent Git Bash / MSYS2 from rewriting OpenSSL -subj "/CN=..." into Windows paths (AC-3)
export MSYS_NO_PATHCONV=1

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(cd "${SCRIPT_DIR}/../.." && pwd)"
CA_DIR="${PROJECT_ROOT}/docker/ca"
CERTS_DIR="${PROJECT_ROOT}/docker/certs"

ROTATE_CA=false
ARG_LAN_IP=""
ARG_LAN_HOSTNAME=""

while [ "$#" -gt 0 ]; do
    case "$1" in
        --rotate-ca)
            ROTATE_CA=true
            shift
            ;;
        --ip)
            if [ "$#" -lt 2 ] || [ -z "${2}" ]; then
                echo "Error: --ip requires a non-empty IP address." >&2
                exit 1
            fi
            ARG_LAN_IP="$2"
            shift 2
            ;;
        --hostname)
            if [ "$#" -lt 2 ] || [ -z "${2}" ]; then
                echo "Error: --hostname requires a non-empty hostname." >&2
                exit 1
            fi
            ARG_LAN_HOSTNAME="$2"
            shift 2
            ;;
        -h|--help)
            cat <<'EOF'
Usage: ./docker/scripts/generate-certs.sh [--rotate-ca] [--ip <LAN_IP>] [--hostname <LAN_HOSTNAME>]

Creates an offline root CA in ./docker/ca/ (reused unless --rotate-ca is passed)
and writes server.crt, server.key, and a public copy of ca.crt into ./docker/certs/
with X.509 v3 serverAuth SAN extensions for LAN_IP, LAN_HOSTNAME, localhost, and 127.0.0.1.
EOF
            exit 0
            ;;
        *)
            echo "Unknown option: $1" >&2
            exit 1
            ;;
    esac
done

read_env_docker_value() {
    local key="$1"
    local env_file="${PROJECT_ROOT}/.env.docker"
    if [ ! -f "${env_file}" ]; then
        return 0
    fi
    local line
    line="$(grep -E "^${key}=" "${env_file}" | tail -n 1 || true)"
    line="${line#*=}"
    line="${line%$'\r'}"
    line="${line#\"}"
    line="${line%\"}"
    line="${line#\'}"
    line="${line%\'}"
    printf '%s' "${line}"
}

LAN_IP="${ARG_LAN_IP:-${LAN_IP:-$(read_env_docker_value LAN_IP)}}"
LAN_HOSTNAME="${ARG_LAN_HOSTNAME:-${LAN_HOSTNAME:-$(read_env_docker_value LAN_HOSTNAME)}}"

LAN_IP="${LAN_IP:-127.0.0.1}"
LAN_HOSTNAME="${LAN_HOSTNAME:-localhost}"
LEAF_DAYS="${CERT_DAYS:-825}"
CA_DAYS="${CA_DAYS:-3650}"

mkdir -p "${CA_DIR}" "${CERTS_DIR}"

TMP_DIR="$(mktemp -d)"
trap 'rm -rf "${TMP_DIR}"' EXIT

to_openssl_path() {
    if command -v cygpath >/dev/null 2>&1; then
        cygpath -m "$1"
    else
        printf '%s' "$1"
    fi
}

CA_KEY_OSSL="$(to_openssl_path "${CA_DIR}/ca.key")"
CA_CRT_OSSL="$(to_openssl_path "${CA_DIR}/ca.crt")"
CA_SRL_OSSL="$(to_openssl_path "${CA_DIR}/ca.srl")"
SERVER_KEY_OSSL="$(to_openssl_path "${CERTS_DIR}/server.key")"
SERVER_CRT_OSSL="$(to_openssl_path "${CERTS_DIR}/server.crt")"
SERVER_CSR_OSSL="$(to_openssl_path "${TMP_DIR}/server.csr")"
CA_CNF_OSSL="$(to_openssl_path "${TMP_DIR}/ca.cnf")"
LEAF_CNF_OSSL="$(to_openssl_path "${TMP_DIR}/leaf.cnf")"

if [ "${ROTATE_CA}" = "true" ] || [ ! -f "${CA_DIR}/ca.key" ] || [ ! -f "${CA_DIR}/ca.crt" ]; then
    echo "Generating private root CA in ${CA_DIR}..."
    cat > "${TMP_DIR}/ca.cnf" <<'EOF'
[req]
distinguished_name = req_distinguished_name
x509_extensions = v3_ca
prompt = no

[req_distinguished_name]
O = BPR Agra Dhana
OU = Internal LAN Infrastructure
CN = BPR Internal Root CA

[v3_ca]
basicConstraints = critical, CA:TRUE
keyUsage = critical, digitalSignature, cRLSign, keyCertSign
subjectKeyIdentifier = hash
authorityKeyIdentifier = keyid:always,issuer
EOF

    openssl genrsa -out "${CA_KEY_OSSL}" 4096
    openssl req -x509 -new -nodes \
        -key "${CA_KEY_OSSL}" \
        -sha256 \
        -days "${CA_DAYS}" \
        -out "${CA_CRT_OSSL}" \
        -config "${CA_CNF_OSSL}" \
        -extensions v3_ca
else
    echo "Preserving existing root CA in ${CA_DIR}."
fi

# Deduplicate SAN entries cleanly if LAN_HOSTNAME=localhost or LAN_IP=127.0.0.1
DNS_LIST=("${LAN_HOSTNAME}")
if [ "${LAN_HOSTNAME}" != "localhost" ]; then
    DNS_LIST+=("localhost")
fi

IP_LIST=("${LAN_IP}")
if [ "${LAN_IP}" != "127.0.0.1" ]; then
    IP_LIST+=("127.0.0.1")
fi

cat > "${TMP_DIR}/leaf.cnf" <<EOF
[req]
distinguished_name = req_distinguished_name
req_extensions = v3_req
prompt = no

[req_distinguished_name]
O = BPR Agra Dhana
CN = ${LAN_HOSTNAME}

[v3_req]
basicConstraints = critical, CA:FALSE
keyUsage = critical, digitalSignature, keyEncipherment
extendedKeyUsage = serverAuth
subjectKeyIdentifier = hash
subjectAltName = @alt_names

[alt_names]
EOF

idx=1
for dns in "${DNS_LIST[@]}"; do
    echo "DNS.${idx} = ${dns}" >> "${TMP_DIR}/leaf.cnf"
    idx=$((idx + 1))
done

idx=1
for ip in "${IP_LIST[@]}"; do
    echo "IP.${idx} = ${ip}" >> "${TMP_DIR}/leaf.cnf"
    idx=$((idx + 1))
done

echo "Generating leaf TLS certificate for ${LAN_HOSTNAME} (${LAN_IP})..."
openssl genrsa -out "${SERVER_KEY_OSSL}" 2048
openssl req -new \
    -key "${SERVER_KEY_OSSL}" \
    -out "${SERVER_CSR_OSSL}" \
    -config "${LEAF_CNF_OSSL}"

openssl x509 -req \
    -in "${SERVER_CSR_OSSL}" \
    -CA "${CA_CRT_OSSL}" \
    -CAkey "${CA_KEY_OSSL}" \
    -CAserial "${CA_SRL_OSSL}" \
    -CAcreateserial \
    -out "${SERVER_CRT_OSSL}" \
    -days "${LEAF_DAYS}" \
    -sha256 \
    -extfile "${LEAF_CNF_OSSL}" \
    -extensions v3_req

cp "${CA_DIR}/ca.crt" "${CERTS_DIR}/ca.crt"

chmod 600 "${CA_DIR}/ca.key" "${CERTS_DIR}/server.key" || true
chmod 644 "${CA_DIR}/ca.crt" "${CERTS_DIR}/ca.crt" "${CERTS_DIR}/server.crt" || true

echo "Certificates ready:"
echo "  CA private key : ${CA_DIR}/ca.key (keep offline, never mount into containers)"
echo "  CA certificate : ${CERTS_DIR}/ca.crt"
echo "  Server cert/key: ${CERTS_DIR}/server.crt, ${CERTS_DIR}/server.key"
