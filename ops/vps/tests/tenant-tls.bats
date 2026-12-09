#!/usr/bin/env bats

load helpers

setup() {
    export STUB_LOG=$BATS_TEST_TMPDIR/stub.log
    export STUB_DNS_DIR=$BATS_TEST_TMPDIR/dns
    export PATH=$BATS_TEST_DIRNAME/stubs:$PATH
    export FT_CONFIG=$BATS_TEST_TMPDIR/missing-deploy.env
    export FT_TLS_CONFIG=$BATS_TEST_TMPDIR/missing-tls.env
    mkdir -p "$STUB_DNS_DIR"
    : >"$STUB_LOG"
    tls_setup
    export FT_TENANT_TLS_HOST_IPS="203.0.113.10"
    printf 'FT_EDGE_CONFIG=./ops/deploy/edge/nginx-tls.conf\n' >>"$FT_ENV_FILE"
}

tenant() {
    "$VPS_HOME/ft-tenant-tls" "$@"
}

token_of() {
    sed -n 's/^TOKEN=//p' "$FT_STATE_DIR/tenant-domains/$1/state.env"
}

dns_txt() {
    printf '"vendolum-verify=%s"\n' "$(token_of "$1")" >"$STUB_DNS_DIR/TXT._vendolum-challenge.$1"
}

dns_host() {
    printf '%s\n' "${2:-203.0.113.10}" >"$STUB_DNS_DIR/A.$1"
}

prepare_issued() {
    local domain=$1

    tenant add "$domain"
    dns_txt "$domain"
    dns_host "$domain"
    tenant verify "$domain"
    tenant issue "$domain"
}

@test "add registers the domain and prints the TXT record without exposing anything else" {
    run tenant add Shop.Customer.Example.COM
    [ "$status" -eq 0 ]
    [[ $output == *"registered shop.customer.example.com"* ]]
    [[ $output == *"name:  _vendolum-challenge.shop.customer.example.com"* ]]
    [[ $output == *"value: vendolum-verify="* ]]
    [[ $output == *"203.0.113.10"* ]]
    [ "$(stat -c %a "$FT_STATE_DIR/tenant-domains/shop.customer.example.com/state.env")" = 600 ]
    [[ $(token_of shop.customer.example.com) =~ ^[0-9a-f]{32}$ ]]
}

@test "add is idempotent and keeps the token" {
    tenant add shop.customer.example.com
    first=$(token_of shop.customer.example.com)
    run tenant add shop.customer.example.com
    [ "$status" -eq 0 ]
    [[ $output == *"already registered"* ]]
    [[ $output == *"$first"* ]]
}

@test "add refuses names that are not public host names" {
    for name in '*.example.com' 'localhost' 'printer.local' '10.0.0.5' 'a_b.example.com' 'nodots' '-bad.example.com' 'x..example.com' 'a.example'; do
        run tenant add "$name"
        [ "$status" -eq 1 ]
    done
    [ ! -d "$FT_STATE_DIR/tenant-domains" ] || [ -z "$(ls -A "$FT_STATE_DIR/tenant-domains")" ]
}

@test "add refuses the primary domain" {
    run tenant add shop.example.test
    [ "$status" -eq 1 ]
    [[ $output == *"primary domain"* ]]
}

@test "add enforces the domain limit" {
    export FT_TENANT_TLS_MAX_DOMAINS=2
    tenant add a.customer.example.com
    tenant add b.customer.example.com
    run tenant add c.customer.example.com
    [ "$status" -eq 1 ]
    [[ $output == *"limit of 2"* ]]
}

@test "verify fails without the TXT record and does not change the state" {
    tenant add shop.customer.example.com
    dns_host shop.customer.example.com
    run tenant verify shop.customer.example.com
    [ "$status" -eq 1 ]
    [[ $output == *"was not found"* ]]
    grep -q '^STATE=pending' "$FT_STATE_DIR/tenant-domains/shop.customer.example.com/state.env"
}

@test "verify rejects a TXT record with another token" {
    tenant add shop.customer.example.com
    printf '"vendolum-verify=00000000000000000000000000000000"\n' >"$STUB_DNS_DIR/TXT._vendolum-challenge.shop.customer.example.com"
    dns_host shop.customer.example.com
    run tenant verify shop.customer.example.com
    [ "$status" -eq 1 ]
    grep -q '^STATE=pending' "$FT_STATE_DIR/tenant-domains/shop.customer.example.com/state.env"
}

