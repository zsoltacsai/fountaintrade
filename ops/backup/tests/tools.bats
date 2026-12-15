#!/usr/bin/env bats

load helpers

setup() {
    export PATH=$BATS_TEST_TMPDIR/bin:$PATH
    mkdir -p "$BATS_TEST_TMPDIR/bin"
    export RCLONE_LOG=$BATS_TEST_TMPDIR/rclone.log
    : >"$RCLONE_LOG"
    printf '#!/usr/bin/env bash\nprintf "%%s\\n" "$*" >>"$RCLONE_LOG"\n' >"$BATS_TEST_TMPDIR/bin/rclone"
    chmod +x "$BATS_TEST_TMPDIR/bin/rclone"
    export FT_BACKUP_S3_ENDPOINT=https://s3.test
    export FT_BACKUP_S3_ACCESS_KEY_ID=key
    export FT_BACKUP_S3_SECRET_ACCESS_KEY=secret
    export AWS_BUCKET=fountaintrade
}

tools() {
    "$BACKUP_HOME/tools/ft-backup-tools" "$@"
}

@test "objects-drop removes the restore bucket by default" {
    run tools objects-drop drill

    [ "$status" -eq 0 ]
    grep -q '^purge source:fountaintrade-restore-drill$' "$RCLONE_LOG"
}

@test "objects-drop keeps the restore bucket and empties it when FT_BACKUP_RESTORE_BUCKET_KEEP is 1" {
    FT_BACKUP_RESTORE_BUCKET_KEEP=1 run tools objects-drop drill

    [ "$status" -eq 0 ]
    grep -q '^delete source:fountaintrade-restore-drill --rmdirs$' "$RCLONE_LOG"
    ! grep -q '^purge' "$RCLONE_LOG"
}

@test "objects-drop refuses an invalid target name" {
    run tools objects-drop "Bad_Name"

    [ "$status" -eq 3 ]
    [ ! -s "$RCLONE_LOG" ]
}

@test "objects-drop fails when emptying the kept restore bucket fails" {
    printf '#!/usr/bin/env bash\nprintf "%%s\\n" "$*" >>"$RCLONE_LOG"\nexit 1\n' >"$BATS_TEST_TMPDIR/bin/rclone"

    FT_BACKUP_RESTORE_BUCKET_KEEP=1 run tools objects-drop drill

    [ "$status" -eq 1 ]
    [[ $output == *"could not empty the restore bucket fountaintrade-restore-drill"* ]]
}
