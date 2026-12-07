# shellcheck shell=bash

status_available() {
    command -v jq >/dev/null 2>&1
}

status_write() {
    local target=$1 tmp

    mkdir -p "$STATUS_DIR" || return 1
    tmp=$(mktemp "$STATUS_DIR/.tmp.XXXXXX") || return 1

    if ! cat >"$tmp"; then
        rm -f "$tmp"
        return 1
    fi

    chmod 0644 "$tmp"
    mv -f "$tmp" "$target"
}

status_history() {
    if [[ ! -f $LOG_FILE ]]; then
        printf '[]'
        return 0
    fi

    grep '"step":"result"' "$LOG_FILE" | tail -n 50 | jq -s 'map({ts, deploy_id, command, status, from_version, to_version, duration_ms, message})' 2>/dev/null || printf '[]'
}

status_export() {
    local running=${1:-false} installed=false active="" other="" history

    status_available || return 0

    history=$(status_history)

    if state_load && [[ -f $INSTALLED_FILE && -n ${STATE[ACTIVE_COLOR]:-} ]]; then
        installed=true
        active=${STATE[ACTIVE_COLOR]}
        other=$(other_color "$active")
    fi

    jq -n \
        --arg updated "$(timestamp)" \
        --argjson installed "$installed" \
        --argjson running "$running" \
        --arg active_color "$active" \
        --arg active_version "$([[ -n $active ]] && color_version "$active")" \
        --arg inactive_color "$other" \
        --arg inactive_version "$([[ -n $other ]] && color_version "$other")" \
        --arg floor "${STATE[ROLLBACK_FLOOR]:-}" \
        --arg contract "${STATE[CONTRACT_STATUS]:-}" \
        --argjson maintenance "$([[ -f $EDGE_MAINTENANCE_FILE ]] && printf true || printf false)" \
        --argjson history "$history" \
        '{
            schema: 1,
            updated_at: $updated,
            installed: $installed,
            running: $running,
            maintenance: $maintenance,
            active: (if $active_color == "" then null else {color: $active_color, version: $active_version} end),
            inactive: (if $inactive_color == "" or $inactive_version == "" then null else {color: $inactive_color, version: $inactive_version} end),
            rollback_floor: (if $floor == "" then null else $floor end),
            contract_status: (if $contract == "" then null else $contract end),
            last_result: ($history[-1] // null)
        }' | status_write "$STATUS_DIR/current.json"

    printf '%s' "$history" | jq '{schema: 1, updated_at: $updated, entries: (. | reverse)}' --arg updated "$(timestamp)" | status_write "$STATUS_DIR/history.json"
}

status_heartbeat() {
    status_available || return 0

    jq -n --arg now "$(timestamp)" --argjson interval "$FT_AGENT_INTERVAL" '{schema: 1, heartbeat_at: $now, interval_seconds: $interval}' | status_write "$STATUS_DIR/agent.json"
}

notice_set() {
    local kind=$1 version=$2 maintenance=$3 message=$4

    status_available || return 0

    jq -n --arg kind "$kind" --arg version "$version" --argjson maintenance "$maintenance" --arg message "$message" --arg now "$(timestamp)" \
        '{schema: 1, kind: $kind, version: $version, requires_maintenance: $maintenance, message: $message, started_at: $now}' | status_write "$STATUS_DIR/notice.json"
}

notice_clear() {
    rm -f "$STATUS_DIR/notice.json"
}

notify_result() {
    local result=$1 message=$2

    if [[ -z $FT_NOTIFY_COMMAND ]]; then
        return 0
    fi
    if [[ $FT_NOTIFY_ON != all && $result == success ]]; then
        return 0
    fi

    FT_NOTIFY_EVENT=deploy.result \
        FT_NOTIFY_STATUS=$result \
        FT_NOTIFY_MESSAGE=$message \
        FT_NOTIFY_DEPLOY_ID=$DEPLOY_ID \
        FT_NOTIFY_COMMAND_NAME=$COMMAND_NAME \
        FT_NOTIFY_FROM_VERSION=$FROM_VERSION \
        FT_NOTIFY_TO_VERSION=$TO_VERSION \
        timeout 30 bash -c "$FT_NOTIFY_COMMAND" >/dev/null 2>&1 ||
        log_event notify warning "" "the notification command failed"
}
