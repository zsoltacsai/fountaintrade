#!/usr/bin/env bats

bats_require_minimum_version 1.5.0

setup() {
    SCRIPTS=$(cd -- "$BATS_TEST_DIRNAME/.." && pwd)
    REPO=$(cd -- "$SCRIPTS/.." && pwd)
    TREE=$BATS_TEST_TMPDIR/tree
    OUTPUT=$BATS_TEST_TMPDIR/output
    : >"$OUTPUT"
    mkdir -p "$TREE/docker/ci" "$TREE/docs" "$TREE/app" "$TREE/database/migrations"
    cp "$REPO/docker/ci/compat.sh" "$TREE/docker/ci/compat.sh"
    export GITHUB_OUTPUT=$OUTPUT
    unset GITHUB_STEP_SUMMARY GITHUB_EVENT_BEFORE
    git -C "$TREE" init --quiet --initial-branch=main
    git -C "$TREE" config user.email ci@example.test
    git -C "$TREE" config user.name ci
    git -C "$TREE" config commit.gpgsign false
    echo base >"$TREE/app/Base.php"
    commit "base"
    git -C "$TREE" tag v1.0.0
}

commit() {
    git -C "$TREE" add -A
    git -C "$TREE" commit --quiet -m "$1"
}

plan() {
    (cd "$TREE" && bash "$SCRIPTS/ci-plan.sh")
}

output_of() {
    sed -n "s/^$1=//p" "$OUTPUT"
}

@test "documents are documentation-only" {
    run bash -c "printf 'docs/a.md\ndocs/handoff/entries/x.md\ndocs/handoff/archive.sha256\nAGENTS.md\nREADME.md\nCHANGELOG.md\nmodules/Pos/AGENTS.md\nmodules/Pos/CHANGELOG.md\nmodules/Pos/changelog.d/x.md\n.github/pull_request_template.md\n' | bash '$SCRIPTS/ci-plan.sh' --classify"
    [ "$status" -eq 0 ]
    [ "$output" = docs ]
}

@test "one code path makes the whole change code" {
    run bash -c "printf 'docs/a.md\napp/Foo.php\n' | bash '$SCRIPTS/ci-plan.sh' --classify"
    [ "$output" = code ]
}

@test "paths that look like documents but are read by tests or shipped are code" {
    for path in docs/permissions.md docs/project-skills.md docs/internal/private-invoicing-api-integration.md \
        resources/legal/hu/aszf.md .ai/skills/ft-testing/SKILL.md modules/Pos/src/Notes.md modules/Pos/tests/Fixture.md \
        .github/workflows/ci.yml composer.lock package.json docker/ci/run.sh modules/Pos/database/migrations/x.php; do
        run bash "$SCRIPTS/ci-plan.sh" --docs-path "$path"
        [ "$status" -eq 1 ]
    done
}

@test "an empty change is code, the safe answer" {
    run bash -c "printf '' | bash '$SCRIPTS/ci-plan.sh' --classify"
    [ "$output" = code ]
}

@test "a documentation-only push runs neither heavy jobs nor compat" {
    GITHUB_EVENT_NAME=push GITHUB_REF=refs/heads/work GITHUB_EVENT_BEFORE=$(git -C "$TREE" rev-parse HEAD) \
        bash -c "echo doc >'$TREE/docs/a.md'; cd '$TREE' && git add -A && git commit --quiet -m docs && bash '$SCRIPTS/ci-plan.sh'"
    [ "$(output_of heavy)" = false ]
    [ "$(output_of docs_only)" = true ]
    [ "$(output_of compat)" = false ]
    [ "$(output_of reuse)" = false ]
}

@test "a code push runs the heavy jobs, and compat only for a migration change" {
    before=$(git -C "$TREE" rev-parse HEAD)
    echo change >"$TREE/app/Base.php"
    commit code
    GITHUB_EVENT_NAME=push GITHUB_REF=refs/heads/work GITHUB_EVENT_BEFORE=$before plan
    [ "$(output_of heavy)" = true ]
    [ "$(output_of compat)" = false ]

    : >"$OUTPUT"
    echo create >"$TREE/database/migrations/2026_12_14_000000_x.php"
    commit migration
    GITHUB_EVENT_NAME=push GITHUB_REF=refs/heads/work GITHUB_EVENT_BEFORE=$(git -C "$TREE" rev-parse HEAD^) plan
    [ "$(output_of heavy)" = true ]
    [ "$(output_of compat)" = true ]
    [ "$(output_of compat_base)" = "$(git -C "$TREE" rev-parse v1.0.0)" ]
}

@test "a pull request is judged by what its merge commit adds to the base" {
    git -C "$TREE" checkout --quiet -b feature
    echo doc >"$TREE/docs/a.md"
    commit docs
    git -C "$TREE" checkout --quiet main
    git -C "$TREE" merge --quiet --no-ff feature -m merge
    GITHUB_EVENT_NAME=pull_request GITHUB_REF=refs/pull/1/merge plan
    [ "$(output_of heavy)" = false ]
    [ "$(output_of docs_only)" = true ]
}

@test "a tag push runs everything and forces compat" {
    echo doc >"$TREE/docs/a.md"
    commit docs
    git -C "$TREE" tag v1.0.1
    GITHUB_EVENT_NAME=push GITHUB_REF=refs/tags/v1.0.1 plan
    [ "$(output_of heavy)" = true ]
    [ "$(output_of compat)" = true ]
}

@test "unknown changed paths run everything" {
    echo change >"$TREE/app/Base.php"
    commit code
    GITHUB_EVENT_NAME=workflow_dispatch GITHUB_REF=refs/heads/work plan
    [ "$(output_of heavy)" = true ]
}

