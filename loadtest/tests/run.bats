#!/usr/bin/env bats

setup() {
    RUN=$BATS_TEST_DIRNAME/../run.sh
}

@test "measure refuses a misspelled scenario before touching docker" {
    run "$RUN" measure vps-4c-8g baseline pek

    [ "$status" -eq 64 ]
    [[ $output == *"unknown scenario: pek"* ]]
}

@test "k6 refuses an unknown scenario" {
    run "$RUN" k6 smoke bogus

    [ "$status" -eq 64 ]
    [[ $output == *"unknown scenario: bogus"* ]]
}

@test "measure refuses an unknown tier" {
    run "$RUN" measure nope baseline

    [ "$status" -eq 64 ]
    [[ $output == *"unknown tier: nope"* ]]
}
