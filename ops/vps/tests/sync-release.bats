#!/usr/bin/env bats

load helpers

setup_file() {
    export GIT_AUTHOR_NAME=test GIT_AUTHOR_EMAIL=test@example.test
    export GIT_COMMITTER_NAME=test GIT_COMMITTER_EMAIL=test@example.test
    export GIT_CONFIG_GLOBAL=/dev/null GIT_CONFIG_SYSTEM=/dev/null
}

DIGEST=sha256:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa

release_assets() {
    local version=$1 revision

    revision=$(git -C "$WORK" rev-parse "v$version^{commit}")
    git -C "$WORK" -c tar.umask=0022 archive --format=tar.gz --prefix="acme-fountaintrade-${revision:0:7}/" -o "$STUB_RELEASE_DIR/tarball-$revision.tar.gz" "v$version"

    jq -n --arg v "$version" --arg r "$revision" --arg d "$DIGEST" \
        '{schema: 1, version: $v, tag: ("v" + $v), revision: $r,
          images: {app: ("ghcr.io/acme/fountaintrade-app@" + $d)},
          host_files: {changed: [{path: "compose.prod.yaml", change: "modified"}], requires_update: true}}' >"$STUB_RELEASE_DIR/meta-$version.json"

    jq -n --arg v "$version" \
        '{tag_name: ("v" + $v), draft: false, prerelease: false, assets: [{name: "release-meta.json", url: ("https://api.test/assets/meta-" + $v)}]}' >"$STUB_RELEASE_DIR/release-v$version.json"
}

make_release_host() {
    WORK=$BATS_TEST_TMPDIR/work
    HOST=$BATS_TEST_TMPDIR/host
    export STUB_RELEASE_DIR=$BATS_TEST_TMPDIR/release
    export FT_GITHUB_API=https://api.test
    export FT_CONFIG=$BATS_TEST_TMPDIR/deploy.env

    mkdir -p "$WORK" "$HOST" "$STUB_RELEASE_DIR"
    git -C "$WORK" init -q -b main
    cp "$PROJECT_HOME/compose.prod.yaml" "$WORK/"
    cp -r "$PROJECT_HOME/ops" "$WORK/ops"
    git -C "$WORK" add -A
    git -C "$WORK" commit -q -m "release 1.0.0"
    git -C "$WORK" tag v1.0.0
    git -C "$WORK" -c tar.umask=0022 archive v1.0.0 | tar -x -C "$HOST"
    printf 'v1.0.0\n' >"$HOST/.source-ref"
    git -C "$WORK" rev-parse v1.0.0 >"$HOST/.source-commit"
    release_assets 1.0.0

    cat >"$FT_CONFIG" <<CONFIG
FT_GITHUB_REPOSITORY=acme/fountaintrade
FT_GITHUB_TOKEN_FILE=$BATS_TEST_TMPDIR/github.token
FT_COSIGN_VERIFY=0
FT_APP_REPOSITORY=ghcr.io/acme/fountaintrade-app
FT_GHCR_TOKEN_FILE=$BATS_TEST_TMPDIR/ghcr-read.token
CONFIG
}

publish_remote_release() {
    local version=$1

    printf '\n# %s\n' "$version" >>"$WORK/compose.prod.yaml"
    git -C "$WORK" commit -q -am "release $version"
    git -C "$WORK" tag "v$version"
    release_assets "$version"
}

revision_of() {
    git -C "$WORK" rev-parse "v$1^{commit}"
}

sync_release() {
    bootstrap sync "$@" --project-dir "$HOST"
}

@test "the host is not a git checkout and the preview still lists what differs, changing nothing" {
    make_release_host
    publish_remote_release 1.1.0

    run sync_release 1.1.0

    [ "$status" -eq 0 ]
    [ ! -e "$HOST/.git" ]
    [[ $output == *"host files:    v1.0.0"* ]]
    [[ $output == *"target:        v1.1.0 (commit $(revision_of 1.1.0))"* ]]
    [[ $output == *"host files that differ:"* ]]
    [[ $output == *"M compose.prod.yaml"* ]]
    [[ $output == *"the archive is the released commit"* ]]
    [[ $output == *"preview only"* ]]
    [ "$(cat "$HOST/.source-ref")" = v1.0.0 ]
    [ "$(tail -n 1 "$HOST/compose.prod.yaml")" != "# 1.1.0" ]
    [ ! -e "$FT_ROOT/var/backups" ]
}

