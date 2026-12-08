#!/usr/bin/env bats

load helpers

setup_file() {
    export GIT_AUTHOR_NAME=test GIT_AUTHOR_EMAIL=test@example.test
    export GIT_COMMITTER_NAME=test GIT_COMMITTER_EMAIL=test@example.test
    export GIT_CONFIG_GLOBAL=/dev/null GIT_CONFIG_SYSTEM=/dev/null
}

make_hosts() {
    WORK=$BATS_TEST_TMPDIR/work
    REMOTE=$BATS_TEST_TMPDIR/remote.git
    HOST=$BATS_TEST_TMPDIR/host

    mkdir -p "$WORK"
    git -C "$WORK" init -q -b main
    cp "$PROJECT_HOME/compose.prod.yaml" "$WORK/"
    cp -r "$PROJECT_HOME/ops" "$WORK/ops"
    git -C "$WORK" add -A
    git -C "$WORK" commit -q -m "release 1.0.0"
    git -C "$WORK" tag v1.0.0
    git clone -q --bare "$WORK" "$REMOTE"
    git clone -q "$REMOTE" "$HOST"
}

publish_release() {
    local version=$1
    printf '\n# %s\n' "$version" >>"$WORK/compose.prod.yaml"
    git -C "$WORK" commit -q -am "release $version"
    git -C "$WORK" tag "v$version"
    git -C "$WORK" push -q "$REMOTE" main "v$version"
}

@test "the preview lists the host files that differ and changes nothing" {
    make_hosts
    publish_release 1.1.0

    run bootstrap sync 1.1.0 --project-dir "$HOST"

    [ "$status" -eq 0 ]
    [[ $output == *"target:        v1.1.0"* ]]
    [[ $output == *"M"*"compose.prod.yaml"* ]]
    [[ $output == *"preview only"* ]]
    [ "$(git -C "$HOST" rev-parse HEAD)" = "$(git -C "$WORK" rev-parse v1.0.0)" ]
}

@test "a leading v is accepted for the version" {
    make_hosts
    publish_release 1.1.0

    run bootstrap sync v1.1.0 --project-dir "$HOST"

    [ "$status" -eq 0 ]
    [[ $output == *"target:        v1.1.0"* ]]
}

@test "an unpublished tag is refused" {
    make_hosts

    run bootstrap sync 9.9.9 --project-dir "$HOST"

    [ "$status" -eq 1 ]
    [[ $output == *"the tag v9.9.9 does not exist"* ]]
}

@test "a version that is not semantic is a usage error" {
    make_hosts

    run bootstrap sync latest --project-dir "$HOST"

    [ "$status" -eq 2 ]
    [[ $output == *"not a semantic version"* ]]
}

@test "sync without a version is a usage error" {
    make_hosts

    run bootstrap sync --project-dir "$HOST"

    [ "$status" -eq 2 ]
}

@test "a directory that is not a git checkout is refused" {
    mkdir -p "$BATS_TEST_TMPDIR/plain"

    run bootstrap sync 1.1.0 --project-dir "$BATS_TEST_TMPDIR/plain"

    [ "$status" -eq 1 ]
    [[ $output == *"is not a git checkout"* ]]
}

@test "local changes in the host files block the sync" {
    make_hosts
    publish_release 1.1.0
    printf '# local edit\n' >>"$HOST/compose.prod.yaml"

    run bootstrap sync 1.1.0 --project-dir "$HOST"

    [ "$status" -eq 1 ]
    [[ $output == *"the host files have local changes"* ]]
}

@test "apply checks out the tag, re-runs the install and restarts the update agent" {
    make_hosts
    publish_release 1.1.0
    bootstrap install --no-enable --project-dir "$HOST"
    : >"$STUB_LOG"

    run bootstrap sync 1.1.0 --apply --project-dir "$HOST"

    [ "$status" -eq 0 ]
    [[ $output == *"checked out v1.1.0"* ]]
    [ "$(git -C "$HOST" rev-parse HEAD)" = "$(git -C "$WORK" rev-parse v1.1.0)" ]
    grep -q "try-restart ft-deploy-agent.service" "$STUB_LOG"
    grep -q "daemon-reload" "$STUB_LOG"
}

@test "apply with nothing to move says so" {
    make_hosts

    run bootstrap sync 1.0.0 --apply --project-dir "$HOST"

    [ "$status" -eq 0 ]
    [[ $output == *"already match v1.0.0"* ]]
    [[ $output == *"nothing to apply"* ]]
}

@test "a running deployment blocks the apply" {
    make_hosts
    publish_release 1.1.0
    mkdir -p "$FT_ROOT/var/lib/fountaintrade"
    lock=$FT_ROOT/var/lib/fountaintrade/deploy.lock
    : >"$lock"
    (flock -x 9 && : >"$BATS_TEST_TMPDIR/locked" && sleep 5) 9>"$lock" &
    holder=$!
    until [ -e "$BATS_TEST_TMPDIR/locked" ]; do sleep 0.1; done

    run bootstrap sync 1.1.0 --apply --project-dir "$HOST"
    kill "$holder" 2>/dev/null || true

    [ "$status" -eq 1 ]
    [[ $output == *"a deployment is running"* ]]
    [ "$(git -C "$HOST" rev-parse HEAD)" = "$(git -C "$WORK" rev-parse v1.0.0)" ]
}

@test "dry-run applies nothing" {
    make_hosts
    publish_release 1.1.0

    run bootstrap sync 1.1.0 --apply --dry-run --project-dir "$HOST"

    [ "$status" -eq 0 ]
    [[ $output == *"would check out v1.1.0"* ]]
    [ "$(git -C "$HOST" rev-parse HEAD)" = "$(git -C "$WORK" rev-parse v1.0.0)" ]
}

@test "--no-fetch does not see a tag that exists only on the remote" {
    make_hosts
    publish_release 1.1.0

    run bootstrap sync 1.1.0 --no-fetch --project-dir "$HOST"

    [ "$status" -eq 1 ]
    [[ $output == *"does not exist"* ]]
}
