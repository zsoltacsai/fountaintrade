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