@test "--diff prints the unified diff of the files that differ" {
    make_release_host
    publish_remote_release 1.1.0

    run sync_release 1.1.0 --diff

    [ "$status" -eq 0 ]
    [[ $output == *"+# 1.1.0"* ]]
}

@test "files only on the host are listed and never deleted" {
    make_release_host
    publish_remote_release 1.1.0
    printf 'local\n' >"$HOST/ops/local-note.txt"

    run sync_release 1.1.0 --apply

    [ "$status" -eq 0 ]
    [[ $output == *"files only on the host (kept, never deleted):"* ]]
    [[ $output == *"ops/local-note.txt"* ]]
    [ -f "$HOST/ops/local-note.txt" ]
}

@test "apply backs up, replaces the files with their modes, records the source and restarts the agent" {
    make_release_host
    publish_remote_release 1.1.0
    cp "$HOST/compose.prod.yaml" "$BATS_TEST_TMPDIR/old-compose.yaml"
    bootstrap install --no-enable --project-dir "$HOST"
    : >"$STUB_LOG"

    run sync_release 1.1.0 --apply

    [ "$status" -eq 0 ]
    [[ $output == *"backed up the current host files to"* ]]
    [[ $output == *"sync: done"* ]]
    cmp "$HOST/compose.prod.yaml" "$WORK/compose.prod.yaml"
    [ "$(cat "$HOST/.source-ref")" = v1.1.0 ]
    [ "$(cat "$HOST/.source-commit")" = "$(revision_of 1.1.0)" ]
    [ -x "$HOST/ops/vps/ft-bootstrap" ]
    [ -x "$HOST/ops/deploy/ft-deploy" ]
    [ "$(stat -c %a "$HOST/ops/vps/ft-bootstrap")" = 755 ]
    [ "$(stat -c %a "$HOST/compose.prod.yaml")" = 644 ]
    backup=$(ls "$FT_ROOT"/var/backups/fountaintrade-host-*-v1.0.0.tar.gz)
    [ "$(stat -c %a "$backup")" = 600 ]
    tar -xzOf "$backup" compose.prod.yaml | cmp - "$BATS_TEST_TMPDIR/old-compose.yaml"
    tar -tzf "$backup" | grep -qx ".source-ref"
    grep -q "try-restart ft-deploy-agent.service" "$STUB_LOG"
    grep -q "daemon-reload" "$STUB_LOG"
}

@test "--no-restart leaves the update agent alone" {
    make_release_host
    publish_remote_release 1.1.0
    bootstrap install --no-enable --project-dir "$HOST"
    : >"$STUB_LOG"

    run sync_release 1.1.0 --apply --no-restart

    [ "$status" -eq 0 ]
    [[ $output == *"not restarted"* ]]
    ! grep -q "try-restart" "$STUB_LOG"
}

@test "apply with the host already at the release says there is nothing to apply" {
    make_release_host

    run sync_release 1.0.0 --apply

    [ "$status" -eq 0 ]
    [[ $output == *"already match v1.0.0"* ]]
    [[ $output == *"nothing to apply"* ]]
    [ ! -e "$FT_ROOT/var/backups" ]
}

@test "dry-run applies nothing and takes no backup" {
    make_release_host
    publish_remote_release 1.1.0

    run sync_release 1.1.0 --apply --dry-run

    [ "$status" -eq 0 ]
    [[ $output == *"would back up the host files"* ]]
    [ "$(cat "$HOST/.source-ref")" = v1.0.0 ]
    [ ! -e "$FT_ROOT/var/backups" ]
}

