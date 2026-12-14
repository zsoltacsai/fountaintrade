#!/usr/bin/env bats

bats_require_minimum_version 1.5.0

setup() {
    SCRIPTS=$(cd -- "$BATS_TEST_DIRNAME/.." && pwd)
    TREE=$BATS_TEST_TMPDIR/tree
    BIN=$BATS_TEST_TMPDIR/bin
    export STUB_LOG=$BATS_TEST_TMPDIR/docker.log
    : >"$STUB_LOG"
    mkdir -p "$TREE/scripts" "$TREE/storage" "$TREE/app" "$BIN"
    cp "$SCRIPTS/ci-shards.sh" "$SCRIPTS/ci-down.sh" "$TREE/scripts/"
    echo "<?php // marker" >"$TREE/app/Marker.php"
    git -C "$TREE" init --quiet --initial-branch=main
    git -C "$TREE" config user.email ci@example.test
    git -C "$TREE" config user.name ci
    git -C "$TREE" config commit.gpgsign false
    git -C "$TREE" add -A
    git -C "$TREE" commit --quiet -m base
    cat >"$BIN/docker" <<'STUB'
#!/usr/bin/env bash
printf 'docker %s\n' "$*" >>"$STUB_LOG"
if [ "$1" = compose ] && [[ " $* " == *" run "* ]]; then
    echo "in $(basename "$(dirname "$PWD")")/$(basename "$PWD"), marker: $(cat app/Marker.php)"
    [ ! -d storage/ft-compat/base ] || echo "base: $(ls storage/ft-compat/base)"
    echo "git: $([ -e .git ] && echo yes || echo no), nested copies: $([ -e .ci-shards ] && echo yes || echo no)"
    if [[ "$*" == *"-s${STUB_FAIL:-none} "* ]]; then
        echo "the shard failed"
        exit 7
    fi
    [ -z "${STUB_SUMMARY:-}" ] || echo "compat: PASSED" >storage/ft-compat-summary.md
fi
exit 0
STUB
    chmod +x "$BIN/docker"
    export PATH="$BIN:$PATH"
    export COMPOSE_PROJECT_NAME=ft-ci-1-1-tests
}

shards() {
    (cd "$TREE" && bash scripts/ci-shards.sh "$@")
}

@test "every shard runs its own project in its own copy with its own shard number" {
    run shards tests 3
    [ "$status" -eq 0 ]
    for index in 1 2 3; do
        grep -q "docker compose -p ft-ci-1-1-tests-s$index run --rm -T -e FT_CI_SHARD=$index/3 ci tests" "$STUB_LOG"
        [[ "$output" == *"::group::tests shard $index/3 (exit code 0)"* ]]
        [[ "$output" == *".ci-shards/s$index, marker: <?php // marker"* ]]
    done
    [[ "$output" == *"passed in all 3 shards"* ]]
}

@test "one failing shard fails the step and its log is printed" {
    STUB_FAIL=2 run -1 shards tests 3
    [[ "$output" == *"::error title=tests shard 2/3 failed::exit code 7"* ]]
    [[ "$output" == *"the shard failed"* ]]
    [[ "$output" == *"::group::tests shard 1/3 (exit code 0)"* ]]
}

@test "the projects are removed afterwards, a failure included" {
    STUB_FAIL=1 run -1 shards tests 2
    for index in 1 2; do
        grep -q "docker compose -p ft-ci-1-1-tests-s$index --profile ci down --remove-orphans" "$STUB_LOG"
    done
    [ ! -d "$TREE/.ci-shards" ]
}

@test "steps without services run with --no-deps" {
    run shards --no-deps deploy 2
    [ "$status" -eq 0 ]
    grep -q "run --rm -T --no-deps -e FT_CI_SHARD=1/2 ci deploy" "$STUB_LOG"
}

@test "extra environment is passed to every shard" {
    run shards -e FT_COMPAT_SUMMARY=storage/x.md tests 2
    [ "$status" -eq 0 ]
    [ "$(grep -c -- '-e FT_COMPAT_SUMMARY=storage/x.md' "$STUB_LOG")" -eq 2 ]
}

@test "compat gets the previous release extracted into every shard and the summaries merged" {
    git -C "$TREE" tag v1.0.0
    echo "<?php // new" >"$TREE/app/Marker.php"
    git -C "$TREE" commit --quiet -am next
    STUB_SUMMARY=1 run shards --compat-base v1.0.0 -e FT_COMPAT_SUMMARY=storage/ft-compat-summary.md compat 2
    [ "$status" -eq 0 ]
    [[ "$output" == *"base: app"* ]]
    grep -q "FT_COMPAT_BASE_DIR=storage/ft-compat/base" "$STUB_LOG"
    run cat "$TREE/storage/ft-compat-summary.md"
    [[ "$output" == *"shard 1/2: compat: PASSED"* ]]
    [[ "$output" == *"shard 2/2: compat: PASSED"* ]]
}

@test "a bad shard count is refused" {
    run -2 shards tests 0
    run -2 shards tests many
}

@test "the shard copies contain neither the git history nor each other" {
    run shards tests 2
    [ "$status" -eq 0 ]
    [[ "$output" == *"git: no, nested copies: no"* ]]
}
