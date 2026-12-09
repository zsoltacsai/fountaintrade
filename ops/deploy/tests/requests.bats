#!/usr/bin/env bats

bats_require_minimum_version 1.5.0

load helpers

setup_file() {
    :
}

agent() {
    ft agent --once
}

@test "a signed check request is accepted, executed once and answered" {
    make_request_keys
    configure_check
    publish_release 2.0.2
    installed_at 2.0.1
    write_request req-check-0001 check

    run agent

    [ "$status" -eq 0 ]
    [ "$(request_status req-check-0001 status)" = done ]
    [ "$(request_status req-check-0001 outcome)" = success ]
    [ "$(request_status req-check-0001 requested_by)" = admin@example.test ]
    [ -f "$FT_STATE_DIR/requests/seen/req-check-0001" ]
    [ ! -e "$FT_STATE_DIR/requests/inbox/req-check-0001.json" ]
    [ "$(jq -r '.releases[0].version' "$FT_STATE_DIR/status/available.json")" = 2.0.2 ]
}

@test "a signed deploy request runs the deploy and reports its result" {
    make_request_keys
    installed_at 2.0.1
    write_request req-deploy-0001 deploy 2.0.2

    run agent

    [ "$status" -eq 0 ]
    [ "$(request_status req-deploy-0001 outcome)" = success ]
    [ "$(request_status req-deploy-0001 exit_code)" = 0 ]
    [ "$(request_status req-deploy-0001 deploy_id)" != null ]
    [ "$(state_value ACTIVE_COLOR)" = green ]
    [ "$(state_value GREEN_VERSION)" = 2.0.2 ]
}

@test "a deploy that rolled back is reported as rolled back with the exit code" {
    make_request_keys
    installed_at 2.0.1
    export STUB_UNREADY=web-green
    write_request req-deploy-0002 deploy 2.0.2

    run agent

    [ "$status" -eq 0 ]
    [ "$(request_status req-deploy-0002 outcome)" = rolled_back ]
    [ "$(request_status req-deploy-0002 exit_code)" = 1 ]
    [ "$(state_value ACTIVE_COLOR)" = blue ]
}

@test "a rollback request without a version goes back to the previous release" {
    make_request_keys
    installed_at 2.0.1
    ft deploy 2.0.2 2>/dev/null
    : >"$STUB_LOG"
    write_request req-back-00001 rollback

    run agent

    [ "$(request_status req-back-00001 outcome)" = success ]
    [ "$(state_value ACTIVE_COLOR)" = blue ]
}

@test "a request signed with another key is rejected and nothing runs" {
    make_request_keys
    make_request_keys attacker
    installed_at 2.0.1
    write_request req-forged-001 deploy 2.0.2 0 300 attacker

    run agent

    [ "$(request_status req-forged-001 status)" = rejected ]
    [[ $(request_status req-forged-001 reason) == *"signature does not verify"* ]]
    docker_not_called " up "
    [ "$(state_value ACTIVE_COLOR)" = blue ]
}

@test "a request changed after signing is rejected" {
    make_request_keys
    installed_at 2.0.1
    write_request req-tamper-001 deploy 2.0.2
    sed -i 's/2\.0\.2/2.0.9/' "$FT_STATE_DIR/requests/inbox/req-tamper-001.json"

    run agent

    [ "$(request_status req-tamper-001 status)" = rejected ]
    docker_not_called " up "
}

@test "a request cannot be replayed" {
    make_request_keys
    configure_check
    installed_at 2.0.1
    write_request req-replay-001 check
    cp "$FT_STATE_DIR/requests/inbox/req-replay-001.json" "$BATS_TEST_TMPDIR/replay.json"
    cp "$FT_STATE_DIR/requests/inbox/req-replay-001.sig" "$BATS_TEST_TMPDIR/replay.sig"
    agent
    [ "$(request_status req-replay-001 status)" = done ]

    cp "$BATS_TEST_TMPDIR/replay.json" "$FT_STATE_DIR/requests/inbox/req-replay-001.json"
    cp "$BATS_TEST_TMPDIR/replay.sig" "$FT_STATE_DIR/requests/inbox/req-replay-001.sig"
    run agent

    [ "$(request_status req-replay-001 status)" = rejected ]
    [[ $(request_status req-replay-001 reason) == *"already used"* ]]
}

@test "an expired request and a request with a long validity are rejected" {
    make_request_keys
    installed_at 2.0.1
    write_request req-expired-01 deploy 2.0.2 -900 300
    write_request req-longlife-1 deploy 2.0.2 0 7200
    write_request req-future-001 deploy 2.0.2 3600 300

    run agent

    [[ $(request_status req-expired-01 reason) == *"expired"* ]]
    [[ $(request_status req-longlife-1 reason) == *"validity window"* ]]
    [[ $(request_status req-future-001 reason) == *"future"* ]]
    docker_not_called " up "
}

