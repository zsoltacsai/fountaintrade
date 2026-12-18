# shellcheck shell=bash

REGISTRY_CONFIG_DIR=""
REGISTRY_ATTEMPTED=0
REGISTRY_HINT=""

registry_owner() {
    local path=${1#*/}

    if [[ $1 == */* && -n ${path%%/*} ]]; then
        printf '%s' "${path%%/*}"
    elif [[ -n $FT_GITHUB_REPOSITORY ]]; then
        printf '%s' "${FT_GITHUB_REPOSITORY%%/*}"
    fi
}

registry_redact() {
    local text=$1 secret=$2

    if [[ -n $secret ]]; then
        text=${text//"$secret"/***}
    fi

    printf '%s' "$text"
}

registry_last_line() {
    grep -v -e '^WARNING' -e '^[[:space:]]*$' <<<"$1" | tail -n 1 | cut -c 1-200
}

registry_login() {
    local reference=$1 host=${1%%/*} file=$FT_GHCR_TOKEN_FILE user token output

    if [[ $host != ghcr.io ]] || ((REGISTRY_ATTEMPTED)); then
        return 0
    fi

    REGISTRY_ATTEMPTED=1

    if [[ -z $file || ! -e $file ]]; then
        REGISTRY_HINT="no registry token file at ${file:-FT_GHCR_TOKEN_FILE}; a private $host package needs one (docs/deploy.md, GHCR token)"
        log_event registry skipped "" "no token file at ${file:-FT_GHCR_TOKEN_FILE}; pulling without a login"
        return 0
    fi

    if [[ ! -r $file ]]; then
        STEP_MESSAGE="the registry token file $file is not readable by $(id -un); it must be readable by the user running ft-deploy (chown root, chmod 600)"
        return 1
    fi

    token=$(tr -d '\r\n' <"$file")

    if [[ -z $token ]]; then
        STEP_MESSAGE="the registry token file $file is empty; write the read-only token into it (docs/deploy.md, GHCR token)"
        return 1
    fi

    user=${FT_GHCR_USER:-$(registry_owner "$reference")}

    if [[ -z $user ]]; then
        STEP_MESSAGE="the registry user is unknown; set FT_GHCR_USER in deploy.env"
        return 1
    fi

    mkdir -p "$FT_STATE_DIR"

    if ! REGISTRY_CONFIG_DIR=$(mktemp -d "$FT_STATE_DIR/docker-config.XXXXXX"); then
        REGISTRY_CONFIG_DIR=""
        STEP_MESSAGE="cannot create a private docker configuration directory under $FT_STATE_DIR"
        return 1
    fi

    chmod 0700 "$REGISTRY_CONFIG_DIR"
    trap registry_logout EXIT

    if ! output=$(DOCKER_CONFIG=$REGISTRY_CONFIG_DIR docker login "$host" --username "$user" --password-stdin <<<"$token" 2>&1); then
        output=$(registry_redact "$(registry_last_line "$output")" "$token")
        registry_logout
        STEP_MESSAGE="login to $host as $user failed: the token in $file is expired, revoked, not a classic token with read:packages, or does not belong to $user${output:+ ($output)}"
        return 1
    fi

    log_event registry ok "" "logged in to $host as $user"
}

registry_logout() {
    if [[ -n $REGISTRY_CONFIG_DIR ]]; then
        rm -rf -- "$REGISTRY_CONFIG_DIR"
        REGISTRY_CONFIG_DIR=""
    fi
}

with_registry() {
    if [[ -n $REGISTRY_CONFIG_DIR ]]; then
        DOCKER_CONFIG=$REGISTRY_CONFIG_DIR "$@"
    else
        "$@"
    fi
}

registry_pull_failure() {
    local reference=$1 output=$2 token="" detail

    if [[ -n $FT_GHCR_TOKEN_FILE && -r $FT_GHCR_TOKEN_FILE ]]; then
        token=$(tr -d '\r\n' <"$FT_GHCR_TOKEN_FILE")
    fi

    detail=$(registry_redact "$(registry_last_line "$output")" "$token")

    if [[ $output =~ unauthorized|denied|authentication[[:space:]]required|requires[[:space:]]authentication ]]; then
        if [[ -n $REGISTRY_CONFIG_DIR ]]; then
            STEP_MESSAGE="cannot pull $reference: the registry refused the token in $FT_GHCR_TOKEN_FILE (no read access to this package, or the token expired)"
        else
            STEP_MESSAGE="cannot pull $reference: the registry requires authentication. ${REGISTRY_HINT:-no registry login is configured; create the token file (docs/deploy.md, GHCR token)}"
        fi
        return 0
    fi

    STEP_MESSAGE="cannot pull $reference${detail:+: $detail}"
}
