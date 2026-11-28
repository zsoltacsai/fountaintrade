# shellcheck shell=bash

readonly CONTRACT_EXIT_REFUSED=3
readonly CONTRACT_EXIT_MANIFEST_INCOMPLETE=4

CONTRACT_DUE=0
CONTRACT_CHECK_EXIT=0
CONTRACT_MISSING=""
DEPLOY_WARNING=""

contract_artisan() {
    local color=$1
    shift

    compose exec -T "app-$color" php artisan ft:migrate --contract \
        --installed="$TO_VERSION" --rollback-target="$FROM_VERSION" --no-interaction "$@" 2>&1
}

count_matches() {
    grep -cF -- "$1" <<<"$2" || true
}

contract_floor_from() {
    sed -n 's/^rollback floor: \([0-9A-Za-z.+-]*\)$/\1/p' <<<"$1" | tail -n 1
}

contract_record_status() {
    STATE[CONTRACT_STATUS]=$1
    STATE[CONTRACT_STATUS_AT]=$(timestamp)
    state_save
}

contract_record_floor() {
    local floor=$1 current=${STATE[ROLLBACK_FLOOR]:-}

    if [[ -z $floor ]] || ! semver_valid "$floor"; then
        return 0
    fi
    if [[ -n $current ]] && [[ $(semver_compare "$floor" "$current") != 1 ]]; then
        return 0
    fi

    STATE[ROLLBACK_FLOOR]=$floor
    state_save
    log_event rollback_floor ok "" "$floor (rollback to an older release is refused)"
}

contract_check() {
    local color=$1 output status deferred

    output=$(contract_artisan "$color" --check)
    status=$?
    CONTRACT_CHECK_EXIT=$status
    contract_record_floor "$(contract_floor_from "$output")"

    if ((status == CONTRACT_EXIT_MANIFEST_INCOMPLETE)); then
        CONTRACT_MISSING=$(sed -n 's/^manifest incomplete: //p' <<<"$output" | tail -n 1)
        STEP_MESSAGE="release manifest incomplete: ${CONTRACT_MISSING:-unknown}"
        return 1
    fi

    if ((status != 0)); then
        STEP_MESSAGE="contract check refused (exit $status): $(grep -E '[0-9]{4}_[0-9]{2}_[0-9]{2}_[0-9]{6}_|refused' <<<"$output" | head -n 3 | paste -sd' ' -)"
        return 1
    fi

    CONTRACT_DUE=$(sed -n 's/^due: \([0-9]*\)$/\1/p' <<<"$output" | tail -n 1)
    CONTRACT_DUE=${CONTRACT_DUE:-0}
    deferred=$(count_matches deferred: "$output")
    STEP_MESSAGE="$CONTRACT_DUE contract migration(s) due; $deferred deferred"

    if ((CONTRACT_DUE == 0)); then
        if ((deferred > 0)); then
            contract_record_status "deferred: $deferred contract migration(s) not due yet"
        else
            contract_record_status "ok: nothing due"
        fi
    fi
}

run_contract() {
    local color=$1 output status

    output=$(contract_artisan "$color")
    status=$?
    contract_record_floor "$(contract_floor_from "$output")"

    if ((status != 0)); then
        STEP_MESSAGE="contract migrations failed (exit $status); retried by the next deploy"
        return 1
    fi

    STEP_MESSAGE="$(count_matches " DONE" "$output") contract migration(s) applied"
    contract_record_status "ok: $STEP_MESSAGE"
}

contract_warn() {
    local status=$1 message=$2

    DEPLOY_WARNING=$message
    log_event contract "$status" "" "$message"
    contract_record_status "$status: $message"
}

contract_phase() {
    local color=$1

    CONTRACT_DUE=0

    if ! step contract_check contract_check "$color"; then
        if ((CONTRACT_CHECK_EXIT == CONTRACT_EXIT_MANIFEST_INCOMPLETE)); then
            contract_warn manifest_incomplete "the release manifest does not list ${CONTRACT_MISSING:-the needed releases}; no contract migration runs until the release is added (ft:release:manifest)"
        elif ((CONTRACT_CHECK_EXIT == CONTRACT_EXIT_REFUSED)); then
            contract_warn warning "the contract phase was refused; nothing was dropped, the next deploy checks again"
        else
            contract_warn warning "the contract check failed; nothing was dropped, the next deploy checks again"
        fi
        return 0
    fi

    if ((CONTRACT_DUE == 0)); then
        return 0
    fi

    if ! step contract_backup run_backup; then
        contract_warn warning "the backup before the contract phase failed; the contract migrations are postponed to the next deploy"
        return 0
    fi

    if ! step contract run_contract "$color"; then
        contract_warn warning "the contract migrations failed; traffic is unaffected, the next deploy retries them"
    fi
}

rollback_floor_allows() {
    local floor=${STATE[ROLLBACK_FLOOR]:-}

    if [[ -z $floor ]]; then
        STEP_MESSAGE="no rollback floor recorded"
        return 0
    fi

    if [[ $(semver_compare "$TO_VERSION" "$floor") == -1 ]]; then
        STEP_MESSAGE="$TO_VERSION is older than the rollback floor $floor: a contract migration removed what it needs"
        return 1
    fi

    STEP_MESSAGE="$TO_VERSION is not older than the rollback floor $floor"
}
