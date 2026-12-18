# shellcheck shell=bash

CHECK_ERROR=""
CHECK_TOKEN=""
CHECK_TOKEN_HINT=""

check_url() {
    if [[ -n $FT_RELEASES_URL ]]; then
        printf '%s' "$FT_RELEASES_URL"
    elif [[ -n $FT_GITHUB_REPOSITORY ]]; then
        printf 'https://api.github.com/repos/%s/releases?per_page=30' "$FT_GITHUB_REPOSITORY"
    fi
}

check_token() {
    CHECK_TOKEN_HINT=""
    CHECK_TOKEN=""

    if [[ -z $FT_GITHUB_TOKEN_FILE ]]; then
        CHECK_TOKEN_HINT="no token is configured; a private repository needs one (docs/deploy.md, GitHub token)"
        return 0
    fi

    if [[ ! -e $FT_GITHUB_TOKEN_FILE ]]; then
        CHECK_TOKEN_HINT="no token file at $FT_GITHUB_TOKEN_FILE; works for a public repository only (docs/deploy.md)"
        return 0
    fi

    if [[ ! -r $FT_GITHUB_TOKEN_FILE ]]; then
        CHECK_ERROR="the token file $FT_GITHUB_TOKEN_FILE exists but is not readable by $(id -un); it must be readable by the user running ft-deploy (chown root, chmod 600)"
        return 1
    fi

    CHECK_TOKEN=$(tr -d '\r\n' <"$FT_GITHUB_TOKEN_FILE")

    if [[ -z $CHECK_TOKEN ]]; then
        CHECK_ERROR="the token file $FT_GITHUB_TOKEN_FILE is empty; write the read-only token into it or remove the file for a public repository (docs/deploy.md, GitHub token)"
        return 1
    fi
}

check_fetch() {
    local url=$1 accept=$2
    local -a arguments=(--fail --silent --show-error --location --max-time "$FT_CHECK_TIMEOUT" --header "Accept: $accept" --header "X-GitHub-Api-Version: 2022-11-28")

    if [[ -n $CHECK_TOKEN ]]; then
        curl "${arguments[@]}" --header @<(printf 'Authorization: Bearer %s\n' "$CHECK_TOKEN") -- "$url"
        return
    fi

    curl "${arguments[@]}" -- "$url"
}

check_redact() {
    sed -E 's#://[^/@[:space:]]*@#://***@#g' <<<"$1"
}

check_sorted_versions() {
    local -a versions=("$@") sorted=()
    local version index inserted

    for version in "${versions[@]}"; do
        inserted=0
        for index in "${!sorted[@]}"; do
            if [[ $(semver_compare "$version" "${sorted[index]}") == 1 ]]; then
                sorted=("${sorted[@]:0:index}" "$version" "${sorted[@]:index}")
                inserted=1
                break
            fi
        done
        if ((inserted == 0)); then
            sorted+=("$version")
        fi
    done

    printf '%s\n' "${sorted[@]}"
}

check_write_error() {
    local message=$1 previous='{"releases": []}'

    if [[ -f $STATUS_DIR/available.json ]] && jq -e . "$STATUS_DIR/available.json" >/dev/null 2>&1; then
        previous=$(<"$STATUS_DIR/available.json")
    fi

    local written

    written=$(jq --arg now "$(timestamp)" --arg error "$(check_redact "${message:0:300}")" '. + {schema: 1, checked_at: $now, error: $error}' <<<"$previous") || return 1
    printf '%s\n' "$written" | status_write "$STATUS_DIR/available.json"
}

check_fail() {
    CHECK_ERROR=$1
    check_write_error "$CHECK_ERROR" || true

    return 1
}