@test "a running deployment blocks the apply" {
    make_release_host
    publish_remote_release 1.1.0
    mkdir -p "$FT_ROOT/var/lib/fountaintrade"
    lock=$FT_ROOT/var/lib/fountaintrade/deploy.lock
    : >"$lock"
    (flock -x 9 && : >"$BATS_TEST_TMPDIR/locked" && sleep 5) 9>"$lock" &
    holder=$!
    until [ -e "$BATS_TEST_TMPDIR/locked" ]; do sleep 0.1; done

    run sync_release 1.1.0 --apply
    kill "$holder" 2>/dev/null || true

    [ "$status" -eq 4 ]
    [[ $output == *"a deployment is running"* ]]
    [ "$(cat "$HOST/.source-ref")" = v1.0.0 ]
    [ ! -e "$FT_ROOT/var/backups" ]
}

@test "a failed install is repeated by the next apply instead of reporting nothing to apply" {
    make_release_host
    cat >"$WORK/ops/vps/ft-bootstrap" <<PROBE
#!/usr/bin/env bash
[ ! -e "$BATS_TEST_TMPDIR/fail-install" ] || exit 1
exec "$PROJECT_HOME/ops/vps/ft-bootstrap" "\$@"
PROBE
    chmod +x "$WORK/ops/vps/ft-bootstrap"
    publish_remote_release 1.1.0
    bootstrap install --no-enable --project-dir "$HOST"
    : >"$BATS_TEST_TMPDIR/fail-install"

    run sync_release 1.1.0 --apply
    [ "$status" -eq 1 ]
    [[ $output == *"run ft-bootstrap sync 1.1.0 --apply again"* ]]
    [ "$(cat "$HOST/.source-ref")" = v1.1.0 ]

    run sync_release 1.1.0 --apply
    [ "$status" -eq 1 ]
    [[ $output == *"repeating the install"* ]]
    [[ $output != *"nothing to apply"* ]]

    rm "$BATS_TEST_TMPDIR/fail-install"

    run sync_release 1.1.0 --apply
    [ "$status" -eq 0 ]
    [[ $output == *"sync: done"* ]]

    run sync_release 1.1.0 --apply
    [ "$status" -eq 0 ]
    [[ $output == *"nothing to apply"* ]]
}

@test "the token is sent as a header read from a descriptor and never appears on a command line or in the output" {
    make_release_host
    publish_remote_release 1.1.0
    printf 'ghp_sync_secret_value\n' >"$BATS_TEST_TMPDIR/github.token"

    run sync_release 1.1.0

    [ "$status" -eq 0 ]
    [ "$(sort -u "$STUB_RELEASE_DIR/auth-seen")" = "Authorization: Bearer ghp_sync_secret_value" ]
    [[ $output != *ghp_sync_secret_value* ]]
    run grep -c ghp_sync_secret_value "$STUB_LOG"
    [ "$output" = 0 ]
}

@test "without a token file GitHub is asked anonymously" {
    make_release_host
    publish_remote_release 1.1.0

    run sync_release 1.1.0

    [ "$status" -eq 0 ]
    [ ! -e "$STUB_RELEASE_DIR/auth-seen" ]
}

@test "a release GitHub does not return explains the token and exits 1" {
    make_release_host
    export STUB_RELEASE_FAIL=1

    run sync_release 1.1.0

    [ "$status" -eq 1 ]
    [[ $output == *"cannot read the release v1.1.0 of acme/fountaintrade"* ]]
    [[ $output == *"no token file at $BATS_TEST_TMPDIR/github.token"* ]]
    [[ $output == *"public repository only"* ]]
}

@test "an empty token file is refused" {
    make_release_host
    publish_remote_release 1.1.0
    : >"$BATS_TEST_TMPDIR/github.token"

    run sync_release 1.1.0

    [ "$status" -eq 1 ]
    [[ $output == *"is empty"* ]]
}

@test "without a repository in deploy.env there is nothing to sync from" {
    make_release_host
    printf 'FT_COSIGN_VERIFY=0\n' >"$FT_CONFIG"

    run sync_release 1.1.0

    [ "$status" -eq 1 ]
    [[ $output == *"is not a git checkout, and FT_GITHUB_REPOSITORY is not set"* ]]
}

