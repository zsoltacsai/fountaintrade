#!/usr/bin/env bats

load helpers

@test "a healthy host reports every check ok and exits zero" {
    run monitor check
    [ "$status" -eq 0 ]
    [ "$(result_of application)" = ok ]
    [ "$(result_of scheduler)" = ok ]
    [ "$(result_of queues)" = ok ]
    [ "$(result_of disk)" = ok ]
    [ "$(result_of backup)" = ok ]
    [ "$(result_of binlog)" = ok ]
    [ "$(result_of agent)" = ok ]
    [ "$(result_of maintenance)" = ok ]
}

@test "the probes run inside the edge container of the compose project" {
    run monitor check
    [ "$status" -eq 0 ]
    grep -q '^exec ftt-edge-1 wget' "$STUB_LOG"
}

@test "a failing readiness probe is critical" {
    export STUB_READY_FAIL=1
    run monitor check
    [ "$status" -eq 1 ]
    [ "$(result_of application)" = crit ]
}

@test "an unreachable metrics endpoint is unknown and does not fail the run on its own" {
    rm "$STUB_METRICS"
    run monitor check
    [ "$(result_of scheduler)" = unknown ]
    [ "$(result_of queues)" = unknown ]
}

@test "a stale scheduler heartbeat warns and then turns critical" {
    sed -i 's/"scheduler_heartbeat_age_seconds":20/"scheduler_heartbeat_age_seconds":240/' "$STUB_METRICS"
    run monitor check
    [ "$(result_of scheduler)" = warn ]

    sed -i 's/"scheduler_heartbeat_age_seconds":240/"scheduler_heartbeat_age_seconds":900/' "$STUB_METRICS"
    run monitor check
    [ "$(result_of scheduler)" = crit ]
}

@test "a missing scheduler heartbeat is critical" {
    sed -i 's/"scheduler_heartbeat_age_seconds":20/"scheduler_heartbeat_age_seconds":null/' "$STUB_METRICS"
    run monitor check
    [ "$(result_of scheduler)" = crit ]
}

@test "a backed-up critical queue warns with a lower limit than the others" {
    sed -i 's/"invoicing":{"pending":1/"invoicing":{"pending":60/' "$STUB_METRICS"
    run monitor check
    [ "$(result_of queues)" = warn ]
    [[ $output == *"invoicing has 60 pending jobs"* ]]

    healthy_metrics
    sed -i 's/"default":{"pending":3/"default":{"pending":60/' "$STUB_METRICS"
    run monitor check
    [ "$(result_of queues)" = ok ]
}

@test "failed jobs and exceptions above the limit warn" {
    sed -i 's/"failed_jobs":0/"failed_jobs":80/; s/"count":0/"count":40/' "$STUB_METRICS"
    run monitor check
    [ "$(result_of failed_jobs)" = warn ]
    [ "$(result_of exceptions)" = warn ]
}

@test "disk usage warns at 80 percent and is critical at 90 percent or low free space" {
    STUB_DISK_USED=85 run monitor check
    [ "$(result_of disk)" = warn ]

    STUB_DISK_USED=95 run monitor check
    [ "$(result_of disk)" = crit ]

    STUB_DISK_USED=20 STUB_DISK_FREE=500 run monitor check
    [ "$(result_of disk)" = crit ]
}

@test "a missing or old full backup is critical" {
    rm "$FT_STATE_DIR/backup.log"
    run monitor check
    [ "$(result_of backup)" = crit ]
    [ "$(result_of binlog)" = crit ]

    fresh_backups
    rm "$FT_STATE_DIR/backup.log"
    write_backup_result full $((30 * 3600))
    write_backup_result binlog 60
    run monitor check
    [ "$(result_of backup)" = crit ]
    [ "$(result_of binlog)" = ok ]
}

@test "a failed backup result does not count as a successful one" {
    rm "$FT_STATE_DIR/backup.log"
    write_backup_result full 60 failed
    write_backup_result binlog 60 failed
    run monitor check
    [ "$(result_of backup)" = crit ]
    [ "$(result_of binlog)" = crit ]
}

@test "a binlog shipment older than the RPO window is critical" {
    rm "$FT_STATE_DIR/backup.log"
    write_backup_result full 60
    write_backup_result binlog $((20 * 60))
    run monitor check
    [ "$(result_of binlog)" = crit ]
}

