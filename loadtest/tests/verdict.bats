#!/usr/bin/env bats

setup() {
    VERDICT=$BATS_TEST_DIRNAME/../verdict.sh
    RESULTS=$BATS_TEST_TMPDIR/results
    mkdir -p "$RESULTS"
}

row() {
    jq -n --arg name "$1" --argjson p95 "$2" --argjson failed "$3" --argjson count "${4:-1000}" '{"label": $name, count: $count, p50: 10, p95: $p95, p99: 100, max: 200, failed: $failed}'
}

write_results() {
    local name=$1 dropped=$2
    shift 2
    jq -n --argjson dropped "$dropped" --argjson rows "$(printf '%s\n' "$@" | jq -s .)" '{dropped: $dropped, rows: $rows}' >"$RESULTS/$name.json"
}

@test "a usage error without a directory" {
    run "$VERDICT"

    [ "$status" -eq 64 ]
}

@test "an empty results directory is not a pass" {
    run "$VERDICT" "$RESULTS"

    [ "$status" -eq 2 ]
}

@test "baseline and peak within the limits pass" {
    write_results baseline 0 "$(row all 40 0)"
    write_results peak 0 "$(row all 320 0.001)"

    run "$VERDICT" "$RESULTS"

    [ "$status" -eq 0 ]
    [[ $output == *"PASS  peak"* ]]
    [[ $output == *"verdict: PASS"* ]]
}

@test "a slow peak fails" {
    write_results peak 0 "$(row all 2379 0.0006)"

    run "$VERDICT" "$RESULTS"

    [ "$status" -eq 1 ]
    [[ $output == *"FAIL  peak"* ]]
}

@test "dropped iterations fail the peak even when the latency is fine" {
    write_results peak 33003 "$(row all 90 0)"

    run "$VERDICT" "$RESULTS"

    [ "$status" -eq 1 ]
    [[ $output == *"dropped iterations: 33003"* ]]
}

@test "an error rate over the limit fails" {
    write_results baseline 0 "$(row all 30 0.02)"

    run "$VERDICT" "$RESULTS"

    [ "$status" -eq 1 ]
}

@test "the combined scenario judges the pos, feed and sync rows separately" {
    write_results combined 0 "$(row pos 200 0)" "$(row feed 12000 0)" "$(row sync 900 0)"

    run "$VERDICT" "$RESULTS"

    [ "$status" -eq 0 ]

    write_results combined 0 "$(row pos 200 0)" "$(row feed 45000 0)" "$(row sync 900 0)"

    run "$VERDICT" "$RESULTS"

    [ "$status" -eq 1 ]
    [[ $output == *"FAIL  combined     feed"* ]]
}

@test "a missing row is a failure" {
    write_results combined 0 "$(row pos 200 0)"

    run "$VERDICT" "$RESULTS"

    [ "$status" -eq 1 ]
    [[ $output == *"no 'feed' row"* ]]
}

@test "the fairness verdict needs the ratio within the limit" {
    jq -n --argjson rows "$(printf '%s\n' "$(row 'pos during noisy neighbour' 300 0)" | jq -s .)" '{dropped: 0, rows: $rows, fairness: {ratio: 1.2, ok: true}}' >"$RESULTS/fairness.json"

    run "$VERDICT" "$RESULTS"

    [ "$status" -eq 0 ]

    jq -n --argjson rows "$(printf '%s\n' "$(row 'pos during noisy neighbour' 300 0)" | jq -s .)" '{dropped: 0, rows: $rows, fairness: {ratio: 3.4, ok: false}}' >"$RESULTS/fairness.json"

    run "$VERDICT" "$RESULTS"

    [ "$status" -eq 1 ]
    [[ $output == *"3.4"* ]]
}

@test "the limits can be overridden from the environment" {
    write_results peak 0 "$(row all 800 0)"

    LIMIT_POS_P95_MS=1000 run "$VERDICT" "$RESULTS"

    [ "$status" -eq 0 ]
}

@test "a required scenario without results fails instead of being skipped" {
    write_results baseline 0 "$(row all 40 0)"

    run "$VERDICT" "$RESULTS" --require "baseline peak feeds"

    [ "$status" -eq 1 ]
    [[ $output == *"FAIL  peak"*"was required"* ]]
    [[ $output == *"FAIL  feeds"*"was required"* ]]
    [[ $output == *"PASS  baseline"* ]]
}

@test "without --require a missing scenario is still skipped" {
    write_results baseline 0 "$(row all 40 0)"

    run "$VERDICT" "$RESULTS"

    [ "$status" -eq 0 ]
    [[ $output == *"SKIP  peak"* ]]
}

@test "scenarios that are not required stay skipped" {
    write_results baseline 0 "$(row all 40 0)"

    run "$VERDICT" "$RESULTS" --require "baseline"

    [ "$status" -eq 0 ]
    [[ $output == *"SKIP  sync"* ]]
}

@test "an unknown required scenario is a usage error" {
    write_results baseline 0 "$(row all 40 0)"

    run "$VERDICT" "$RESULTS" --require "baseline pek"

    [ "$status" -eq 64 ]
    [[ $output == *"unknown scenario: pek"* ]]
}

@test "an empty directory with required scenarios fails rather than reporting no results" {
    run "$VERDICT" "$RESULTS" --require "peak"

    [ "$status" -eq 1 ]
    [[ $output == *"FAIL  peak"* ]]
}
