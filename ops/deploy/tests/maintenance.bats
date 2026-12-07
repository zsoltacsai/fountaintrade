#!/usr/bin/env bats

bats_require_minimum_version 1.5.0

load helpers

steps_of_last_run() {
    local id
    id=$(last_result | sed -n 's/.*"deploy_id":"\([^"]*\)".*/\1/p')
    grep "\"deploy_id\":\"$id\"" "$FT_STATE_DIR/deploy.log" | grep '"status":"ok"' | sed -n 's/.*"step":"\([^"]*\)".*/\1/p' | paste -sd' ' -
}

@test "a release that requires maintenance opens the maintenance page first and closes it after the observation" {
    installed_at 2.0.1
    export STUB_MAINTENANCE=true

    run ft deploy 2.0.2

    [ "$status" -eq 0 ]
    [ "$(steps_of_last_run)" = "preflight backup maintenance_on start migrate worker ready smoke switch observe stop_old maintenance_off contract_check" ]
    [ ! -e "$FT_STATE_DIR/edge/maintenance-on.map" ]
    [ "$(state_value ACTIVE_COLOR)" = green ]
    [ "$(jq -r '.maintenance' "$FT_STATE_DIR/status/current.json")" = false ]
}

@test "a release without the maintenance label never touches the maintenance map" {
    installed_at 2.0.1

    run ft deploy 2.0.2

    [ "$status" -eq 0 ]
    [[ $(steps_of_last_run) != *maintenance* ]]
}

@test "the notice announces the update before the backup and disappears when the run ends" {
    installed_at 2.0.1
    export STUB_MAINTENANCE=true
    printf '#!/usr/bin/env bash\ncp "%s/status/notice.json" "%s/notice-at-backup"\necho backup-ok\n' "$FT_STATE_DIR" "$BATS_TEST_TMPDIR" >"$BATS_TEST_TMPDIR/probe-backup"
    chmod +x "$BATS_TEST_TMPDIR/probe-backup"
    export FT_BACKUP_COMMAND=$BATS_TEST_TMPDIR/probe-backup

    run ft deploy 2.0.2

    [ "$status" -eq 0 ]
    [ "$(jq -r '.requires_maintenance' "$BATS_TEST_TMPDIR/notice-at-backup")" = true ]
    [ "$(jq -r '.version' "$BATS_TEST_TMPDIR/notice-at-backup")" = 2.0.2 ]
    [ "$(jq -r '.kind' "$BATS_TEST_TMPDIR/notice-at-backup")" = update ]
    [ ! -e "$FT_STATE_DIR/status/notice.json" ]
}

@test "a failure before the migration rolls back and reopens the application" {
    installed_at 2.0.1
    export STUB_MAINTENANCE=true STUB_FAIL="up+--detach+--no-deps+--force-recreate+--wait+--wait-timeout+180+app-green"

    run ft deploy 2.0.2

    [ "$status" -eq 1 ]
    [[ $(last_result) == *'"status":"rolled_back"'* ]]
    [ ! -e "$FT_STATE_DIR/edge/maintenance-on.map" ]
    [ "$(state_value ACTIVE_COLOR)" = blue ]
}

@test "a failure after the migration started keeps the maintenance page and asks for manual action" {
    installed_at 2.0.1
    export STUB_MAINTENANCE=true STUB_MIGRATE_EXIT=1

    run ft deploy 2.0.2

    [ "$status" -eq 5 ]
    [[ $(last_result) == *'"status":"rollback_failed"'* ]]
    [[ $(last_result) == *"maintenance mode stays on"* ]]
    [ -f "$FT_STATE_DIR/edge/maintenance-on.map" ]
    [ "$(state_value ACTIVE_COLOR)" = blue ]
    [ "$(jq -r '.maintenance' "$FT_STATE_DIR/status/current.json")" = true ]
}

@test "the maintenance command switches the page on and off by hand" {
    installed_at 2.0.1

    run ft maintenance on
    [ "$status" -eq 0 ]
    [ "$(cat "$FT_STATE_DIR/edge/maintenance-on.map")" = '~.* 1;' ]
    docker_called "exec -T edge nginx -s reload"
    [[ $(ft status) == *"maintenance: on"* ]]

    run ft maintenance off
    [ "$status" -eq 0 ]
    [ ! -e "$FT_STATE_DIR/edge/maintenance-on.map" ]
    [[ $(ft status) == *"maintenance: off"* ]]

    run ft maintenance sideways
    [ "$status" -eq 2 ]
}

@test "a rollback never turns the maintenance page on" {
    installed_at 2.0.1
    ft deploy 2.0.2 2>/dev/null
    export STUB_MAINTENANCE=true

    run ft rollback

    [ "$status" -eq 0 ]
    [ ! -e "$FT_STATE_DIR/edge/maintenance-on.map" ]
}
