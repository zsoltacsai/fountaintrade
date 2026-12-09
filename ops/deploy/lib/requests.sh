# shellcheck shell=bash

readonly REQUEST_ID_PATTERN='^[A-Za-z0-9][A-Za-z0-9-]{7,63}$'
readonly REQUEST_MAX_BYTES=4096
readonly REQUEST_ACTIONS=(check deploy rollback sync)

REQUEST_REASON=""
AGENT_RESTART=0

requests_prepare() {
    mkdir -p "$REQUEST_INBOX" "$REQUEST_SEEN" "$REQUEST_PROCESSED" "$STATUS_DIR/requests"
    chmod 0755 "$STATUS_DIR" "$STATUS_DIR/requests"
    chmod 0700 "$REQUEST_DIR" "$REQUEST_SEEN" "$REQUEST_PROCESSED"
    chmod 0770 "$REQUEST_INBOX"

    if [[ $(id -u) == 0 ]]; then
        chown "$FT_REQUEST_OWNER" "$REQUEST_INBOX" 2>/dev/null || true
    fi
}

request_epoch() {
    date -u -d "$1" +%s 2>/dev/null
}

request_regular_file() {
    [[ -f $1 && ! -L $1 ]]
}

request_signature_valid() {
    local json=$1 signature=$2 raw

    if [[ ! -r $FT_REQUEST_PUBLIC_KEY ]]; then
        REQUEST_REASON="the request public key is not readable: $FT_REQUEST_PUBLIC_KEY"
        return 1
    fi

    raw=$(mktemp) || return 1

    if ! base64 -d <"$signature" >"$raw" 2>/dev/null || [[ $(wc -c <"$raw") -ne 64 ]]; then
        rm -f "$raw"
        REQUEST_REASON="the signature is not 64 bytes of base64"
        return 1
    fi

    if ! openssl pkeyutl -verify -pubin -inkey "$FT_REQUEST_PUBLIC_KEY" -rawin -in "$json" -sigfile "$raw" >/dev/null 2>&1; then
        rm -f "$raw"
        REQUEST_REASON="the signature does not verify"
        return 1
    fi

    rm -f "$raw"
}

request_fields_valid() {
    local json=$1 id=$2 action version issued expires now issued_at expires_at

    if ! jq -e --arg id "$id" '
        type == "object"
        and (["action", "expires_at", "id", "issued_at", "requested_by", "v"] - keys == [])
        and (keys - ["action", "expires_at", "id", "issued_at", "requested_by", "v", "version"] == [])
        and .v == 1 and .id == $id
        and (.action | type == "string") and (.requested_by | type == "string" and length <= 200)
        and (.issued_at | type == "string") and (.expires_at | type == "string")
        and ((.version // "") | type == "string")' "$json" >/dev/null 2>&1; then
        REQUEST_REASON="the request is not in the expected format"
        return 1
    fi

    action=$(jq -r '.action' "$json")
    version=$(jq -r '.version // ""' "$json")
    issued=$(jq -r '.issued_at' "$json")
    expires=$(jq -r '.expires_at' "$json")

    if [[ ! " ${REQUEST_ACTIONS[*]} " == *" $action "* ]]; then
        REQUEST_REASON="unknown action: ${action:0:40}"
        return 1
    fi

    case $action in
        check)
            [[ -z $version ]] || { REQUEST_REASON="check takes no version"; return 1; }
            ;;
        deploy)
            semver_valid "$version" || { REQUEST_REASON="deploy needs a semantic version"; return 1; }
            ;;
        sync)
            semver_valid "$version" || { REQUEST_REASON="sync needs a semantic version"; return 1; }
            ;;
        rollback)
            [[ -z $version ]] || semver_valid "$version" || { REQUEST_REASON="rollback takes no version or a semantic version"; return 1; }
            ;;
    esac

    issued_at=$(request_epoch "$issued") || { REQUEST_REASON="issued_at is not a date"; return 1; }
    expires_at=$(request_epoch "$expires") || { REQUEST_REASON="expires_at is not a date"; return 1; }
    now=$(date -u +%s)

    if ((expires_at - issued_at > FT_REQUEST_MAX_AGE || expires_at <= issued_at)); then
        REQUEST_REASON="the validity window is not between 1 and $FT_REQUEST_MAX_AGE seconds"
        return 1
    fi
    if ((now > expires_at)); then
        REQUEST_REASON="the request expired"
        return 1
    fi
    if ((issued_at - now > FT_REQUEST_CLOCK_SKEW)); then
        REQUEST_REASON="the request is issued in the future"
        return 1
    fi
}

