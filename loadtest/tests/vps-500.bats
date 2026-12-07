#!/usr/bin/env bats

setup() {
    SCRIPT=$BATS_TEST_DIRNAME/../vps-500.sh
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
    [[ $output == *"+ bash run.sh generate --days=365"* ]]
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
