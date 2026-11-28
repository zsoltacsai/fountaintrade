#!/usr/bin/env bats

bats_require_minimum_version 1.5.0

load helpers

@test "a restore verifies, decrypts, prepares and starts a separate instance and never touches production" {
    seed_backup 20261128T023000Z

    run fb restore latest --target check

    [ "$status" -eq 0 ]
    [[ $(last_result) == *'"status":"success"'*"restored into ft-restore-check"*"production untouched"* ]]
    id=$(last_result | jq -r .deploy_id)
    steps=$(grep "\"deploy_id\":\"$id\"" "$FT_STATE_DIR/backup.log" | grep '"status":"ok"' | jq -r .step | paste -sd' ' -)
    [ "$steps" = "target resolve fetch authenticate verify extract prepare database objects application migrations ready smoke" ]
    docker_called "--project-name ft-restore-check"
    docker_called "-v ft-restore-check_mariadb-data:/restore/data"
    run ! grep -E -- "--project-name fountaintrade " "$STUB_LOG"
    [ -z "$(grep -E " (down|stop|rm) " "$STUB_LOG" | grep -v -- "--project-name ft-restore-check ")" ]
    run ! grep -rq "STUB-GOOD-KEY" "$FT_STATE_DIR"
    run ! grep -rq "STUB-SIGNING-KEY" "$FT_STATE_DIR"
}

@test "the restore uses the application image named in the manifest" {
    seed_backup 20261128T023000Z

    run fb restore 20261128T023000Z --target check

    [ "$status" -eq 0 ]
    docker_called "env FT_BLUE_APP_IMAGE=registry.test/app@sha256:aa FT_BLUE_WEB_IMAGE=registry.test/web@sha256:bb"
}

@test "a checksum mismatch is refused before anything is decrypted or created" {
    seed_backup 20261128T023000Z
    printf 'ENC:MBSTREAX' >"$STUB_REMOTE/full/20261128T023000Z/mariadb.mbstream.zst.age"

    run fb restore latest --target check

    [ "$status" -eq 3 ]
    [[ $(last_result) == *'"status":"refused"'*"checksum mismatch: mariadb.mbstream.zst.age"* ]]
    docker_not_called "ft-backup-tools extract"
    docker_not_called " create "
}

@test "a size mismatch is refused" {
    seed_backup 20261128T023000Z
    printf 'ENC:MBSTREAM-and-more' >"$STUB_REMOTE/full/20261128T023000Z/mariadb.mbstream.zst.age"

    run fb restore latest --target check

    [ "$status" -eq 3 ]
    [[ $(last_result) == *"size mismatch"* ]]
}

@test "a wrong key is refused at decryption" {
    seed_backup 20261128T023000Z
    printf 'AGE-SECRET-KEY-1OTHER\n' >"$FT_BACKUP_IDENTITY_FILE"

    run fb restore latest --target check

    [ "$status" -eq 3 ]
    [[ $(last_result) == *"decryption refused: age: error: no identity matched"* ]]
    docker_not_called "ft-backup-tools prepare"
}

@test "a missing identity file is refused" {
    seed_backup 20261128T023000Z
    rm "$FT_BACKUP_IDENTITY_FILE"

    run fb restore latest --target check

    [ "$status" -eq 3 ]
    docker_not_called "ft-backup-tools get"
}

@test "a target that would be the production project is refused" {
    seed_backup 20261128T023000Z
    export FT_COMPOSE_PROJECT=ft-restore-prod

    run fb restore latest --target prod

    [ "$status" -eq 3 ]
    [[ $(last_result) == *"would be the production project"* ]]
    docker_not_called " up "
}

@test "an invalid target name is refused" {
    run fb restore latest --target "../Prod"

    [ "$status" -eq 3 ]
    docker_not_called " up "
}

@test "an existing target is refused without --replace and replaced with it" {
    seed_backup 20261128T023000Z
    export STUB_EXISTING=ft-restore-check_mariadb-data

    run fb restore latest --target check

    [ "$status" -eq 3 ]
    [[ $(last_result) == *"already exists"* ]]
    docker_not_called " down "

    run fb restore latest --target check --replace

    [ "$status" -eq 0 ]
    docker_called "--project-name ft-restore-check"
    grep -q -- "--project-name ft-restore-check .* down --volumes" "$STUB_LOG"
}

