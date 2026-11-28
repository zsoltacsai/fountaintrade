# shellcheck shell=bash

readonly STATE_KEYS=(
    INSTALLED_AT UPDATED_AT ACTIVE_COLOR
    BLUE_VERSION BLUE_APP_IMAGE BLUE_WEB_IMAGE
    GREEN_VERSION GREEN_APP_IMAGE GREEN_WEB_IMAGE
    ROLLBACK_FLOOR CONTRACT_STATUS CONTRACT_STATUS_AT
)

declare -A STATE=()
declare -A IMAGES=()

state_load() {
    local key value
    STATE=()

    [[ -f $STATE_FILE ]] || return 1

    while IFS='=' read -r key value; do
        if [[ $key =~ ^[A-Z_]+$ ]]; then
            STATE[$key]=$value
        fi
    done <"$STATE_FILE"

    IMAGES=(
        [blue_app]=${STATE[BLUE_APP_IMAGE]:-}
        [blue_web]=${STATE[BLUE_WEB_IMAGE]:-}
        [green_app]=${STATE[GREEN_APP_IMAGE]:-}
        [green_web]=${STATE[GREEN_WEB_IMAGE]:-}
    )
}

state_save() {
    local key tmp=$STATE_FILE.tmp

    STATE[UPDATED_AT]=$(timestamp)

    : >"$tmp"
    for key in "${STATE_KEYS[@]}"; do
        if [[ -n ${STATE[$key]:-} ]]; then
            printf '%s=%s\n' "$key" "${STATE[$key]}" >>"$tmp"
        fi
    done

    mv -f "$tmp" "$STATE_FILE"
}

color_key() {
    printf '%s' "${1^^}"
}

other_color() {
    if [[ $1 == blue ]]; then
        printf 'green'
    else
        printf 'blue'
    fi
}

state_record_release() {
    local color=$1 version=$2 app_image=$3 web_image=$4
    local key
    key=$(color_key "$color")

    STATE[${key}_VERSION]=$version
    STATE[${key}_APP_IMAGE]=$app_image
    STATE[${key}_WEB_IMAGE]=$web_image
    STATE[ACTIVE_COLOR]=$color
}

inflight_begin() {
    printf 'DEPLOY_ID=%s\nCOMMAND=%s\nTARGET_COLOR=%s\nSTARTED_AT=%s\n' \
        "$DEPLOY_ID" "$COMMAND_NAME" "$TARGET_COLOR" "$(timestamp)" >"$INFLIGHT_FILE"
}

inflight_end() {
    rm -f "$INFLIGHT_FILE"
}
