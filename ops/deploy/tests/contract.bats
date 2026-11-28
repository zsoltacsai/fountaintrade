#!/usr/bin/env bats

load helpers

deployed_to() {
    installed_at "$1"
    shift
    for version in "$@"; do
        ft deploy "$version" 2>/dev/null
    done
    : >"$STUB_LOG"
}

steps_of_last_run() {
    local id
    id=$(last_result | sed -n 's/.*"deploy_id":"\([^"]*\)".*/\1/p')
    grep "\"deploy_id\":\"$id\"" "$FT_STATE_DIR/deploy.log" | grep -v '"status":"started"' | sed -n 's/.*"step":"\([^"]*\)","status":"\([^"]*\)".*/\1:\2/p' | paste -sd' ' -
}

@test "without due contract migrations only the check runs after the old color is stopped" {
    deployed_to 2.0.1

    run ft deploy 2.0.2

    [ "$status" -eq 0 ]
    docker_called "exec -T app-green php artisan ft:migrate --contract --installed=2.0.2 --rollback-target=2.0.1 --no-interaction --check"
    [[ $(steps_of_last_run) == *"stop_old:ok contract_check:ok result:success" ]]
    [ "$(grep -c '"step":"backup","status":"ok"' "$FT_STATE_DIR/deploy.log")" -eq 1 ]
}

@test "due contract migrations run after a second backup and record the rollback floor" {
    deployed_to 2.0.1 2.0.2
    export STUB_CONTRACT_DUE=1 STUB_FLOOR_AFTER=2.0.2

    run ft deploy 2.0.3

    [ "$status" -eq 0 ]
    [[ $(steps_of_last_run) == *"stop_old:ok contract_check:ok contract_backup:ok rollback_floor:ok contract:ok result:success" ]]
    docker_called "exec -T app-blue php artisan ft:migrate --contract --installed=2.0.3 --rollback-target=2.0.2 --no-interaction"
    [ "$(state_value ROLLBACK_FLOOR)" = 2.0.2 ]
    grep -q '"step":"rollback_floor","status":"ok".*2.0.2' "$FT_STATE_DIR/deploy.log"
    [[ $(last_result) != *warning* ]]
}

@test "a failing backup skips the contract phase but the deploy stays successful with a warning" {
    deployed_to 2.0.1 2.0.2
    export STUB_CONTRACT_DUE=1 STUB_FLOOR_AFTER=2.0.2
    export FT_BACKUP_COMMAND="n=$BATS_TEST_TMPDIR/backups; c=\$(cat \$n 2>/dev/null || echo 0); echo \$((c + 1)) >\$n; [ \$c -eq 0 ] || { echo 'no space left' >&2; exit 1; }; echo /backups/dump.sql.gz"

    run ft deploy 2.0.3

    [ "$status" -eq 0 ]
    [[ $(last_result) == *'"status":"success"'*'warning: the backup before the contract phase failed'* ]]
    grep -q '"step":"contract_backup","status":"failed".*no space left' "$FT_STATE_DIR/deploy.log"
    refute grep -q '"step":"contract","status":"started"' "$FT_STATE_DIR/deploy.log"
    refute grep -qE -- "ft:migrate --contract .*--no-interaction$" "$STUB_LOG"
    [ -z "$(state_value ROLLBACK_FLOOR)" ]
    [ "$(state_value ACTIVE_COLOR)" = blue ]
    [ "$(edge_color)" = blue ]
}

@test "a failing contract migration keeps the traffic on the new release and warns" {
    deployed_to 2.0.1 2.0.2
    export STUB_CONTRACT_DUE=1 STUB_CONTRACT_EXIT=1

    run ft deploy 2.0.3

    [ "$status" -eq 0 ]
    grep -q '"step":"contract","status":"failed".*retried by the next deploy' "$FT_STATE_DIR/deploy.log"
    [[ $(last_result) == *'"status":"success"'*'warning: the contract migrations failed'* ]]
    [ "$(state_value ACTIVE_COLOR)" = blue ]
    [ "$(edge_color)" = blue ]
    refute grep -q '"step":"rollback"' "$FT_STATE_DIR/deploy.log"
}

@test "a refused contract check drops nothing and warns" {
    deployed_to 2.0.1
    export STUB_CONTRACT_DUE=1 STUB_CONTRACT_CHECK_EXIT=3

    run ft deploy 2.0.2

    [ "$status" -eq 0 ]
    [[ $(last_result) == *'warning: the contract phase was refused'* ]]
    [ "$(grep -c '"step":"backup","status":"ok"' "$FT_STATE_DIR/deploy.log")" -eq 1 ]
    refute grep -q '"step":"contract_backup"' "$FT_STATE_DIR/deploy.log"
}

