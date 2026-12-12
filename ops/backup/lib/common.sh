# shellcheck shell=bash

readonly EXIT_OK=0
readonly EXIT_FAILED=1
readonly EXIT_USAGE=2
readonly EXIT_REFUSED=3
readonly EXIT_LOCKED=4

readonly CONFIG_KEYS=(
    FT_PROJECT_DIR FT_COMPOSE_PROJECT FT_COMPOSE_FILES FT_ENV_FILE FT_STATE_DIR
    FT_BACKUP_ENV_FILE FT_BACKUP_TOOLS_IMAGE FT_BACKUP_PULL FT_BACKUP_RECIPIENTS_FILE FT_BACKUP_IDENTITY_FILE
    FT_BACKUP_WORK_DIR FT_BACKUP_LOG FT_BACKUP_OBJECTS FT_BACKUP_PRUNE FT_BACKUP_LOCK_WAIT
    FT_BACKUP_KEEP_DAILY FT_BACKUP_KEEP_WEEKLY FT_BACKUP_KEEP_MONTHLY
    FT_BACKUP_ZSTD_LEVEL FT_BACKUP_ZSTD_THREADS FT_BACKUP_DRILL_CHECKS FT_BACKUP_DRILL_DIR
    FT_BACKUP_SIGNING_KEY_FILE FT_BACKUP_VERIFY_KEY_FILE FT_BACKUP_INCOMPLETE_HOURS
    FT_BACKUP_START_TIMEOUT FT_BACKUP_READY_ATTEMPTS FT_BACKUP_READY_INTERVAL
)

RUN_ID=""
COMMAND_NAME=""
STEP_MESSAGE=""
BACKUP_ID=""
COMMAND_STARTED=0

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
    : "${FT_BACKUP_ENV_FILE:=/etc/fountaintrade/backup.env}"
    : "${FT_BACKUP_TOOLS_IMAGE:=fountaintrade-backup-tools:1}"
    : "${FT_BACKUP_PULL:=0}"
    : "${FT_BACKUP_RECIPIENTS_FILE:=/etc/fountaintrade/backup-recipients.txt}"
    : "${FT_BACKUP_IDENTITY_FILE:=/etc/fountaintrade/backup-identity.txt}"
    : "${FT_BACKUP_SIGNING_KEY_FILE:=/etc/fountaintrade/backup-signing.key}"
    : "${FT_BACKUP_VERIFY_KEY_FILE:=/etc/fountaintrade/backup-signing.key.pub}"
    : "${FT_BACKUP_INCOMPLETE_HOURS:=24}"
    : "${FT_BACKUP_WORK_DIR:=$FT_STATE_DIR/backup-work}"
    : "${FT_BACKUP_LOG:=$FT_STATE_DIR/backup.log}"
    : "${FT_BACKUP_OBJECTS:=1}"
    : "${FT_BACKUP_PRUNE:=1}"
    : "${FT_BACKUP_LOCK_WAIT:=900}"
    : "${FT_BACKUP_KEEP_DAILY:=7}"
    : "${FT_BACKUP_KEEP_WEEKLY:=4}"
    : "${FT_BACKUP_KEEP_MONTHLY:=12}"
    : "${FT_BACKUP_ZSTD_LEVEL:=3}"
    : "${FT_BACKUP_ZSTD_THREADS:=2}"
    : "${FT_BACKUP_DRILL_CHECKS:=}"
    : "${FT_BACKUP_DRILL_DIR:=$FT_STATE_DIR/drills}"
    : "${FT_BACKUP_START_TIMEOUT:=300}"
    : "${FT_BACKUP_READY_ATTEMPTS:=30}"
    : "${FT_BACKUP_READY_INTERVAL:=2}"

    STATE_FILE=$FT_STATE_DIR/state.env
    LOCK_DIR=$FT_STATE_DIR
}

now_ms() {
    local now=${EPOCHREALTIME/[.,]/}
    printf '%s' "$((10#${now:0:${#now}-3}))"
}