@test "verify fails when the domain points somewhere else or nowhere" {
    tenant add shop.customer.example.com
    dns_txt shop.customer.example.com

    run tenant verify shop.customer.example.com
    [ "$status" -eq 1 ]
    [[ $output == *"does not resolve only to this host"* ]]

    dns_host shop.customer.example.com 198.51.100.7
    run tenant verify shop.customer.example.com
    [ "$status" -eq 1 ]

    printf '203.0.113.10\n198.51.100.7\n' >"$STUB_DNS_DIR/A.shop.customer.example.com"
    run tenant verify shop.customer.example.com
    [ "$status" -eq 1 ]
}

@test "verify accepts a CNAME answer in front of the address and records the state" {
    tenant add shop.customer.example.com
    dns_txt shop.customer.example.com
    printf 'edge.vendolum.example.\n203.0.113.10\n' >"$STUB_DNS_DIR/A.shop.customer.example.com"
    run tenant verify shop.customer.example.com
    [ "$status" -eq 0 ]
    grep -q '^STATE=verified' "$FT_STATE_DIR/tenant-domains/shop.customer.example.com/state.env"
    grep -Eq '^VERIFIED_AT=20' "$FT_STATE_DIR/tenant-domains/shop.customer.example.com/state.env"
}

@test "verify without configured host addresses only checks the TXT record" {
    export FT_TENANT_TLS_HOST_IPS=
    tenant add shop.customer.example.com
    dns_txt shop.customer.example.com
    run tenant verify shop.customer.example.com
    [ "$status" -eq 0 ]
}

@test "verify fails when the resolver does not answer" {
    tenant add shop.customer.example.com
    dns_txt shop.customer.example.com
    export STUB_DNS_FAIL=1
    run tenant verify shop.customer.example.com
    [ "$status" -eq 1 ]
}

@test "verify fails for an unregistered domain" {
    run tenant verify shop.customer.example.com
    [ "$status" -eq 1 ]
    [[ $output == *"not registered"* ]]
}

@test "issue refuses a domain that is not verified and never calls certbot" {
    tenant add shop.customer.example.com
    run tenant issue shop.customer.example.com
    [ "$status" -eq 1 ]
    [[ $output == *"not verified yet"* ]]
    ! grep -q 'certonly' "$STUB_LOG"
}

@test "issue re-checks the DNS and refuses when the TXT record is gone" {
    tenant add shop.customer.example.com
    dns_txt shop.customer.example.com
    dns_host shop.customer.example.com
    tenant verify shop.customer.example.com
    rm "$STUB_DNS_DIR/TXT._vendolum-challenge.shop.customer.example.com"
    run tenant issue shop.customer.example.com
    [ "$status" -eq 1 ]
    ! grep -q 'certonly' "$STUB_LOG"
}

@test "issue requests a certificate for exactly this domain through the webroot and serves it" {
    run prepare_issued shop.customer.example.com
    [ "$status" -eq 0 ]
    grep -q 'certonly --webroot --webroot-path /var/www/acme --cert-name shop.customer.example.com --domain shop.customer.example.com --email ops@example.test' "$STUB_LOG"
    ! grep -q -- '--domain shop.example.test' "$STUB_LOG"
    store=$FT_TLS_DIR/tenants/shop.customer.example.com
    [ "$(stat -L -c %a "$store/current/privkey.pem")" = 600 ]
    [ "$(stat -L -c %a "$store/current/fullchain.pem")" = 644 ]
    [ "$(readlink "$store/current" | cut -d/ -f1)" = versions ]
    openssl x509 -noout -ext subjectAltName -in "$store/current/fullchain.pem" | grep -q 'DNS:shop.customer.example.com'
    grep -q '^STATE=issued' "$FT_STATE_DIR/tenant-domains/shop.customer.example.com/state.env"
    conf=$FT_STATE_DIR/edge/tenants/shop.customer.example.com.conf
    grep -q 'server_name shop.customer.example.com;' "$conf"
    grep -q 'ssl_certificate /etc/nginx/tls/tenants/shop.customer.example.com/current/fullchain.pem;' "$conf"
    ! grep -q '@DOMAIN@' "$conf"
    grep -q 'nginx -t' "$STUB_LOG"
    grep -q 'nginx -s reload' "$STUB_LOG"
}

