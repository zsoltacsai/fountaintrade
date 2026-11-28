# shellcheck shell=bash

BACKUP_HOME=$(cd -- "$BATS_TEST_DIRNAME/.." && pwd)

setup() {
    export STUB_LOG=$BATS_TEST_TMPDIR/docker.log
    export STUB_REMOTE=$BATS_TEST_TMPDIR/remote
    export FT_CONFIG=$BATS_TEST_TMPDIR/missing.env
    export FT_STATE_DIR=$BATS_TEST_TMPDIR/state
    export FT_PROJECT_DIR=$BATS_TEST_TMPDIR/project
    export FT_ENV_FILE=$BATS_TEST_TMPDIR/app.env
    export FT_BACKUP_ENV_FILE=$BATS_TEST_TMPDIR/backup.env
    export FT_BACKUP_RECIPIENTS_FILE=$BATS_TEST_TMPDIR/recipients.txt
    export FT_BACKUP_IDENTITY_FILE=$BATS_TEST_TMPDIR/identity.txt
    export FT_BACKUP_SIGNING_KEY_FILE=$BATS_TEST_TMPDIR/signing.key
    export FT_BACKUP_VERIFY_KEY_FILE=$BATS_TEST_TMPDIR/signing.pub
    export FT_BACKUP_TOOLS_IMAGE=fountaintrade-backup-tools:test
    export FT_BACKUP_LOCK_WAIT=1
    export FT_BACKUP_READY_ATTEMPTS=1
    export FT_BACKUP_READY_INTERVAL=0
    export PATH=$BATS_TEST_DIRNAME/stubs:$PATH
    mkdir -p "$FT_PROJECT_DIR" "$FT_STATE_DIR" "$STUB_REMOTE/full" "$STUB_REMOTE/binlog"
    : >"$STUB_LOG"
    printf 'AWS_BUCKET=fountaintrade\n' >"$FT_ENV_FILE"
    printf 'FT_BACKUP_S3_BUCKET=backups\n' >"$FT_BACKUP_ENV_FILE"
    printf 'age1stubrecipient\n' >"$FT_BACKUP_RECIPIENTS_FILE"
    printf 'AGE-SECRET-KEY-1STUB-GOOD-KEY\n' >"$FT_BACKUP_IDENTITY_FILE"
    printf 'STUB-SIGNING-KEY\n' >"$FT_BACKUP_SIGNING_KEY_FILE"
    printf 'STUB-SIGNING-KEY\n' >"$FT_BACKUP_VERIFY_KEY_FILE"
    printf 'ACTIVE_COLOR=blue\nBLUE_VERSION=2.0.1\nBLUE_APP_IMAGE=registry.test/app@sha256:aa\nBLUE_WEB_IMAGE=registry.test/web@sha256:bb\n' >"$FT_STATE_DIR/state.env"
}

fb() {
    "$BACKUP_HOME/ft-backup" "$@"
}

last_result() {
    grep '"step":"result"' "$FT_STATE_DIR/backup.log" | tail -n 1
}

docker_called() {
    grep -qF -- "$1" "$STUB_LOG"
}

only_backup() {
    find "$STUB_REMOTE/full" -mindepth 1 -maxdepth 1 -type d -printf '%f\n' | sort | tail -n 1
}

remote_manifest() {
    cat "$STUB_REMOTE/full/$(only_backup)/manifest.json"
}

seed_backup() {
    local id=$1 binlog=${2:-mariadb-bin.000002} directory
    directory=$STUB_REMOTE/full/$id
    mkdir -p "$directory"
    printf 'ENC:MBSTREAM' >"$directory/mariadb.mbstream.zst.age"
    printf 'ENC:OBJECTS' >"$directory/objects.tar.zst.age"
    jq -n --arg id "$id" --arg binlog "$binlog" \
        --arg db "$(sha256sum "$directory/mariadb.mbstream.zst.age" | cut -d' ' -f1)" \
        --arg objects "$(sha256sum "$directory/objects.tar.zst.age" | cut -d' ' -f1)" \
        '{format: 1, id: $id, app_version: "2.0.1", app_image: "registry.test/app@sha256:aa", web_image: "registry.test/web@sha256:bb",
          binlog: {file: $binlog, position: 1234, gtid: ""},
          files: [{name: "mariadb.mbstream.zst.age", size: 12, sha256: $db}, {name: "objects.tar.zst.age", size: 11, sha256: $objects}],
          tables: [{schema: "fountaintrade", table: "migrations", rows_estimate: 5}, {schema: "fountaintrade", table: "users", rows_estimate: 2}]}' \
        >"$directory/manifest.json"
    stub_sign "$directory/manifest.json"
}

seed_binlog() {
    local name=$1
    printf 'ENC:BINLOG %s' "$name" >"$STUB_REMOTE/binlog/$name.zst.age"
    printf '%s  %s\n' "$(sha256sum "$STUB_REMOTE/binlog/$name.zst.age" | cut -d' ' -f1)" "$name.zst.age" >"$STUB_REMOTE/binlog/$name.zst.age.sha256"
    stub_sign "$STUB_REMOTE/binlog/$name.zst.age.sha256"
}

stub_sign() {
    { cat "$FT_BACKUP_SIGNING_KEY_FILE"; cat "$1"; } | sha256sum | cut -d' ' -f1 >"$1.sig"
}

docker_not_called() {
    if grep -qF -- "$1" "$STUB_LOG"; then
        printf 'unexpected docker call: %s\n' "$1" >&2
        grep -F -- "$1" "$STUB_LOG" >&2
        return 1
    fi
}
