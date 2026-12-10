# shellcheck shell=bash

MONITOR_HOME=$(cd -- "$BATS_TEST_DIRNAME/.." && pwd)

setup() {
    export STUB_LOG=$BATS_TEST_TMPDIR/docker.log
    export STUB_METRICS=$BATS_TEST_TMPDIR/metrics.json
    export FT_MONITOR_CONFIG=$BATS_TEST_TMPDIR/missing-monitor.env
    export FT_CONFIG=$BATS_TEST_TMPDIR/missing-deploy.env
    export FT_STATE_DIR=$BATS_TEST_TMPDIR/state
    export FT_COMPOSE_PROJECT=ftt
    export FT_ALERT_HOST=test-host
    export ALERT_LOG=$BATS_TEST_TMPDIR/alerts.log
    export PATH=$BATS_TEST_DIRNAME/stubs:$PATH
    mkdir -p "$FT_STATE_DIR/status" "$FT_STATE_DIR/edge"
    : >"$STUB_LOG"
    : >"$ALERT_LOG"

    healthy_metrics
    fresh_backups
    fresh_agent
    export FT_MONITOR_CERT_FILE=
    # shellcheck disable=SC2016
    export FT_ALERT_COMMAND='printf "%s %s %s\n" "$FT_ALERT_CHECK" "$FT_ALERT_STATUS" "$FT_ALERT_PREVIOUS" >>"$ALERT_LOG"'
}

monitor() {
    "$MONITOR_HOME/ft-monitor" "$@"
}

healthy_metrics() {
    cat >"$STUB_METRICS" <<JSON
{"version":"1.2.3","queues":{"critical":{"pending":0,"delayed":0,"reserved":0},"default":{"pending":3,"delayed":0,"reserved":1},"invoicing":{"pending":1,"delayed":0,"reserved":0}},"failed_jobs":0,"scheduler_heartbeat_age_seconds":20,"exceptions":{"window_minutes":5,"count":0}}
JSON
}

epoch_to_iso() {
    date -u -d "@$1" +%Y-%m-%dT%H:%M:%SZ
}

write_backup_result() {
    local command=$1 age_seconds=$2 status=${3:-success}

    printf '{"ts":"%s","deploy_id":"x","command":"%s","step":"result","status":"%s"}\n' \
        "$(epoch_to_iso "$(($(date +%s) - age_seconds))")" "$command" "$status" >>"$FT_STATE_DIR/backup.log"
}

fresh_backups() {
    rm -f "$FT_STATE_DIR/backup.log"
    write_backup_result full 3600
    write_backup_result binlog 120
    write_backup_result drill $((3 * 86400))
}

fresh_agent() {
    printf '{"schema":1,"heartbeat_at":"%s","interval_seconds":5}\n' "$(epoch_to_iso "$(date +%s)")" >"$FT_STATE_DIR/status/agent.json"
}

result_of() {
    # shellcheck disable=SC2154
    printf '%s\n' "$output" | awk -v name="$1" '$1 == name {print $2}'
}

write_backup_lock_refused() {
    local command=$1 age_seconds=$2

    printf '{"ts":"%s","deploy_id":"x","command":"%s","step":"lock","status":"refused","message":"another restore run holds restore.lock"}\n' \
        "$(epoch_to_iso "$(($(date +%s) - age_seconds))")" "$command" >>"$FT_STATE_DIR/backup.log"
}
