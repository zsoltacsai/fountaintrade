# shellcheck shell=bash

MAINTENANCE_REQUIRED=0
MIGRATION_STARTED=0
APP_REF=""
WEB_REF=""
APP_IMAGE=""
WEB_IMAGE=""
REQUESTED_VERSION=""
SWITCHED=0

compose() {
    local -a file_names file_args=()
    local file_name

    read -ra file_names <<<"$FT_COMPOSE_FILES"
    for file_name in "${file_names[@]}"; do
        file_args+=(-f "$FT_PROJECT_DIR/$file_name")
    done

    FT_BLUE_APP_IMAGE=${IMAGES[blue_app]:-fountaintrade-unset:0} \
        FT_BLUE_WEB_IMAGE=${IMAGES[blue_web]:-fountaintrade-unset:0} \
        FT_GREEN_APP_IMAGE=${IMAGES[green_app]:-fountaintrade-unset:0} \
        FT_GREEN_WEB_IMAGE=${IMAGES[green_web]:-fountaintrade-unset:0} \
        FT_EDGE_DIR=$EDGE_DIR \
        docker compose \
        --project-name "$FT_COMPOSE_PROJECT" \
        --project-directory "$FT_PROJECT_DIR" \
        "${file_args[@]}" \
        --env-file "$FT_ENV_FILE" \
        --profile blue --profile green \
        "$@"
}

color_version() {
    local key
    key=$(color_key "$1")
    printf '%s' "${STATE[${key}_VERSION]:-}"
}

