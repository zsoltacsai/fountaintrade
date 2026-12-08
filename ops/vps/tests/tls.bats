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
    [ "$(stat -c %a "$FT_TLS_DIR/privkey.pem")" = 600 ]
    [ "$(stat -c %a "$FT_TLS_DIR/fullchain.pem")" = 644 ]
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
    export FT_TLS_EMAIL=
    run tls issue
    [ "$status" -eq 1 ]
    [[ $output == *"FT_TLS_EMAIL"* ]]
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
