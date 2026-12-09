#!/usr/bin/env bats

setup() {
    GATE=$BATS_TEST_DIRNAME/../gen-gate.sh
    LOG=$BATS_TEST_TMPDIR/generate.log
}

@test "a usage error without a log" {
    run "$GATE"

    [ "$status" -eq 64 ]
}

@test "a log without step timings is not a pass" {
    printf 'products 25.6 s\n' >"$LOG"

    run "$GATE" "$LOG"

    [ "$status" -eq 2 ]
}

@test "a steady cost per day passes" {
    {
        printf 'days 10/365 step 80.0     80.0 s\n'
        printf 'days 50/365 step 85.0    420.0 s\n'
        printf 'days 100/365 step 90.0   880.0 s\n'
    } >"$LOG"

    run "$GATE" "$LOG"

    [ "$status" -eq 0 ]
    [[ $output == *PASS* ]]
}

@test "a cost that doubles by day 100 fails" {
    {
        printf 'days 10/365 step 80.0     80.0 s\n'
        printf 'days 100/365 step 170.0  900.0 s\n'
    } >"$LOG"

    run "$GATE" "$LOG"

    [ "$status" -eq 1 ]
    [[ $output == *FAIL* ]]
}

@test "every worker is judged on its own and the slowest decides" {
    {
        printf '[worker of tenant 1] days 10/365 step 40.0     40.0 s\n'
        printf '[worker of tenant 2] days 10/365 step 40.0     40.0 s\n'
        printf '[worker of tenant 1] days 100/365 step 44.0   440.0 s\n'
        printf '[worker of tenant 2] days 100/365 step 90.0   900.0 s\n'
    } >"$LOG"

    run "$GATE" "$LOG"

    [ "$status" -eq 1 ]
}

@test "a short run is judged on its last step" {
    {
        printf 'days 10/20 step 80.0     80.0 s\n'
        printf 'days 20/20 step 84.0    164.0 s\n'
    } >"$LOG"

    run "$GATE" "$LOG"

    [ "$status" -eq 0 ]
}
