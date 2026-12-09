#!/usr/bin/env bash
set -euo pipefail

export MSYS_NO_PATHCONV=1

cd "$(dirname "$0")"

DEFAULT_SCENARIOS=(warmup baseline peak stress feeds sync combined fairness)
MIN_FREE_GIB="${LT_MIN_FREE_GIB:-70}"
GEN_WORKERS="${LT_GEN_WORKERS:-8}"

usage() {
    cat >&2 <<'USAGE'
Usage: loadtest/vps-500.sh <tier> [--skip-generate] [--keep] [--dry-run] [--scenarios "a b c"]

  <tier>             a file in loadtest/tiers (without .env), e.g. vps-4c-8g
  --skip-generate    reuse the 500-tenant data set already in the volume
  --keep             do not delete the stack and its volume afterwards
  --dry-run          print the steps without running anything
  --scenarios "..."  default: warmup baseline peak stress feeds sync combined fairness

Generates the 500-tenant data set (365 days) with LT_GEN_WORKERS parallel workers (default 8) and stops
when the cost of a day grows more than 1.5x (gen-gate.sh), runs every scenario against the tier's limits,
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

[ "${#scenarios[@]}" -gt 0 ] || usage

for scenario in "${scenarios[@]}"; do
    case "$scenario" in
        warmup | baseline | peak | stress | feeds | sync | combined | fairness) ;;
        *)
            echo "unknown scenario: ${scenario} (known: ${DEFAULT_SCENARIOS[*]})" >&2
            exit 64
            ;;
    esac
done

run() {
    echo "+ $*"
    if [ "$dry_run" -eq 0 ]; then
        "$@"
    fi
}

run_logged() {
    local log="$1"
    shift
    echo "+ $* | tee ${log}"
    if [ "$dry_run" -eq 0 ]; then
        mkdir -p "$(dirname "$log")"
        "$@" 2>&1 | tee "$log"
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

}

cpuset_of() {
    local name="$1" value="${!1:-}"
    if [ -z "$value" ]; then
        value=$(grep -E "^${name}=" "tiers/${tier}.env" | tail -n 1 | cut -d= -f2- || true)
    fi
    printf '%s' "$value"
}

highest_cpu() {
    local part highest=0 upper
    local -a parts
    IFS=, read -r -a parts <<<"$1"
    for part in "${parts[@]}"; do
        upper="${part##*-}"
        if [ "$upper" -gt "$highest" ]; then
            highest="$upper"
        fi
    done
    echo "$highest"
}

check_cpusets() {
    local cpus="${LT_NPROC:-$(nproc)}" name value
    for name in LT_CPUSET LT_K6_CPUSET; do
        value="$(cpuset_of "$name")"
        if [ -z "$value" ]; then
            echo "tier ${tier} does not define ${name} (tiers/${tier}.env)" >&2
            exit 75
        fi
        if ! [[ $value =~ ^[0-9]+(-[0-9]+)?(,[0-9]+(-[0-9]+)?)*$ ]]; then
            echo "tier ${tier}: ${name}=${value} is not a CPU list (e.g. 0-3 or 0,2)" >&2
            exit 75
        fi
        if [ "$(highest_cpu "$value")" -ge "$cpus" ]; then
            if [ "$name" = LT_K6_CPUSET ]; then
                echo "tier ${tier} pins the k6 container to CPUs ${value}, but this machine has ${cpus} (0-$((cpus - 1))); the container would not start. With no spare cores k6 shares them with the stack: LT_K6_CPUSET=0-$((cpus - 1)) bash vps-500.sh ${tier}" >&2
            else
                echo "tier ${tier} pins the stack to CPUs ${value}, but this machine has ${cpus} (0-$((cpus - 1))); pick a tier that fits this machine" >&2
            fi
            exit 75
        fi
    done
}

check_cpusets

if [ "$dry_run" -eq 0 ]; then
    preflight
fi

started=$(date +%s)

run bash run.sh build

if [ "$skip_generate" -eq 0 ]; then
    run_logged "results/${tier}/generate.log" bash run.sh generate --days=365 --workers="$GEN_WORKERS"
    run bash gen-gate.sh "results/${tier}/generate.log"
fi

run bash run.sh measure "$tier" "${scenarios[@]}"

verdict_status=0
if [ "$dry_run" -eq 0 ]; then
    bash verdict.sh "results/${tier}" --require "${scenarios[*]}" | tee "results/${tier}/verdict.txt" || verdict_status=$?
else
    echo "+ bash verdict.sh results/${tier} --require \"${scenarios[*]}\" | tee results/${tier}/verdict.txt"
fi

if [ "$keep" -eq 0 ]; then
    run bash run.sh down
fi

echo "total wall time: $(( $(date +%s) - started )) s, verdict exit status: ${verdict_status}"
exit "$verdict_status"
