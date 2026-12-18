# shellcheck shell=bash

readonly EXIT_OK=0
readonly EXIT_FAILED=1
readonly EXIT_USAGE=2
readonly EXIT_REFUSED=3
readonly EXIT_LOCKED=4
readonly EXIT_ROLLBACK_FAILED=5

readonly CONFIG_KEYS=(
    FT_PROJECT_DIR FT_COMPOSE_PROJECT FT_COMPOSE_FILES FT_ENV_FILE FT_STATE_DIR
    FT_APP_REPOSITORY FT_WEB_REPOSITORY FT_PULL FT_COSIGN_VERIFY FT_COSIGN_ARGS
    FT_BACKUP_COMMAND FT_BACKUP_DIR FT_MIN_FREE_MB FT_INFRA_SERVICES FT_START_TIMEOUT
    FT_READY_ATTEMPTS FT_READY_INTERVAL FT_SWITCH_ATTEMPTS
    FT_OBSERVE_SECONDS FT_OBSERVE_INTERVAL FT_OBSERVE_MAX_FAILURES
    FT_REQUEST_PUBLIC_KEY FT_REQUEST_MAX_AGE FT_REQUEST_CLOCK_SKEW FT_REQUEST_OWNER FT_AGENT_INTERVAL
    FT_GITHUB_REPOSITORY FT_RELEASES_URL FT_GITHUB_TOKEN_FILE FT_ALLOW_PRERELEASE FT_CHECK_INTERVAL FT_CHECK_TIMEOUT
    FT_GHCR_TOKEN_FILE FT_GHCR_USER
    FT_NOTIFY_COMMAND FT_NOTIFY_ON
)

DEPLOY_ID=""
COMMAND_NAME=""
STEP_MESSAGE=""
TARGET_COLOR=""
FROM_VERSION=""
TO_VERSION=""

load_config() {
    local config_file=${FT_CONFIG:-/etc/fountaintrade/deploy.env}
    local name
    local -A overrides=()

    for name in "${CONFIG_KEYS[@]}"; do
        if [[ -v $name ]]; then
            overrides[$name]=${!name}
        fi
    done

    if [[ -f $config_file ]]; then
        # shellcheck source=/dev/null
        source "$config_file"
    fi

    for name in "${!overrides[@]}"; do
        printf -v "$name" '%s' "${overrides[$name]}"
    done

    : "${FT_PROJECT_DIR:=/opt/fountaintrade}"
    : "${FT_COMPOSE_PROJECT:=fountaintrade}"
    : "${FT_COMPOSE_FILES:=compose.prod.yaml}"
    : "${FT_ENV_FILE:=/etc/fountaintrade/app.env}"
    : "${FT_STATE_DIR:=/var/lib/fountaintrade}"
    : "${FT_APP_REPOSITORY:=}"
    : "${FT_WEB_REPOSITORY:=}"
    : "${FT_PULL:=1}"
    : "${FT_COSIGN_VERIFY:=1}"
    : "${FT_COSIGN_ARGS:=}"
    : "${FT_BACKUP_COMMAND:=$FT_PROJECT_DIR/ops/backup/ft-backup full}"
    : "${FT_BACKUP_DIR:=$FT_STATE_DIR/backups}"
    : "${FT_MIN_FREE_MB:=2048}"
    : "${FT_INFRA_SERVICES:=mariadb redis}"
    : "${FT_START_TIMEOUT:=180}"
    : "${FT_READY_ATTEMPTS:=20}"
    : "${FT_READY_INTERVAL:=3}"
    : "${FT_SWITCH_ATTEMPTS:=10}"
    : "${FT_OBSERVE_SECONDS:=60}"
    : "${FT_OBSERVE_INTERVAL:=2}"
    : "${FT_OBSERVE_MAX_FAILURES:=2}"
    : "${FT_REQUEST_PUBLIC_KEY:=/etc/fountaintrade/update-request.pub}"
    : "${FT_REQUEST_MAX_AGE:=600}"
    : "${FT_REQUEST_CLOCK_SKEW:=60}"
    : "${FT_REQUEST_OWNER:=33:33}"
    : "${FT_AGENT_INTERVAL:=5}"
    : "${FT_GITHUB_REPOSITORY:=}"
    : "${FT_RELEASES_URL:=}"
    : "${FT_GITHUB_TOKEN_FILE:=}"
    : "${FT_ALLOW_PRERELEASE:=0}"
    : "${FT_CHECK_INTERVAL:=3600}"
    : "${FT_CHECK_TIMEOUT:=20}"
    : "${FT_GHCR_TOKEN_FILE:=$(dirname -- "$config_file")/ghcr-read.token}"
    : "${FT_GHCR_USER:=}"
    : "${FT_NOTIFY_COMMAND:=}"
    : "${FT_NOTIFY_ON:=failures}"

    STATE_FILE=$FT_STATE_DIR/state.env
    INSTALLED_FILE=$FT_STATE_DIR/installed
    INFLIGHT_FILE=$FT_STATE_DIR/inflight.env
    LOCK_FILE=$FT_STATE_DIR/deploy.lock
    LOG_FILE=$FT_STATE_DIR/deploy.log
    EDGE_DIR=$FT_STATE_DIR/edge
    EDGE_FILE=$EDGE_DIR/active.conf
    EDGE_MAINTENANCE_FILE=$EDGE_DIR/maintenance-on.map
    STATUS_DIR=$FT_STATE_DIR/status
    REQUEST_DIR=$FT_STATE_DIR/requests
    REQUEST_INBOX=$REQUEST_DIR/inbox
    REQUEST_SEEN=$REQUEST_DIR/seen
    REQUEST_PROCESSED=$REQUEST_DIR/processed
}

