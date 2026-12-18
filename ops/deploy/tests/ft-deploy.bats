#!/usr/bin/env bats

bats_require_minimum_version 1.5.0

load helpers

@test "install starts blue, migrates, verifies, opens the edge and records the state" {
    run ft install 2.0.1

    [ "$status" -eq 0 ]
    [ "$(state_value ACTIVE_COLOR)" = blue ]
    [ "$(state_value BLUE_VERSION)" = 2.0.1 ]
    [ "$(state_value BLUE_APP_IMAGE)" = registry.test/fountaintrade-app:2.0.1 ]
    [ "$(edge_color)" = blue ]
    [ -f "$FT_STATE_DIR/installed" ]
    docker_called "pull --quiet registry.test/fountaintrade-web:2.0.1"
    docker_called "exec -T app-blue php artisan ft:migrate"
    docker_called "exec -T app-blue php artisan ft:smoke --url=http://web-blue"
    [[ $(last_result) == *'"status":"success"'* ]]
}

@test "a second install is refused and touches nothing" {
    installed_at 2.0.1

    run ft install 2.0.2

    [ "$status" -eq 3 ]
    [[ $(last_result) == *'"status":"refused"'* ]]
    grep -q '"step":"guard","status":"failed".*already installed' "$FT_STATE_DIR/deploy.log"
    docker_not_called " up "
    [ "$(state_value BLUE_VERSION)" = 2.0.1 ]
}

@test "install is refused over existing containers or volumes of the project" {
    export STUB_EXISTING=fountaintrade_mariadb-data

    run ft install 2.0.1

    [ "$status" -eq 3 ]
    [ ! -f "$FT_STATE_DIR/state.env" ]
    docker_not_called " up "
}

@test "deploy without an installation is refused" {
    run ft deploy 2.0.2

    [ "$status" -eq 3 ]
    docker_not_called " up "
}

@test "a successful deploy switches to green, keeps blue recorded and stops it" {
    installed_at 2.0.1

    run ft deploy 2.0.2

    [ "$status" -eq 0 ]
    [ "$(state_value ACTIVE_COLOR)" = green ]
    [ "$(state_value GREEN_VERSION)" = 2.0.2 ]
    [ "$(state_value BLUE_VERSION)" = 2.0.1 ]
    [ "$(edge_color)" = green ]
    [ ! -f "$FT_STATE_DIR/inflight.env" ]
    docker_called "exec -T app-blue php artisan ft:queue:idle"
    docker_called "exec -T edge nginx -s reload"
    docker_called "stop worker-blue scheduler-blue web-blue app-blue"
    docker_called "up --detach --no-deps scheduler-green"
}

@test "the steps run in the planned order and every finished step has a duration" {
    installed_at 2.0.1

    run ft deploy 2.0.2

    [ "$status" -eq 0 ]
    id=$(last_result | sed -n 's/.*"deploy_id":"\([^"]*\)".*/\1/p')
    steps=$(grep "\"deploy_id\":\"$id\"" "$FT_STATE_DIR/deploy.log" | grep '"status":"ok"' | sed -n 's/.*"step":"\([^"]*\)".*/\1/p' | paste -sd' ' -)
    [ "$steps" = "preflight backup start migrate worker ready smoke switch observe stop_old contract_check" ]
    [ -z "$(grep '"status":"ok"' "$FT_STATE_DIR/deploy.log" | grep -v '"duration_ms":[0-9]')" ]
}

@test "every deploy log line is valid JSON" {
    installed_at 2.0.1
    ft deploy 2.0.2 || true
    STUB_UNREADY=web-blue ft deploy 2.0.3 || true

    run php -r 'foreach (file($argv[1], FILE_IGNORE_NEW_LINES) as $line) { json_decode($line, flags: JSON_THROW_ON_ERROR); } echo "ok";' "$FT_STATE_DIR/deploy.log"

    [ "$status" -eq 0 ]
    [ "$output" = ok ]
}

@test "an older or the active version is refused in the preflight" {
    installed_at 2.0.2

    run ft deploy 2.0.1
    [ "$status" -eq 3 ]
    grep -q 'older than the active 2.0.2' "$FT_STATE_DIR/deploy.log"

    run ft deploy 2.0.2
    [ "$status" -eq 3 ]
    grep -q '2.0.2 is already active' "$FT_STATE_DIR/deploy.log"
    docker_not_called "up --detach --no-deps --force-recreate --wait"
}

@test "skipping a required intermediate version is refused" {
    installed_at 2.0.1
    export STUB_MIN_FROM=2.0.5

    run ft deploy 2.1.0

    [ "$status" -eq 3 ]
    grep -q '2.1.0 requires 2.0.5 or newer to be installed first' "$FT_STATE_DIR/deploy.log"
}

@test "too little free disk space is refused" {
    installed_at 2.0.1
    export FT_MIN_FREE_MB=999999999

    run ft deploy 2.0.2

    [ "$status" -eq 3 ]
    grep -q 'MB free on' "$FT_STATE_DIR/deploy.log"
}