request_result() {
    local id=$1 status=$2 outcome=$3 exit_code=$4 reason=$5 deploy_id=${6:-}

    status_available || return 0

    jq -n --arg id "$id" --arg status "$status" --arg outcome "$outcome" --argjson exit_code "${exit_code:-0}" --arg reason "${reason:0:400}" --arg deploy_id "$deploy_id" --arg now "$(timestamp)" \
        --arg action "${REQUEST_ACTION:-}" --arg version "${REQUEST_VERSION:-}" --arg by "${REQUEST_BY:-}" \
        '{schema: 1, id: $id, action: (if $action == "" then null else $action end), version: (if $version == "" then null else $version end), requested_by: (if $by == "" then null else $by end),
          status: $status, outcome: $outcome, exit_code: $exit_code, reason: (if $reason == "" then null else $reason end),
          deploy_id: (if $deploy_id == "" then null else $deploy_id end), finished_at: $now}' |
        status_write "$STATUS_DIR/requests/$id.json"

    request_prune_results
}

request_prune_results() {
    local file count=0

    while IFS= read -r file; do
        count=$((count + 1))
        if ((count > 100)); then
            rm -f "$file"
        fi
    done < <(ls -1t "$STATUS_DIR"/requests/*.json 2>/dev/null)
}

request_reject() {
    local id=$1 reason=$2

    log_event request rejected "" "$id: $reason"
    request_result "$id" rejected rejected 0 "$reason"
}

request_last_result() {
    grep '"step":"result"' "$LOG_FILE" 2>/dev/null | tail -n 1
}

request_sync_allowed() {
    local version=$1 active

    if ! state_load || [[ ! -f $INSTALLED_FILE || -z ${STATE[ACTIVE_COLOR]:-} ]]; then
        REQUEST_REASON="no release is installed yet"
        return 1
    fi

    active=$(color_version "${STATE[ACTIVE_COLOR]}")
    if [[ -z $active ]]; then
        REQUEST_REASON="the active release has no recorded version"
        return 1
    fi

    case $(semver_compare "$version" "$active") in
        -1)
            REQUEST_REASON="$version is older than the active $active"
            return 1
            ;;
        0)
            return 0
            ;;
    esac

    if ! status_available || ! jq -e --arg version "$version" '[.releases[]? | select(.version == $version)] | length > 0' "$STATUS_DIR/available.json" >/dev/null 2>&1; then
        REQUEST_REASON="$version is not in the release list; run a check first"
        return 1
    fi
}

request_execute_sync() {
    local version=$1 bootstrap=$FT_PROJECT_DIR/ops/vps/ft-bootstrap output exit_code=0 outcome=failed message

    if ! request_sync_allowed "$version"; then
        request_result "$REQUEST_ID" done refused 1 "$REQUEST_REASON"
        return
    fi

    if [[ ! -x $bootstrap ]]; then
        request_result "$REQUEST_ID" done failed 1 "ft-bootstrap is not available under $FT_PROJECT_DIR/ops/vps"
        return
    fi

    output=$("$bootstrap" sync "$version" --apply --no-restart --project-dir "$FT_PROJECT_DIR" 2>&1) || exit_code=$?
    printf '%s\n' "$output" >&2
    message=$(printf '%s\n' "$output" | tail -n 3 | tr -d '\000-\010\013-\037' | tr '\n' ' ')

    case $exit_code in
        0)
            outcome=success
            AGENT_RESTART=1
            message=""
            ;;
        4)
            outcome=busy
            message="another deploy, rollback or install is running"
            ;;
    esac

    request_result "$REQUEST_ID" done "$outcome" "$exit_code" "$message"
}

request_execute() {
    local action=$1 version=$2 before after exit_code=0 outcome deploy_id message

    case $action in
        check)
            if check_releases; then
                request_result "$REQUEST_ID" done success 0 ""
            else
                request_result "$REQUEST_ID" done failed 1 "$CHECK_ERROR"
            fi
            return
            ;;
        sync)
            request_execute_sync "$version"
            return
            ;;
        deploy)
            before=$(request_last_result)
            "$FT_DEPLOY_HOME/ft-deploy" deploy "$version" >&2 || exit_code=$?
            ;;
        rollback)
            before=$(request_last_result)
            if [[ -n $version ]]; then
                "$FT_DEPLOY_HOME/ft-deploy" rollback "$version" >&2 || exit_code=$?
            else
                "$FT_DEPLOY_HOME/ft-deploy" rollback >&2 || exit_code=$?
            fi
            ;;
    esac

    after=$(request_last_result)
    outcome=failed
    deploy_id=""
    message=""

    if [[ $exit_code == 4 ]]; then
        outcome=busy
        message="another deploy, rollback or install is running"
    elif [[ -n $after && $after != "$before" ]]; then
        outcome=$(jq -r '.status' <<<"$after")
        deploy_id=$(jq -r '.deploy_id' <<<"$after")
        message=$(jq -r '.message // ""' <<<"$after")
    fi

    request_result "$REQUEST_ID" done "$outcome" "$exit_code" "$message" "$deploy_id"
}

request_handle() {
    local id=$1 json=$REQUEST_INBOX/$1.json signature=$REQUEST_INBOX/$1.sig size

    REQUEST_ID=$id
    REQUEST_ACTION=""
    REQUEST_VERSION=""
    REQUEST_BY=""
    REQUEST_REASON=""

    if [[ ! -e $signature ]]; then
        if (($(date +%s) - $(stat -c %Y "$json") < 5)); then
            return 0
        fi
        request_reject "$id" "no signature file"
        mv -f "$json" "$REQUEST_PROCESSED/$id.json"
        return 0
    fi

    {
        request_regular_file "$json" && request_regular_file "$signature" &&
            size=$(wc -c <"$json") && ((size <= REQUEST_MAX_BYTES)) &&
            (($(wc -c <"$signature") <= 256))
    } || {
        request_reject "$id" "the files are not small regular files"
        rm -f "$json" "$signature"
        return 0
    }

    mv -f "$json" "$REQUEST_PROCESSED/$id.json"
    mv -f "$signature" "$REQUEST_PROCESSED/$id.sig"
    json=$REQUEST_PROCESSED/$id.json
    signature=$REQUEST_PROCESSED/$id.sig

    if ! request_signature_valid "$json" "$signature"; then
        request_reject "$id" "$REQUEST_REASON"
        return 0
    fi

    if ! request_fields_valid "$json" "$id"; then
        request_reject "$id" "$REQUEST_REASON"
        return 0
    fi

    REQUEST_ACTION=$(jq -r '.action' "$json")
    REQUEST_VERSION=$(jq -r '.version // ""' "$json")
    REQUEST_BY=$(jq -r '.requested_by' "$json")

    if [[ -e $REQUEST_SEEN/$id ]]; then
        request_reject "$id" "the request id was already used"
        return 0
    fi
    : >"$REQUEST_SEEN/$id"

    log_event request accepted "" "$id: $REQUEST_ACTION ${REQUEST_VERSION} by ${REQUEST_BY:0:80}"
    request_execute "$REQUEST_ACTION" "$REQUEST_VERSION"
}

requests_process_inbox() {
    local file base id

    while IFS= read -r file; do
        base=${file##*/}
        id=${base%.json}

        if [[ ! $id =~ $REQUEST_ID_PATTERN ]]; then
            log_event request rejected "" "a file with an invalid name was removed from the inbox"
            rm -f -- "$file"
            continue
        fi

        request_handle "$id"
    done < <(find "$REQUEST_INBOX" -maxdepth 1 -name '*.json' -printf '%T@ %p\n' 2>/dev/null | sort -n | cut -d' ' -f2-)

    find "$REQUEST_INBOX" -maxdepth 1 -type f ! -name '*.json' ! -name '*.sig' -mmin +1 -delete 2>/dev/null
    find "$REQUEST_INBOX" -maxdepth 1 -name '*.sig' -mmin +10 -delete 2>/dev/null
    find "$REQUEST_SEEN" "$REQUEST_PROCESSED" -type f -mtime +30 -delete 2>/dev/null
    return 0
}
