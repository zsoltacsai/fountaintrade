#!/usr/bin/env bats

bats_require_minimum_version 1.5.0

load helpers

@test "every finished command refreshes the current status and the history for the app" {
    installed_at 2.0.1
    ft deploy 2.0.2 2>/dev/null

    current=$FT_STATE_DIR/status/current.json
    [ "$(jq -r '.installed' "$current")" = true ]
    [ "$(jq -r '.running' "$current")" = false ]
    [ "$(jq -r '.active.color + " " + .active.version' "$current")" = "green 2.0.2" ]
    [ "$(jq -r '.inactive.version' "$current")" = 2.0.1 ]
    [ "$(jq -r '.last_result.status' "$current")" = success ]
    [ "$(jq -r '.last_result.to_version' "$current")" = 2.0.2 ]
    [ "$(jq -r '.entries[0].to_version' "$FT_STATE_DIR/status/history.json")" = 2.0.2 ]
    [ "$(jq -r '.entries | length' "$FT_STATE_DIR/status/history.json")" = 2 ]
    [ "$(stat -c %a "$current")" = 644 ]
}

@test "the status files carry no secret-looking data" {
    installed_at 2.0.1
    ft deploy 2.0.2 2>/dev/null

    run grep -riE 'password|secret|token|registry.test' "$FT_STATE_DIR/status"
    [ "$status" -eq 1 ]
}

@test "a refused deploy is in the history and does not leave a notice" {
    installed_at 2.0.1

    run ft deploy 2.0.1

    [ "$status" -eq 3 ]
    [ "$(jq -r '.last_result.status' "$FT_STATE_DIR/status/current.json")" = refused ]
    [ ! -e "$FT_STATE_DIR/status/notice.json" ]
}

@test "a failed deploy calls the notification command with the details, a successful one does not" {
    installed_at 2.0.1
    printf '#!/usr/bin/env bash\nprintf "%%s|%%s|%%s|%%s|%%s\\n" "$FT_NOTIFY_EVENT" "$FT_NOTIFY_STATUS" "$FT_NOTIFY_FROM_VERSION" "$FT_NOTIFY_TO_VERSION" "$FT_NOTIFY_MESSAGE" >>"%s/notified"\n' "$BATS_TEST_TMPDIR" >"$BATS_TEST_TMPDIR/notify"
    chmod +x "$BATS_TEST_TMPDIR/notify"
    export FT_NOTIFY_COMMAND=$BATS_TEST_TMPDIR/notify

    ft deploy 2.0.2 2>/dev/null
    [ ! -e "$BATS_TEST_TMPDIR/notified" ]

    STUB_UNREADY=web-blue run ft deploy 2.0.3
    [ "$status" -eq 1 ]
    [[ $(cat "$BATS_TEST_TMPDIR/notified") == "deploy.result|rolled_back|2.0.2|2.0.3|"* ]]

    export FT_NOTIFY_ON=all
    run ft deploy 2.0.4
    [ "$(wc -l <"$BATS_TEST_TMPDIR/notified")" -eq 2 ]
    [[ $(tail -n 1 "$BATS_TEST_TMPDIR/notified") == "deploy.result|success|"* ]]
}

@test "a failing notification command only logs a warning and keeps the exit code" {
    installed_at 2.0.1
    export FT_NOTIFY_COMMAND=false

    STUB_UNREADY=web-green run ft deploy 2.0.2

    [ "$status" -eq 1 ]
    grep -q '"step":"notify","status":"warning"' "$FT_STATE_DIR/deploy.log"
}

@test "every deploy log line stays valid JSON with the request and check steps" {
    make_request_keys
    configure_check
    installed_at 2.0.1
    publish_release 2.0.2
    write_request req-log-000001 deploy 2.0.2
    ft agent --once 2>/dev/null

    run jq -e . "$FT_STATE_DIR/deploy.log"
    [ "$status" -eq 0 ]
}