@test "an unpublished release is refused" {
    make_release_host

    run sync_release 9.9.9

    [ "$status" -eq 1 ]
    [[ $output == *"cannot read the release v9.9.9"* ]]
}

@test "a draft release is refused" {
    make_release_host
    publish_remote_release 1.1.0
    jq '.draft = true' "$STUB_RELEASE_DIR/release-v1.1.0.json" >"$STUB_RELEASE_DIR/next.json"
    mv "$STUB_RELEASE_DIR/next.json" "$STUB_RELEASE_DIR/release-v1.1.0.json"

    run sync_release 1.1.0

    [ "$status" -eq 1 ]
    [[ $output == *"is a draft"* ]]
}

@test "release metadata for another version is refused" {
    make_release_host
    publish_remote_release 1.1.0
    jq '.version = "9.9.9"' "$STUB_RELEASE_DIR/meta-1.1.0.json" >"$STUB_RELEASE_DIR/next.json"
    mv "$STUB_RELEASE_DIR/next.json" "$STUB_RELEASE_DIR/meta-1.1.0.json"

    run sync_release 1.1.0

    [ "$status" -eq 1 ]
    [[ $output == *"is not a schema 1 document for 1.1.0"* ]]
}

@test "an archive made from another commit is refused" {
    make_release_host
    publish_remote_release 1.1.0
    cp "$STUB_RELEASE_DIR/tarball-$(revision_of 1.0.0).tar.gz" "$STUB_RELEASE_DIR/tarball-$(revision_of 1.1.0).tar.gz"

    run sync_release 1.1.0 --apply

    [ "$status" -eq 1 ]
    [[ $output == *"was made from commit"* ]]
    [ "$(cat "$HOST/.source-ref")" = v1.0.0 ]
    [ ! -e "$FT_ROOT/var/backups" ]
}

@test "an archive without a commit header is accepted when its directory names the released commit" {
    make_release_host
    publish_remote_release 1.1.0
    revision=$(revision_of 1.1.0)
    mkdir -p "$BATS_TEST_TMPDIR/unpacked"
    tar -xzf "$STUB_RELEASE_DIR/tarball-$revision.tar.gz" -C "$BATS_TEST_TMPDIR/unpacked"
    tar -czf "$STUB_RELEASE_DIR/tarball-$revision.tar.gz" -C "$BATS_TEST_TMPDIR/unpacked" "acme-fountaintrade-${revision:0:7}"

    run sync_release 1.1.0

    [ "$status" -eq 0 ]
    [[ $output == *"the archive is the released commit"* ]]
}

@test "an archive without a commit header and with a directory of another commit is refused" {
    make_release_host
    publish_remote_release 1.1.0
    revision=$(revision_of 1.1.0)
    mkdir -p "$BATS_TEST_TMPDIR/unpacked"
    tar -xzf "$STUB_RELEASE_DIR/tarball-$revision.tar.gz" -C "$BATS_TEST_TMPDIR/unpacked"
    mv "$BATS_TEST_TMPDIR/unpacked/acme-fountaintrade-${revision:0:7}" "$BATS_TEST_TMPDIR/unpacked/acme-fountaintrade-0123456"
    tar -czf "$STUB_RELEASE_DIR/tarball-$revision.tar.gz" -C "$BATS_TEST_TMPDIR/unpacked" acme-fountaintrade-0123456

    run sync_release 1.1.0

    [ "$status" -eq 1 ]
    [[ $output == *"does not name the commit it was made from"* ]]
}

