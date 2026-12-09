#!/usr/bin/env bats

load helpers

setup() {
    export STUB_LOG=$BATS_TEST_TMPDIR/stub.log
    export PATH=$BATS_TEST_DIRNAME/stubs:$PATH
    export FT_CONFIG=$BATS_TEST_TMPDIR/missing-deploy.env
    export FT_TLS_CONFIG=$BATS_TEST_TMPDIR/missing-tls.env
    : >"$STUB_LOG"
    tls_setup
}

@test "issue requests the certificate through the webroot and installs it" {
    run tls issue
    [ "$status" -eq 0 ]
    grep -q 'certonly --webroot --webroot-path /var/www/acme --domain shop.example.test --email ops@example.test' "$STUB_LOG"
    grep -q -- '--volume .*/acme:/var/www/acme' "$STUB_LOG"
    [ "$(stat -L -c %a "$FT_TLS_DIR/privkey.pem")" = 600 ]
    [ "$(stat -L -c %a "$FT_TLS_DIR/fullchain.pem")" = 644 ]
    openssl x509 -noout -in "$FT_TLS_DIR/fullchain.pem"
}

@test "issue with staging passes --staging and warns" {
    export FT_TLS_STAGING=1
    run tls issue
    [ "$status" -eq 0 ]
    grep -q -- '--staging' "$STUB_LOG"
    [[ $output == *"staging certificate is not trusted"* ]]
}

@test "issue with FT_TLS_FORCE replaces an existing certificate" {
    tls issue
    : >"$STUB_LOG"
    export FT_TLS_FORCE=1
    run tls issue
    [ "$status" -eq 0 ]
    grep -q -- '--force-renewal' "$STUB_LOG"
}

@test "issue keeps an existing certificate by default" {
    run tls issue
    [ "$status" -eq 0 ]
    ! grep -q -- '--force-renewal' "$STUB_LOG"
}

@test "issue refuses an unpinned certbot image" {
    export FT_CERTBOT_IMAGE=certbot/certbot
    run tls issue
    [ "$status" -eq 1 ]
    [[ $output == *"pinned image reference"* ]]
}

@test "issue refuses a missing domain and a missing contact address" {
    export FT_TLS_DOMAIN=
    run tls issue
    [ "$status" -eq 1 ]
    [[ $output == *"FT_TLS_DOMAIN"* ]]

    export FT_TLS_DOMAIN=shop.example.test
    export FT_TLS_EMAIL=not-an-address
    run tls issue
    [ "$status" -eq 1 ]
    [[ $output == *"FT_TLS_EMAIL"* ]]
}

@test "issue without a contact address registers without e-mail and says so" {
    export FT_TLS_EMAIL=
    run tls issue
    [ "$status" -eq 0 ]
    grep -q -- '--register-unsafely-without-email' "$STUB_LOG"
    ! grep -q -- '--email' "$STUB_LOG"
    [[ $output == *"no contact address"* ]]
}

@test "issue in standalone mode publishes port 80, needs no edge and does not mount the webroot" {
    export FT_TLS_MODE=standalone
    run tls issue
    [ "$status" -eq 0 ]
    grep -q -- '--publish 80:80' "$STUB_LOG"
    grep -q 'certonly --standalone --preferred-challenges http --domain shop.example.test --email ops@example.test' "$STUB_LOG"
    ! grep -q -- 'webroot' "$STUB_LOG"
    [ -r "$FT_TLS_DIR/fullchain.pem" ]
}

@test "an unknown challenge mode is refused" {
    export FT_TLS_MODE=dns
    run tls issue
    [ "$status" -eq 1 ]
    [[ $output == *"FT_TLS_MODE"* ]]
}

@test "standalone renew installs a changed certificate without an edge to reload" {
    export FT_TLS_MODE=standalone
    tls issue
    : >"$STUB_LOG"
    export STUB_RENEW_CHANGES=1 STUB_RENEW_DOMAIN=shop.example.test
    run tls renew
    [ "$status" -eq 0 ]
    grep -q -- 'renew --standalone --preferred-challenges http' "$STUB_LOG"
    grep -q -- '--publish 80:80' "$STUB_LOG"
    [[ $output == *"edge is not running"* ]]
    ! grep -q 'nginx -s reload' "$STUB_LOG"
}

@test "issue fails when certbot fails and installs nothing" {
    docker() {
        return 1
    }
    export -f docker
    run tls issue
    [ "$status" -eq 1 ]
    [ ! -e "$FT_TLS_DIR/fullchain.pem" ]
}

@test "enable refuses without an installed certificate" {
    run tls enable
    [ "$status" -eq 1 ]
    [[ $output == *"run: ft-tls issue"* ]]
    ! grep -q '^FT_EDGE_CONFIG' "$FT_ENV_FILE"
}

