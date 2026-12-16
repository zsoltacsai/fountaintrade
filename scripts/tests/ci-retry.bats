#!/usr/bin/env bats

setup() {
    RETRY=$(cd -- "$BATS_TEST_DIRNAME/.." && pwd)/ci-retry.sh
    COUNTER=$BATS_TEST_TMPDIR/count
    : >"$COUNTER"
    export FT_CI_RETRY_DELAY=0
}


@test "a command that succeeds runs once" {
    run bash "$RETRY" bash -c "echo x >>'$COUNTER'"
    [ "$status" -eq 0 ]
    [ "$(wc -l <"$COUNTER")" -eq 1 ]
}

@test "a transient failure is retried until the command succeeds" {
    run bash "$RETRY" bash -c "echo x >>'$COUNTER'; [ \$(wc -l <'$COUNTER') -ge 3 ]"
    [ "$status" -eq 0 ]
    [ "$(wc -l <"$COUNTER")" -eq 3 ]
}

@test "a command that keeps failing fails with its own exit code after the last attempt" {
    run bash "$RETRY" bash -c "echo x >>'$COUNTER'; exit 7"
    [ "$status" -eq 7 ]
    [ "$(wc -l <"$COUNTER")" -eq 3 ]
}

@test "the number of attempts is configurable" {
    FT_CI_RETRY_ATTEMPTS=5 run bash "$RETRY" bash -c "echo x >>'$COUNTER'; exit 1"
    [ "$status" -eq 1 ]
    [ "$(wc -l <"$COUNTER")" -eq 5 ]
}

@test "a single attempt does not retry" {
    FT_CI_RETRY_ATTEMPTS=1 run bash "$RETRY" bash -c "echo x >>'$COUNTER'; exit 1"
    [ "$status" -eq 1 ]
    [ "$(wc -l <"$COUNTER")" -eq 1 ]
}

@test "invalid settings and a missing command are usage errors" {
    FT_CI_RETRY_ATTEMPTS=abc run bash "$RETRY" true
    [ "$status" -eq 2 ]
    FT_CI_RETRY_ATTEMPTS=0 run bash "$RETRY" true
    [ "$status" -eq 2 ]
    run bash "$RETRY"
    [ "$status" -eq 2 ]
}