@test "point-in-time recovery replays the shipped binlog files from the backup position until the given time" {
    seed_backup 20261128T023000Z mariadb-bin.000002
    seed_binlog mariadb-bin.000001
    seed_binlog mariadb-bin.000002
    seed_binlog mariadb-bin.000003

    run fb restore latest --target pitr --until "2026-11-28 10:15:00"

    [ "$status" -eq 0 ]
    grep -q "ft-backup-tools binlog-apply mariadb 1234 2026-11-28 10:15:00 /binlog/mariadb-bin.000002 /binlog/mariadb-bin.000003$" "$STUB_LOG"
    docker_called "--network ft-restore-pitr_backend"
}

@test "a gap in the binlog chain is refused" {
    seed_backup 20261128T023000Z mariadb-bin.000002
    seed_binlog mariadb-bin.000002
    seed_binlog mariadb-bin.000004

    run fb restore latest --target pitr --until end

    [ "$status" -eq 3 ]
    [[ $(last_result) == *"binlog gap: expected sequence 3"* ]]
}

@test "a damaged binlog file is refused" {
    seed_backup 20261128T023000Z mariadb-bin.000002
    seed_binlog mariadb-bin.000002
    printf 'ENC:tampered' >"$STUB_REMOTE/binlog/mariadb-bin.000002.zst.age"

    run fb restore latest --target pitr --until end

    [ "$status" -eq 3 ]
    [[ $(last_result) == *"checksum mismatch: binlog/mariadb-bin.000002"* ]]
}

@test "an invalid --until value is refused" {
    seed_backup 20261128T023000Z

    run fb restore latest --target pitr --until "yesterday"

    [ "$status" -eq 3 ]
}

@test "pending migrations after the restore fail it" {
    seed_backup 20261128T023000Z
    export STUB_PENDING=1

    run fb restore latest --target check

    [ "$status" -eq 1 ]
    [[ $(last_result) == *"pending migration"* ]]
}

