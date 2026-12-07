#!/usr/bin/env bash
set -euo pipefail

export MSYS_NO_PATHCONV=1

cd "$(dirname "$0")"

DEFAULT_SCENARIOS=(warmup baseline peak stress feeds sync combined fairness)
MIN_FREE_GIB="${LT_MIN_FREE_GIB:-70}"

usage() {
    cat >&2 <<'USAGE'
Usage: loadtest/vps-500.sh <tier> [--skip-generate] [--keep] [--dry-run] [--scenarios "a b c"]

  <tier>             a file in loadtest/tiers (without .env), e.g. vps-4c-8g
  --skip-generate    reuse the 500-tenant data set already in the volume
  --keep             do not delete the stack and its volume afterwards
  --dry-run          print the steps without running anything
  --scenarios "..."  default: warmup baseline peak stress feeds sync combined fairness

Generates the 500-tenant data set (365 days), runs every scenario against the tier's limits,
writes loadtest/results/<tier>/verdict.txt and exits non-zero when a threshold is exceeded.
USAGE
    exit 64
}

tier="${1:-}"
[ -n "$tier" ] || usage
shift

skip_generate=0
keep=0
dry_run=0
scenarios=("${DEFAULT_SCENARIOS[@]}")

while [ "$#" -gt 0 ]; do
    case "$1" in
        --skip-generate) skip_generate=1 ;;
        --keep) keep=1 ;;
        --dry-run) dry_run=1 ;;
        --scenarios)
            shift
            [ "$#" -gt 0 ] || usage
            read -r -a scenarios <<<"$1"
            ;;
        *) usage ;;
    esac
    shift
done

if [ ! -f "tiers/${tier}.env" ] || [ "$tier" = generate ]; then
    echo "unknown tier: ${tier}" >&2
    exit 64
fi

run() {
    echo "+ $*"
    if [ "$dry_run" -eq 0 ]; then
        "$@"
    fi
}

preflight() {
    command -v docker >/dev/null 2>&1 || { echo "docker is required" >&2; exit 69; }
    docker compose version >/dev/null 2>&1 || { echo "docker compose is required" >&2; exit 69; }
    command -v jq >/dev/null 2>&1 || { echo "jq is required" >&2; exit 69; }

    local free_gib
    free_gib=$(df -BG --output=avail . | tail -1 | tr -dc '0-9')
    if [ "${free_gib:-0}" -lt "$MIN_FREE_GIB" ]; then
        echo "only ${free_gib} GiB free here; the 500-tenant data set needs about ${MIN_FREE_GIB} GiB (data, indexes, redo log, image layers)" >&2
        exit 75
    fi

    local cpuset cpus
    cpuset=$(grep -E '^LT_CPUSET=' "tiers/${tier}.env" | cut -d= -f2)
    cpus=$(nproc)
    if [ "${cpuset##*-}" -ge "$cpus" ]; then
        echo "tier ${tier} pins CPUs ${cpuset}, but this machine has ${cpus}" >&2
        exit 75
    fi
}

if [ "$dry_run" -eq 0 ]; then
    preflight
fi

started=$(date +%s)

run bash run.sh build

if [ "$skip_generate" -eq 0 ]; then
    run bash run.sh generate --days=365
fi

run bash run.sh measure "$tier" "${scenarios[@]}"

verdict_status=0
if [ "$dry_run" -eq 0 ]; then
    bash verdict.sh "results/${tier}" | tee "results/${tier}/verdict.txt" || verdict_status=$?
else
    echo "+ bash verdict.sh results/${tier} | tee results/${tier}/verdict.txt"
fi

if [ "$keep" -eq 0 ]; then
    run bash run.sh down
fi

echo "total wall time: $(( $(date +%s) - started )) s, verdict exit status: ${verdict_status}"
exit "$verdict_status"