@test "an incomplete release manifest is a separate, visible state and the deploy succeeds" {
    deployed_to 2.0.1
    export STUB_CONTRACT_CHECK_EXIT=4 STUB_MANIFEST_MISSING="2.0.2, 2.0.1"

    run ft deploy 2.0.2

    [ "$status" -eq 0 ]
    grep -q '"step":"contract_check","status":"failed".*release manifest incomplete: 2.0.2, 2.0.1' "$FT_STATE_DIR/deploy.log"
    grep -q '"step":"contract","status":"manifest_incomplete".*does not list 2.0.2, 2.0.1' "$FT_STATE_DIR/deploy.log"
    [[ $(last_result) == *'"status":"success"'*'warning: the release manifest does not list 2.0.2, 2.0.1'* ]]
    [[ $(state_value CONTRACT_STATUS) == "manifest_incomplete: "* ]]
    refute grep -q '"step":"contract_backup"' "$FT_STATE_DIR/deploy.log"

    run ft status
    [[ $output == *"contract: manifest_incomplete: the release manifest does not list 2.0.2, 2.0.1"* ]]
}

@test "the contract state is recorded for nothing due, deferred and applied" {
    deployed_to 2.0.1
    ft deploy 2.0.2 2>/dev/null
    [ "$(state_value CONTRACT_STATUS)" = "ok: nothing due" ]

    STUB_CONTRACT_DEFERRED=2099_01_01_000000_drop_legacy ft deploy 2.0.3 2>/dev/null
    [[ $(state_value CONTRACT_STATUS) == "deferred: 1 "* ]]

    STUB_CONTRACT_DUE=1 ft deploy 2.0.4 2>/dev/null
    [ "$(state_value CONTRACT_STATUS)" = "ok: 1 contract migration(s) applied" ]
}

@test "deferred contract migrations are reported in the check step" {
    deployed_to 2.0.1
    export STUB_CONTRACT_DEFERRED=2099_01_01_000000_drop_legacy

    run ft deploy 2.0.2

    [ "$status" -eq 0 ]
    grep -q '"step":"contract_check","status":"ok".*0 contract migration(s) due; 1 deferred' "$FT_STATE_DIR/deploy.log"
}

@test "the rollback floor never decreases" {
    deployed_to 2.0.1 2.0.2
    STUB_CONTRACT_DUE=1 STUB_FLOOR_AFTER=2.0.2 ft deploy 2.0.3 2>/dev/null

    STUB_FLOOR_BEFORE=2.0.1 run ft deploy 2.0.4

    [ "$status" -eq 0 ]
    [ "$(state_value ROLLBACK_FLOOR)" = 2.0.2 ]
}

@test "a rollback to the inactive color below the rollback floor is refused" {
    deployed_to 2.0.1 2.0.2
    STUB_CONTRACT_DUE=1 STUB_FLOOR_AFTER=2.0.3 ft deploy 2.0.3 2>/dev/null
    : >"$STUB_LOG"

    run ft rollback

    [ "$status" -eq 3 ]
    grep -q '"step":"floor","status":"failed".*2.0.2 is older than the rollback floor 2.0.3' "$FT_STATE_DIR/deploy.log"
    [ "$(state_value ACTIVE_COLOR)" = blue ]
    [ "$(edge_color)" = blue ]
    refute docker_called "up --detach --no-deps --force-recreate --wait"
}

@test "a rollback one release back works above the rollback floor and runs no contract phase" {
    deployed_to 2.0.1 2.0.2
    STUB_CONTRACT_DUE=1 STUB_FLOOR_AFTER=2.0.2 ft deploy 2.0.3 2>/dev/null
    : >"$STUB_LOG"

    run ft rollback

    [ "$status" -eq 0 ]
    [ "$(state_value ACTIVE_COLOR)" = green ]
    [ "$(state_value GREEN_VERSION)" = 2.0.2 ]
    [ "$(state_value ROLLBACK_FLOOR)" = 2.0.2 ]
    refute docker_called "ft:migrate"
}

@test "a rollback to an explicit older release is checked against the rollback floor" {
    deployed_to 2.0.1 2.0.2
    STUB_CONTRACT_DUE=1 STUB_FLOOR_AFTER=2.0.2 ft deploy 2.0.3 2>/dev/null
    : >"$STUB_LOG"

    run ft rollback 2.0.1
    [ "$status" -eq 3 ]
    grep -q '2.0.1 is older than the rollback floor 2.0.2' "$FT_STATE_DIR/deploy.log"
    [ "$(edge_color)" = blue ]
    refute docker_called "up --detach --no-deps --force-recreate --wait"

    run ft rollback 2.0.2
    [ "$status" -eq 0 ]
    [ "$(edge_color)" = green ]
    [ "$(state_value GREEN_VERSION)" = 2.0.2 ]
    docker_called "pull --quiet registry.test/fountaintrade-app:2.0.2"
}

@test "an explicit rollback target must be older than the active release" {
    deployed_to 2.0.1 2.0.2

    run ft rollback 2.0.2
    [ "$status" -eq 3 ]
    grep -q '2.0.2 is not older than the active 2.0.2; use deploy' "$FT_STATE_DIR/deploy.log"

    run ft rollback 2.0.1 2.0.0
    [ "$status" -eq 2 ]
}

@test "status shows the rollback floor" {
    deployed_to 2.0.1 2.0.2
    STUB_CONTRACT_DUE=1 STUB_FLOOR_AFTER=2.0.2 ft deploy 2.0.3 2>/dev/null

    run ft status

    [[ $output == *"rollback floor: 2.0.2"* ]]
}