@test "a recent successful restore drill is ok" {
    run monitor check
    [ "$(result_of drill)" = ok ]
}

@test "a missing restore drill warns and does not fail the backup checks" {
    rm "$FT_STATE_DIR/backup.log"
    write_backup_result full 60
    write_backup_result binlog 60
    run monitor check
    [ "$(result_of drill)" = warn ]
    [ "$(result_of backup)" = ok ]
    [[ $output == *"no restore drill recorded"* ]]
}

@test "a restore drill older than the monthly window warns" {
    rm "$FT_STATE_DIR/backup.log"
    write_backup_result full 60
    write_backup_result binlog 60
    write_backup_result drill $((40 * 86400))
    run monitor check
    [ "$(result_of drill)" = warn ]
    [[ $output == *"40 days ago"* ]]
}

@test "the drill window is configurable" {
    rm "$FT_STATE_DIR/backup.log"
    write_backup_result full 60
    write_backup_result binlog 60
    write_backup_result drill $((40 * 86400))
    FT_MONITOR_DRILL_MAX_DAYS=45 run monitor check
    [ "$(result_of drill)" = ok ]
}

@test "a failed or refused latest restore drill is critical even when an older one succeeded" {
    write_backup_result drill 60 failed
    run monitor check
    [ "$(result_of drill)" = crit ]
    [[ $output == *"failed"* ]]

    write_backup_result drill 30 refused
    run monitor check
    [ "$(result_of drill)" = crit ]
    [[ $output == *"refused"* ]]
}

@test "a successful drill after a failed one clears the critical state" {
    write_backup_result drill 120 failed
    write_backup_result drill 60
    run monitor check
    [ "$(result_of drill)" = ok ]
}

@test "a drill result with an unreadable timestamp warns instead of failing the run" {
    printf '{"ts":"not-a-date","deploy_id":"x","command":"drill","step":"result","status":"success"}\n' >>"$FT_STATE_DIR/backup.log"
    run monitor check
    [ "$(result_of drill)" = warn ]
}

@test "the restore drill check never reaches the public status page" {
    write_backup_result drill 60 failed
    run monitor run
    ! grep -qi drill "$FT_STATE_DIR/edge/status/status.json" "$FT_STATE_DIR/edge/status/index.html"
}

@test "a drill alert fires once on the state change, not on every run" {
    run monitor run
    write_backup_result drill 60 failed
    run monitor run
    [ "$(grep -c '^drill crit ok$' "$ALERT_LOG")" -eq 1 ]
    run monitor run
    [ "$(grep -c '^drill crit' "$ALERT_LOG")" -eq 1 ]
}

@test "a failed drill is critical even when its timestamp is unreadable" {
    printf '{"ts":"not-a-date","deploy_id":"x","command":"drill","step":"result","status":"failed"}\n' >>"$FT_STATE_DIR/backup.log"
    run monitor check
    [ "$(result_of drill)" = crit ]
    [[ $output == *"failed"* ]]
    [[ $output == *"unreadable"* ]]
}

@test "a failed drill dated in the future is still critical" {
    printf '{"ts":"%s","deploy_id":"x","command":"drill","step":"result","status":"refused"}\n' "$(epoch_to_iso $(($(date +%s) + 86400)))" >>"$FT_STATE_DIR/backup.log"
    run monitor check
    [ "$(result_of drill)" = crit ]
    [[ $output == *"refused"* ]]
}

@test "a drill result line that is not valid JSON gets an exact warning" {
    printf '{"ts":"broken","command":"drill","step":"result","status":\n' >>"$FT_STATE_DIR/backup.log"
    run monitor check
    [ "$(result_of drill)" = warn ]
    [[ $output == *"the last restore drill entry in backup.log is not valid JSON"* ]]
    [[ $output != *"no restore drill recorded"* ]]
}

@test "a drill result without a status is critical" {
    printf '{"ts":"%s","deploy_id":"x","command":"drill","step":"result"}\n' "$(epoch_to_iso $(($(date +%s) - 60)))" >>"$FT_STATE_DIR/backup.log"
    run monitor check
    [ "$(result_of drill)" = crit ]
    [[ $output == *"not successful"* ]]
}

@test "a successful drill dated in the future warns" {
    write_backup_result drill -86400
    run monitor check
    [ "$(result_of drill)" = warn ]
    [[ $output == *"dated in the future"* ]]
}

