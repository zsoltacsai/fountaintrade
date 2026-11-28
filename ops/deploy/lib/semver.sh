# shellcheck shell=bash

readonly SEMVER_PATTERN='^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(-([0-9A-Za-z-]+(\.[0-9A-Za-z-]+)*))?$'

semver_valid() {
    [[ $1 =~ $SEMVER_PATTERN ]]
}

semver_compare_identifiers() {
    local left=$1 right=$2

    if [[ $left =~ ^[0-9]+$ && $right =~ ^[0-9]+$ ]]; then
        if ((10#$left < 10#$right)); then
            printf -- '-1'
        elif ((10#$left > 10#$right)); then
            printf '1'
        else
            printf '0'
        fi
    elif [[ $left =~ ^[0-9]+$ ]]; then
        printf -- '-1'
    elif [[ $right =~ ^[0-9]+$ ]]; then
        printf '1'
    elif [[ $left < $right ]]; then
        printf -- '-1'
    elif [[ $left > $right ]]; then
        printf '1'
    else
        printf '0'
    fi
}

semver_compare() {
    local left=$1 right=$2
    local -a left_parts right_parts left_pre right_pre
    local left_prerelease="" right_prerelease="" index result

    [[ $left =~ $SEMVER_PATTERN ]] || return 2
    left_parts=("${BASH_REMATCH[1]}" "${BASH_REMATCH[2]}" "${BASH_REMATCH[3]}")
    left_prerelease=${BASH_REMATCH[5]}

    [[ $right =~ $SEMVER_PATTERN ]] || return 2
    right_parts=("${BASH_REMATCH[1]}" "${BASH_REMATCH[2]}" "${BASH_REMATCH[3]}")
    right_prerelease=${BASH_REMATCH[5]}

    for index in 0 1 2; do
        result=$(semver_compare_identifiers "${left_parts[index]}" "${right_parts[index]}")
        if [[ $result != 0 ]]; then
            printf '%s' "$result"
            return 0
        fi
    done

    if [[ -z $left_prerelease && -z $right_prerelease ]]; then
        printf '0'
        return 0
    fi
    if [[ -z $left_prerelease ]]; then
        printf '1'
        return 0
    fi
    if [[ -z $right_prerelease ]]; then
        printf -- '-1'
        return 0
    fi

    IFS=. read -ra left_pre <<<"$left_prerelease"
    IFS=. read -ra right_pre <<<"$right_prerelease"

    for ((index = 0; index < ${#left_pre[@]} && index < ${#right_pre[@]}; index++)); do
        result=$(semver_compare_identifiers "${left_pre[index]}" "${right_pre[index]}")
        if [[ $result != 0 ]]; then
            printf '%s' "$result"
            return 0
        fi
    done

    if ((${#left_pre[@]} < ${#right_pre[@]})); then
        printf -- '-1'
    elif ((${#left_pre[@]} > ${#right_pre[@]})); then
        printf '1'
    else
        printf '0'
    fi
}