@test "enable switches the edge to the TLS configuration and points the monitor at the certificate" {
    tls issue
    run tls enable
    [ "$status" -eq 0 ]
    grep -q '^FT_EDGE_CONFIG=./ops/deploy/edge/nginx-tls.conf$' "$FT_ENV_FILE"
    [ "$(stat -c %a "$FT_ENV_FILE")" = 600 ]
    grep -q "^FT_MONITOR_CERT_FILE=$FT_TLS_DIR/fullchain.pem$" "$BATS_TEST_TMPDIR/monitor.env"
    grep -q 'up --detach --no-deps --force-recreate --wait --wait-timeout 60 edge' "$STUB_LOG"
    grep -q -- '--resolve shop.example.test:443:127.0.0.1 https://shop.example.test/login' "$STUB_LOG"
    grep -q '^APP_KEY=base64:secret$' "$FT_ENV_FILE"
}

@test "enable rolls back when the edge does not start with the TLS configuration" {
    tls issue
    export STUB_EDGE_TLS_FAIL=1
    run tls enable
    [ "$status" -eq 1 ]
    [[ $output == *"reverted"* ]]
    ! grep -q '^FT_EDGE_CONFIG' "$FT_ENV_FILE"
}

@test "enable rolls back when HTTPS does not answer with HSTS" {
    tls issue
    export STUB_NO_HSTS=1
    run tls enable
    [ "$status" -eq 1 ]
    ! grep -q '^FT_EDGE_CONFIG' "$FT_ENV_FILE"
}

@test "enable refuses a certificate that expires within a day" {
    tls issue
    openssl req -x509 -newkey rsa:2048 -nodes -keyout "$FT_TLS_DIR/privkey.pem" -out "$FT_TLS_DIR/fullchain.pem" -days 1 -subj /CN=short >/dev/null 2>&1
    run tls enable
    [ "$status" -eq 1 ]
    [[ $output == *"expires within a day"* ]]
}

@test "renew without a new certificate does not reload the edge" {
    tls issue
    : >"$STUB_LOG"
    run tls renew
    [ "$status" -eq 0 ]
    [[ $output == *"not due for renewal"* ]]
    ! grep -q 'nginx -s reload' "$STUB_LOG"
}

@test "renew installs a changed certificate and reloads the edge" {
    tls issue
    : >"$STUB_LOG"
    export STUB_RENEW_CHANGES=1 STUB_RENEW_DOMAIN=shop.example.test
    run tls renew
    [ "$status" -eq 0 ]
    [[ $output == *"renewed the certificate and reloaded the edge"* ]]
    grep -q 'exec -T edge nginx -s reload' "$STUB_LOG"
    openssl x509 -noout -subject -in "$FT_TLS_DIR/fullchain.pem" | grep -q renewed
}

@test "disable removes the TLS selection and recreates the edge" {
    tls issue
    tls enable
    run tls disable
    [ "$status" -eq 0 ]
    ! grep -q '^FT_EDGE_CONFIG' "$FT_ENV_FILE"
    grep -q '^APP_KEY=base64:secret$' "$FT_ENV_FILE"
}

@test "status reports the edge mode and the certificate expiry" {
    run tls status
    [ "$status" -eq 0 ]
    [[ $output == *"edge mode: http"* ]]
    [[ $output == *"certificate expires: none"* ]]

    tls issue
    tls enable
    run tls status
    [[ $output == *"edge mode: https"* ]]
    [[ $output == *"certificate expires: "* ]]
    [[ $output != *"expires: none"* ]]
}

@test "an unknown command is a usage error" {
    run tls frobnicate
    [ "$status" -eq 2 ]
}

@test "the certificate and the key are switched together through one symlink" {
    run tls issue
    [ "$status" -eq 0 ]
    [ -L "$FT_TLS_DIR/current" ]
    [ -L "$FT_TLS_DIR/fullchain.pem" ]
    [ -L "$FT_TLS_DIR/privkey.pem" ]
    [ "$(readlink "$FT_TLS_DIR/fullchain.pem")" = current/fullchain.pem ]
    first=$(readlink "$FT_TLS_DIR/current")

    tls renew
    export STUB_RENEW_CHANGES=1 STUB_RENEW_DOMAIN=shop.example.test
    run tls renew
    [ "$status" -eq 0 ]
    second=$(readlink "$FT_TLS_DIR/current")
    [ "$first" != "$second" ]
    openssl x509 -noout -subject -in "$FT_TLS_DIR/fullchain.pem" | grep -q renewed
    [ "$(stat -L -c %a "$FT_TLS_DIR/privkey.pem")" = 600 ]
    [ -d "$FT_TLS_DIR/$first" ]
}