@test "an unknown action and a malformed version are rejected even when signed" {
    make_request_keys
    installed_at 2.0.1
    write_request req-shell-0001 install 2.0.2
    write_request req-badver-001 deploy '2.0.2; reboot'
    write_request req-nover-0001 deploy
    write_request req-checkver-1 check 2.0.2

    run agent

    [[ $(request_status req-shell-0001 reason) == *"unknown action"* ]]
    [[ $(request_status req-badver-001 reason) == *"semantic version"* ]]
    [[ $(request_status req-nover-0001 reason) == *"semantic version"* ]]
    [[ $(request_status req-checkver-1 reason) == *"no version"* ]]
    docker_not_called " up "
}

@test "a request whose id differs from its file name is rejected" {
    make_request_keys
    installed_at 2.0.1
    write_request req-original-1 check
    mv "$FT_STATE_DIR/requests/inbox/req-original-1.json" "$FT_STATE_DIR/requests/inbox/req-renamed-01.json"
    mv "$FT_STATE_DIR/requests/inbox/req-original-1.sig" "$FT_STATE_DIR/requests/inbox/req-renamed-01.sig"

    run agent

    [ "$(request_status req-renamed-01 status)" = rejected ]
}

@test "an oversized request and a symbolic link are rejected before any parsing" {
    make_request_keys
    installed_at 2.0.1
    mkdir -p "$FT_STATE_DIR/requests/inbox"
    head -c 8000 /dev/zero | tr '\0' 'a' >"$FT_STATE_DIR/requests/inbox/req-big-00001.json"
    printf 'x' >"$FT_STATE_DIR/requests/inbox/req-big-00001.sig"
    printf '{}' >"$BATS_TEST_TMPDIR/target.json"
    ln -s "$BATS_TEST_TMPDIR/target.json" "$FT_STATE_DIR/requests/inbox/req-link-0001.json"
    printf 'x' >"$FT_STATE_DIR/requests/inbox/req-link-0001.sig"

    run agent

    [ "$(request_status req-big-00001 status)" = rejected ]
    [ "$(request_status req-link-0001 status)" = rejected ]
    [ ! -e "$FT_STATE_DIR/requests/inbox/req-big-00001.json" ]
}

@test "a request without a signature file is rejected once it is a few seconds old" {
    make_request_keys
    installed_at 2.0.1
    write_request req-nosig-0001 check
    rm "$FT_STATE_DIR/requests/inbox/req-nosig-0001.sig"
    touch -d '1 minute ago' "$FT_STATE_DIR/requests/inbox/req-nosig-0001.json"

    run agent

    [ "$(request_status req-nosig-0001 status)" = rejected ]
}

@test "a deploy request while another run holds the lock is answered busy" {
    make_request_keys
    installed_at 2.0.1
    write_request req-busy-00001 deploy 2.0.2
    exec {fd}>>"$FT_STATE_DIR/deploy.lock"
    flock -n "$fd"

    run agent

    [ "$(request_status req-busy-00001 outcome)" = busy ]
    [ "$(request_status req-busy-00001 exit_code)" = 4 ]
    [ "$(state_value ACTIVE_COLOR)" = blue ]
    exec {fd}>&-
}

@test "the agent writes a heartbeat and refuses to run twice" {
    make_request_keys
    installed_at 2.0.1

    run agent
    [ "$status" -eq 0 ]
    [ -n "$(jq -r '.heartbeat_at' "$FT_STATE_DIR/status/agent.json")" ]
    [ "$(jq -r '.active.version' "$FT_STATE_DIR/status/current.json")" = 2.0.1 ]

    exec {fd}>>"$FT_STATE_DIR/agent.lock"
    flock -n "$fd"
    run agent
    [ "$status" -eq 4 ]
    exec {fd}>&-
}

@test "the inbox is private to the agent after a request is taken and its directories are not world readable" {
    make_request_keys
    installed_at 2.0.1
    run agent

    [ "$(stat -c %a "$FT_STATE_DIR/requests")" = 700 ]
    [ "$(stat -c %a "$FT_STATE_DIR/requests/inbox")" = 770 ]
    [ "$(stat -c %a "$FT_STATE_DIR/status")" = 755 ]
}

list_release() {
    mkdir -p "$FT_STATE_DIR/status"
    printf '{"schema":1,"releases":[{"version":"%s"}]}
' "$1" >"$FT_STATE_DIR/status/available.json"
}

fake_bootstrap() {
    mkdir -p "$FT_PROJECT_DIR/ops/vps"
    cat >"$FT_PROJECT_DIR/ops/vps/ft-bootstrap" <<'SCRIPT'
#!/usr/bin/env bash
printf '%s\n' "$*" >>"$BOOTSTRAP_LOG"
printf 'ft-bootstrap says: %s\n' "${BOOTSTRAP_SAYS:-synced}"
exit "${BOOTSTRAP_EXIT:-0}"
SCRIPT
    chmod +x "$FT_PROJECT_DIR/ops/vps/ft-bootstrap"
    export BOOTSTRAP_LOG=$BATS_TEST_TMPDIR/bootstrap.log
    : >"$BOOTSTRAP_LOG"
}