@test "the drill restores the latest backup with the binlog, counts the tables, runs the checks, reports and cleans up" {
    seed_backup 20261127T023000Z
    seed_backup 20261128T023000Z mariadb-bin.000002
    seed_binlog mariadb-bin.000002
    printf 'SELECT 0\n# comment\nSELECT COUNT(*) FROM posim.broken_rows\n' >"$BATS_TEST_TMPDIR/checks.sql"
    export FT_BACKUP_DRILL_CHECKS=$BATS_TEST_TMPDIR/checks.sql

    run fb drill

    [ "$status" -eq 0 ]
    [[ $(last_result) == *'"status":"success"'*'"duration_ms":'*"backup 20261128T023000Z restored and verified: 2 tables, 6 rows"* ]]
    report=$(ls "$FT_STATE_DIR"/drills/*.json)
    [ "$(jq -r .result "$report")" = success ]
    [ "$(jq -r .backup_id "$report")" = 20261128T023000Z ]
    [ "$(jq -r '.tables | length' "$report")" = 2 ]
    [ "$(jq -r '[.checks[].result] | join(",")' "$report")" = ok,ok ]
    [ "$(jq -r '.steps | map(.step) | index("replay") != null' "$report")" = true ]
    grep -q -- "--project-name ft-restore-drill .* down --volumes" "$STUB_LOG"
    docker_called "ft-backup-tools objects-drop drill"
}

@test "a failing check query fails the drill and the instance is still removed" {
    seed_backup 20261128T023000Z
    seed_binlog mariadb-bin.000002
    printf 'SELECT COUNT(*) FROM posim.broken_rows\n' >"$BATS_TEST_TMPDIR/checks.sql"
    export FT_BACKUP_DRILL_CHECKS=$BATS_TEST_TMPDIR/checks.sql
    export STUB_CHECK_RESULT=4

    run fb drill

    [ "$status" -eq 1 ]
    [[ $(last_result) == *"checks: 0 passed, 1 failed"* ]]
    [ "$(jq -r '.checks[0].result' "$FT_STATE_DIR"/drills/*.json)" = fail:4 ]
    grep -q -- "--project-name ft-restore-drill .* down --volumes" "$STUB_LOG"
}

@test "a drill of a corrupted backup is refused and reported" {
    seed_backup 20261128T023000Z
    seed_binlog mariadb-bin.000002
    printf 'broken' >"$STUB_REMOTE/full/20261128T023000Z/objects.tar.zst.age"

    run fb drill --no-binlog

    [ "$status" -eq 3 ]
    [ "$(jq -r .result "$FT_STATE_DIR"/drills/*.json)" = refused ]
}

@test "a manifest changed after signing is refused before any of its values are used" {
    seed_backup 20261128T023000Z
    manifest=$STUB_REMOTE/full/20261128T023000Z/manifest.json
    jq '.app_image = "evil.test/app:latest" | .binlog.position = 4' "$manifest" >"$manifest.tmp" && mv "$manifest.tmp" "$manifest"

    run fb restore latest --target check

    [ "$status" -eq 3 ]
    [[ $(last_result) == *"manifest signature of full/20261128T023000Z is missing or invalid"* ]]
    docker_not_called "evil.test"
    docker_not_called "ft-backup-tools extract"
    docker_not_called " create "
}

@test "a missing manifest signature or verification key is refused" {
    seed_backup 20261128T023000Z
    rm "$STUB_REMOTE/full/20261128T023000Z/manifest.json.sig"

    run fb restore 20261128T023000Z --target check

    [ "$status" -eq 3 ]
    [[ $(last_result) == *"signature"*"missing or invalid"* ]]

    seed_backup 20261128T023000Z
    rm "$FT_BACKUP_VERIFY_KEY_FILE"
    : >"$STUB_LOG"

    run fb restore 20261128T023000Z --target check

    [ "$status" -eq 3 ]
    [[ $(last_result) == *"verification key is missing"* ]]
    docker_not_called "ft-backup-tools get"
}

@test "a validly signed manifest copied under another backup id is refused" {
    seed_backup 20261101T023000Z
    cp -R "$STUB_REMOTE/full/20261101T023000Z" "$STUB_REMOTE/full/20261128T023000Z"

    run fb restore latest --target check

    [ "$status" -eq 3 ]
    [[ $(last_result) == *"does not describe full/20261128T023000Z"* ]]
}

@test "latest skips a newer backup without a manifest or a signature" {
    seed_backup 20261127T023000Z
    mkdir -p "$STUB_REMOTE/full/20261128T023000Z"
    printf 'ENC:partial' >"$STUB_REMOTE/full/20261128T023000Z/mariadb.mbstream.zst.age"
    seed_backup 20261128T120000Z
    rm "$STUB_REMOTE/full/20261128T120000Z/manifest.json.sig"

    run fb restore latest --target check

    [ "$status" -eq 0 ]
    [[ $(last_result) == *"backup 20261127T023000Z restored"* ]]
}

@test "a binlog checksum without a valid signature is refused" {
    seed_backup 20261128T023000Z mariadb-bin.000002
    seed_binlog mariadb-bin.000002
    printf 'ENC:forged' >"$STUB_REMOTE/binlog/mariadb-bin.000002.zst.age"
    printf '%s  %s\n' "$(sha256sum "$STUB_REMOTE/binlog/mariadb-bin.000002.zst.age" | cut -d' ' -f1)" mariadb-bin.000002.zst.age \
        >"$STUB_REMOTE/binlog/mariadb-bin.000002.zst.age.sha256"

    run fb restore latest --target pitr --until end

    [ "$status" -eq 3 ]
    [[ $(last_result) == *"checksum signature of binlog/mariadb-bin.000002 is missing or invalid"* ]]
    docker_not_called "binlog-apply"
}

@test "a table name from the manifest that is not a plain identifier is never put into SQL" {
    seed_backup 20261128T023000Z
    seed_binlog mariadb-bin.000002
    manifest=$STUB_REMOTE/full/20261128T023000Z/manifest.json
    jq '.tables += [{schema: "fountaintrade", table: "x` WHERE 1; DROP TABLE users; --", rows_estimate: 1}]' "$manifest" >"$manifest.tmp" && mv "$manifest.tmp" "$manifest"
    stub_sign "$manifest"

    run fb drill

    [ "$status" -eq 1 ]
    [[ $(last_result) == *"counts: refusing an unexpected table entry in the manifest"* ]]
    docker_not_called "DROP TABLE"
}