@test "running critical queue jobs block the deploy" {
    installed_at 2.0.1
    export STUB_QUEUE_EXIT=1 STUB_QUEUE_RUNNING=2

    run ft deploy 2.0.2

    [ "$status" -eq 3 ]
    grep -q 'critical queue jobs are running: critical 2' "$FT_STATE_DIR/deploy.log"
}

@test "an image that cannot be pulled is refused" {
    installed_at 2.0.1
    export STUB_FAIL="pull+--quiet+registry.test/fountaintrade-app:2.0.2"

    run ft deploy 2.0.2

    [ "$status" -eq 3 ]
    grep -q 'cannot pull registry.test/fountaintrade-app:2.0.2' "$FT_STATE_DIR/deploy.log"
}

@test "with cosign enabled both images are verified, and a failed verification refuses" {
    installed_at 2.0.1
    export FT_COSIGN_VERIFY=1

    run ft deploy 2.0.2
    [ "$status" -eq 0 ]
    grep -qF 'cosign verify --key /etc/fountaintrade/cosign.pub registry.test/fountaintrade-app:2.0.2' "$STUB_LOG"
    grep -qF 'cosign verify --key /etc/fountaintrade/cosign.pub registry.test/fountaintrade-web:2.0.2' "$STUB_LOG"

    export STUB_COSIGN_EXIT=1
    run ft deploy 2.0.3
    [ "$status" -eq 3 ]
    grep -q 'signature verification failed' "$FT_STATE_DIR/deploy.log"
}

@test "a failing backup stops the deploy before anything starts" {
    installed_at 2.0.1
    export FT_BACKUP_COMMAND="echo 'disk full' >&2; exit 1"

    run ft deploy 2.0.2

    [ "$status" -eq 3 ]
    grep -q '"step":"backup","status":"failed".*disk full' "$FT_STATE_DIR/deploy.log"
    docker_not_called "app-green"
    [ "$(state_value ACTIVE_COLOR)" = blue ]
}

@test "a failing ready check rolls back without touching the edge" {
    installed_at 2.0.1
    export STUB_UNREADY=web-green

    run ft deploy 2.0.2

    [ "$status" -eq 1 ]
    [[ $(last_result) == *'"status":"rolled_back"'* ]]
    [ "$(edge_color)" = blue ]
    [ "$(state_value ACTIVE_COLOR)" = blue ]
    [ -z "$(state_value GREEN_VERSION)" ]
    docker_not_called "exec -T edge nginx -s reload"
    docker_called "rm --force --stop worker-green scheduler-green web-green app-green"
    [ ! -f "$FT_STATE_DIR/inflight.env" ]
}

@test "a failing smoke test rolls back" {
    installed_at 2.0.1
    export STUB_SMOKE_EXIT=1

    run ft deploy 2.0.2

    [ "$status" -eq 1 ]
    [ "$(edge_color)" = blue ]
}

@test "a destructive migration is refused and rolled back" {
    installed_at 2.0.1
    export STUB_MIGRATE_EXIT=3

    run ft deploy 2.0.2

    [ "$status" -eq 1 ]
    grep -q 'destructive migration refused: 2026_11_28_110000_drop_sim_notes_body' "$FT_STATE_DIR/deploy.log"
    docker_not_called "up --detach --no-deps --force-recreate worker-green"
    [ "$(edge_color)" = blue ]
}

@test "a failure in the observation window switches the edge back" {
    installed_at 2.0.1
    export STUB_BROKEN_COLOR=green

    run ft deploy 2.0.2

    [ "$status" -eq 1 ]
    grep -q '"step":"switch","status":"ok"' "$FT_STATE_DIR/deploy.log"
    grep -q '"step":"observe","status":"failed"' "$FT_STATE_DIR/deploy.log"
    [ "$(edge_color)" = blue ]
    [ "$(state_value ACTIVE_COLOR)" = blue ]
    docker_called "up --detach --no-deps scheduler-blue"
    docker_called "rm --force --stop worker-green scheduler-green web-green app-green"
}

@test "a failed rollback exits with 5" {
    installed_at 2.0.1
    export STUB_BROKEN_COLOR=green STUB_FAIL="rm+--force+--stop+worker-green"

    run ft deploy 2.0.2

    [ "$status" -eq 5 ]
    [[ $(last_result) == *'"status":"rollback_failed"'* ]]
}

@test "a second run is refused while the lock is held" {
    installed_at 2.0.1
    exec 8>>"$FT_STATE_DIR/deploy.lock"
    flock -n 8

    run ft deploy 2.0.2
    [ "$status" -eq 4 ]
    run ft rollback
    [ "$status" -eq 4 ]
    run ft install 2.0.1
    [ "$status" -eq 4 ]

    grep -q '"step":"lock","status":"refused"' "$FT_STATE_DIR/deploy.log"
    docker_not_called " up "
    exec 8>&-
}

