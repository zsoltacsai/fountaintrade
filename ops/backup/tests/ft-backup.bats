#!/usr/bin/env bats

bats_require_minimum_version 1.5.0

load helpers

@test "a full backup streams, encrypts, checksums and uploads the database and the objects with a manifest" {
    run fb full

    [ "$status" -eq 0 ]
    [[ ${lines[-1]} == *"result success (backup "*" uploaded ("*"binlog mariadb-bin.000002:1234)"* ]]
    manifest=$(remote_manifest)
    [ "$(jq -r .binlog.file <<<"$manifest")" = mariadb-bin.000002 ]
    [ "$(jq -r .binlog.position <<<"$manifest")" = 1234 ]
    [ "$(jq -r .app_version <<<"$manifest")" = 2.0.1 ]
    [ "$(jq -r .app_image <<<"$manifest")" = registry.test/app@sha256:aa ]
    [ "$(jq -r .reason <<<"$manifest")" = manual ]
    [ "$(jq -r '.objects.count' <<<"$manifest")" = 2 ]
    [ "$(jq -r '.tables | length' <<<"$manifest")" = 2 ]
    directory=$STUB_REMOTE/full/$(only_backup)
    [ "$(jq -r '.files[] | select(.name == "mariadb.mbstream.zst.age") | .sha256' <<<"$manifest")" = "$(sha256sum "$directory/mariadb.mbstream.zst.age" | cut -d' ' -f1)" ]
    [ "$(cat "$directory/mariadb.mbstream.zst.age")" = ENC:MBSTREAM ]
    [ ! -e "$directory/mariadb-backup.log" ]
    docker_called "-v $FT_BACKUP_RECIPIENTS_FILE:/run/ft/recipients:ro"
    [ -z "$(ls -A "$FT_STATE_DIR/backup-work" | grep -v objects-mirror)" ]
}

@test "the deploy hook passes its deploy id and version into the manifest and the log" {
    FT_DEPLOY_ID=20261128T100000Z-abcd FT_FROM_VERSION=2.0.1 run fb full

    [ "$status" -eq 0 ]
    [ "$(remote_manifest | jq -r .reason)" = deploy ]
    [ "$(remote_manifest | jq -r .deploy_id)" = 20261128T100000Z-abcd ]
    [[ $(last_result) == *'"deploy_id":"20261128T100000Z-abcd"'* ]]
}

@test "every backup log line is valid JSON with a duration on finished steps" {
    fb full

    while IFS= read -r line; do
        jq -e . >/dev/null <<<"$line"
    done <"$FT_STATE_DIR/backup.log"
    [ -z "$(grep -E '"status":"(ok|failed)"' "$FT_STATE_DIR/backup.log" | grep -v '"duration_ms":[0-9]')" ]
}

@test "an unreachable external location fails the backup and leaves no manifest" {
    export STUB_FAIL="ft-backup-tools+put"

    run fb full

    [ "$status" -eq 1 ]
    [[ $(last_result) == *'"status":"failed"'*'upload: upload to the external location failed'* ]]
    [ -z "$(find "$STUB_REMOTE/full" -name manifest.json)" ]
}

@test "a backup without a binlog position fails" {
    export STUB_NO_BINLOG=1

    run fb full

    [ "$status" -eq 1 ]
    [[ $(last_result) == *"binary log must be enabled"* ]]
    docker_not_called "ft-backup-tools put"
}

@test "a backup without age recipients fails before touching the database" {
    rm "$FT_BACKUP_RECIPIENTS_FILE"

    run fb full

    [ "$status" -eq 1 ]
    [[ $(last_result) == *"no age recipients"* ]]
    docker_not_called "mariadb-backup"
}

@test "a failing database stream fails the backup" {
    export STUB_FAIL="mariadb-backup+--backup"

    run fb full

    [ "$status" -eq 1 ]
    [[ $(last_result) == *"mariadb-backup failed"* ]]
}

@test "the binlog command ships the closed files once, each with a checksum" {
    seed_binlog mariadb-bin.000001

    run fb binlog

    [ "$status" -eq 0 ]
    docker_called "FLUSH BINARY LOGS"
    [ -f "$STUB_REMOTE/binlog/mariadb-bin.000002.zst.age" ]
    [ ! -e "$STUB_REMOTE/binlog/mariadb-bin.000003.zst.age" ]
    docker_not_called "exec -T mariadb cat /var/lib/mysql/mariadb-bin.000001"
    cd "$STUB_REMOTE/binlog" && sha256sum -c mariadb-bin.000002.zst.age.sha256
}

