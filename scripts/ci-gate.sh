#!/usr/bin/env bash
set -euo pipefail

usage() {
    cat <<'USAGE'
Usage: scripts/ci-gate.sh

The CI Gate decision. Reads the job results from the environment:
  PLAN_RESULT, LINT_RESULT, STATIC_RESULT, TESTS_RESULT, FRONTEND_RESULT, DEPLOY_RESULT, COMPAT_RESULT
and the plan outputs PLAN_REUSE, PLAN_HEAVY, PLAN_COMPAT (true or false).

Every job must have exactly the result the plan expects: "success" when it had to run, "skipped"
when the plan skipped it. A job that failed, was cancelled, or was skipped without the plan asking
for it fails the gate, and so does a failed plan job.
USAGE
}

if [ "${1:-}" = "-h" ] || [ "${1:-}" = "--help" ]; then
    usage
    exit 0
fi

failed=0

check() {
    local name=$1 actual=$2 expected=$3
    printf '%-9s %-10s (expected %s)\n' "$name" "$actual" "$expected"
    if [ "$actual" != "$expected" ]; then
        failed=1
    fi
}

plan=${PLAN_RESULT:-}
printf '%-9s %s\n' plan "$plan"
if [ "$plan" != success ]; then
    echo "::error title=CI Gate::the plan job did not succeed, so nothing can be trusted"
    exit 1
fi

expect_run() {
    if [ "$1" = true ]; then
        echo success
    else
        echo skipped
    fi
}

heavy=${PLAN_HEAVY:-true}
lint=true
compat=false
if [ "${PLAN_REUSE:-false}" = true ]; then
    lint=false
    heavy=false
fi
if [ "$heavy" = true ] && [ "${PLAN_COMPAT:-false}" = true ]; then
    compat=true
fi

check lint "${LINT_RESULT:-}" "$(expect_run "$lint")"
check static "${STATIC_RESULT:-}" "$(expect_run "$heavy")"
check tests "${TESTS_RESULT:-}" "$(expect_run "$heavy")"
check frontend "${FRONTEND_RESULT:-}" "$(expect_run "$heavy")"
check deploy "${DEPLOY_RESULT:-}" "$(expect_run "$heavy")"
check compat "${COMPAT_RESULT:-}" "$(expect_run "$compat")"

if [ "$failed" -ne 0 ]; then
    echo "::error title=CI Gate::a job has a result the plan did not expect"
    exit 1
fi

echo "the gate is green (reuse=${PLAN_REUSE:-false}, heavy=$heavy, compat=$compat)"