release_resolve() {
    local argument=$1 version=${1#v} repository tag

    REQUESTED_VERSION=""

    if semver_valid "$version"; then
        if [[ -z $FT_APP_REPOSITORY || -z $FT_WEB_REPOSITORY ]]; then
            STEP_MESSAGE="FT_APP_REPOSITORY and FT_WEB_REPOSITORY must be set to deploy by version"
            return 1
        fi
        REQUESTED_VERSION=$version
        APP_REF=$FT_APP_REPOSITORY:$version
        WEB_REF=$FT_WEB_REPOSITORY:$version
        return 0
    fi

    tag=${argument##*:}
    repository=${argument%:*}

    if [[ $argument != *:* || $tag == */* || ! $tag =~ ^[A-Za-z0-9_][A-Za-z0-9_.-]{0,127}$ || ! $repository =~ ^[a-z0-9][a-z0-9._/:-]*$ ]]; then
        STEP_MESSAGE="not a version or an image reference with a tag: $argument"
        return 1
    fi
    if [[ -z $FT_WEB_REPOSITORY ]]; then
        STEP_MESSAGE="FT_WEB_REPOSITORY must be set to find the web image of $argument"
        return 1
    fi

    if semver_valid "${tag#v}"; then
        REQUESTED_VERSION=${tag#v}
    fi
    APP_REF=$argument
    WEB_REF=$FT_WEB_REPOSITORY:$tag
}

image_fetch() {
    local reference=$1 output

    if [[ $reference == *@sha256:* ]] && docker image inspect "$reference" >/dev/null 2>&1; then
        return 0
    fi

    if [[ $FT_PULL == 1 ]]; then
        registry_login "$reference" || return 1

        if ! output=$(with_registry docker pull --quiet "$reference" 2>&1); then
            registry_pull_failure "$reference" "$output"
            return 1
        fi
    fi

    if ! docker image inspect "$reference" >/dev/null 2>&1; then
        STEP_MESSAGE="image not available: $reference"
        return 1
    fi
}

image_pinned_reference() {
    local reference=$1 repository=${1%:*} digest

    if [[ $reference == *@sha256:* ]]; then
        printf '%s' "$reference"
        return 0
    fi

    while IFS= read -r digest; do
        if [[ $digest == "$repository@sha256:"* ]]; then
            printf '%s' "$digest"
            return 0
        fi
    done < <(docker image inspect --format '{{range .RepoDigests}}{{println .}}{{end}}' "$reference" 2>/dev/null)

    printf '%s' "$reference"
}

image_label() {
    local value
    value=$(docker image inspect --format "{{ index .Config.Labels \"$2\" }}" "$1" 2>/dev/null)

    if [[ $value == "<no value>" ]]; then
        value=""
    fi

    printf '%s' "$value"
}

image_verify() {
    local reference=$1
    local -a arguments=()

    read -ra arguments <<<"$FT_COSIGN_ARGS"

    if ! command -v cosign >/dev/null 2>&1; then
        STEP_MESSAGE="cosign is not installed but FT_COSIGN_VERIFY=1"
        return 1
    fi

    if ! with_registry cosign verify "${arguments[@]}" "$reference" >/dev/null 2>&1; then
        STEP_MESSAGE="signature verification failed for $reference"
        return 1
    fi
}

check_disk() {
    local path free
    local -a paths=("$FT_STATE_DIR")

    paths+=("$(docker info --format '{{.DockerRootDir}}' 2>/dev/null)")

    for path in "${paths[@]}"; do
        if [[ -z $path || ! -d $path ]]; then
            continue
        fi

        free=$(df -Pm "$path" | awk 'NR == 2 { print $4 }')

        if [[ ! $free =~ ^[0-9]+$ ]] || ((free < FT_MIN_FREE_MB)); then
            STEP_MESSAGE="only ${free:-unknown} MB free on $path (minimum: $FT_MIN_FREE_MB MB)"
            return 1
        fi
    done
}

release_check_labels() {
    local mode=$1 web_version minimum active

    TO_VERSION=$(image_label "$APP_IMAGE" org.opencontainers.image.version)
    web_version=$(image_label "$WEB_IMAGE" org.opencontainers.image.version)

    if ! semver_valid "$TO_VERSION"; then
        STEP_MESSAGE="the app image has no valid version label: '$TO_VERSION'"
        return 1
    fi
    if [[ $web_version != "$TO_VERSION" ]]; then
        STEP_MESSAGE="the web image version ($web_version) differs from the app image version ($TO_VERSION)"
        return 1
    fi
    if [[ -n $REQUESTED_VERSION && $REQUESTED_VERSION != "$TO_VERSION" ]]; then
        STEP_MESSAGE="the image is labelled $TO_VERSION, not $REQUESTED_VERSION"
        return 1
    fi

    if [[ $mode != deploy ]]; then
        return 0
    fi

    active=$(color_version "${STATE[ACTIVE_COLOR]}")

    case $(semver_compare "$TO_VERSION" "$active") in
        -1)
            STEP_MESSAGE="$TO_VERSION is older than the active $active"
            return 1
            ;;
        0)
            STEP_MESSAGE="$TO_VERSION is already active"
            return 1
            ;;
    esac

    if [[ $(image_label "$APP_IMAGE" io.fountaintrade.requires-maintenance) == true ]]; then
        MAINTENANCE_REQUIRED=1
    fi

    minimum=$(image_label "$APP_IMAGE" io.fountaintrade.min-upgrade-from)

    if [[ -n $minimum ]]; then
        if ! semver_valid "$minimum"; then
            STEP_MESSAGE="invalid min-upgrade-from label: '$minimum'"
            return 1
        fi
        if [[ $(semver_compare "$active" "$minimum") == -1 ]]; then
            STEP_MESSAGE="$TO_VERSION requires $minimum or newer to be installed first (active: $active)"
            return 1
        fi
    fi
}

critical_jobs_idle() {
    local output status

    output=$(compose exec -T "app-${STATE[ACTIVE_COLOR]}" php artisan ft:queue:idle --no-interaction 2>&1)
    status=$?

    case $status in
        0)
            return 0
            ;;
        1)
            STEP_MESSAGE="critical queue jobs are running: ${output//$'\n'/, }"
            return 1
            ;;
        *)
            STEP_MESSAGE="cannot check the critical queue jobs (exit $status)"
            return 1
            ;;
    esac
}

preflight() {
    local status

    preflight_checks "$@"
    status=$?
    registry_logout

    return "$status"
}

preflight_checks() {
    local mode=$1

    check_disk || return 1

    if [[ $mode != rollback ]]; then
        release_resolve "$RELEASE_ARGUMENT" || return 1
    fi

    image_fetch "$APP_REF" || return 1
    image_fetch "$WEB_REF" || return 1

    APP_IMAGE=$(image_pinned_reference "$APP_REF")
    WEB_IMAGE=$(image_pinned_reference "$WEB_REF")

    if [[ $FT_COSIGN_VERIFY == 1 ]]; then
        image_verify "$APP_IMAGE" || return 1
        image_verify "$WEB_IMAGE" || return 1
    fi

    release_check_labels "$mode" || return 1

    if [[ $mode != install ]]; then
        critical_jobs_idle || return 1
    fi

    STEP_MESSAGE="$APP_IMAGE"
}

run_backup() {
    local output status

    if [[ -z $FT_BACKUP_COMMAND ]]; then
        STEP_MESSAGE="FT_BACKUP_COMMAND is empty; no deploy without a backup"
        return 1
    fi

    output=$(
        FT_DEPLOY_ID=$DEPLOY_ID \
            FT_BACKUP_DIR=$FT_BACKUP_DIR \
            FT_FROM_VERSION=$FROM_VERSION \
            FT_TO_VERSION=$TO_VERSION \
            FT_COMPOSE_PROJECT=$FT_COMPOSE_PROJECT \
            FT_PROJECT_DIR=$FT_PROJECT_DIR \
            FT_COMPOSE_FILES=$FT_COMPOSE_FILES \
            FT_ENV_FILE=$FT_ENV_FILE \
            bash -c "$FT_BACKUP_COMMAND" 2>&1
    )
    status=$?

    if ((status != 0)); then
        STEP_MESSAGE="backup failed (exit $status): $(tail -n 1 <<<"$output")"
        return 1
    fi

    STEP_MESSAGE=$(tail -n 1 <<<"$output")
}

color_services() {
    printf '%s\n' "worker-$1" "scheduler-$1" "web-$1" "app-$1"
}

start_infra() {
    local -a services

    read -ra services <<<"$FT_INFRA_SERVICES"

    if ! compose up --detach --wait --wait-timeout "$FT_START_TIMEOUT" "${services[@]}" >/dev/null 2>&1; then
        STEP_MESSAGE="the infrastructure services did not become healthy: $FT_INFRA_SERVICES"
        return 1
    fi
}

start_color() {
    local color=$1
    local -a services

    mapfile -t services < <(color_services "$color")
    compose rm --force --stop "${services[@]}" >/dev/null 2>&1

    if ! compose up --detach --no-deps --force-recreate --wait --wait-timeout "$FT_START_TIMEOUT" "app-$color" "web-$color" >/dev/null 2>&1; then
        STEP_MESSAGE="app-$color and web-$color did not become healthy within ${FT_START_TIMEOUT}s"
        return 1
    fi
}

start_worker() {
    if ! compose up --detach --no-deps --force-recreate "worker-$1" >/dev/null 2>&1; then
        STEP_MESSAGE="worker-$1 did not start"
        return 1
    fi
}

stop_color() {
    local -a services

    mapfile -t services < <(color_services "$1")

    if ! compose stop "${services[@]}" >/dev/null 2>&1; then
        STEP_MESSAGE="could not stop the $1 services"
        return 1
    fi
}

remove_color() {
    local -a services

    mapfile -t services < <(color_services "$1")

    if ! compose rm --force --stop "${services[@]}" >/dev/null 2>&1; then
        STEP_MESSAGE="could not remove the $1 services"
        return 1
    fi
}

run_migrations() {
    local color=$1 output status names

    output=$(compose exec -T "app-$color" php artisan ft:migrate --no-interaction 2>&1)
    status=$?

    case $status in
        0)
            STEP_MESSAGE="expand-only migrations applied"
            return 0
            ;;
        3)
            names=$(grep -oE '[0-9]{4}_[0-9]{2}_[0-9]{2}_[0-9]{6}_[A-Za-z0-9_]+' <<<"$output" | sort -u | paste -sd, -)
            STEP_MESSAGE="destructive migration refused: ${names:-unknown}"
            return 1
            ;;
        *)
            STEP_MESSAGE="migration failed (exit $status)"
            return 1
            ;;
    esac
}

wait_ready() {
    local service=$1 attempt

    for ((attempt = 1; attempt <= FT_READY_ATTEMPTS; attempt++)); do
        if compose exec -T "$service" wget -q -O /dev/null -T 5 http://127.0.0.1/health/ready >/dev/null 2>&1; then
            STEP_MESSAGE="$service ready after $attempt attempt(s)"
            return 0
        fi
        sleep "$FT_READY_INTERVAL"
    done

    STEP_MESSAGE="$service /health/ready failed $FT_READY_ATTEMPTS times"
    return 1
}

run_smoke() {
    local color=$1 output

    if ! output=$(compose exec -T "app-$color" php artisan ft:smoke --url="http://web-$color" --no-interaction 2>&1); then
        STEP_MESSAGE="smoke test failed: $(grep -E '^FAIL' <<<"$output" | paste -sd, -)"
        return 1
    fi

    STEP_MESSAGE="smoke test passed"
}

edge_write() {
    local color=$1 version=$2 tmp=$EDGE_FILE.tmp

    mkdir -p "$EDGE_DIR"
    printf "upstream ft_active {\n    server web-%s:80;\n    keepalive 32;\n}\n\nmap \$host \$ft_active_color {\n    default \"%s\";\n}\n\nmap \$host \$ft_active_version {\n    default \"%s\";\n}\n" \
        "$color" "$color" "$version" >"$tmp"
    mv -f "$tmp" "$EDGE_FILE"
}

edge_reload() {
    if ! compose exec -T edge nginx -t -q >/dev/null 2>&1; then
        STEP_MESSAGE="the edge rejected the new configuration"
        return 1
    fi
    if ! compose exec -T edge nginx -s reload >/dev/null 2>&1; then
        STEP_MESSAGE="the edge did not reload"
        return 1
    fi
}

edge_answer() {
    compose exec -T edge wget -q -O - -T 5 http://127.0.0.1/_edge/active 2>/dev/null
}

wait_edge_active() {
    local color=$1 version=$2 attempt answer=""

    for ((attempt = 1; attempt <= FT_SWITCH_ATTEMPTS; attempt++)); do
        answer=$(edge_answer)
        if [[ $answer == "$color $version" ]]; then
            return 0
        fi
        sleep 1
    done

    STEP_MESSAGE="the edge still answers '$answer' instead of '$color $version'"
    return 1
}

edge_maintenance() {
    local mode=$1

    case $mode in
        on)
            printf '~.* 1;\n' >"$EDGE_MAINTENANCE_FILE.tmp" && mv -f "$EDGE_MAINTENANCE_FILE.tmp" "$EDGE_MAINTENANCE_FILE" || return 1
            ;;
        off)
            rm -f "$EDGE_MAINTENANCE_FILE"
            ;;
    esac

    edge_reload || return 1
    STEP_MESSAGE="maintenance mode $mode"
}

swap_scheduler() {
    local color=$1

    compose stop "scheduler-$(other_color "$color")" >/dev/null 2>&1
    compose up --detach --no-deps "scheduler-$color" >/dev/null 2>&1
}

switch_to() {
    local color=$1 version=$2 backup=$EDGE_FILE.previous

    cp -f "$EDGE_FILE" "$backup"
    edge_write "$color" "$version"

    if ! edge_reload; then
        mv -f "$backup" "$EDGE_FILE"
        return 1
    fi

    SWITCHED=1

    wait_edge_active "$color" "$version" || return 1

    if ! swap_scheduler "$color"; then
        STEP_MESSAGE="scheduler-$color did not start"
        return 1
    fi

    STEP_MESSAGE="traffic on $color ($version)"
}

start_edge() {
    local color=$1 version=$2

    edge_write "$color" "$version"

    if ! compose up --detach --no-deps --force-recreate --wait --wait-timeout "$FT_START_TIMEOUT" edge >/dev/null 2>&1; then
        STEP_MESSAGE="the edge did not become healthy"
        return 1
    fi

    SWITCHED=1
    wait_edge_active "$color" "$version" || return 1
    STEP_MESSAGE="traffic on $color ($version)"
}

observe() {
    local deadline checks=0 failures=0

    deadline=$(($(now_ms) + FT_OBSERVE_SECONDS * 1000))

    while ((checks == 0 || $(now_ms) < deadline)); do
        checks=$((checks + 1))

        if compose exec -T edge wget -q -O /dev/null -T 3 http://127.0.0.1/health/ready >/dev/null 2>&1; then
            failures=0
        else
            failures=$((failures + 1))
            if ((failures >= FT_OBSERVE_MAX_FAILURES)); then
                STEP_MESSAGE="ready failed $failures times in a row through the edge (check $checks)"
                return 1
            fi
        fi

        sleep "$FT_OBSERVE_INTERVAL"
    done

    STEP_MESSAGE="$checks checks through the edge passed in ${FT_OBSERVE_SECONDS}s"
}

rollback_release() {
    local previous=$1 failed=0

    if [[ -n $previous && $SWITCHED == 1 ]]; then
        edge_write "$previous" "$(color_version "$previous")"
        edge_reload || failed=1
        wait_edge_active "$previous" "$(color_version "$previous")" || failed=1
        swap_scheduler "$previous" || failed=1
    fi

    remove_color "$TARGET_COLOR" || failed=1

    if [[ -n $previous ]]; then
        wait_ready edge || failed=1
    fi

    if ((failed == 0)); then
        STEP_MESSAGE="traffic on ${previous:-none}, $TARGET_COLOR removed"
    fi

    return "$failed"
}

recover_to_active() {
    local active=${STATE[ACTIVE_COLOR]} version

    version=$(color_version "$active")

    edge_write "$active" "$version"
    edge_reload || return 1
    wait_edge_active "$active" "$version" || return 1
    remove_color "$(other_color "$active")" || return 1
    swap_scheduler "$active" || return 1

    inflight_end
    STEP_MESSAGE="an interrupted ${INFLIGHT_COMMAND:-run} was cleaned up; traffic on $active ($version)"
}