@test "prune deletes expired backups and the binlog files before the oldest kept backup" {
    for day in 01 02 03 04 05; do
        seed_backup "202611${day}T023000Z" "mariadb-bin.0000$day"
    done
    seed_binlog mariadb-bin.000001
    seed_binlog mariadb-bin.000002
    seed_binlog mariadb-bin.000003

    FT_BACKUP_KEEP_DAILY=3 FT_BACKUP_KEEP_WEEKLY=0 FT_BACKUP_KEEP_MONTHLY=0 run fb prune

    [ "$status" -eq 0 ]
    [ "$(ls "$STUB_REMOTE/full" | paste -sd' ' -)" = "20261103T023000Z 20261104T023000Z 20261105T023000Z" ]
    [ "$(ls "$STUB_REMOTE/binlog" | grep -c 'zst.age$')" -eq 1 ]
    [ -f "$STUB_REMOTE/binlog/mariadb-bin.000003.zst.age" ]
}

@test "prune refuses when the external location cannot be listed" {
    seed_backup 20261101T023000Z
    export STUB_FAIL="ft-backup-tools+ls+full/"

    run fb prune

    [ "$status" -eq 1 ]
    [ -d "$STUB_REMOTE/full/20261101T023000Z" ]
}

@test "a held backup lock refuses a second backup, while a running restore does not block it" {
    exec {backup_fd}>>"$FT_STATE_DIR/backup.lock"
    flock -n "$backup_fd"

    FT_BACKUP_LOCK_WAIT=0 run fb full

    [ "$status" -eq 4 ]
    grep -q '"step":"lock","status":"refused"' "$FT_STATE_DIR/backup.log"
    exec {backup_fd}>&-

    exec {restore_fd}>>"$FT_STATE_DIR/restore.lock"
    flock -n "$restore_fd"

    FT_BACKUP_LOCK_WAIT=0 run fb full

    [ "$status" -eq 0 ]
    exec {restore_fd}>&-
}

@test "the manifest is signed and the signature is uploaded with the backup" {
    run fb full

    [ "$status" -eq 0 ]
    directory=$STUB_REMOTE/full/$(only_backup)
    [ -s "$directory/manifest.json.sig" ]
    [ "$(cat "$directory/manifest.json.sig")" = "$({ cat "$FT_BACKUP_SIGNING_KEY_FILE"; cat "$directory/manifest.json"; } | sha256sum | cut -d' ' -f1)" ]
    docker_called "-v $FT_BACKUP_SIGNING_KEY_FILE:/run/ft/signing-key:ro"
    run ! grep -rq "STUB-SIGNING-KEY" "$FT_STATE_DIR"
}

@test "a backup without the signing key fails before touching the database" {
    rm "$FT_BACKUP_SIGNING_KEY_FILE"

    run fb full

    [ "$status" -eq 1 ]
    [[ $(last_result) == *"signing key is missing"* ]]
    docker_not_called "mariadb-backup"
}

@test "prune ignores incomplete backups for retention, keeps fresh ones and removes stale ones" {
    seed_backup 20261101T023000Z mariadb-bin.000001
    seed_backup 20261102T023000Z mariadb-bin.000002
    seed_binlog mariadb-bin.000001
    old_partial=20200101T000000Z
    fresh_partial=$(date -u +%Y%m%dT%H%M%SZ)
    mkdir -p "$STUB_REMOTE/full/$old_partial" "$STUB_REMOTE/full/$fresh_partial"
    printf 'ENC:partial' >"$STUB_REMOTE/full/$fresh_partial/mariadb.mbstream.zst.age"

    FT_BACKUP_KEEP_DAILY=1 FT_BACKUP_KEEP_WEEKLY=0 FT_BACKUP_KEEP_MONTHLY=0 run fb prune

    [ "$status" -eq 0 ]
    [ "$(ls "$STUB_REMOTE/full" | paste -sd' ' -)" = "20261102T023000Z $fresh_partial" ]
    [[ $(last_result) == *"1 incomplete"* ]]
    [ ! -e "$STUB_REMOTE/binlog/mariadb-bin.000001.zst.age" ]
}

