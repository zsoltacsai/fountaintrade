#!/usr/bin/env bats

setup() {
    SCRIPT=$BATS_TEST_DIRNAME/../vps-500.sh
    export LT_NPROC=16
}

@test "a missing tier is a usage error" {
    run "$SCRIPT"

    [ "$status" -eq 64 ]
}

@test "an unknown tier is refused" {
    run "$SCRIPT" nope --dry-run

    [ "$status" -eq 64 ]
    [[ $output == *"unknown tier: nope"* ]]
}

@test "the generate tier cannot be measured" {
    run "$SCRIPT" generate --dry-run

    [ "$status" -eq 64 ]
}

@test "a dry run lists the build, the 500-tenant generation, every scenario, the verdict and the clean-up" {
    run "$SCRIPT" vps-4c-8g --dry-run

    [ "$status" -eq 0 ]
    [[ $output == *"+ bash run.sh build"* ]]
    [[ $output == *"+ bash run.sh generate --days=365 --workers=8"* ]]
    [[ $output == *"+ bash gen-gate.sh results/vps-4c-8g/generate.log"* ]]
    [[ $output == *"+ bash run.sh measure vps-4c-8g warmup baseline peak stress feeds sync combined fairness"* ]]
    [[ $output == *"bash verdict.sh results/vps-4c-8g"* ]]
    [[ $output == *"+ bash run.sh down"* ]]
}

@test "the options skip the generation, choose the scenarios and keep the stack" {
    run "$SCRIPT" vps-6c-12g --dry-run --skip-generate --keep --scenarios "combined fairness"

    [ "$status" -eq 0 ]
    [[ $output != *"run.sh generate"* ]]
    [[ $output == *"run.sh measure vps-6c-12g combined fairness"* ]]
    [[ $output != *"run.sh down"* ]]
}

@test "an unknown option is a usage error" {
    run "$SCRIPT" vps-4c-8g --bogus

    [ "$status" -eq 64 ]
}

make_tier() {
    TIERS=$BATS_TEST_TMPDIR/work
    mkdir -p "$TIERS/tiers" "$TIERS/results"
    cp "$BATS_TEST_DIRNAME"/../vps-500.sh "$TIERS/"
    printf '%s\n' "$@" >"$TIERS/tiers/custom.env"
}

@test "the shipped vps tiers fit a machine of their own size" {
    LT_NPROC=4 run "$SCRIPT" vps-4c-8g --dry-run
    [ "$status" -eq 0 ]

    LT_NPROC=6 run "$SCRIPT" vps-6c-12g --dry-run
    [ "$status" -eq 0 ]
}

@test "a k6 cpuset beyond the machine's cores is refused with the way out" {
    make_tier LT_CPUSET=0-3 LT_K6_CPUSET=4-7

    LT_NPROC=4 run "$TIERS/vps-500.sh" custom --dry-run

    [ "$status" -eq 75 ]
    [[ $output == *"pins the k6 container to CPUs 4-7"* ]]
    [[ $output == *"LT_K6_CPUSET=0-3 bash vps-500.sh custom"* ]]
}

@test "the stack cpuset beyond the machine's cores is refused" {
    make_tier LT_CPUSET=0-7 LT_K6_CPUSET=0-1

    LT_NPROC=4 run "$TIERS/vps-500.sh" custom --dry-run

    [ "$status" -eq 75 ]
    [[ $output == *"pins the stack to CPUs 0-7"* ]]
}

@test "a cpuset list with commas is judged by its highest CPU" {
    make_tier LT_CPUSET=0,2 LT_K6_CPUSET=1,5

    LT_NPROC=4 run "$TIERS/vps-500.sh" custom --dry-run

    [ "$status" -eq 75 ]
    [[ $output == *"CPUs 1,5"* ]]
}

@test "a missing cpuset is a clear error, not a silent exit" {
    make_tier LT_CPUSET=0-3

    LT_NPROC=8 run "$TIERS/vps-500.sh" custom --dry-run

    [ "$status" -eq 75 ]
    [[ $output == *"does not define LT_K6_CPUSET"* ]]
}

@test "a malformed cpuset is refused" {
    make_tier LT_CPUSET=0-3 LT_K6_CPUSET=four

    LT_NPROC=8 run "$TIERS/vps-500.sh" custom --dry-run

    [ "$status" -eq 75 ]
    [[ $output == *"not a CPU list"* ]]
}

@test "the environment overrides the tier's cpuset" {
    make_tier LT_CPUSET=0-3 LT_K6_CPUSET=4-7

    LT_NPROC=4 LT_K6_CPUSET=0-3 run "$TIERS/vps-500.sh" custom --dry-run

    [ "$status" -eq 0 ]
}

@test "a misspelled scenario is refused before anything runs" {
    run "$SCRIPT" vps-4c-8g --dry-run --scenarios "baseline pek"

    [ "$status" -eq 64 ]
    [[ $output == *"unknown scenario: pek"* ]]
    [[ $output != *"+ bash run.sh"* ]]
}

@test "an empty scenario list is a usage error" {
    run "$SCRIPT" vps-4c-8g --dry-run --scenarios ""

    [ "$status" -eq 64 ]
}

@test "the verdict requires every scenario that was asked for" {
    run "$SCRIPT" vps-4c-8g --dry-run --scenarios "combined fairness"

    [ "$status" -eq 0 ]
    [[ $output == *'bash verdict.sh results/vps-4c-8g --require "combined fairness"'* ]]
}

@test "the number of generator workers can be chosen" {
    LT_GEN_WORKERS=6 run "$SCRIPT" vps-4c-8g --dry-run

    [ "$status" -eq 0 ]
    [[ $output == *"run.sh generate --days=365 --workers=6"* ]]
}

@test "skipping the generation skips its gate too" {
    run "$SCRIPT" vps-4c-8g --dry-run --skip-generate

    [ "$status" -eq 0 ]
    [[ $output != *"gen-gate.sh"* ]]
}
