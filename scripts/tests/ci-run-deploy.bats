#!/usr/bin/env bats

setup() {
    REPO=$(cd -- "$BATS_TEST_DIRNAME/../.." && pwd)
    BIN=$BATS_TEST_TMPDIR/bin
    mkdir -p "$BIN"
    printf '#!/bin/sh\necho "shellcheck ran"\n' >"$BIN/shellcheck"
    printf '#!/bin/sh\necho "bats $*"\n' >"$BIN/bats"
    chmod +x "$BIN/shellcheck" "$BIN/bats"
    export PATH="$BIN:$PATH"
}

group() {
    (cd "$REPO" && FT_CI_SHARD="$1" sh docker/ci/run.sh deploy)
}

@test "without a shard the deploy step runs the shellcheck and every bats directory" {
    run bash -c "cd '$REPO' && unset FT_CI_SHARD && sh docker/ci/run.sh deploy"
    [ "$status" -eq 0 ]
    [[ "$output" == *"shellcheck ran"* ]]
    for directory in ops/deploy/tests ops/backup/tests ops/release/tests docker/php/tests ops/monitor/tests ops/vps/tests loadtest/tests scripts/tests; do
        [[ "$output" == *"$directory"* ]]
    done
}

@test "the groups together run every bats directory exactly once and the shellcheck in one group only" {
    all=""
    shellchecks=0
    for index in 1 2 3; do
        run group "$index/3"
        [ "$status" -eq 0 ]
        all="$all $(printf '%s\n' "$output" | sed -n 's/^bats //p')"
        if [[ "$output" == *"shellcheck ran"* ]]; then
            shellchecks=$((shellchecks + 1))
        fi
    done
    [ "$shellchecks" -eq 1 ]
    [ "$(printf '%s\n' $all | sort | uniq -d | wc -l)" -eq 0 ]
    [ "$(printf '%s\n' $all | sort | wc -l)" -eq 8 ]
}

@test "a group without a directory still passes" {
    run group 9/9
    [ "$status" -eq 0 ]
}