@test "issue with staging passes --staging and warns" {
    export FT_TLS_STAGING=1
    run prepare_issued shop.customer.example.com
    [ "$status" -eq 0 ]
    grep -q -- '--staging' "$STUB_LOG"
    [[ $output == *"staging certificate is not trusted"* ]]
}

@test "issue reports a certbot failure and leaves the domain unserved" {
    export STUB_CERTBOT_FAIL_DOMAIN=shop.customer.example.com
    tenant add shop.customer.example.com
    dns_txt shop.customer.example.com
    dns_host shop.customer.example.com
    tenant verify shop.customer.example.com
    run tenant issue shop.customer.example.com
    [ "$status" -eq 1 ]
    [[ $output == *"certbot failed"* ]]
    [ ! -e "$FT_STATE_DIR/edge/tenants/shop.customer.example.com.conf" ]
    grep -q '^STATE=verified' "$FT_STATE_DIR/tenant-domains/shop.customer.example.com/state.env"
}

@test "issue refuses a certificate that does not cover the domain" {
    tenant add shop.customer.example.com
    dns_txt shop.customer.example.com
    dns_host shop.customer.example.com
    tenant verify shop.customer.example.com
    export STUB_CERT_NAME=other.example.org
    run tenant issue shop.customer.example.com
    [ "$status" -eq 1 ]
    [[ $output == *"does not cover"* ]]
    [ ! -e "$FT_TLS_DIR/tenants/shop.customer.example.com/current" ]
}

@test "issue refuses a key that does not belong to the certificate" {
    export STUB_CERT_MISMATCH=1
    tenant add shop.customer.example.com
    dns_txt shop.customer.example.com
    dns_host shop.customer.example.com
    tenant verify shop.customer.example.com
    run tenant issue shop.customer.example.com
    [ "$status" -eq 1 ]
    [[ $output == *"do not belong together"* ]]
}

@test "issue reverts the server block when the edge rejects it" {
    tenant add shop.customer.example.com
    dns_txt shop.customer.example.com
    dns_host shop.customer.example.com
    tenant verify shop.customer.example.com
    export STUB_NGINX_TEST_FAIL=1
    run tenant issue shop.customer.example.com
    [ "$status" -eq 1 ]
    [[ $output == *"edge rejected"* ]]
    [ ! -e "$FT_STATE_DIR/edge/tenants/shop.customer.example.com.conf" ]
    grep -q '^STATE=verified' "$FT_STATE_DIR/tenant-domains/shop.customer.example.com/state.env"
    ! grep -q 'nginx -s reload' "$STUB_LOG"
}

@test "a rejected re-render keeps the previous server block of an already served domain" {
    prepare_issued shop.customer.example.com
    conf=$FT_STATE_DIR/edge/tenants/shop.customer.example.com.conf
    printf '# previous\n' >>"$conf"
    export STUB_NGINX_TEST_FAIL=1
    run tenant render
    [ "$status" -eq 1 ]
    grep -q '^# previous' "$conf"
}

@test "without the TLS edge the server block is written and nothing is reloaded" {
    : >"$FT_ENV_FILE"
    printf 'APP_KEY=base64:secret\n' >"$FT_ENV_FILE"
    run prepare_issued shop.customer.example.com
    [ "$status" -eq 0 ]
    [[ $output == *"the edge is not in TLS mode"* ]]
    [ -f "$FT_STATE_DIR/edge/tenants/shop.customer.example.com.conf" ]
    ! grep -q 'nginx -s reload' "$STUB_LOG"
}

@test "renew without issued domains does nothing" {
    run tenant renew
    [ "$status" -eq 0 ]
    [[ $output == *"no customer certificate is due"* ]]
    ! grep -q 'renew' "$STUB_LOG"
}