@test "the drill age is counted in whole days" {
    rm "$FT_STATE_DIR/backup.log"
    write_backup_result full 60
    write_backup_result binlog 60
    write_backup_result drill $((35 * 86400 + 80000))
    run monitor check
    [ "$(result_of drill)" = ok ]
    write_backup_result drill $((36 * 86400))
    run monitor check
    [ "$(result_of drill)" = warn ]
}

@test "a drill attempt blocked by the restore lock is noted but does not hide a good or a failed result" {
    write_backup_lock_refused drill 30
    run monitor check
    [ "$(result_of drill)" = ok ]
    [[ $output == *"blocked by a running restore"* ]]

    write_backup_result drill 20 failed
    write_backup_lock_refused drill 10
    run monitor check
    [ "$(result_of drill)" = crit ]
    [[ $output == *"blocked by a running restore"* ]]
}

@test "a drill that is blocked and has no earlier result is a missing drill" {
    rm "$FT_STATE_DIR/backup.log"
    write_backup_result full 60
    write_backup_result binlog 60
    write_backup_lock_refused drill 30
    run monitor check
    [ "$(result_of drill)" = warn ]
    [[ $output == *"no restore drill recorded"* ]]
}

@test "backup checks can be switched off" {
    rm "$FT_STATE_DIR/backup.log"
    FT_MONITOR_BACKUP_CHECK=0 run monitor check
    [ "$status" -eq 0 ]
    [ -z "$(result_of backup)" ]
}

@test "a stale or missing agent heartbeat warns" {
    printf '{"schema":1,"heartbeat_at":"%s"}\n' "$(epoch_to_iso $(($(date +%s) - 600)))" >"$FT_STATE_DIR/status/agent.json"
    run monitor check
    [ "$(result_of agent)" = warn ]

    rm "$FT_STATE_DIR/status/agent.json"
    run monitor check
    [ "$(result_of agent)" = warn ]
}

@test "a failed last deploy is critical and a refused one warns" {
    printf '{"last_result":{"command":"deploy","status":"failed"}}\n' >"$FT_STATE_DIR/status/current.json"
    run monitor check
    [ "$(result_of deploy)" = crit ]

    printf '{"last_result":{"command":"deploy","status":"refused"}}\n' >"$FT_STATE_DIR/status/current.json"
    run monitor check
    [ "$(result_of deploy)" = warn ]

    printf '{"last_result":{"command":"deploy","status":"success"}}\n' >"$FT_STATE_DIR/status/current.json"
    run monitor check
    [ "$(result_of deploy)" = ok ]
}

@test "maintenance mode that lasts too long is critical" {
    : >"$FT_STATE_DIR/edge/maintenance-on.map"
    run monitor check
    [ "$(result_of maintenance)" = ok ]

    touch -d '2 hours ago' "$FT_STATE_DIR/edge/maintenance-on.map"
    run monitor check
    [ "$(result_of maintenance)" = crit ]
}

@test "the certificate check reads the expiry of the configured file" {
    command -v openssl >/dev/null || skip "openssl is not installed"
    local key=$BATS_TEST_TMPDIR/key.pem cert=$BATS_TEST_TMPDIR/cert.pem

    openssl req -x509 -newkey rsa:2048 -nodes -keyout "$key" -out "$cert" -days 3 -subj /CN=test >/dev/null 2>&1
    FT_MONITOR_CERT_FILE=$cert run monitor check
    [ "$(result_of certificate)" = crit ]

    openssl req -x509 -newkey rsa:2048 -nodes -keyout "$key" -out "$cert" -days 10 -subj /CN=test >/dev/null 2>&1
    FT_MONITOR_CERT_FILE=$cert run monitor check
    [ "$(result_of certificate)" = warn ]

    openssl req -x509 -newkey rsa:2048 -nodes -keyout "$key" -out "$cert" -days 60 -subj /CN=test >/dev/null 2>&1
    FT_MONITOR_CERT_FILE=$cert run monitor check
    [ "$(result_of certificate)" = ok ]
}

@test "an unreadable certificate file warns" {
    FT_MONITOR_CERT_FILE=$BATS_TEST_TMPDIR/none.pem run monitor check
    [ "$(result_of certificate)" = warn ]
}

