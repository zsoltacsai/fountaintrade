#!/usr/bin/env bash
set -euo pipefail

usage() {
    echo "Usage: loadtest/gen-gate.sh <generate-log> [--limit 1.5] [--at 100]" >&2
    exit 64
}

log="${1:-}"
[ -f "$log" ] || usage
shift

limit=1.5
at=100

while [ "$#" -gt 0 ]; do
    case "$1" in
        --limit)
            shift
            [ "$#" -gt 0 ] || usage
            limit="$1"
            ;;
        --at)
            shift
            [ "$#" -gt 0 ] || usage
            at="$1"
            ;;
        *) usage ;;
    esac
    shift
done

awk -v limit="$limit" -v at="$at" '
    {
        if (match($0, /days [0-9]+\/[0-9]+ step [0-9.]+/) == 0) next
        record = substr($0, RSTART, RLENGTH)
        split(record, part, /[ \/]/)
        day = part[2] + 0
        step = part[5] + 0
        worker = "single"
        if (match($0, /\[worker of tenant [0-9]+\]/)) worker = substr($0, RSTART, RLENGTH)
        if (!(worker in first)) first[worker] = step
        if (day <= at) { later[worker] = step; laterday[worker] = day }
    }
    END {
        if (length(first) == 0) { print "no step timings found in the log" > "/dev/stderr"; exit 2 }
        failed = 0
        printf "%-28s %12s %12s %8s\n", "worker", "first 10 d", "day ref", "ratio"
        for (w in first) {
            ratio = first[w] > 0 ? later[w] / first[w] : 0
            printf "%-28s %10.1f s %7.1f s@%d %7.2fx\n", w, first[w], later[w], laterday[w], ratio
            if (ratio > limit) failed = 1
        }
        if (failed) { print "FAIL: the cost of a day grows more than " limit "x"; exit 1 }
        print "PASS: the cost of a day stays within " limit "x of the first ten days"
    }' "$log"