api_stub() {
    mkdir -p "$BATS_TEST_TMPDIR/bin"
    cat >"$BATS_TEST_TMPDIR/bin/curl" <<'STUB'
#!/usr/bin/env bash
url=${*: -1}
case "$url" in
    */commits/pushedsha/pulls) echo '[{"merged_at":"2026-12-14T10:00:00Z","head":{"sha":"headsha"}}]' ;;
    */commits/pushedsha) echo "{\"commit\":{\"tree\":{\"sha\":\"$STUB_PUSHED_TREE\"}}}" ;;
    */commits/headsha) echo '{"commit":{"tree":{"sha":"treeA"}}}' ;;
    */commits/headsha/check-runs*) echo "{\"check_runs\":[{\"app\":{\"slug\":\"$STUB_APP\"},\"conclusion\":\"$STUB_CONCLUSION\"}]}" ;;
    *) exit 22 ;;
esac
STUB
    chmod +x "$BATS_TEST_TMPDIR/bin/curl"
    export FT_PLAN_CURL="$BATS_TEST_TMPDIR/bin/curl"
    export GITHUB_REPOSITORY=owner/repo GITHUB_SHA=pushedsha
}

push_to_main() {
    before=$(git -C "$TREE" rev-parse HEAD)
    echo change >"$TREE/app/Base.php"
    commit code
    GITHUB_EVENT_NAME=push GITHUB_REF=refs/heads/main GITHUB_EVENT_BEFORE=$before plan
}

@test "a push to main with the tree of a green pull request is reused" {
    api_stub
    STUB_PUSHED_TREE=treeA STUB_APP=github-actions STUB_CONCLUSION=success push_to_main
    [ "$(output_of reuse)" = true ]
    [ "$(output_of heavy)" = false ]
}

@test "a push to main whose tree differs from the pull request head runs in full" {
    api_stub
    STUB_PUSHED_TREE=treeB STUB_APP=github-actions STUB_CONCLUSION=success push_to_main
    [ "$(output_of reuse)" = false ]
    [ "$(output_of heavy)" = true ]
}

@test "a push to main whose pull request gate is not green runs in full" {
    api_stub
    STUB_PUSHED_TREE=treeA STUB_APP=github-actions STUB_CONCLUSION=failure push_to_main
    [ "$(output_of reuse)" = false ]
    [ "$(output_of heavy)" = true ]
}

@test "a green check from another app does not count" {
    api_stub
    STUB_PUSHED_TREE=treeA STUB_APP=some-other-app STUB_CONCLUSION=success push_to_main
    [ "$(output_of reuse)" = false ]
}

@test "an unreachable API means a full run, not a failure" {
    api_stub
    export FT_PLAN_CURL=false
    STUB_PUSHED_TREE=treeA STUB_APP=github-actions STUB_CONCLUSION=success push_to_main
    [ "$(output_of reuse)" = false ]
    [ "$(output_of heavy)" = true ]
}

@test "only a push to main is ever reused" {
    api_stub
    before=$(git -C "$TREE" rev-parse HEAD)
    echo change >"$TREE/app/Base.php"
    commit code
    STUB_PUSHED_TREE=treeA STUB_APP=github-actions STUB_CONCLUSION=success \
        GITHUB_EVENT_NAME=push GITHUB_REF=refs/heads/work GITHUB_EVENT_BEFORE=$before plan
    [ "$(output_of reuse)" = false ]
}

make_tests() {
    local directory=$1 count=$2 index
    mkdir -p "$TREE/$directory"
    for ((index = 1; index <= count; index++)); do
        printf '<?php\nfinal class T%s extends X\n{\n    public function test_%s(): void\n    {\n    }\n}\n' "$index" "$index" >"$TREE/$directory/T${index}Test.php"
    done
}

plan_shards() {
    local before
    : >"$OUTPUT"
    before=$(git -C "$TREE" rev-parse HEAD)
    echo "$RANDOM" >"$TREE/app/Base.php"
    commit code
    GITHUB_EVENT_NAME=push GITHUB_REF=refs/heads/work GITHUB_EVENT_BEFORE=$before plan >/dev/null 2>&1
    output_of shards
}

@test "the shard count follows the number of tests, at least two" {
    make_tests tests/Unit 3
    [ "$(plan_shards)" = 2 ]

    make_tests tests/Feature 1000
    [ "$(CI_TESTS_PER_SHARD=300 plan_shards)" = 4 ]
    [ "$(CI_TESTS_PER_SHARD=1000 plan_shards)" = 2 ]
    [ "$(CI_TESTS_PER_SHARD=100 CI_SHARDS_MAX=5 plan_shards)" = 5 ]
}

@test "modules and the load test count too" {
    make_tests modules/Alpha/tests 500
    make_tests modules/Beta/tests 500
    make_tests loadtest/tests 500
    [ "$(CI_TESTS_PER_SHARD=500 CI_SHARDS_MAX=9 plan_shards)" = 3 ]
}

@test "a positive CI_SHARDS fixes the count, anything else is ignored" {
    make_tests tests/Unit 3
    [ "$(CI_SHARDS=7 plan_shards)" = 7 ]
    [ "$(CI_SHARDS=0 plan_shards)" = 2 ]
    [ "$(CI_SHARDS=many CI_TESTS_PER_SHARD=x CI_SHARDS_MAX=y plan_shards)" = 2 ]
}

@test "a tree without tests still plans two shards" {
    [ "$(plan_shards)" = 2 ]
}
