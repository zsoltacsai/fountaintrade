# shellcheck shell=bash

DEPLOY_HOME=$(cd -- "$BATS_TEST_DIRNAME/.." && pwd)

setup() {
    export STUB_LOG=$BATS_TEST_TMPDIR/docker.log
    export FT_CONFIG=$BATS_TEST_TMPDIR/missing.env
    export FT_STATE_DIR=$BATS_TEST_TMPDIR/state
    export FT_PROJECT_DIR=$BATS_TEST_TMPDIR/project
    export FT_ENV_FILE=$BATS_TEST_TMPDIR/app.env
    export FT_APP_REPOSITORY=registry.test/fountaintrade-app
    export FT_WEB_REPOSITORY=registry.test/fountaintrade-web
    export FT_PULL=1
    export FT_COSIGN_VERIFY=0
    export FT_COSIGN_ARGS="--key /etc/fountaintrade/cosign.pub"
    export FT_REQUEST_PUBLIC_KEY=$BATS_TEST_TMPDIR/request.pub
    export FT_AGENT_INTERVAL=0
    export FT_CHECK_INTERVAL=0
    export FT_BACKUP_COMMAND="echo /backups/dump.sql.gz"
    export FT_MIN_FREE_MB=1
    export FT_READY_ATTEMPTS=2
    export FT_READY_INTERVAL=0
    export FT_SWITCH_ATTEMPTS=1
    export FT_OBSERVE_SECONDS=0
    export FT_OBSERVE_INTERVAL=0
    export FT_OBSERVE_MAX_FAILURES=1
    export PATH=$BATS_TEST_DIRNAME/stubs:$PATH
    mkdir -p "$FT_PROJECT_DIR"
    : >"$STUB_LOG"
}

ft() {
    "$DEPLOY_HOME/ft-deploy" "$@"
}

installed_at() {
    ft install "$1" 2>/dev/null
    : >"$STUB_LOG"
}

state_value() {
    sed -n "s/^$1=//p" "$FT_STATE_DIR/state.env"
}

last_result() {
    grep '"step":"result"' "$FT_STATE_DIR/deploy.log" | tail -n 1
}

edge_color() {
    sed -n 's/^ *server web-\([a-z]*\):80;/\1/p' "$FT_STATE_DIR/edge/active.conf"
}

docker_called() {
    grep -qF -- "$1" "$STUB_LOG"
}

docker_not_called() {
    if grep -qF -- "$1" "$STUB_LOG"; then
        printf 'unexpected docker call: %s\n' "$1" >&2
        grep -F -- "$1" "$STUB_LOG" >&2
        return 1
    fi
}

refute() {
    if "$@"; then
        return 1
    fi
}

make_request_keys() {
    local name=${1:-request}

    php "$BATS_TEST_DIRNAME/tools/sign.php" keypair "$BATS_TEST_TMPDIR/$name.key" "$BATS_TEST_TMPDIR/$name.pub"
}

request_time() {
    date -u -d "@$(($(date -u +%s) + $1))" +%Y-%m-%dT%H:%M:%SZ
}

write_request() {
    local id=$1 action=$2 version=${3:-} offset=${4:-0} ttl=${5:-300} key=${6:-request}
    local inbox=$FT_STATE_DIR/requests/inbox

    mkdir -p "$inbox"
    jq -n --arg id "$id" --arg action "$action" --arg version "$version" --arg issued "$(request_time "$offset")" --arg expires "$(request_time $((offset + ttl)))" \
        '{v: 1, id: $id, action: $action, requested_by: "admin@example.test", issued_at: $issued, expires_at: $expires} + (if $version == "" then {} else {version: $version} end)' >"$inbox/$id.json"
    php "$BATS_TEST_DIRNAME/tools/sign.php" sign "$BATS_TEST_TMPDIR/$key.key" "$inbox/$id.json" >"$inbox/$id.sig"
}

request_status() {
    jq -r ".$2" "$FT_STATE_DIR/status/requests/$1.json"
}

configure_check() {
    export FT_RELEASES_URL=https://api.test/releases?per_page=30
    export STUB_CURL_DIR=$BATS_TEST_TMPDIR/curl
    export STUB_CURL_LOG=$BATS_TEST_TMPDIR/curl.log
    mkdir -p "$STUB_CURL_DIR"
    printf '[]' >"$STUB_CURL_DIR/releases.json"
}

publish_release() {
    local version=$1 minimum=${2:-0.0.0} maintenance=${3:-false} prerelease=${4:-false} meta_version=${5:-$1}

    jq -n --arg v "$version" --arg mv "$meta_version" --arg min "$minimum" --argjson maintenance "$maintenance" \
        '{schema: 1, version: $mv, tag: ("v" + $mv), previous_tag: null, min_upgrade_from: $min, requires_maintenance: $maintenance,
          maintenance_reason: (if $maintenance then "primary key change" else "" end),
          modules: [{directory: "Pos", version: "2.1.0", previous_version: "2.0.0", changed: true}, {directory: "Cash", version: "2.0.0", previous_version: "2.0.0", changed: false}],
          migrations: {expand: [{path: "a"}, {path: "b"}], contract: []}}' >"$STUB_CURL_DIR/meta-$version.json"

    jq --arg v "$version" --argjson prerelease "$prerelease" \
        '. + [{tag_name: ("v" + $v), draft: false, prerelease: $prerelease, published_at: "2026-12-07T10:00:00Z", html_url: ("https://github.test/releases/v" + $v),
               assets: [{name: "release-meta.json", url: ("https://api.test/assets/" + $v)}, {name: "sbom.json", url: "https://api.test/assets/sbom"}]}]' \
        "$STUB_CURL_DIR/releases.json" >"$STUB_CURL_DIR/releases.next" && mv "$STUB_CURL_DIR/releases.next" "$STUB_CURL_DIR/releases.json"
}