@test "a signed sync request applies the host files without restarting the agent and then restarts the agent loop" {
    make_request_keys
    installed_at 2.0.1
    fake_bootstrap
    list_release 2.0.2
    write_request req-sync-00001 sync 2.0.2

    run agent

    [ "$status" -eq 0 ]
    [ "$(request_status req-sync-00001 outcome)" = success ]
    [ "$(request_status req-sync-00001 exit_code)" = 0 ]
    [ "$(cat "$BOOTSTRAP_LOG")" = "sync 2.0.2 --apply --no-restart --project-dir $FT_PROJECT_DIR" ]
    grep -q '"step":"agent".*"status":"restarting"' "$FT_STATE_DIR/deploy.log"
}

@test "a sync that fails is reported with the tail of its output and keeps the agent running" {
    make_request_keys
    installed_at 2.0.1
    fake_bootstrap
    export BOOTSTRAP_EXIT=1 BOOTSTRAP_SAYS="the host files have local changes"
    list_release 2.0.2
    write_request req-sync-00002 sync 2.0.2

    run agent

    [ "$(request_status req-sync-00002 outcome)" = failed ]
    [ "$(request_status req-sync-00002 exit_code)" = 1 ]
    [[ $(request_status req-sync-00002 reason) == *"local changes"* ]]
    ! grep -q '"status":"restarting"' "$FT_STATE_DIR/deploy.log"
}

@test "a sync while a deployment holds the lock is answered busy" {
    make_request_keys
    installed_at 2.0.1
    fake_bootstrap
    export BOOTSTRAP_EXIT=4
    list_release 2.0.2
    write_request req-sync-00003 sync 2.0.2

    run agent

    [ "$(request_status req-sync-00003 outcome)" = busy ]
    [ "$(request_status req-sync-00003 exit_code)" = 4 ]
}

@test "a sync request without ft-bootstrap on the host fails cleanly" {
    make_request_keys
    installed_at 2.0.1
    list_release 2.0.2
    write_request req-sync-00004 sync 2.0.2

    run agent

    [ "$(request_status req-sync-00004 outcome)" = failed ]
    [[ $(request_status req-sync-00004 reason) == *"ft-bootstrap is not available"* ]]
}

@test "a sync request needs a semantic version, even when signed" {
    make_request_keys
    installed_at 2.0.1
    fake_bootstrap
    write_request req-sync-00005 sync ""

    run agent

    [ "$(request_status req-sync-00005 status)" = rejected ]
    [ ! -s "$BOOTSTRAP_LOG" ]
}

@test "a sync to a version that is not in the release list is refused and ft-bootstrap is not run" {
    make_request_keys
    installed_at 2.0.1
    fake_bootstrap
    list_release 2.0.3
    write_request req-sync-00006 sync 2.0.2

    run agent

    [ "$(request_status req-sync-00006 outcome)" = refused ]
    [[ $(request_status req-sync-00006 reason) == *"not in the release list"* ]]
    [ ! -s "$BOOTSTRAP_LOG" ]
}

@test "a sync with no release list at all is refused" {
    make_request_keys
    installed_at 2.0.1
    fake_bootstrap
    write_request req-sync-00007 sync 2.0.2

    run agent

    [ "$(request_status req-sync-00007 outcome)" = refused ]
    [ ! -s "$BOOTSTRAP_LOG" ]
}

@test "a sync to a version older than the active release is refused even when it is listed" {
    make_request_keys
    installed_at 2.0.1
    fake_bootstrap
    list_release 2.0.0
    write_request req-sync-00008 sync 2.0.0

    run agent

    [ "$(request_status req-sync-00008 outcome)" = refused ]
    [[ $(request_status req-sync-00008 reason) == *"older than the active 2.0.1"* ]]
    [ ! -s "$BOOTSTRAP_LOG" ]
}

@test "a sync to the active version needs no release list" {
    make_request_keys
    installed_at 2.0.1
    fake_bootstrap
    write_request req-sync-00009 sync 2.0.1

    run agent

    [ "$(request_status req-sync-00009 outcome)" = success ]
    [ "$(cat "$BOOTSTRAP_LOG")" = "sync 2.0.1 --apply --no-restart --project-dir $FT_PROJECT_DIR" ]
}

@test "a sync before the first installation is refused" {
    make_request_keys
    fake_bootstrap
    list_release 2.0.2
    write_request req-sync-00010 sync 2.0.2

    run agent

    [ "$(request_status req-sync-00010 outcome)" = refused ]
    [[ $(request_status req-sync-00010 reason) == *"no release is installed"* ]]
    [ ! -s "$BOOTSTRAP_LOG" ]
}
