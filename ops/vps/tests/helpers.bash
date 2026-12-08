# shellcheck shell=bash

VPS_HOME=$(cd -- "$BATS_TEST_DIRNAME/.." && pwd)
PROJECT_HOME=$(cd -- "$VPS_HOME/../.." && pwd)

setup() {
    export STUB_LOG=$BATS_TEST_TMPDIR/stub.log
    export FT_ROOT=$BATS_TEST_TMPDIR/root
    export FT_ALLOW_NON_ROOT=1
    export FT_SYSTEMCTL=$BATS_TEST_DIRNAME/stubs/systemctl
    export FT_BOOTSTRAP_MIN_FREE_MB=1
    export FT_CONFIG=$BATS_TEST_TMPDIR/missing-deploy.env
    export FT_TLS_CONFIG=$BATS_TEST_TMPDIR/missing-tls.env
    export PATH=$BATS_TEST_DIRNAME/stubs:$PATH
    mkdir -p "$FT_ROOT/etc" "$FT_ROOT/run/systemd/system" "$FT_ROOT/var/lib"
    printf 'ID=debian\nVERSION_ID="13"\n' >"$FT_ROOT/etc/os-release"
    : >"$STUB_LOG"
}

bootstrap() {
    "$VPS_HOME/ft-bootstrap" "$@"
}

tls_setup() {
    export FT_TLS_DOMAIN=shop.example.test
    export FT_TLS_EMAIL=ops@example.test
    export FT_CERTBOT_IMAGE=certbot/certbot:v4.2.0
    export FT_PROJECT_DIR=$PROJECT_HOME
    export FT_COMPOSE_PROJECT=ftt
    export FT_STATE_DIR=$BATS_TEST_TMPDIR/state
    export FT_ENV_FILE=$BATS_TEST_TMPDIR/app.env
    export FT_MONITOR_ENV_FILE=$BATS_TEST_TMPDIR/monitor.env
    export FT_TLS_DIR=$FT_STATE_DIR/tls
    export FT_ACME_DIR=$FT_STATE_DIR/acme
    export FT_LETSENCRYPT_DIR=$FT_STATE_DIR/letsencrypt
    mkdir -p "$FT_STATE_DIR"
    printf 'APP_KEY=base64:secret\nHTTP_PORT=80\n' >"$FT_ENV_FILE"
    chmod 600 "$FT_ENV_FILE"
    printf 'FT_MONITOR_CERT_FILE=\nFT_MONITOR_INTERVAL=60\n' >"$BATS_TEST_TMPDIR/monitor.env"
}

tls() {
    "$VPS_HOME/ft-tls" "$@"
}
