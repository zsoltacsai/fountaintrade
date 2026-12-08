#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")"

TIERS_DIR="${LT_TIERS_DIR:-tiers}"
MEMINFO="${LT_MEMINFO:-/proc/meminfo}"
MIN_CPUS=2
MIN_AVAILABLE_MIB=4096
OS_RESERVE_MIB=1024

usage() {
    cat >&2 <<'USAGE'
Usage: loadtest/vps-tier.sh [name] [--dry-run]

Writes loadtest/tiers/<name>.env (default: vps-local) sized for the machine it runs on:
every vCPU is shared by the app, the web server, MariaDB and k6 (there is no spare core for the load generator),
about 1 GiB stays with the operating system and the rest is split between php-fpm (30%), MariaDB and the web server.

Environment: LT_NPROC (override the CPU count), LT_MEMINFO (override /proc/meminfo).
USAGE
    exit 64
}

name=vps-local
dry_run=0

while [ "$#" -gt 0 ]; do
    case "$1" in
        --dry-run) dry_run=1 ;;
        -*) usage ;;
        *) name="$1" ;;
    esac
    shift
done

case "$name" in
    generate | smoke) echo "refusing to overwrite the tier ${name}" >&2; exit 64 ;;
esac

if ! [[ "$name" =~ ^[a-z0-9][a-z0-9-]*$ ]]; then
    echo "invalid tier name: ${name}" >&2
    exit 64
fi

cpus="${LT_NPROC:-$(nproc)}"
total_kib=$(awk '/^MemTotal:/ {print $2}' "$MEMINFO" 2>/dev/null || true)
if ! [[ "$total_kib" =~ ^[0-9]+$ ]]; then
    echo "cannot read the total memory (no MemTotal line in ${MEMINFO}); cannot size the tier" >&2
    exit 75
fi
total_mib=$((total_kib / 1024))
available_mib=$((total_mib - OS_RESERVE_MIB))

if [ "$cpus" -lt "$MIN_CPUS" ] || [ "$available_mib" -lt "$MIN_AVAILABLE_MIB" ]; then
    echo "this machine has ${cpus} vCPU and ${total_mib} MiB; at least ${MIN_CPUS} vCPU and $((MIN_AVAILABLE_MIB + OS_RESERVE_MIB)) MiB are needed" >&2
    exit 75
fi

web_mib=256
app_mib=$((available_mib * 30 / 100))
db_mib=$((available_mib - app_mib - web_mib))
buffer_mib=$((db_mib * 66 / 100))
children=$((cpus * 6))
if [ "$children" -lt 8 ]; then
    children=8
fi
if [ "$children" -gt 48 ]; then
    children=48
fi

content=$(
    cat <<ENV
LT_CPUSET=0-$((cpus - 1))
LT_K6_CPUSET=0-$((cpus - 1))
LT_APP_MEM=${app_mib}m
LT_WEB_MEM=${web_mib}m
LT_DB_MEM=${db_mib}m
LT_DB_BUFFER_POOL=${buffer_mib}M
LT_DB_FLUSH=1
LT_FPM_CHILDREN=${children}
ENV
)

printf '# %s: %s vCPU, %s MiB\n%s\n' "$name" "$cpus" "$total_mib" "$content"

if [ "$dry_run" -eq 0 ]; then
    mkdir -p "$TIERS_DIR"
    printf '%s\n' "$content" >"${TIERS_DIR}/${name}.env"
    echo "wrote ${TIERS_DIR}/${name}.env"
fi