@test "run writes the private status, the public status page and the public JSON" {
    run monitor run
    [ "$status" -eq 0 ]
    [ "$(jq -r .overall "$FT_STATE_DIR/status/monitor.json")" = ok ]
    [ "$(jq -r .checks.backup.status "$FT_STATE_DIR/status/monitor.json")" = ok ]
    [ "$(jq -r .state "$FT_STATE_DIR/edge/status/status.json")" = operational ]
    grep -q 'All systems operational' "$FT_STATE_DIR/edge/status/index.html"
}

@test "the public status exposes no internal check names or messages" {
    run monitor run
    [ "$status" -eq 0 ]
    ! grep -qiE 'backup|binlog|disk|scheduler|heartbeat' "$FT_STATE_DIR/edge/status/status.json" "$FT_STATE_DIR/edge/status/index.html"
}

@test "the public status shows an outage when readiness fails and maintenance when it is on" {
    export STUB_READY_FAIL=1
    run monitor run
    [ "$(jq -r .state "$FT_STATE_DIR/edge/status/status.json")" = outage ]

    unset STUB_READY_FAIL
    : >"$FT_STATE_DIR/edge/maintenance-on.map"
    run monitor run
    [ "$(jq -r .state "$FT_STATE_DIR/edge/status/status.json")" = maintenance ]
}

@test "a degraded background queue shows as degraded and not as an outage" {
    sed -i 's/"scheduler_heartbeat_age_seconds":20/"scheduler_heartbeat_age_seconds":900/' "$STUB_METRICS"
    run monitor run
    [ "$(jq -r .state "$FT_STATE_DIR/edge/status/status.json")" = degraded ]
}

@test "an alert is sent once when a check turns critical and a recovery when it is ok again" {
    export STUB_READY_FAIL=1
    run monitor run
    run monitor run
    [ "$(grep -c '^application crit ok$' "$ALERT_LOG")" -eq 1 ]

    unset STUB_READY_FAIL
    run monitor run
    grep -q '^application ok crit$' "$ALERT_LOG"
    [ "$(wc -l <"$ALERT_LOG")" -eq 2 ]
}

@test "a still-failing check alerts again only after the repeat interval" {
    export STUB_READY_FAIL=1
    export FT_ALERT_REPEAT_MINUTES=0
    run monitor run
    run monitor run
    [ "$(grep -c '^application crit' "$ALERT_LOG")" -eq 2 ]
}

@test "a failing alert command is retried on the next run" {
    export STUB_READY_FAIL=1
    FT_ALERT_COMMAND=false run monitor run
    [ "$(jq -r 'select(.check=="application") | .delivered' "$FT_STATE_DIR/monitor.log" | head -n1)" = failed ]
    FT_ALERT_COMMAND=false run monitor run
    [ "$(wc -l <"$FT_STATE_DIR/monitor.log")" -ge 2 ]
}

@test "without an alert command changes are only logged" {
    export STUB_READY_FAIL=1
    FT_ALERT_COMMAND= run monitor run
    [ "$(jq -r 'select(.check=="application") | .delivered' "$FT_STATE_DIR/monitor.log" | head -n1)" = skipped ]
}

@test "unknown results keep the previous state instead of raising an alert" {
    run monitor run
    rm "$STUB_METRICS"
    run monitor run
    [ ! -s "$ALERT_LOG" ]
    [ "$(jq -r .checks.scheduler.status "$FT_STATE_DIR/status/monitor.json")" = ok ]
}

@test "status prints the last stored result" {
    run monitor run
    run monitor status
    [ "$status" -eq 0 ]
    [[ $output == *"overall: ok"* ]]
}

@test "an unknown command prints the usage and exits with 2" {
    run monitor frobnicate
    [ "$status" -eq 2 ]
}

@test "the health token never reaches the command line and is passed through the environment" {
    printf 'secret-token-value\n' >"$BATS_TEST_TMPDIR/health.token"
    export STUB_ENV_LOG=$BATS_TEST_TMPDIR/env.log
    : >"$STUB_ENV_LOG"

    FT_MONITOR_HEALTH_TOKEN_FILE=$BATS_TEST_TMPDIR/health.token run monitor check
    [ "$status" -eq 0 ]
    [ "$(result_of application)" = ok ]
    [ "$(result_of scheduler)" = ok ]
    ! grep -q 'secret-token-value' "$STUB_LOG"
    grep -q 'token=secret-token-value' "$STUB_ENV_LOG"
    grep -q 'X-Health-Token' "$STUB_LOG"
}