@test "the manual rollback returns to the release of the inactive color without migrating" {
    installed_at 2.0.1
    ft deploy 2.0.2 2>/dev/null
    : >"$STUB_LOG"

    run ft rollback

    [ "$status" -eq 0 ]
    [ "$(state_value ACTIVE_COLOR)" = blue ]
    [ "$(state_value BLUE_VERSION)" = 2.0.1 ]
    [ "$(state_value GREEN_VERSION)" = 2.0.2 ]
    [ "$(edge_color)" = blue ]
    docker_not_called "ft:migrate"
    docker_called "stop worker-green scheduler-green web-green app-green"
}

@test "a rollback without an earlier release is refused" {
    installed_at 2.0.1

    run ft rollback

    [ "$status" -eq 3 ]
    grep -q 'no earlier release is recorded for green' "$FT_STATE_DIR/deploy.log"
}

@test "an interrupted run is cleaned up before the next deploy" {
    installed_at 2.0.1
    printf 'DEPLOY_ID=old\nCOMMAND=deploy\nTARGET_COLOR=green\n' >"$FT_STATE_DIR/inflight.env"
    sed -i 's/web-blue/web-green/' "$FT_STATE_DIR/edge/active.conf"

    run ft deploy 2.0.2

    [ "$status" -eq 0 ]
    grep -q '"step":"recover","status":"ok"' "$FT_STATE_DIR/deploy.log"
    [ "$(state_value ACTIVE_COLOR)" = green ]
}

@test "deploy accepts an image reference and derives the web image" {
    installed_at 2.0.1

    run ft deploy registry.test/fountaintrade-app:2.0.2

    [ "$status" -eq 0 ]
    docker_called "pull --quiet registry.test/fountaintrade-web:2.0.2"
}

@test "an image whose label differs from the requested version is refused" {
    installed_at 2.0.1
    export STUB_VERSION=2.0.9

    run ft deploy 2.0.2

    [ "$status" -eq 3 ]
    grep -q 'labelled 2.0.9, not 2.0.2' "$FT_STATE_DIR/deploy.log"
}

@test "status shows the active and the inactive release" {
    installed_at 2.0.1
    ft deploy 2.0.2 2>/dev/null

    run ft status

    [ "$status" -eq 0 ]
    [[ $output == *"active: green 2.0.2"* ]]
    [[ $output == *"inactive: blue 2.0.1"* ]]
    [[ $output == *"running: no"* ]]
}

@test "status marks a run in progress and does not present the previous result as the current one" {
    installed_at 2.0.1
    run ft deploy 2.0.1
    [ "$status" -eq 3 ]
    lock=$FT_STATE_DIR/deploy.lock
    : >"$lock"
    (flock -x 9 && : >"$BATS_TEST_TMPDIR/locked" && sleep 5) 9>"$lock" &
    holder=$!
    until [ -e "$BATS_TEST_TMPDIR/locked" ]; do sleep 0.1; done
    printf '{"step":"migrate","status":"started"}\n' >>"$FT_STATE_DIR/deploy.log"

    run ft status
    kill "$holder" 2>/dev/null || true

    [ "$status" -eq 0 ]
    [[ $output == *"running: yes"* ]]
    [[ $output == *'current step: {"step":"migrate","status":"started"}'* ]]
    [[ $output == *"last result (of an earlier run, not the one in progress): "*'"status":"refused"'* ]]
    [[ $output != *$'\nlast result: '* ]]
}

@test "status shows the plain last result when nothing is running" {
    installed_at 2.0.1
    run ft deploy 2.0.1

    run ft status

    [[ $output == *"running: no"* ]]
    [[ $output == *$'\nlast result: '*'"status":"refused"'* ]]
    [[ $output != *"current step"* ]]
}

@test "usage errors exit with 2" {
    run ft deploy
    [ "$status" -eq 2 ]
    run ft unknown
    [ "$status" -eq 2 ]
}

@test "an interrupted run clears a stale maintenance notice" {
    installed_at 2.0.1
    mkdir -p "$FT_STATE_DIR/status"
    printf '{"kind":"update"}' >"$FT_STATE_DIR/status/notice.json"
    printf 'DEPLOY_ID=old\nCOMMAND=deploy\nTARGET_COLOR=green\n' >"$FT_STATE_DIR/inflight.env"
    sed -i 's/web-blue/web-green/' "$FT_STATE_DIR/edge/active.conf"

    run ft deploy 2.0.2

    [ "$status" -eq 0 ]
    [ ! -f "$FT_STATE_DIR/status/notice.json" ]
}

@test "the deploy log is created readable by the owner and group only" {
    installed_at 2.0.1
    rm -f "$FT_STATE_DIR/deploy.log"

    run ft deploy 2.0.2

    [ "$status" -eq 0 ]
    [ "$(stat -c %a "$FT_STATE_DIR/deploy.log")" = 640 ]
}