@test "an archive holding a symbolic link is refused" {
    make_release_host
    publish_remote_release 1.1.0
    revision=$(revision_of 1.1.0)
    mkdir -p "$BATS_TEST_TMPDIR/unpacked"
    tar -xzf "$STUB_RELEASE_DIR/tarball-$revision.tar.gz" -C "$BATS_TEST_TMPDIR/unpacked"
    ln -s /etc/passwd "$BATS_TEST_TMPDIR/unpacked/acme-fountaintrade-${revision:0:7}/ops/evil"
    tar -czf "$STUB_RELEASE_DIR/tarball-$revision.tar.gz" -C "$BATS_TEST_TMPDIR/unpacked" "acme-fountaintrade-${revision:0:7}"

    run sync_release 1.1.0 --apply

    [ "$status" -eq 1 ]
    [[ $output == *"holds links or special files"* ]]
    [ "$(cat "$HOST/.source-ref")" = v1.0.0 ]
}

@test "an archive without compose.prod.yaml is refused" {
    make_release_host
    publish_remote_release 1.1.0
    revision=$(revision_of 1.1.0)
    mkdir -p "$BATS_TEST_TMPDIR/unpacked"
    tar -xzf "$STUB_RELEASE_DIR/tarball-$revision.tar.gz" -C "$BATS_TEST_TMPDIR/unpacked"
    rm "$BATS_TEST_TMPDIR/unpacked/acme-fountaintrade-${revision:0:7}/compose.prod.yaml"
    tar -czf "$STUB_RELEASE_DIR/tarball-$revision.tar.gz" -C "$BATS_TEST_TMPDIR/unpacked" "acme-fountaintrade-${revision:0:7}"

    run sync_release 1.1.0

    [ "$status" -eq 1 ]
    [[ $output == *"does not hold compose.prod.yaml and ops/"* ]]
}

@test "with cosign enabled the signature must bind the released commit" {
    make_release_host
    publish_remote_release 1.1.0
    printf 'FT_COSIGN_VERIFY=1\nFT_COSIGN_ARGS="--certificate-identity-regexp ^https://github.com/acme/fountaintrade/.github/workflows/release.yml@refs/tags/v --certificate-oidc-issuer https://token.actions.githubusercontent.com"\nFT_GITHUB_REPOSITORY=acme/fountaintrade\nFT_APP_REPOSITORY=ghcr.io/acme/fountaintrade-app\n' >"$FT_CONFIG"
    export STUB_COSIGN_SHA=$(revision_of 1.1.0)

    run sync_release 1.1.0

    [ "$status" -eq 0 ]
    [[ $output == *"cosign verified the signed app image"* ]]
    grep -q "cosign verify --certificate-identity-regexp .*release.yml@refs/tags/v --certificate-oidc-issuer https://token.actions.githubusercontent.com ghcr.io/acme/fountaintrade-app@$DIGEST" "$STUB_LOG"
}

@test "a signature that binds another commit refuses the sync" {
    make_release_host
    publish_remote_release 1.1.0
    printf 'FT_COSIGN_VERIFY=1\nFT_COSIGN_ARGS="--certificate-oidc-issuer x"\nFT_GITHUB_REPOSITORY=acme/fountaintrade\n' >"$FT_CONFIG"
    export STUB_COSIGN_SHA=$(revision_of 1.0.0)

    run sync_release 1.1.0 --apply

    [ "$status" -eq 1 ]
    [[ $output == *"the signature binds the workflow commit"* ]]
    [ "$(cat "$HOST/.source-ref")" = v1.0.0 ]
}

@test "a failed cosign verification refuses the sync" {
    make_release_host
    publish_remote_release 1.1.0
    printf 'FT_COSIGN_VERIFY=1\nFT_COSIGN_ARGS="--certificate-oidc-issuer x"\nFT_GITHUB_REPOSITORY=acme/fountaintrade\n' >"$FT_CONFIG"
    export STUB_COSIGN_FAIL=1

    run sync_release 1.1.0 --apply

    [ "$status" -eq 1 ]
    [[ $output == *"could not be verified"* ]]
    [ "$(cat "$HOST/.source-ref")" = v1.0.0 ]
}

