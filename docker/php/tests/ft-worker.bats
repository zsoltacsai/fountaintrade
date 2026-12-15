#!/usr/bin/env bats

bats_require_minimum_version 1.5.0

setup() {
    export WORKER_LOG=$BATS_TEST_TMPDIR/worker.log
    export QUEUE_WORKER_ARTISAN=$BATS_TEST_DIRNAME/stubs/artisan
    export QUEUE_WORKER_RESPAWN_DELAY=0.1
    : >"$WORKER_LOG"
    WORKER=$BATS_TEST_DIRNAME/../ft-worker
}

started() {
    grep -c '^start' "$WORKER_LOG" || true
}

wait_for_starts() {
    local expected=$1 i
    for i in $(seq 1 100); do
        if [[ $(started) -ge $expected ]]; then
            return 0
        fi
        sleep 0.1
    done
    return 1
}

@test "every group starts its own number of processes with its own queues" {
    export QUEUE_WORKERS='critical,default:2;invoicing;channels,feeds,ai:3'

    "$WORKER" 2>/dev/null &
    local pid=$!
    wait_for_starts 6

    kill -TERM "$pid"
    wait "$pid"

    [ "$(grep -c '^start.*--queue=critical,default ' "$WORKER_LOG")" -eq 2 ]
    [ "$(grep -c '^start.*--queue=invoicing ' "$WORKER_LOG")" -eq 1 ]
    [ "$(grep -c '^start.*--queue=channels,feeds,ai ' "$WORKER_LOG")" -eq 3 ]
    grep -q -- '--sleep=3 --tries=3 --max-time=3600' "$WORKER_LOG"
}

@test "a termination signal is forwarded to every worker and the supervisor exits cleanly" {
    export QUEUE_WORKERS='critical;mail'

    "$WORKER" 2>/dev/null &
    local pid=$!
    wait_for_starts 2

    kill -TERM "$pid"
    local code=0
    wait "$pid" || code=$?

    [ "$code" -eq 0 ]
    [ "$(grep -c '^term' "$WORKER_LOG")" -eq 2 ]
    ! kill -0 "$pid" 2>/dev/null
}

@test "a worker that ends by max-time is started again" {
    export QUEUE_WORKERS='critical' WORKER_EXIT_AFTER=0.2

    "$WORKER" 2>/dev/null &
    local pid=$!
    wait_for_starts 3

    kill -TERM "$pid"
    wait "$pid"

    [ "$(started)" -ge 3 ]
}

@test "the tuning variables reach the worker command" {
    export QUEUE_WORKERS='feeds' QUEUE_WORKER_TRIES=1 QUEUE_WORKER_MAX_TIME=600 QUEUE_WORKER_SLEEP=5

    "$WORKER" 2>/dev/null &
    local pid=$!
    wait_for_starts 1

    kill -TERM "$pid"
    wait "$pid"

    grep -q -- '--queue=feeds --sleep=5 --tries=1 --max-time=600' "$WORKER_LOG"
}

@test "an invalid specification is refused before anything starts" {
    export QUEUE_WORKERS='critical;mail:0'
    run "$WORKER"
    [ "$status" -eq 2 ]
    [[ $output == *"invalid process count"* ]]

    export QUEUE_WORKERS='crit ical;$(touch /tmp/x)'
    run "$WORKER"
    [ "$status" -eq 2 ]

    export QUEUE_WORKERS=';'
    run "$WORKER"
    [ "$status" -eq 2 ]
    [ "$(started)" -eq 0 ]
}

@test "a worker that keeps failing right after the start is given up after the configured number of tries" {
    export QUEUE_WORKERS='critical' WORKER_EXIT_AFTER=0 WORKER_EXIT_CODE=1
    export QUEUE_WORKER_MAX_FAST_FAILURES=3 QUEUE_WORKER_MIN_UPTIME=5

    local code=0
    "$WORKER" 2>"$BATS_TEST_TMPDIR/err.log" || code=$?

    [ "$code" -eq 1 ]
    [ "$(started)" -eq 3 ]
    grep -q "giving up" "$BATS_TEST_TMPDIR/err.log"
}

@test "a worker that exits cleanly right after the start is not counted as a failure" {
    export QUEUE_WORKERS='critical' WORKER_EXIT_AFTER=0 WORKER_EXIT_CODE=0
    export QUEUE_WORKER_MAX_FAST_FAILURES=2 QUEUE_WORKER_MIN_UPTIME=5

    "$WORKER" 2>/dev/null &
    local pid=$!
    wait_for_starts 5

    kill -TERM "$pid"
    wait "$pid"

    [ "$(started)" -ge 5 ]
}

@test "every worker gets an explicit job timeout that can be tuned" {
    export QUEUE_WORKERS='critical'

    "$WORKER" 2>/dev/null &
    local pid=$!
    wait_for_starts 1
    kill -TERM "$pid"
    wait "$pid"

    grep -q -- '--max-time=3600 --timeout=60' "$WORKER_LOG"

    : >"$WORKER_LOG"
    export QUEUE_WORKER_TIMEOUT=240

    "$WORKER" 2>/dev/null &
    pid=$!
    wait_for_starts 1
    kill -TERM "$pid"
    wait "$pid"

    grep -q -- '--timeout=240' "$WORKER_LOG"
}