timestamp() {
    printf '%(%Y-%m-%dT%H:%M:%SZ)T' -1
}

new_run_id() {
    printf '%(%Y%m%dT%H%M%SZ)T-%04x%04x' -1 "$RANDOM" "$RANDOM"
}

new_backup_id() {
    printf '%(%Y%m%dT%H%M%SZ)T' -1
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
    line+=",\"deploy_id\":$(json_string "$RUN_ID")"
    line+=",\"command\":$(json_string "$COMMAND_NAME")"
    line+=",\"step\":$(json_string "$step")"
    line+=",\"status\":$(json_string "$status")"
    if [[ -n $duration ]]; then
        line+=",\"duration_ms\":$duration"
    fi
    if [[ -n $BACKUP_ID ]]; then
        line+=",\"backup_id\":$(json_string "$BACKUP_ID")"
    fi
    if [[ -n $message ]]; then
        line+=",\"message\":$(json_string "${message:0:500}")"
    fi
    line+="}"

    mkdir -p "$(dirname -- "$FT_BACKUP_LOG")"
    printf '%s\n' "$line" >>"$FT_BACKUP_LOG"
    printf 'ft-backup: %s %s%s\n' "$step" "$status" "${message:+ ($message)}" >&2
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

finish() {
    local result=$1 message=${2:-} code

    case $result in
        success) code=$EXIT_OK ;;
        refused) code=$EXIT_REFUSED ;;
        *) code=$EXIT_FAILED ;;
    esac

    log_event result "$result" "$(($(now_ms) - COMMAND_STARTED))" "$message"
    exit "$code"
}

die_usage() {
    printf 'ft-backup: %s\n' "$1" >&2
    usage >&2
    exit "$EXIT_USAGE"
}

acquire_lock() {
    mkdir -p "$LOCK_DIR"
    exec {LOCK_FD}>>"$LOCK_DIR/$1.lock"

    if ! flock -w "$FT_BACKUP_LOCK_WAIT" "$LOCK_FD"; then
        log_event lock refused "" "another $1 run holds $1.lock"
        exit "$EXIT_LOCKED"
    fi
}

state_value() {
    [[ -f $STATE_FILE ]] || return 0
    sed -n "s/^$1=//p" "$STATE_FILE" | tail -n 1
}

compose_prod() {
    local -a file_names file_args=()
    local file_name

    read -ra file_names <<<"$FT_COMPOSE_FILES"
    for file_name in "${file_names[@]}"; do
        file_args+=(-f "$FT_PROJECT_DIR/$file_name")
    done

    docker compose --project-name "$FT_COMPOSE_PROJECT" --project-directory "$FT_PROJECT_DIR" \
        "${file_args[@]}" --env-file "$FT_ENV_FILE" "$@"
}

mariadb_exec() {
    compose_prod exec -T mariadb "$@"
}

mariadb_query() {
    mariadb_exec sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb --user=root --batch --skip-column-names -e "$1"' sh "$1"
}

TOOLS_MOUNTS=()
TOOLS_NETWORK=""

tools_pipe() {
    TOOLS_STDIN=1 tools "$@"
}

tools() {
    local -a arguments=(run --rm)

    if [[ ${TOOLS_STDIN:-0} == 1 ]]; then
        arguments+=(-i)
    fi

    arguments+=(--env-file "$FT_BACKUP_ENV_FILE" --env-file "$FT_ENV_FILE"
        -e FT_BACKUP_ZSTD_LEVEL="$FT_BACKUP_ZSTD_LEVEL" -e FT_BACKUP_ZSTD_THREADS="$FT_BACKUP_ZSTD_THREADS"
        -v "$FT_BACKUP_HOME/tools/ft-backup-tools:/usr/local/bin/ft-backup-tools:ro")

    if [[ -n $TOOLS_NETWORK ]]; then
        arguments+=(--network "$TOOLS_NETWORK")
    fi

    docker "${arguments[@]}" "${TOOLS_MOUNTS[@]}" "$FT_BACKUP_TOOLS_IMAGE" ft-backup-tools "$@"
}