@test "a failing probe with a token is critical like without one" {
    printf 'secret-token-value\n' >"$BATS_TEST_TMPDIR/health.token"
    export STUB_READY_FAIL=1

    FT_MONITOR_HEALTH_TOKEN_FILE=$BATS_TEST_TMPDIR/health.token run monitor check
    [ "$(result_of application)" = crit ]
}

@test "metrics without a queues list or with an empty one make the queue check unknown" {
    jq 'del(.queues)' "$STUB_METRICS" >"$STUB_METRICS.tmp" && mv "$STUB_METRICS.tmp" "$STUB_METRICS"
    run monitor check
    [ "$(result_of queues)" = unknown ]

    jq '. + {queues: {}}' "$STUB_METRICS" >"$STUB_METRICS.tmp" && mv "$STUB_METRICS.tmp" "$STUB_METRICS"
    run monitor check
    [ "$(result_of queues)" = unknown ]
}

heartbeat_setup() {
    export STUB_CURL_LOG=$BATS_TEST_TMPDIR/curl.log
    : >"$STUB_CURL_LOG"
    export FT_MONITOR_PING_URL_FILE=$BATS_TEST_TMPDIR/ping.url
    printf 'https://ping.example.test/abc-123\n' >"$FT_MONITOR_PING_URL_FILE"
    chmod 600 "$FT_MONITOR_PING_URL_FILE"
}

@test "no heartbeat is sent without a configured ping URL file" {
    export STUB_CURL_LOG=$BATS_TEST_TMPDIR/curl.log
    : >"$STUB_CURL_LOG"

    run monitor run
    [ "$status" -eq 0 ]
    [ ! -s "$STUB_CURL_LOG" ]
}

@test "a run pings the URL from the file and keeps it off the command line" {
    heartbeat_setup

    run monitor run
    [ "$status" -eq 0 ]
    grep -q '^url = "https://ping.example.test/abc-123"$' "$STUB_CURL_LOG"
    run grep '^curl ' "$STUB_CURL_LOG"
    [[ $output != *"ping.example.test"* ]]
}

@test "a critical result appends the configured failure suffix" {
    heartbeat_setup
    export FT_MONITOR_PING_FAIL_SUFFIX=/fail
    export STUB_READY_FAIL=1

    run monitor run
    [ "$status" -eq 1 ]
    grep -q '^url = "https://ping.example.test/abc-123/fail"$' "$STUB_CURL_LOG"
}

@test "a warning does not use the failure suffix" {
    heartbeat_setup
    export FT_MONITOR_PING_FAIL_SUFFIX=/fail
    printf '{"version":"1.2.3","queues":{},"failed_jobs":999,"scheduler_heartbeat_age_seconds":20,"exceptions":{"window_minutes":5,"count":0}}' >"$STUB_METRICS"

    run monitor run
    grep -q '^url = "https://ping.example.test/abc-123"$' "$STUB_CURL_LOG"
}

@test "a failed ping is logged and does not change the exit status" {
    heartbeat_setup
    export STUB_CURL_FAIL=1

    run monitor run
    [ "$status" -eq 0 ]
    grep -q '"check":"heartbeat".*"delivered":"failed"' "$FT_STATE_DIR/monitor.log"
}

@test "an unreadable or malformed ping URL file is logged and nothing is sent" {
    heartbeat_setup
    rm -f "$FT_MONITOR_PING_URL_FILE"

    run monitor run
    [ "$status" -eq 0 ]
    grep -q 'the ping URL file is not readable' "$FT_STATE_DIR/monitor.log"

    printf 'not a url "; evil\n' >"$FT_MONITOR_PING_URL_FILE"

    run monitor run
    grep -q 'does not hold one http(s) URL' "$FT_STATE_DIR/monitor.log"
    [ ! -s "$STUB_CURL_LOG" ]
}

@test "check alone does not ping" {
    heartbeat_setup

    run monitor check
    [ "$status" -eq 0 ]
    [ ! -s "$STUB_CURL_LOG" ]
}