@test "renew renews only the due domain, installs a new version and reloads once" {
    prepare_issued a.customer.example.com
    prepare_issued b.customer.example.com
    : >"$STUB_LOG"
    export STUB_RENEW_CHANGES=1 STUB_RENEW_DOMAIN=b.customer.example.com
    run tenant renew
    [ "$status" -eq 0 ]
    [[ $output == *"renewed b.customer.example.com and reloaded the edge"* ]]
    grep -q 'renew --cert-name a.customer.example.com' "$STUB_LOG"
    grep -q 'renew --cert-name b.customer.example.com' "$STUB_LOG"
    [ "$(grep -c 'nginx -s reload' "$STUB_LOG")" -eq 1 ]
    openssl x509 -noout -subject -in "$FT_TLS_DIR/tenants/b.customer.example.com/current/fullchain.pem" | grep -q renewed
    ! openssl x509 -noout -subject -in "$FT_TLS_DIR/tenants/a.customer.example.com/current/fullchain.pem" | grep -q renewed
}

@test "renew without a change does not reload the edge" {
    prepare_issued a.customer.example.com
    : >"$STUB_LOG"
    run tenant renew
    [ "$status" -eq 0 ]
    [[ $output == *"no customer certificate is due"* ]]
    ! grep -q 'nginx -s reload' "$STUB_LOG"
}

@test "renew keeps going after a failing domain, still installs the others and exits 1" {
    prepare_issued a.customer.example.com
    prepare_issued b.customer.example.com
    : >"$STUB_LOG"
    export STUB_CERTBOT_FAIL_DOMAIN=a.customer.example.com STUB_RENEW_CHANGES=1 STUB_RENEW_DOMAIN=b.customer.example.com
    run tenant renew
    [ "$status" -eq 1 ]
    [[ $output == *"failed to renew a.customer.example.com"* ]]
    [[ $output == *"renewed b.customer.example.com"* ]]
    [[ $output == *"1 customer domain(s) failed to renew"* ]]
}

@test "renew skips a domain that no longer points at this host" {
    prepare_issued a.customer.example.com
    dns_host a.customer.example.com 198.51.100.7
    : >"$STUB_LOG"
    run tenant renew
    [ "$status" -eq 0 ]
    [[ $output == *"skipped a.customer.example.com"* ]]
    ! grep -q 'renew --cert-name a.customer.example.com' "$STUB_LOG"
}

@test "renew keeps at most three certificate versions and never the active one out" {
    prepare_issued a.customer.example.com
    export STUB_RENEW_CHANGES=1 STUB_RENEW_DOMAIN=a.customer.example.com
    for round in 1 2 3 4 5; do
        sleep 1
        tenant renew
    done
    store=$FT_TLS_DIR/tenants/a.customer.example.com
    [ "$(find "$store/versions" -mindepth 1 -maxdepth 1 | wc -l)" -le 4 ]
    [ -r "$store/current/fullchain.pem" ]
}

@test "remove stops serving, deletes the certificate and the registration" {
    prepare_issued shop.customer.example.com
    : >"$STUB_LOG"
    run tenant remove shop.customer.example.com
    [ "$status" -eq 0 ]
    [ ! -e "$FT_STATE_DIR/edge/tenants/shop.customer.example.com.conf" ]
    [ ! -e "$FT_TLS_DIR/tenants/shop.customer.example.com" ]
    [ ! -e "$FT_STATE_DIR/tenant-domains/shop.customer.example.com" ]
    [ ! -e "$FT_LETSENCRYPT_DIR/live/shop.customer.example.com" ]
    grep -q 'delete --cert-name shop.customer.example.com' "$STUB_LOG"
    grep -q 'nginx -s reload' "$STUB_LOG"
}

@test "remove keeps everything when the edge rejects the reload" {
    prepare_issued shop.customer.example.com
    export STUB_NGINX_TEST_FAIL=1
    run tenant remove shop.customer.example.com
    [ "$status" -eq 1 ]
    [ -f "$FT_STATE_DIR/edge/tenants/shop.customer.example.com.conf" ]
    [ -d "$FT_TLS_DIR/tenants/shop.customer.example.com" ]
    grep -q '^STATE=issued' "$FT_STATE_DIR/tenant-domains/shop.customer.example.com/state.env"
}

