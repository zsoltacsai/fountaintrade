#!/usr/bin/env bats

bats_require_minimum_version 1.5.0

load helpers

@test "check lists only newer releases with the install rules, newest first" {
    configure_check
    installed_at 2.0.1
    publish_release 2.0.0
    publish_release 2.0.1
    publish_release 2.0.2
    publish_release 2.1.0 2.0.2 true
    publish_release 2.2.0 2.1.0

    run ft check

    [ "$status" -eq 0 ]
    file=$FT_STATE_DIR/status/available.json
    [ "$(jq -r '[.releases[].version] | join(",")' "$file")" = 2.2.0,2.1.0,2.0.2 ]
    [ "$(jq -r '.active_version' "$file")" = 2.0.1 ]
    [ "$(jq -r '.error' "$file")" = null ]
    [ "$(jq -r '.releases[] | select(.version == "2.0.2") | .installable' "$file")" = true ]
    [ "$(jq -r '.releases[] | select(.version == "2.1.0") | .installable' "$file")" = false ]
    [ "$(jq -r '.releases[] | select(.version == "2.1.0") | .reason' "$file")" = "requires 2.0.2 or newer to be installed first" ]
    [ "$(jq -r '.releases[] | select(.version == "2.1.0") | .requires_maintenance' "$file")" = true ]
    [ "$(jq -r '.releases[] | select(.version == "2.1.0") | .maintenance_reason' "$file")" = "primary key change" ]
    [ "$(jq -r '.releases[0].modules_changed | join(",")' "$file")" = Pos ]
    [ "$(jq -r '.releases[0].migrations.expand' "$file")" = 2 ]
    [[ $output == *"2.0.2"*"installable"* ]]
}

@test "a prerelease is not installable unless it is allowed" {
    configure_check
    installed_at 2.0.1
    publish_release 2.0.2-rc.1 0.0.0 false true

    ft check
    [ "$(jq -r '.releases[0].installable' "$FT_STATE_DIR/status/available.json")" = false ]
    [ "$(jq -r '.releases[0].reason' "$FT_STATE_DIR/status/available.json")" = prerelease ]

    FT_ALLOW_PRERELEASE=1 ft check
    [ "$(jq -r '.releases[0].installable' "$FT_STATE_DIR/status/available.json")" = true ]
}

@test "a draft, a release without metadata and a release whose metadata names another version are skipped" {
    configure_check
    installed_at 2.0.1
    publish_release 2.0.2
    publish_release 2.0.3 0.0.0 false false 9.9.9
    jq '. + [{tag_name: "v2.0.4", draft: true, prerelease: false, assets: []}, {tag_name: "v2.0.5", draft: false, prerelease: false, assets: [{name: "other.json", url: "https://api.test/assets/other"}]}, {tag_name: "nightly", draft: false, prerelease: false, assets: []}]' \
        "$STUB_CURL_DIR/releases.json" >"$STUB_CURL_DIR/next.json" && mv "$STUB_CURL_DIR/next.json" "$STUB_CURL_DIR/releases.json"

    ft check

    [ "$(jq -r '[.releases[].version] | join(",")' "$FT_STATE_DIR/status/available.json")" = 2.0.2 ]
}

@test "nothing is installable when nothing is installed" {
    configure_check
    publish_release 2.0.0

    ft check

    [ "$(jq -r '.releases[0].installable' "$FT_STATE_DIR/status/available.json")" = false ]
    [ "$(jq -r '.releases[0].reason' "$FT_STATE_DIR/status/available.json")" = "not installed" ]
}

@test "a failed check keeps the previous list and records the error" {
    configure_check
    installed_at 2.0.1
    publish_release 2.0.2
    ft check

    export STUB_CURL_FAIL=1
    run ft check

    [ "$status" -eq 1 ]
    file=$FT_STATE_DIR/status/available.json
    [ "$(jq -r '.releases[0].version' "$file")" = 2.0.2 ]
    [[ $(jq -r '.error' "$file") == *"cannot read the release list"* ]]
    grep -q '"step":"check","status":"failed"' "$FT_STATE_DIR/deploy.log"
}

@test "check needs a release source" {
    installed_at 2.0.1

    run ft check

    [ "$status" -eq 1 ]
    [[ $output == *"FT_RELEASES_URL nor FT_GITHUB_REPOSITORY"* ]]
}

@test "the repository setting builds the GitHub API URL and the token never appears on a command line" {
    configure_check
    unset FT_RELEASES_URL
    export FT_GITHUB_REPOSITORY=owner/fountaintrade
    printf 'ghp_secret_token_value\n' >"$BATS_TEST_TMPDIR/token"
    export FT_GITHUB_TOKEN_FILE=$BATS_TEST_TMPDIR/token
    installed_at 2.0.1
    publish_release 2.0.2

    run ft check

    [ "$status" -eq 0 ]
    grep -q 'https://api.github.com/repos/owner/fountaintrade/releases?per_page=30' "$STUB_CURL_LOG"
    run grep -c ghp_secret_token_value "$STUB_CURL_LOG" "$FT_STATE_DIR/deploy.log"
    [[ $output != *":1"* ]]
}

