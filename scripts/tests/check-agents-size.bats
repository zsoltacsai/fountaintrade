#!/usr/bin/env bats

bats_require_minimum_version 1.5.0

setup() {
    SCRIPT=$(cd -- "$BATS_TEST_DIRNAME/.." && pwd)/check-agents-size.sh
    TREE=$BATS_TEST_TMPDIR/tree
    mkdir -p "$TREE/modules/Alpha" "$TREE/modules/Beta/nested"
}

fill() {
    head -c "$2" /dev/zero | tr '\0' 'a' >"$1"
}

@test "a root within the limit and short chains pass" {
    fill "$TREE/AGENTS.md" 600
    fill "$TREE/modules/Alpha/AGENTS.md" 100
    run "$SCRIPT" --root "$TREE" --limit 1000
    [ "$status" -eq 0 ]
    [[ "$output" == *"OK: root 600 of 1000 bytes, 0 chain warning(s)"* ]]
}

@test "a root over the limit fails" {
    fill "$TREE/AGENTS.md" 1001
    run -1 "$SCRIPT" --root "$TREE" --limit 1000
    [[ "$output" == *"over the 1000 byte limit by 1"* ]]
}

@test "a module chain over the limit only warns" {
    fill "$TREE/AGENTS.md" 900
    fill "$TREE/modules/Alpha/AGENTS.md" 200
    fill "$TREE/modules/Beta/AGENTS.md" 50
    run "$SCRIPT" --root "$TREE" --limit 1000
    [ "$status" -eq 0 ]
    [[ "$output" == *"modules/Alpha/AGENTS.md is 1100 bytes"* ]]
    [[ "$output" == *"1 chain warning(s)"* ]]
}

@test "strict mode turns a chain warning into a failure" {
    fill "$TREE/AGENTS.md" 900
    fill "$TREE/modules/Alpha/AGENTS.md" 200
    run -1 "$SCRIPT" --root "$TREE" --limit 1000 --strict
    [[ "$output" == *"modules/Alpha/AGENTS.md is 1100 bytes"* ]]
}

@test "a nested AGENTS.md chain includes every ancestor" {
    fill "$TREE/AGENTS.md" 500
    fill "$TREE/modules/Beta/AGENTS.md" 300
    fill "$TREE/modules/Beta/nested/AGENTS.md" 300
    run "$SCRIPT" --root "$TREE" --limit 1000
    [ "$status" -eq 0 ]
    [[ "$output" == *"modules/Beta/nested/AGENTS.md is 1100 bytes"* ]]
}

@test "a missing root file or a bad limit is a usage error" {
    run -2 "$SCRIPT" --root "$TREE"
    fill "$TREE/AGENTS.md" 10
    run -2 "$SCRIPT" --root "$TREE" --limit abc
}