@test "an unchanged certificate creates no new version" {
    tls issue
    first=$(readlink "$FT_TLS_DIR/current")

    run tls renew

    [ "$status" -eq 0 ]
    [ "$(readlink "$FT_TLS_DIR/current")" = "$first" ]
    [ "$(ls "$FT_TLS_DIR/versions" | wc -l)" -eq 1 ]
}

@test "only the three newest certificate versions are kept" {
    tls issue
    export STUB_RENEW_CHANGES=1 STUB_RENEW_DOMAIN=shop.example.test
    for _ in 1 2 3 4 5; do
        tls renew
    done

    [ "$(ls "$FT_TLS_DIR/versions" | wc -l)" -eq 3 ]
    openssl x509 -noout -in "$FT_TLS_DIR/fullchain.pem"
}

@test "a flat layout from an earlier install is converted to the symlinks" {
    mkdir -p "$FT_TLS_DIR"
    openssl req -x509 -newkey rsa:2048 -nodes -keyout "$FT_TLS_DIR/privkey.pem" -out "$FT_TLS_DIR/fullchain.pem" -days 90 -subj /CN=flat >/dev/null 2>&1

    run tls issue

    [ "$status" -eq 0 ]
    [ -L "$FT_TLS_DIR/fullchain.pem" ]
    openssl x509 -noout -subject -in "$FT_TLS_DIR/fullchain.pem" | grep -q shop.example.test
}

@test "a certificate that does not match its key is not installed" {
    export STUB_CERT_MISMATCH=1

    run tls issue

    [ "$status" -eq 1 ]
    [[ $output == *"do not belong together"* ]]
    [ ! -e "$FT_TLS_DIR/fullchain.pem" ]
}

@test "a second run waits for the lock and gives up with a message" {
    mkdir -p "$FT_STATE_DIR"
    (flock -x 9 && : >"$BATS_TEST_TMPDIR/locked" && sleep 5) 9>"$FT_STATE_DIR/tls.lock" &
    holder=$!
    until [ -e "$BATS_TEST_TMPDIR/locked" ]; do sleep 0.1; done

    export FT_TLS_LOCK_WAIT=1
    run tls issue
    kill "$holder" 2>/dev/null || true

    [ "$status" -eq 1 ]
    [[ $output == *"another ft-tls run holds"* ]]
    [ ! -e "$FT_TLS_DIR/fullchain.pem" ]
}

@test "status does not need the lock" {
    mkdir -p "$FT_STATE_DIR"
    (flock -x 9 && : >"$BATS_TEST_TMPDIR/locked" && sleep 3) 9>"$FT_STATE_DIR/tls.lock" &
    holder=$!
    until [ -e "$BATS_TEST_TMPDIR/locked" ]; do sleep 0.1; done

    run tls status
    kill "$holder" 2>/dev/null || true

    [ "$status" -eq 0 ]
}

@test "renew without an installed certificate is a no-op, even with no settings" {
    export FT_TLS_DOMAIN= FT_TLS_EMAIL= FT_CERTBOT_IMAGE=

    run tls renew

    [ "$status" -eq 0 ]
    [[ $output == *"nothing to renew"* ]]
    ! grep -q 'certbot\|renew' "$STUB_LOG"
}

@test "a corrupt private key is refused with its own message and nothing is installed" {
    export STUB_CERT_CORRUPT=1

    run tls issue

    [ "$status" -eq 1 ]
    [[ $output == *"private key"*"unreadable or corrupt"* ]]
    [ ! -e "$FT_TLS_DIR/fullchain.pem" ]
}

@test "pruning never removes the version that current points at, even with newer-looking names" {
    tls issue
    mkdir "$FT_TLS_DIR/versions/19700101T000000Z-1"
    cp -a "$FT_TLS_DIR/current/." "$FT_TLS_DIR/versions/19700101T000000Z-1/"
    ln -sfn versions/19700101T000000Z-1 "$FT_TLS_DIR/current"
    for day in 1 2 3 4; do
        mkdir "$FT_TLS_DIR/versions/2099010${day}T000000Z-1"
    done

    export STUB_RENEW_CHANGES=1 STUB_RENEW_DOMAIN=shop.example.test
    run tls renew

    [ "$status" -eq 0 ]
    active=$(readlink "$FT_TLS_DIR/current")
    [ -d "$FT_TLS_DIR/$active" ]
    openssl x509 -noout -in "$FT_TLS_DIR/fullchain.pem"
    openssl pkey -noout -in "$FT_TLS_DIR/privkey.pem"
}

@test "a lock wait that is not a number is a clear error" {
    export FT_TLS_LOCK_WAIT=soon

    run tls issue

    [ "$status" -eq 1 ]
    [[ $output == *"FT_TLS_LOCK_WAIT must be a whole number of seconds"* ]]
}