@test "a release without an app image digest cannot be verified" {
    make_release_host
    publish_remote_release 1.1.0
    printf 'FT_COSIGN_VERIFY=1\nFT_COSIGN_ARGS="--certificate-oidc-issuer x"\nFT_GITHUB_REPOSITORY=acme/fountaintrade\n' >"$FT_CONFIG"
    jq '.images.app = null' "$STUB_RELEASE_DIR/meta-1.1.0.json" >"$STUB_RELEASE_DIR/next.json"
    mv "$STUB_RELEASE_DIR/next.json" "$STUB_RELEASE_DIR/meta-1.1.0.json"

    run sync_release 1.1.0

    [ "$status" -eq 1 ]
    [[ $output == *"no digest reference for the app image"* ]]
}

@test "turning the signature check off in deploy.env is a visible warning" {
    make_release_host
    publish_remote_release 1.1.0

    run sync_release 1.1.0

    [ "$status" -eq 0 ]
    [[ $output == *"the release signature was not verified (FT_COSIGN_VERIFY=0"* ]]
}

@test "cosign gets a private registry login from the token file, which is removed afterwards" {
    make_release_host
    publish_remote_release 1.1.0
    printf 'FT_COSIGN_VERIFY=1\nFT_COSIGN_ARGS="--certificate-oidc-issuer x"\nFT_GITHUB_REPOSITORY=acme/fountaintrade\nFT_GHCR_TOKEN_FILE=%s\n' "$BATS_TEST_TMPDIR/ghcr-read.token" >"$FT_CONFIG"
    printf 'ghp_registry_secret_value\n' >"$BATS_TEST_TMPDIR/ghcr-read.token"
    export STUB_COSIGN_SHA=$(revision_of 1.1.0)
    export STUB_LOGIN_STDIN=$BATS_TEST_TMPDIR/login-stdin

    run sync_release 1.1.0

    [ "$status" -eq 0 ]
    grep -q "docker login ghcr.io --username acme --password-stdin" "$STUB_LOG"
    [ "$(cat "$STUB_LOGIN_STDIN")" = ghp_registry_secret_value ]
    config=$(sed -n 's/^cosign-docker-config //p' "$STUB_LOG")
    [ -n "$config" ]
    [ ! -e "$config" ]
    [[ $output != *ghp_registry_secret_value* ]]
    run grep -c ghp_registry_secret_value "$STUB_LOG"
    [ "$output" = 0 ]
}

@test "a rejected registry login refuses the sync with a message about the token" {
    make_release_host
    publish_remote_release 1.1.0
    printf 'FT_COSIGN_VERIFY=1\nFT_COSIGN_ARGS="--certificate-oidc-issuer x"\nFT_GITHUB_REPOSITORY=acme/fountaintrade\nFT_GHCR_TOKEN_FILE=%s\n' "$BATS_TEST_TMPDIR/ghcr-read.token" >"$FT_CONFIG"
    printf 'ghp_registry_secret_value\n' >"$BATS_TEST_TMPDIR/ghcr-read.token"
    export STUB_LOGIN_FAIL=1

    run sync_release 1.1.0

    [ "$status" -eq 1 ]
    [[ $output == *"login to ghcr.io as acme failed: the token in $BATS_TEST_TMPDIR/ghcr-read.token is expired"* ]]
    [[ $output != *ghp_registry_secret_value* ]]
}

@test "--source git on a directory that is not a git checkout is refused" {
    make_release_host

    run sync_release 1.1.0 --source git

    [ "$status" -eq 1 ]
    [[ $output == *"is not a git checkout; the host files cannot be synced from git"* ]]
}

@test "an unknown --source value is a usage error" {
    run bootstrap sync 1.1.0 --source ftp

    [ "$status" -eq 2 ]
}

@test "started through a symbolic link the script finds its project, not the directory of the link" {
    mkdir -p "$BATS_TEST_TMPDIR/bin"
    ln -s "$VPS_HOME/ft-bootstrap" "$BATS_TEST_TMPDIR/bin/ft-bootstrap"

    run "$BATS_TEST_TMPDIR/bin/ft-bootstrap" preflight

    [[ $output == *"ok    project file compose.prod.yaml"* ]]
    [[ $output != *"under $BATS_TEST_TMPDIR"* ]]
}