check_releases() {
    local url listing release tag meta_url meta version active="" installed=false
    local -A metas=() published=() prerelease=() notes=()
    local -a versions=()

    status_available || { CHECK_ERROR="jq is required"; return 1; }
    command -v curl >/dev/null 2>&1 || { CHECK_ERROR="curl is required"; return 1; }

    url=$(check_url)
    if [[ -z $url ]]; then
        CHECK_ERROR="neither FT_RELEASES_URL nor FT_GITHUB_REPOSITORY is set"
        return 1
    fi

    if ! check_token; then
        check_fail "$CHECK_ERROR"

        return 1
    fi

    if ! listing=$(check_fetch "$url" "application/vnd.github+json" 2>&1) || ! jq -e 'type == "array"' >/dev/null 2>&1 <<<"$listing"; then
        check_fail "cannot read the release list: $(check_redact "${listing:0:200}")${CHECK_TOKEN_HINT:+; $CHECK_TOKEN_HINT}"

        return 1
    fi

    while IFS= read -r release; do
        tag=$(jq -r '.tag_name' <<<"$release")
        version=${tag#v}
        semver_valid "$version" || continue

        meta_url=$(jq -r '[.assets[]? | select(.name == "release-meta.json")][0].url // empty' <<<"$release")
        [[ -n $meta_url ]] || continue

        if ! meta=$(check_fetch "$meta_url" "application/octet-stream" 2>/dev/null) ||
            ! jq -e --arg version "$version" '.schema == 1 and .version == $version and (.min_upgrade_from | type == "string") and (.requires_maintenance | type == "boolean") and (.tag | type == "string") and (.modules | type == "array" and all(type == "object")) and (.migrations | type == "object") and (.migrations.expand | type == "array") and (.migrations.contract | type == "array")' >/dev/null 2>&1 <<<"$meta"; then
            continue
        fi

        metas[$version]=$meta
        published[$version]=$(jq -r '.published_at // ""' <<<"$release")
        prerelease[$version]=$(jq -r '.prerelease' <<<"$release")
        notes[$version]=$(jq -r '.html_url // ""' <<<"$release")
        versions+=("$version")
    done < <(jq -c '.[] | select(.draft == false)' <<<"$listing")

    if state_load && [[ -f $INSTALLED_FILE && -n ${STATE[ACTIVE_COLOR]:-} ]]; then
        installed=true
        active=$(color_version "${STATE[ACTIVE_COLOR]}")
    fi

    local entries="[]" reason installable minimum

    if ((${#versions[@]} > 0)); then
        while IFS= read -r version; do
            [[ -n $version ]] || continue

            if [[ $installed == true && $(semver_compare "$version" "$active") != 1 ]]; then
                continue
            fi

            minimum=$(jq -r '.min_upgrade_from' <<<"${metas[$version]}")
            installable=true
            reason=""

            if [[ $installed != true ]]; then
                installable=false
                reason="not installed"
            elif [[ ${prerelease[$version]} == true && $FT_ALLOW_PRERELEASE != 1 ]]; then
                installable=false
                reason="prerelease"
            elif [[ $(semver_compare "$active" "$minimum") == -1 ]]; then
                installable=false
                reason="requires $minimum or newer to be installed first"
            fi

            if ! entries=$(jq --argjson meta "${metas[$version]}" \
                --arg published "${published[$version]}" \
                --argjson prerelease "${prerelease[$version]}" \
                --arg notes "${notes[$version]}" \
                --argjson installable "$installable" \
                --arg reason "$reason" \
                '. + [{
                    version: $meta.version,
                    tag: $meta.tag,
                    published_at: $published,
                    prerelease: $prerelease,
                    notes_url: $notes,
                    min_upgrade_from: $meta.min_upgrade_from,
                    requires_maintenance: $meta.requires_maintenance,
                    maintenance_reason: $meta.maintenance_reason,
                    installable: $installable,
                    reason: (if $reason == "" then null else $reason end),
                    modules_changed: [$meta.modules[] | select(.changed) | .directory],
                    migrations: {expand: ($meta.migrations.expand | length), contract: ($meta.migrations.contract | length)},
                    host_files: ($meta.host_files // null)
                }]' <<<"$entries"); then
                check_fail "cannot build the release list for $version"

                return 1
            fi
        done < <(check_sorted_versions "${versions[@]}")
    fi

    local document

    if ! document=$(jq -n --arg now "$(timestamp)" --arg source "$(check_redact "$url")" --arg active "$active" --argjson releases "$entries" \
        '{schema: 1, checked_at: $now, source: $source, active_version: (if $active == "" then null else $active end), error: null, releases: $releases}'); then
        check_fail "cannot build the release list document"

        return 1
    fi

    printf '%s\n' "$document" | status_write "$STATUS_DIR/available.json"
}