@test "a missing token file means the check asks GitHub without a token" {
    configure_check
    export FT_GITHUB_TOKEN_FILE=$BATS_TEST_TMPDIR/missing-token
    installed_at 2.0.1
    publish_release 2.0.2

    run ft check

    [ "$status" -eq 0 ]
    [ "$(jq -r '.releases[0].version' "$FT_STATE_DIR/status/available.json")" = 2.0.2 ]
    run grep -c '/dev/fd' "$STUB_CURL_LOG"
    [ "$output" = 0 ]
}

@test "a failed check without a token file explains that a private repository needs one" {
    configure_check
    export FT_GITHUB_TOKEN_FILE=$BATS_TEST_TMPDIR/missing-token
    installed_at 2.0.1
    export STUB_CURL_FAIL=1

    run ft check

    [ "$status" -eq 1 ]
    [[ $output == *"no token file at $FT_GITHUB_TOKEN_FILE; works for a public repository only"* ]]
    [[ $(jq -r '.error' "$FT_STATE_DIR/status/available.json") == *"no token file at"* ]]
}

@test "an empty token file fails the check without touching the network" {
    configure_check
    export FT_GITHUB_TOKEN_FILE=$BATS_TEST_TMPDIR/empty-token
    : >"$FT_GITHUB_TOKEN_FILE"
    installed_at 2.0.1

    run ft check

    [ "$status" -eq 1 ]
    [[ $output == *"the token file $FT_GITHUB_TOKEN_FILE is empty"* ]]
    [ ! -s "$STUB_CURL_LOG" ]
}

@test "a token file that exists but cannot be read fails the check with an owner and mode hint" {
    [ "$(id -u)" -ne 0 ] || skip "root reads every file"
    configure_check
    export FT_GITHUB_TOKEN_FILE=$BATS_TEST_TMPDIR/locked-token
    printf 'ghp_secret_token_value\n' >"$FT_GITHUB_TOKEN_FILE"
    chmod 000 "$FT_GITHUB_TOKEN_FILE"
    installed_at 2.0.1

    run ft check

    [ "$status" -eq 1 ]
    [[ $output == *"exists but is not readable"* ]]
    [[ $output == *"chmod 600"* ]]
}

@test "release metadata with the wrong module or migration types is skipped" {
    configure_check
    installed_at 2.0.1
    publish_release 2.0.2
    publish_release 2.0.3
    publish_release 2.0.4
    publish_release 2.0.5
    jq '.modules = "none"' "$STUB_CURL_DIR/meta-2.0.3.json" >"$STUB_CURL_DIR/next.json" && mv "$STUB_CURL_DIR/next.json" "$STUB_CURL_DIR/meta-2.0.3.json"
    jq '.migrations = []' "$STUB_CURL_DIR/meta-2.0.4.json" >"$STUB_CURL_DIR/next.json" && mv "$STUB_CURL_DIR/next.json" "$STUB_CURL_DIR/meta-2.0.4.json"
    jq '.modules = [1]' "$STUB_CURL_DIR/meta-2.0.5.json" >"$STUB_CURL_DIR/next.json" && mv "$STUB_CURL_DIR/next.json" "$STUB_CURL_DIR/meta-2.0.5.json"

    run ft check

    [ "$status" -eq 0 ]
    [ "$(jq -r '[.releases[].version] | join(",")' "$FT_STATE_DIR/status/available.json")" = 2.0.2 ]
}

@test "a jq failure while building the list keeps the previous file and fails the check" {
    configure_check
    installed_at 2.0.1
    publish_release 2.0.2
    ft check
    cp "$FT_STATE_DIR/status/available.json" "$BATS_TEST_TMPDIR/before.json"
    publish_release 2.0.3

    mkdir -p "$BATS_TEST_TMPDIR/jqbin"
    real_jq=$(command -v jq)
    printf '#!/usr/bin/env bash\nfor argument in "$@"; do\n    if [[ $argument == --argjson ]]; then\n        exit 5\n    fi\ndone\nexec "%s" "$@"\n' "$real_jq" >"$BATS_TEST_TMPDIR/jqbin/jq"
    chmod +x "$BATS_TEST_TMPDIR/jqbin/jq"
    PATH=$BATS_TEST_TMPDIR/jqbin:$PATH run ft check

    [ "$status" -eq 1 ]
    file=$FT_STATE_DIR/status/available.json
    [ -s "$file" ]
    [ "$(jq -r '.releases[0].version' "$file")" = 2.0.2 ]
    [ "$(jq -r '.releases | length' "$file")" = 1 ]
}

@test "credentials in the release URL are redacted from the source and the error" {
    configure_check
    export FT_RELEASES_URL=https://robot:ghp_topsecret@api.test/releases?per_page=30
    installed_at 2.0.1
    publish_release 2.0.2

    ft check

    file=$FT_STATE_DIR/status/available.json
    [ "$(jq -r '.source' "$file")" = "https://***@api.test/releases?per_page=30" ]
    ! grep -q ghp_topsecret "$file"

    export STUB_CURL_FAIL=1
    run ft check

    [ "$status" -eq 1 ]
    ! grep -rq ghp_topsecret "$FT_STATE_DIR/status" "$FT_STATE_DIR/deploy.log"
}