make_tar_wrapper() {
    local real
    real=$(command -v tar)
    mkdir -p "$BATS_TEST_TMPDIR/wrap"
    cat >"$BATS_TEST_TMPDIR/wrap/tar" <<W
#!/usr/bin/env bash
if [[ -n "\${WRAP_TAR_NO_RESTORE:-}" && " \$* " == *" -xzf "*"fountaintrade-host-"* ]]; then exit 1; fi
"$real" "\$@" || exit \$?
if [[ " \$* " == *" -xf - "* && -n "\${WRAP_TAR_MODE:-}" ]]; then
    target=
    while (( \$# )); do
        if [[ \$1 == -C ]]; then target=\$2; fi
        shift
    done
    printf 'half written\n' >"\$target/compose.prod.yaml"
    printf 'half written\n' >"\$target/ops/vps/ft-bootstrap"
    chmod 600 "\$target/ops/vps/ft-bootstrap"
    if [[ \$WRAP_TAR_MODE == fail ]]; then
        exit 1
    fi
fi
W
    chmod +x "$BATS_TEST_TMPDIR/wrap/tar"
    export PATH=$BATS_TEST_TMPDIR/wrap:$PATH
}

snapshot_tree() {
    (cd "$1" && find compose.prod.yaml ops .source-ref .source-commit -printf '%m %y %p\n' | sort && find compose.prod.yaml ops .source-ref .source-commit -type f -exec sha256sum {} + | sort)
}

@test "a replacement that breaks off halfway restores the backup, removes the added files and leaves the host-only files alone" {
    make_release_host
    printf 'new in the release\n' >"$WORK/ops/new-in-release.sh"
    git -C "$WORK" add -A
    publish_remote_release 1.1.0
    printf 'local\n' >"$HOST/ops/local-note.txt"
    chmod 640 "$HOST/ops/local-note.txt"
    printf 'v1.0.0\n' >"$HOST/.source-ref"
    printf '%s\n' "$(revision_of 1.0.0)" >"$HOST/.source-commit"
    snapshot_tree "$HOST" >"$BATS_TEST_TMPDIR/before"
    make_tar_wrapper
    export WRAP_TAR_MODE=fail

    run sync_release 1.1.0 --apply

    [ "$status" -eq 1 ]
    [[ $output == *"replacing the host files failed halfway; the host files were restored from "* ]]
    [[ $output == *"as they were before the sync"* ]]
    snapshot_tree "$HOST" >"$BATS_TEST_TMPDIR/after"
    cmp "$BATS_TEST_TMPDIR/before" "$BATS_TEST_TMPDIR/after"
    [ ! -e "$HOST/ops/new-in-release.sh" ]
    [ "$(cat "$HOST/ops/local-note.txt")" = local ]
    [ "$(stat -c %a "$HOST/ops/local-note.txt")" = 640 ]
    [ "$(cat "$HOST/.source-ref")" = v1.0.0 ]
    [ ! -e "$FT_ROOT/var/lib/fountaintrade/host-sync.pending" ]
}

@test "a replacement that still differs from the release afterwards is restored the same way" {
    make_release_host
    publish_remote_release 1.1.0
    snapshot_tree "$HOST" >"$BATS_TEST_TMPDIR/before"
    make_tar_wrapper
    export WRAP_TAR_MODE=silent

    run sync_release 1.1.0 --apply

    [ "$status" -eq 1 ]
    [[ $output == *"still differ from v1.1.0 after the replacement; the host files were restored from "* ]]
    snapshot_tree "$HOST" >"$BATS_TEST_TMPDIR/after"
    cmp "$BATS_TEST_TMPDIR/before" "$BATS_TEST_TMPDIR/after"
}

@test "when the restore cannot be verified the message gives the manual steps" {
    make_release_host
    publish_remote_release 1.1.0
    make_tar_wrapper
    export WRAP_TAR_MODE=fail
    export WRAP_TAR_NO_RESTORE=1

    run sync_release 1.1.0 --apply

    [ "$status" -eq 1 ]
    [[ $output == *"failed or could not be verified"* ]]
    [[ $output == *"restore by hand with tar -xzf "* ]]
}