@test "remove of one domain leaves the others served" {
    prepare_issued a.customer.example.com
    prepare_issued b.customer.example.com
    tenant remove a.customer.example.com
    [ -f "$FT_STATE_DIR/edge/tenants/b.customer.example.com.conf" ]
    [ -r "$FT_TLS_DIR/tenants/b.customer.example.com/current/fullchain.pem" ]
}

@test "render rewrites the server blocks of the issued domains only" {
    prepare_issued a.customer.example.com
    tenant add pending.customer.example.com
    printf 'stale\n' >"$FT_STATE_DIR/edge/tenants/gone.customer.example.com.conf"
    printf 'stale\n' >"$FT_STATE_DIR/edge/tenants/a.customer.example.com.conf"
    run tenant render
    [ "$status" -eq 0 ]
    [ ! -e "$FT_STATE_DIR/edge/tenants/gone.customer.example.com.conf" ]
    [ ! -e "$FT_STATE_DIR/edge/tenants/pending.customer.example.com.conf" ]
    grep -q 'server_name a.customer.example.com;' "$FT_STATE_DIR/edge/tenants/a.customer.example.com.conf"
}

@test "render with nothing issued still succeeds" {
    run tenant render
    [ "$status" -eq 0 ]
    [[ $output == *"no issued customer domain"* ]]
}

@test "list and status show the state and the expiry" {
    prepare_issued a.customer.example.com
    tenant add b.customer.example.com
    run tenant list
    [ "$status" -eq 0 ]
    [[ $output == *"a.customer.example.com"*"issued"* ]]
    [[ $output == *"b.customer.example.com"*"pending"*"none"* ]]
    run tenant status a.customer.example.com
    [ "$status" -eq 0 ]
    [[ $output == *"state: issued"* ]]
    [[ $output == *"served by the edge: yes"* ]]
    [[ $output != *"$(token_of a.customer.example.com)"* ]]
}

@test "check passes for healthy certificates and fails for one that expires soon" {
    prepare_issued a.customer.example.com
    run tenant check
    [ "$status" -eq 0 ]

    export STUB_CERT_DAYS=3
    prepare_issued b.customer.example.com
    run tenant check
    [ "$status" -eq 1 ]
    [[ $output == *"b.customer.example.com expires within 14 days"* ]]
}

@test "commands refuse missing arguments and unknown commands" {
    run tenant
    [ "$status" -eq 2 ]
    run tenant add
    [ "$status" -eq 2 ]
    run tenant frobnicate
    [ "$status" -eq 2 ]
    run tenant list extra
    [ "$status" -eq 2 ]
}

@test "unpinned certbot image and missing contact are refused" {
    export FT_CERTBOT_IMAGE=certbot/certbot
    run tenant add shop.customer.example.com
    [ "$status" -eq 1 ]
    [[ $output == *"pinned image reference"* ]]
    export FT_CERTBOT_IMAGE=certbot/certbot:v4.2.0 FT_TLS_EMAIL=
    run tenant add shop.customer.example.com
    [ "$status" -eq 1 ]
    [[ $output == *"FT_TLS_EMAIL"* ]]
}

@test "the lock is shared with ft-tls and a held lock is reported" {
    exec 9>>"$FT_STATE_DIR/tls.lock"
    flock -n 9
    export FT_TLS_LOCK_WAIT=1
    run tenant add shop.customer.example.com
    [ "$status" -eq 1 ]
    [[ $output == *"another ft-tls run holds"* ]]
}

@test "an invalid lock wait is refused" {
    export FT_TLS_LOCK_WAIT=soon
    run tenant add shop.customer.example.com
    [ "$status" -eq 1 ]
    [[ $output == *"FT_TLS_LOCK_WAIT"* ]]
}

@test "the tenant renewal does not touch the primary certificate" {
    tls issue
    before=$(openssl x509 -noout -fingerprint -sha256 -in "$FT_TLS_DIR/fullchain.pem")
    prepare_issued shop.customer.example.com
    after=$(openssl x509 -noout -fingerprint -sha256 -in "$FT_TLS_DIR/fullchain.pem")
    [ "$before" = "$after" ]
    [ -r "$FT_TLS_DIR/privkey.pem" ]
    [ -d "$FT_TLS_DIR/versions" ]
}