with_recipients() {
    TOOLS_MOUNTS=(-v "$FT_BACKUP_RECIPIENTS_FILE:/run/ft/recipients:ro")
}

with_identity() {
    TOOLS_MOUNTS=(-v "$FT_BACKUP_IDENTITY_FILE:/run/ft/identity:ro")
}

with_signing_key() {
    TOOLS_MOUNTS=(-v "$FT_BACKUP_SIGNING_KEY_FILE:/run/ft/signing-key:ro")
}

with_verify_key() {
    TOOLS_MOUNTS=(-v "$FT_BACKUP_VERIFY_KEY_FILE:/run/ft/verify-key:ro")
}

sign_file() {
    local file=$1 signature status

    with_signing_key
    signature=$(tools_pipe sign <"$file" 2>/dev/null)
    status=$?
    without_mounts

    if ((status != 0)) || [[ ! $signature =~ ^[A-Za-z0-9+/=]+$ ]]; then
        return 1
    fi
    printf '%s\n' "$signature" >"$file.sig"
}

verify_file() {
    local file=$1 signature_file=$2 signature status

    [[ -s $signature_file ]] || return 1
    signature=$(head -n 1 "$signature_file")
    [[ $signature =~ ^[A-Za-z0-9+/=]+$ ]] || return 1

    with_verify_key
    tools_pipe verify "$signature" <"$file" >/dev/null 2>&1
    status=$?
    without_mounts
    return "$status"
}

without_mounts() {
    TOOLS_MOUNTS=()
    TOOLS_NETWORK=""
}

env_file_value() {
    grep -E "^$2=" "$1" | tail -n 1 | cut -d= -f2- || true
}

require_separate_targets() {
    local app_bucket app_endpoint app_key backup_bucket backup_endpoint backup_key

    app_bucket=$(env_file_value "$FT_ENV_FILE" AWS_BUCKET)
    app_endpoint=$(env_file_value "$FT_ENV_FILE" AWS_ENDPOINT)
    app_key=$(env_file_value "$FT_ENV_FILE" AWS_ACCESS_KEY_ID)
    backup_bucket=$(env_file_value "$FT_BACKUP_ENV_FILE" FT_BACKUP_S3_BUCKET)
    backup_endpoint=$(env_file_value "$FT_BACKUP_ENV_FILE" FT_BACKUP_S3_ENDPOINT)
    backup_key=$(env_file_value "$FT_BACKUP_ENV_FILE" FT_BACKUP_S3_ACCESS_KEY_ID)

    if [[ -n $backup_bucket && $backup_bucket == "$app_bucket" && ${backup_endpoint%/} == "${app_endpoint%/}" ]]; then
        STEP_MESSAGE="the backup bucket is the application files bucket: the backup needs its own bucket"
        return 1
    fi

    if [[ -n $backup_key && $backup_key == "$app_key" ]]; then
        STEP_MESSAGE="the backup access key is the application files access key: the backup needs its own key"
        return 1
    fi
}

check_tools() {
    local file

    for file in "$FT_ENV_FILE" "$FT_BACKUP_ENV_FILE"; do
        if [[ ! -r $file ]]; then
            STEP_MESSAGE="missing or unreadable: $file"
            return 1
        fi
    done

    require_separate_targets || return 1

    if [[ $FT_BACKUP_PULL == 1 ]] && ! docker pull --quiet "$FT_BACKUP_TOOLS_IMAGE" >/dev/null 2>&1; then
        STEP_MESSAGE="cannot pull $FT_BACKUP_TOOLS_IMAGE"
        return 1
    fi

    if ! docker image inspect "$FT_BACKUP_TOOLS_IMAGE" >/dev/null 2>&1; then
        STEP_MESSAGE="the tools image is not available: $FT_BACKUP_TOOLS_IMAGE"
        return 1
    fi
}

file_size() {
    stat -c %s "$1"
}

file_sha256() {
    sha256sum "$1" | cut -d' ' -f1
}