@test "prune keeps the binlog files when the oldest kept manifest cannot be read" {
    seed_backup 20261102T023000Z mariadb-bin.000002
    seed_binlog mariadb-bin.000001
    printf 'not json' >"$STUB_REMOTE/full/20261102T023000Z/manifest.json"

    run fb prune

    [ "$status" -eq 0 ]
    [[ $(last_result) == *"binlog files kept (the manifest of 20261102T023000Z is unreadable)"* ]]
    [ -f "$STUB_REMOTE/binlog/mariadb-bin.000001.zst.age" ]
}

@test "a binlog file whose checksum or signature did not reach the external location is shipped again" {
    seed_binlog mariadb-bin.000001
    rm "$STUB_REMOTE/binlog/mariadb-bin.000001.zst.age.sha256.sig"
    seed_binlog mariadb-bin.000002
    rm "$STUB_REMOTE/binlog/mariadb-bin.000002.zst.age.sha256"

    run fb binlog

    [ "$status" -eq 0 ]
    docker_called "exec -T mariadb cat /var/lib/mysql/mariadb-bin.000001"
    docker_called "exec -T mariadb cat /var/lib/mysql/mariadb-bin.000002"
    [ -s "$STUB_REMOTE/binlog/mariadb-bin.000001.zst.age.sha256.sig" ]
    [ -s "$STUB_REMOTE/binlog/mariadb-bin.000002.zst.age.sha256" ]
    [ -s "$STUB_REMOTE/binlog/mariadb-bin.000002.zst.age.sha256.sig" ]
}

@test "list shows only complete backups and fails when the external location is unreachable" {
    seed_backup 20261101T023000Z
    mkdir -p "$STUB_REMOTE/full/20261102T023000Z"

    run fb list

    [ "$status" -eq 0 ]
    [ "$(grep -v incomplete <<<"$output")" = 20261101T023000Z ]

    export STUB_FAIL="ft-backup-tools+ls"

    run fb list

    [ "$status" -eq 1 ]
    [[ $output == *"cannot list the backups"* ]]
}

@test "a backup into the application files bucket is refused before anything is uploaded" {
    printf 'AWS_BUCKET=files\nAWS_ENDPOINT=https://s3.example.org\nAWS_ACCESS_KEY_ID=app-key\n' >"$FT_ENV_FILE"
    printf 'FT_BACKUP_S3_BUCKET=files\nFT_BACKUP_S3_ENDPOINT=https://s3.example.org/\nFT_BACKUP_S3_ACCESS_KEY_ID=backup-key\n' >"$FT_BACKUP_ENV_FILE"

    run fb full

    [ "$status" -eq 1 ]
    [[ $(last_result) == *"the backup bucket is the application files bucket"* ]]
    docker_not_called "ft-backup-tools put"
}

@test "a backup that uses the application files access key is refused" {
    printf 'AWS_BUCKET=files\nAWS_ENDPOINT=https://s3.example.org\nAWS_ACCESS_KEY_ID=shared-key\n' >"$FT_ENV_FILE"
    printf 'FT_BACKUP_S3_BUCKET=backups\nFT_BACKUP_S3_ENDPOINT=https://s3.example.org\nFT_BACKUP_S3_ACCESS_KEY_ID=shared-key\n' >"$FT_BACKUP_ENV_FILE"

    run fb full

    [ "$status" -eq 1 ]
    [[ $(last_result) == *"the backup access key is the application files access key"* ]]
    docker_not_called "ft-backup-tools put"
}

@test "a backup in its own bucket with its own key passes the separation check" {
    printf 'AWS_BUCKET=files\nAWS_ENDPOINT=https://s3.example.org\nAWS_ACCESS_KEY_ID=app-key\n' >"$FT_ENV_FILE"
    printf 'FT_BACKUP_S3_BUCKET=backups\nFT_BACKUP_S3_ENDPOINT=https://s3.example.org\nFT_BACKUP_S3_ACCESS_KEY_ID=backup-key\n' >"$FT_BACKUP_ENV_FILE"

    run fb full

    [ "$status" -eq 0 ]
}
