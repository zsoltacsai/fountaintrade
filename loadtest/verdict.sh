#!/usr/bin/env bash
set -euo pipefail

KNOWN_SCENARIOS="warmup baseline peak stress feeds sync combined fairness"

usage() {
    echo "Usage: loadtest/verdict.sh <results-dir> [--require \"scenario ...\"]" >&2
    exit 64
}

dir="${1:-}"
[ -d "$dir" ] || usage
shift

required=" "
while [ "$#" -gt 0 ]; do
    case "$1" in
        --require)
            shift
            [ "$#" -gt 0 ] || usage
            for name in $1; do
                case " ${KNOWN_SCENARIOS} " in
                    *" ${name} "*) required="${required}${name} " ;;
                    *) echo "unknown scenario: ${name} (known: ${KNOWN_SCENARIOS})" >&2; exit 64 ;;
                esac
            done
            ;;
        *) usage ;;
    esac
    shift
done
command -v jq >/dev/null 2>&1 || { echo "jq is required" >&2; exit 69; }

pos_p95="${LIMIT_POS_P95_MS:-500}"
pos_failed="${LIMIT_POS_FAILED:-0.01}"
feed_p95="${LIMIT_FEED_P95_MS:-30000}"
sync_p95="${LIMIT_SYNC_P95_MS:-5000}"
other_failed="${LIMIT_FAILED:-0.01}"

failures=0
evaluated=0

report() {
    printf '%-5s %-12s %s\n' "$1" "$2" "$3"
    if [ "$1" = FAIL ]; then
        failures=$((failures + 1))
    fi
    if [ "$1" != SKIP ]; then
        evaluated=$((evaluated + 1))
    fi
}

no_results() {
    case "$required" in
        *" $1 "*) report FAIL "$1" "no results, but this scenario was required" ;;
        *) report SKIP "$1" "no results" ;;
    esac
}

row_check() {
    local scenario="$1" label="$2" p95_limit="$3" failed_limit="$4" file="$dir/$1.json"
    local p95 failed count

    if ! jq -e --arg wanted "$label" '.rows[] | select(.label == $wanted)' "$file" >/dev/null 2>&1; then
        report FAIL "$scenario" "no '$label' row in the results"
        return
    fi

    p95=$(jq -r --arg wanted "$label" '.rows[] | select(.label == $wanted) | .p95' "$file")
    failed=$(jq -r --arg wanted "$label" '.rows[] | select(.label == $wanted) | (.failed // 0)' "$file")
    count=$(jq -r --arg wanted "$label" '.rows[] | select(.label == $wanted) | (.count // 0)' "$file")

    if jq -n -e --argjson p95 "$p95" --argjson limit "$p95_limit" --argjson failed "$failed" --argjson failed_limit "$failed_limit" --argjson count "$count" \
        '$count > 0 and $p95 <= $limit and $failed < $failed_limit' >/dev/null; then
        report PASS "$scenario" "$label: p95 ${p95} ms (limit ${p95_limit}), failed ${failed} (limit ${failed_limit}), ${count} requests"
    else
        report FAIL "$scenario" "$label: p95 ${p95} ms (limit ${p95_limit}), failed ${failed} (limit ${failed_limit}), ${count} requests"
    fi
}

for scenario in baseline peak; do
    if [ -f "$dir/$scenario.json" ]; then
        row_check "$scenario" all "$pos_p95" "$pos_failed"
        dropped=$(jq -r '.dropped // 0' "$dir/$scenario.json")
        if [ "$scenario" = peak ] && [ "$dropped" != 0 ]; then
            report FAIL peak "dropped iterations: ${dropped} (the target rate was not reached)"
        fi
    else
        no_results "$scenario"
    fi
done

if [ -f "$dir/feeds.json" ]; then
    row_check feeds feed "$feed_p95" "$other_failed"
else
    no_results feeds
fi

if [ -f "$dir/sync.json" ]; then
    row_check sync sync "$sync_p95" "$other_failed"
else
    no_results sync
fi

if [ -f "$dir/combined.json" ]; then
    row_check combined pos "$pos_p95" "$pos_failed"
    row_check combined feed "$feed_p95" "$other_failed"
    row_check combined sync "$sync_p95" "$other_failed"
else
    no_results combined
fi

if [ -f "$dir/fairness.json" ]; then
    row_check fairness "pos during noisy neighbour" "$pos_p95" "$pos_failed"
    ratio=$(jq -r '.fairness.ratio // "n/a"' "$dir/fairness.json")
    if [ "$(jq -r '.fairness.ok' "$dir/fairness.json")" = true ]; then
        report PASS fairness "victim p95 during/before = ${ratio}"
    else
        report FAIL fairness "victim p95 during/before = ${ratio} (limit exceeded or not measured)"
    fi
else
    no_results fairness
fi

if [ "$evaluated" -eq 0 ]; then
    echo "no results found in $dir" >&2
    exit 2
fi

if [ "$failures" -gt 0 ]; then
    echo "verdict: FAIL (${failures} failed)"
    exit 1
fi

echo "verdict: PASS"