@test "the ping settings come from the configuration file" {
    heartbeat_setup
    unset FT_MONITOR_PING_URL_FILE
    printf 'https://ping.example.test/from-config\n' >"$BATS_TEST_TMPDIR/config-ping.url"
    chmod 600 "$BATS_TEST_TMPDIR/config-ping.url"
    printf 'FT_MONITOR_PING_URL_FILE=%s\nFT_MONITOR_PING_FAIL_SUFFIX=/fail\n' "$BATS_TEST_TMPDIR/config-ping.url" >"$FT_MONITOR_CONFIG"
    export STUB_READY_FAIL=1

    run monitor run
    [ "$status" -eq 1 ]
    grep -q '^url = "https://ping.example.test/from-config/fail"$' "$STUB_CURL_LOG"
}

@test "the environment overrides the ping settings of the configuration file" {
    heartbeat_setup
    printf 'https://ping.example.test/from-config\n' >"$BATS_TEST_TMPDIR/config-ping.url"
    chmod 600 "$BATS_TEST_TMPDIR/config-ping.url"
    printf 'FT_MONITOR_PING_URL_FILE=%s\nFT_MONITOR_PING_FAIL_SUFFIX=/config-fail\n' "$BATS_TEST_TMPDIR/config-ping.url" >"$FT_MONITOR_CONFIG"
    export FT_MONITOR_PING_FAIL_SUFFIX=/fail
    export STUB_READY_FAIL=1

    run monitor run
    [ "$status" -eq 1 ]
    grep -q '^url = "https://ping.example.test/abc-123/fail"$' "$STUB_CURL_LOG"
}

@test "a ping URL file readable by group or others is flagged but still used" {
    heartbeat_setup
    chmod 644 "$FT_MONITOR_PING_URL_FILE"

    run monitor run
    [ "$status" -eq 0 ]
    [[ $output == *"readable by group or others"* ]]
    grep -q '^url = "https://ping.example.test/abc-123"$' "$STUB_CURL_LOG"
}

@test "a private ping URL file raises no warning" {
    heartbeat_setup

    run monitor run
    [[ $output != *"readable by group or others"* ]]
}

@test "an invalid failure suffix sends nothing and is logged" {
    heartbeat_setup
    export FT_MONITOR_PING_FAIL_SUFFIX='/fail?x=1 --header a'

    run monitor run
    [ "$status" -eq 0 ]
    [ ! -s "$STUB_CURL_LOG" ]
    grep -q 'FT_MONITOR_PING_FAIL_SUFFIX may only contain' "$FT_STATE_DIR/monitor.log"
}

@test "the own invoicer check is absent while the metrics carry no invoicing section" {
    run monitor check
    [[ $output != *invoicing* ]]
}

@test "the own invoicer check is ok when the queues are within limits" {
    printf '{"version":"1.2.3","queues":{"default":{"pending":1}},"failed_jobs":0,"scheduler_heartbeat_age_seconds":20,"exceptions":{"window_minutes":5,"count":0},"invoicing":{"tax_reports":{"halted":0},"pdf":{"oldest_pending_age_seconds":30,"alert_after_seconds":900},"nav":{"breaker_open":false}}}' >"$STUB_METRICS"
    run monitor check
    [ "$(result_of invoicing)" = ok ]
}

@test "a document without a PDF for longer than the alert limit warns" {
    printf '{"version":"1.2.3","queues":{"default":{"pending":1}},"failed_jobs":0,"scheduler_heartbeat_age_seconds":20,"exceptions":{"window_minutes":5,"count":0},"invoicing":{"tax_reports":{"halted":0},"pdf":{"oldest_pending_age_seconds":901,"alert_after_seconds":900},"nav":{"breaker_open":false}}}' >"$STUB_METRICS"
    run monitor check
    [ "$(result_of invoicing)" = warn ]
    [[ $output == *"no PDF for 901s"* ]]
}

@test "halted tax reports and an open NAV breaker warn" {
    printf '{"version":"1.2.3","queues":{"default":{"pending":1}},"failed_jobs":0,"scheduler_heartbeat_age_seconds":20,"exceptions":{"window_minutes":5,"count":0},"invoicing":{"tax_reports":{"halted":2},"pdf":{"oldest_pending_age_seconds":null,"alert_after_seconds":900},"nav":{"breaker_open":true}}}' >"$STUB_METRICS"
    run monitor check
    [ "$(result_of invoicing)" = warn ]
    [[ $output == *"2 tax reports are halted"* ]]
    [[ $output == *"NAV outage breaker is open"* ]]
}
