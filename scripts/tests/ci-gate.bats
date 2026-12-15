#!/usr/bin/env bats

setup() {
    GATE=$(cd -- "$BATS_TEST_DIRNAME/.." && pwd)/ci-gate.sh
    export PLAN_RESULT=success PLAN_REUSE=false PLAN_HEAVY=true PLAN_COMPAT=true
    export LINT_RESULT=success STATIC_RESULT=success TESTS_RESULT=success FRONTEND_RESULT=success DEPLOY_RESULT=success COMPAT_RESULT=success
}

@test "a full run is green when every job succeeded" {
    run bash "$GATE"
    [ "$status" -eq 0 ]
    [[ "$output" == *"the gate is green"* ]]
}

@test "a failed job fails the gate" {
    TESTS_RESULT=failure run bash "$GATE"
    [ "$status" -eq 1 ]
}

@test "a cancelled job fails the gate" {
    DEPLOY_RESULT=cancelled run bash "$GATE"
    [ "$status" -eq 1 ]
}

@test "a job that was skipped although the plan wanted it fails the gate" {
    COMPAT_RESULT=skipped run bash "$GATE"
    [ "$status" -eq 1 ]
}

@test "compat may be skipped when the plan says no migration change" {
    PLAN_COMPAT=false COMPAT_RESULT=skipped run bash "$GATE"
    [ "$status" -eq 0 ]
}

@test "compat that ran although the plan skipped it fails the gate" {
    PLAN_COMPAT=false run bash "$GATE"
    [ "$status" -eq 1 ]
}

@test "a documentation-only run needs lint and skips the heavy jobs" {
    PLAN_HEAVY=false PLAN_COMPAT=false STATIC_RESULT=skipped TESTS_RESULT=skipped FRONTEND_RESULT=skipped DEPLOY_RESULT=skipped COMPAT_RESULT=skipped run bash "$GATE"
    [ "$status" -eq 0 ]
}

@test "a documentation-only run still fails when lint fails" {
    PLAN_HEAVY=false PLAN_COMPAT=false LINT_RESULT=failure STATIC_RESULT=skipped TESTS_RESULT=skipped FRONTEND_RESULT=skipped DEPLOY_RESULT=skipped COMPAT_RESULT=skipped run bash "$GATE"
    [ "$status" -eq 1 ]
}

@test "a documentation-only run fails when a heavy job ran anyway" {
    PLAN_HEAVY=false PLAN_COMPAT=false COMPAT_RESULT=skipped STATIC_RESULT=skipped TESTS_RESULT=skipped FRONTEND_RESULT=skipped run bash "$GATE"
    [ "$status" -eq 1 ]
}

@test "a reused run skips everything, lint included" {
    PLAN_REUSE=true PLAN_HEAVY=false PLAN_COMPAT=false LINT_RESULT=skipped STATIC_RESULT=skipped TESTS_RESULT=skipped FRONTEND_RESULT=skipped DEPLOY_RESULT=skipped COMPAT_RESULT=skipped run bash "$GATE"
    [ "$status" -eq 0 ]
}

@test "a reused run that skipped nothing is not trusted" {
    PLAN_REUSE=true PLAN_HEAVY=false PLAN_COMPAT=false run bash "$GATE"
    [ "$status" -eq 1 ]
}

@test "a failed plan fails the gate whatever the other results are" {
    PLAN_RESULT=failure LINT_RESULT=skipped STATIC_RESULT=skipped TESTS_RESULT=skipped FRONTEND_RESULT=skipped DEPLOY_RESULT=skipped COMPAT_RESULT=skipped run bash "$GATE"
    [ "$status" -eq 1 ]
}

@test "missing results fail the gate" {
    unset TESTS_RESULT
    run bash "$GATE"
    [ "$status" -eq 1 ]
}