now_ms() {
    local now=${EPOCHREALTIME/[.,]/}
    printf '%s' "$((10#${now:0:${#now}-3}))"
}

timestamp() {
    printf '%(%Y-%m-%dT%H:%M:%SZ)T' -1
}

new_deploy_id() {
    printf '%(%Y%m%dT%H%M%SZ)T-%04x%04x' -1 "$RANDOM" "$RANDOM"
}

json_string() {
    local value=$1
    value=${value//\\/\\\\}
    value=${value//\"/\\\"}
    value=${value//$'\n'/\\n}
    value=${value//$'\r'/\\r}
    value=${value//$'\t'/\\t}
    value=${value//[$'\001'-$'\037']/}
    printf '"%s"' "$value"
}

log_event() {
    local step=$1 status=$2 duration=${3:-} message=${4:-}
    local line

    line="{\"ts\":$(json_string "$(timestamp)")"
    line+=",\"deploy_id\":$(json_string "$DEPLOY_ID")"
    line+=",\"command\":$(json_string "$COMMAND_NAME")"
    line+=",\"step\":$(json_string "$step")"
    line+=",\"status\":$(json_string "$status")"
    if [[ -n $duration ]]; then
        line+=",\"duration_ms\":$duration"
    fi
    if [[ -n $TARGET_COLOR ]]; then
        line+=",\"color\":$(json_string "$TARGET_COLOR")"
    fi
    if [[ -n $FROM_VERSION ]]; then
        line+=",\"from_version\":$(json_string "$FROM_VERSION")"
    fi
    if [[ -n $TO_VERSION ]]; then
        line+=",\"to_version\":$(json_string "$TO_VERSION")"
    fi
    if [[ -n $message ]]; then
        line+=",\"message\":$(json_string "${message:0:500}")"
    fi
    line+="}"

    if [[ ! -e $LOG_FILE ]]; then
        (umask 027 && : >"$LOG_FILE")
    fi

    printf '%s\n' "$line" >>"$LOG_FILE"
    printf 'ft-deploy: %s %s%s\n' "$step" "$status" "${message:+ ($message)}" >&2
}

step() {
    local name=$1
    shift
    local started
    started=$(now_ms)
    STEP_MESSAGE=""

    log_event "$name" started

    if "$@"; then
        log_event "$name" ok "$(($(now_ms) - started))" "$STEP_MESSAGE"
        return 0
    fi

    log_event "$name" failed "$(($(now_ms) - started))" "$STEP_MESSAGE"
    return 1
}

die_usage() {
    printf 'ft-deploy: %s\n' "$1" >&2
    usage >&2
    exit "$EXIT_USAGE"
}

acquire_lock() {
    mkdir -p "$FT_STATE_DIR"
    exec {LOCK_FD}>>"$LOCK_FILE"

    if ! flock -n "$LOCK_FD"; then
        log_event lock refused "" "another deploy, rollback or install is running"
        exit "$EXIT_LOCKED"
    fi
}
