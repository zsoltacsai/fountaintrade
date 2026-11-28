# shellcheck shell=bash

TARGET=""
RESTORE_PROJECT=""
UNTIL=""
REPLACE=0
KEEP=0
MANIFEST=""
RESTORE_APP_IMAGE=""
RESTORE_WEB_IMAGE=""
REFUSED=0
declare -a RESTORE_BINLOGS=()
declare -a COUNT_LINES=()

compose_restore() {
    local -a file_names file_args=()
    local file_name

    read -ra file_names <<<"$FT_COMPOSE_FILES"
    for file_name in "${file_names[@]}"; do
        file_args+=(-f "$FT_PROJECT_DIR/$file_name")
    done
    file_args+=(-f "$FT_BACKUP_HOME/restore.override.yaml")

    FT_BLUE_APP_IMAGE=${RESTORE_APP_IMAGE:-fountaintrade-unset:0} \
        FT_BLUE_WEB_IMAGE=${RESTORE_WEB_IMAGE:-fountaintrade-unset:0} \
        FT_RESTORE_NAME=$TARGET \
        docker compose --project-name "$RESTORE_PROJECT" --project-directory "$FT_PROJECT_DIR" \
        "${file_args[@]}" --env-file "$FT_ENV_FILE" --profile blue "$@"
}

refuse_step() {
    REFUSED=1
    STEP_MESSAGE=$1
    return 1
}

restore_target_exists() {
    [[ -n $(
        docker ps --all --quiet --filter "label=com.docker.compose.project=$RESTORE_PROJECT" 2>/dev/null
        docker volume ls --quiet --filter "label=com.docker.compose.project=$RESTORE_PROJECT" 2>/dev/null
    ) ]]
}

check_restore_target() {
    check_tools || return 1

    if [[ ! $TARGET =~ ^[a-z0-9][a-z0-9-]{0,19}$ ]]; then
        refuse_step "invalid target name '$TARGET' (lowercase letters, digits and '-', at most 20 characters)"
        return 1
    fi
    RESTORE_PROJECT=ft-restore-$TARGET

    if [[ $RESTORE_PROJECT == "$FT_COMPOSE_PROJECT" ]]; then
        refuse_step "the restore target would be the production project $FT_COMPOSE_PROJECT"
        return 1
    fi
    if [[ ! -r $FT_BACKUP_IDENTITY_FILE ]]; then
        refuse_step "the age identity file is missing or unreadable: $FT_BACKUP_IDENTITY_FILE"
        return 1
    fi
    if [[ ! -r $FT_BACKUP_VERIFY_KEY_FILE || ! -s $FT_BACKUP_VERIFY_KEY_FILE ]]; then
        refuse_step "the manifest verification key is missing or unreadable: $FT_BACKUP_VERIFY_KEY_FILE"
        return 1
    fi
    if [[ -n $UNTIL && $UNTIL != end && ! $UNTIL =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}\ [0-9]{2}:[0-9]{2}:[0-9]{2}$ ]]; then
        refuse_step "--until must be 'YYYY-MM-DD HH:MM:SS' (UTC) or 'end'"
        return 1
    fi

    if restore_target_exists; then
        if ((REPLACE == 0)); then
            refuse_step "$RESTORE_PROJECT already exists; remove it with 'ft-backup discard $TARGET' or pass --replace"
            return 1
        fi
        discard_target || return 1
    fi

    STEP_MESSAGE="$RESTORE_PROJECT (production project $FT_COMPOSE_PROJECT is not touched)"
}

discard_target() {
    if ! compose_restore down --volumes --remove-orphans --timeout 10 >/dev/null 2>&1; then
        STEP_MESSAGE="cannot remove $RESTORE_PROJECT"
        return 1
    fi
    tools objects-drop "$TARGET" >/dev/null 2>&1 || true
    STEP_MESSAGE="$RESTORE_PROJECT removed"
}

resolve_backup() {
    local requested=$1

    if [[ $requested == latest ]]; then
        if ! remote_backup_listing; then
            STEP_MESSAGE="cannot list the backups at the external location"
            return 1
        fi
        if ((${#COMPLETE_IDS[@]} == 0)); then
            STEP_MESSAGE="no complete backup (manifest and signature) at the external location"
            return 1
        fi
        BACKUP_ID=${COMPLETE_IDS[-1]}
    elif backup_id_valid "$requested"; then
        BACKUP_ID=$requested
    else
        refuse_step "not a backup id: $requested"
        return 1
    fi
    STEP_MESSAGE=$BACKUP_ID
}

fetch_backup() {
    TOOLS_MOUNTS=(-v "$WORK:/work")
    if ! tools get "full/$BACKUP_ID" /work >/dev/null 2>&1; then
        without_mounts
        STEP_MESSAGE="cannot download full/$BACKUP_ID"
        return 1
    fi
    without_mounts

    MANIFEST=$WORK/manifest.json
    if [[ ! -s $MANIFEST ]]; then
        refuse_step "full/$BACKUP_ID has no manifest"
        return 1
    fi
    STEP_MESSAGE="full/$BACKUP_ID downloaded"
}

authenticate_manifest() {
    if ! verify_file "$MANIFEST" "$MANIFEST.sig"; then
        refuse_step "the manifest signature of full/$BACKUP_ID is missing or invalid"
        return 1
    fi
    if ! jq -e --arg id "$BACKUP_ID" '.format == 1 and .id == $id' "$MANIFEST" >/dev/null 2>&1; then
        refuse_step "the signed manifest does not describe full/$BACKUP_ID"
        return 1
    fi

    RESTORE_APP_IMAGE=${FT_RESTORE_APP_IMAGE:-$(jq -r '.app_image // empty' "$MANIFEST")}
    RESTORE_WEB_IMAGE=${FT_RESTORE_WEB_IMAGE:-$(jq -r '.web_image // empty' "$MANIFEST")}
    STEP_MESSAGE="signature valid; $(jq -r '[.files[].size] | add' "$MANIFEST") bytes, app $(jq -r '.app_version' "$MANIFEST")"
}

verify_checksums() {
    local name size sha256 file

    while IFS=$'\t' read -r name size sha256; do
        file=$WORK/$name
        if [[ $name == */* || ! -f $file ]]; then
            refuse_step "missing file: $name"
            return 1
        fi
        if [[ $(file_size "$file") != "$size" ]]; then
            refuse_step "size mismatch: $name"
            return 1
        fi
        if [[ $(file_sha256 "$file") != "$sha256" ]]; then
            refuse_step "checksum mismatch: $name"
            return 1
        fi
    done < <(jq -r '.files[] | [.name, (.size | tostring), .sha256] | @tsv' "$MANIFEST")

    STEP_MESSAGE="$(jq '.files | length' "$MANIFEST") files match the manifest"
}

fetch_binlogs() {
    local start listing name base start_sequence expected sequence sidecar
    local -a available=()

    start=$(jq -r '.binlog.file' "$MANIFEST")
    start_sequence=$(binlog_sequence "$start") || {
        refuse_step "the manifest has no binlog position"
        return 1
    }
    base=$(binlog_base "$start")

    if ! listing=$(tools ls binlog/ 2>/dev/null); then
        STEP_MESSAGE="cannot list the binlog files"
        return 1
    fi

    mapfile -t available < <(grep -E "^$base\.[0-9]{6,}\.zst\.age$" <<<"$listing" | sort)
    RESTORE_BINLOGS=()
    expected=$start_sequence

    for name in "${available[@]}"; do
        sequence=$(binlog_sequence "$name")
        ((sequence < start_sequence)) && continue
        if ((sequence != expected)); then
            refuse_step "binlog gap: expected sequence $expected, found ${name%.zst.age}"
            return 1
        fi
        RESTORE_BINLOGS+=("${name%.zst.age}")
        expected=$((expected + 1))
    done

    if ((${#RESTORE_BINLOGS[@]} == 0)); then
        refuse_step "$start has not been shipped yet; run 'ft-backup binlog' first"
        return 1
    fi

    mkdir -p "$WORK/binlog"
    for name in "${RESTORE_BINLOGS[@]}"; do
        printf '%s.zst.age\n%s.zst.age.sha256\n%s.zst.age.sha256.sig\n' "$name" "$name" "$name"
    done >"$WORK/binlog/files.txt"
    TOOLS_MOUNTS=(-v "$WORK/binlog:/work")
    if ! tools get binlog /work --files-from-raw /work/files.txt >/dev/null 2>&1; then
        without_mounts
        STEP_MESSAGE="cannot download the binlog files"
        return 1
    fi
    without_mounts

    for name in "${RESTORE_BINLOGS[@]}"; do
        sidecar=$WORK/binlog/$name.zst.age.sha256
        if [[ ! -f $sidecar ]] || ! verify_file "$sidecar" "$sidecar.sig"; then
            refuse_step "the checksum signature of binlog/$name is missing or invalid"
            return 1
        fi
        if [[ $(cut -d' ' -f3 "$sidecar") != "$name.zst.age" ]] ||
            [[ $(cut -d' ' -f1 "$sidecar") != $(file_sha256 "$WORK/binlog/$name.zst.age") ]]; then
            refuse_step "checksum mismatch: binlog/$name"
            return 1
        fi
    done

    STEP_MESSAGE="${#RESTORE_BINLOGS[@]} file(s) from $start, signatures and checksums match"
}

decrypt_failed() {
    local log=$1
    if grep -q '^age: error' "$log"; then
        refuse_step "decryption refused: $(grep '^age: error' "$log" | tail -n 1)"
    elif grep -qiE 'no identity matched|header|decrypt|authentication|failed to read' "$log"; then
        refuse_step "decryption refused: $(grep -v '^$' "$log" | tail -n 1)"
    else
        STEP_MESSAGE="extraction failed: $(grep -v '^$' "$log" | tail -n 1)"
    fi
    return 1
}

extract_database() {
    local log=$WORK/extract.log

    if ! compose_restore create --no-recreate mariadb >/dev/null 2>&1; then
        STEP_MESSAGE="cannot create $RESTORE_PROJECT"
        return 1
    fi

    with_identity
    TOOLS_MOUNTS+=(-v "${RESTORE_PROJECT}_mariadb-data:/restore/data")
    if ! tools_pipe extract <"$WORK/mariadb.mbstream.zst.age" >/dev/null 2>"$log"; then
        without_mounts
        decrypt_failed "$log"
        return 1
    fi
    without_mounts
    rm -f "$WORK/mariadb.mbstream.zst.age"
    STEP_MESSAGE="decrypted and extracted into ${RESTORE_PROJECT}_mariadb-data"
}

prepare_database() {
    local log=$WORK/prepare.log

    TOOLS_MOUNTS=(-v "${RESTORE_PROJECT}_mariadb-data:/restore/data")
    if ! tools prepare >/dev/null 2>"$log"; then
        without_mounts
        STEP_MESSAGE="mariadb-backup --prepare failed: $(tail -n 1 "$log")"
        return 1
    fi
    without_mounts
    STEP_MESSAGE=$(tail -n 1 "$log")
}

start_database() {
    if ! compose_restore up --detach --wait --wait-timeout "$FT_BACKUP_START_TIMEOUT" mariadb >"$WORK/database.log" 2>&1; then
        STEP_MESSAGE="the restored MariaDB did not become healthy: $(grep -v "^$" "$WORK/database.log" | tail -n 1)"
        return 1
    fi
    STEP_MESSAGE="$RESTORE_PROJECT-mariadb running"
}

replay_binlogs() {
    local name log=$WORK/replay.log position
    local -a files=()

    position=$(jq -r '.binlog.position' "$MANIFEST")
    mkdir -p "$WORK/binlog/raw"

    with_identity
    for name in "${RESTORE_BINLOGS[@]}"; do
        if ! tools_pipe decrypt <"$WORK/binlog/$name.zst.age" >"$WORK/binlog/raw/$name" 2>"$log"; then
            without_mounts
            decrypt_failed "$log"
            return 1
        fi
        files+=("/binlog/$name")
    done
    without_mounts

    TOOLS_MOUNTS=(-v "$WORK/binlog/raw:/binlog:ro")
    TOOLS_NETWORK=${RESTORE_PROJECT}_backend
    if ! tools binlog-apply mariadb "$position" "$UNTIL" "${files[@]}" >/dev/null 2>"$log"; then
        without_mounts
        STEP_MESSAGE="binlog replay failed: $(grep -v '^$' "$log" | tail -n 1)"
        return 1
    fi
    without_mounts
    rm -rf "$WORK/binlog"

    STEP_MESSAGE="${#RESTORE_BINLOGS[@]} file(s) from position $position, until $UNTIL (UTC)"
}

restore_objects() {
    local log=$WORK/objects.log

    with_identity
    if ! tools_pipe objects-restore "$TARGET" <"$WORK/objects.tar.zst.age" >/dev/null 2>"$log"; then
        without_mounts
        decrypt_failed "$log"
        return 1
    fi
    without_mounts
    STEP_MESSAGE="$(grep -oE 'restored=[0-9]+' "$log" | tail -n 1) objects into the bucket <AWS_BUCKET>-restore-$TARGET"
}

start_application() {
    if [[ -z $RESTORE_APP_IMAGE || -z $RESTORE_WEB_IMAGE ]]; then
        STEP_MESSAGE="the manifest names no application image; set FT_RESTORE_APP_IMAGE and FT_RESTORE_WEB_IMAGE"
        return 1
    fi
    if ! compose_restore up --detach --wait --wait-timeout "$FT_BACKUP_START_TIMEOUT" app-blue >"$WORK/application.log" 2>&1 ||
        ! compose_restore up --detach --wait --wait-timeout "$FT_BACKUP_START_TIMEOUT" --no-deps web-blue >>"$WORK/application.log" 2>&1; then
        STEP_MESSAGE="app-blue and web-blue of $RESTORE_PROJECT did not become healthy: $(grep -v "^$" "$WORK/application.log" | tail -n 1)"
        return 1
    fi
    STEP_MESSAGE=$RESTORE_APP_IMAGE
}

check_migrations() {
    local output pending

    if ! output=$(compose_restore exec -T app-blue php artisan migrate:status --no-interaction 2>&1); then
        STEP_MESSAGE="migrate:status failed"
        return 1
    fi
    pending=$(grep -c 'Pending' <<<"$output" || true)
    if ((pending > 0)); then
        STEP_MESSAGE="$pending pending migration(s): the image does not match the restored schema"
        return 1
    fi
    STEP_MESSAGE="$(grep -c 'Ran' <<<"$output" || true) migrations ran, none pending"
}

wait_restore_ready() {
    local attempt

    for ((attempt = 1; attempt <= FT_BACKUP_READY_ATTEMPTS; attempt++)); do
        if compose_restore exec -T web-blue wget -q -O /dev/null -T 5 http://127.0.0.1/health/ready >/dev/null 2>&1; then
            STEP_MESSAGE="/health/ready ok after $attempt attempt(s)"
            return 0
        fi
        sleep "$FT_BACKUP_READY_INTERVAL"
    done
    STEP_MESSAGE="/health/ready failed $FT_BACKUP_READY_ATTEMPTS times"
    return 1
}

run_restore_smoke() {
    local output
    if ! output=$(compose_restore exec -T app-blue php artisan ft:smoke --url=http://web-blue --no-interaction 2>&1); then
        STEP_MESSAGE="ft:smoke failed: $(grep -E '^FAIL' <<<"$output" | paste -sd, -)"
        return 1
    fi
    STEP_MESSAGE="ft:smoke passed"
}

restore_steps() {
    local requested=$1

    step target check_restore_target || return 1
    step resolve resolve_backup "$requested" || return 1
    make_work "restore-$TARGET"
    step fetch fetch_backup || return 1
    step authenticate authenticate_manifest || return 1
    step verify verify_checksums || return 1
    if [[ -n $UNTIL ]]; then
        step binlogs fetch_binlogs || return 1
    fi
    step extract extract_database || return 1
    step prepare prepare_database || return 1
    step database start_database || return 1
    if [[ -n $UNTIL ]]; then
        step replay replay_binlogs || return 1
    fi
    if [[ -f $WORK/objects.tar.zst.age ]]; then
        step objects restore_objects || return 1
    fi
    step application start_application || return 1
    step migrations check_migrations || return 1
    step ready wait_restore_ready || return 1
    step smoke run_restore_smoke || return 1
}

restore_failed() {
    if ((REFUSED == 1)); then
        finish refused "$1: $STEP_MESSAGE"
    fi
    finish failed "$1: $STEP_MESSAGE"
}

parse_restore_options() {
    while (($# > 0)); do
        case $1 in
            --until)
                [[ $# -ge 2 ]] || die_usage "--until needs a value"
                UNTIL=$2
                shift 2
                ;;
            --target)
                [[ $# -ge 2 ]] || die_usage "--target needs a value"
                TARGET=$2
                shift 2
                ;;
            --replace)
                REPLACE=1
                shift
                ;;
            --keep)
                KEEP=1
                shift
                ;;
            --no-binlog)
                UNTIL=""
                NO_BINLOG=1
                shift
                ;;
            *)
                die_usage "unknown option: $1"
                ;;
        esac
    done
}

cmd_restore() {
    local requested=$1
    shift
    TARGET=restore
    parse_restore_options "$@"

    acquire_lock restore
    log_event restore started "" "$requested${UNTIL:+ until $UNTIL} into ft-restore-$TARGET"

    if ! restore_steps "$requested"; then
        restore_failed restore
    fi

    finish success "backup $BACKUP_ID restored into $RESTORE_PROJECT${UNTIL:+ (binlog until $UNTIL)}; production untouched; switching over is a separate manual step (docs/backup.md)"
}

sql_identifier_valid() {
    [[ $1 =~ ^[A-Za-z0-9_]{1,64}$ ]]
}

count_tables() {
    local schema table estimate count total=0 tables=0

    COUNT_LINES=()
    TOOLS_NETWORK=${RESTORE_PROJECT}_backend

    while IFS=$'\t' read -r schema table estimate; do
        if ! sql_identifier_valid "$schema" || ! sql_identifier_valid "$table" || [[ ! $estimate =~ ^[0-9]+$ ]]; then
            without_mounts
            STEP_MESSAGE="refusing an unexpected table entry in the manifest"
            return 1
        fi
        if ! count=$(tools sql mariadb "SELECT COUNT(*) FROM \`$schema\`.\`$table\`" 2>/dev/null) || [[ ! $count =~ ^[0-9]+$ ]]; then
            without_mounts
            STEP_MESSAGE="missing or unreadable table in the restore: $schema.$table"
            return 1
        fi
        COUNT_LINES+=("$schema"$'\t'"$table"$'\t'"$count"$'\t'"$estimate")
        total=$((total + count))
        tables=$((tables + 1))
    done < <(jq -r '.tables[] | [.schema, .table, (.rows_estimate | tostring)] | @tsv' "$MANIFEST")
    without_mounts

    if ! printf '%s\n' "${COUNT_LINES[@]}" | awk -F'\t' '$2 == "migrations" && $3 > 0 { found = 1 } END { exit !found }'; then
        STEP_MESSAGE="no non-empty migrations table in the restore"
        return 1
    fi

    DRILL_TABLES=$tables
    DRILL_ROWS=$total
    STEP_MESSAGE="$tables tables, $total rows"
}

run_check_queries() {
    local query result passed=0 failed=0

    DRILL_CHECKS=()
    if [[ -z $FT_BACKUP_DRILL_CHECKS ]]; then
        STEP_MESSAGE="no check queries configured"
        return 0
    fi
    if [[ ! -r $FT_BACKUP_DRILL_CHECKS ]]; then
        STEP_MESSAGE="cannot read $FT_BACKUP_DRILL_CHECKS"
        return 1
    fi

    TOOLS_NETWORK=${RESTORE_PROJECT}_backend
    while IFS= read -r query; do
        [[ -z ${query//[[:space:]]/} || $query == \#* ]] && continue
        result=$(tools sql mariadb "$query" 2>/dev/null | tail -n 1)
        if [[ $result == 0 ]]; then
            passed=$((passed + 1))
            DRILL_CHECKS+=("ok"$'\t'"$query")
        else
            failed=$((failed + 1))
            DRILL_CHECKS+=("fail:${result:-error}"$'\t'"$query")
        fi
    done <"$FT_BACKUP_DRILL_CHECKS"
    without_mounts

    STEP_MESSAGE="$passed passed, $failed failed"
    ((failed == 0))
}

write_drill_report() {
    local report=$1 result=$2 duration=$3 counts checks

    mkdir -p "$FT_BACKUP_DRILL_DIR"
    counts=$(printf '%s\n' "${COUNT_LINES[@]}" | jq -R -s 'split("\n") | map(select(length > 0) | split("\t") | {schema: .[0], table: .[1], rows: (.[2] | tonumber), rows_estimate_at_backup: (.[3] | tonumber)})')
    checks=$(printf '%s\n' "${DRILL_CHECKS[@]}" | jq -R -s 'split("\n") | map(select(length > 0) | split("\t") | {result: .[0], query: .[1]})')

    jq -n --arg run "$RUN_ID" --arg backup "$BACKUP_ID" --arg result "$result" --argjson duration "$duration" \
        --arg until "${UNTIL:-backup}" --argjson tables "$counts" --argjson checks "$checks" \
        --slurpfile steps <(grep -F "\"deploy_id\":\"$RUN_ID\"" "$FT_BACKUP_LOG" | jq -c 'select(.status != "started") | {step, status, duration_ms, message}') \
        '{run: $run, backup_id: $backup, result: $result, duration_ms: $duration, restored_until: $until, steps: $steps, tables: $tables, checks: $checks}' >"$report"
    chmod 600 "$report"
}

cmd_drill() {
    local result=success message report started

    TARGET=drill
    REPLACE=1
    UNTIL=end
    NO_BINLOG=0
    parse_restore_options "$@"
    if ((NO_BINLOG == 1)); then
        UNTIL=""
    fi

    acquire_lock restore
    started=$(now_ms)
    DRILL_CHECKS=()
    log_event drill started "" "latest backup${UNTIL:+ with all shipped binlogs} into ft-restore-$TARGET"

    if ! restore_steps latest; then
        result=failed
        ((REFUSED == 1)) && result=refused
        message="restore: $STEP_MESSAGE"
    elif ! step counts count_tables; then
        result=failed
        message="counts: $STEP_MESSAGE"
    elif ! step checks run_check_queries; then
        result=failed
        message="checks: $STEP_MESSAGE"
    else
        message="backup $BACKUP_ID restored and verified: $DRILL_TABLES tables, $DRILL_ROWS rows"
    fi

    if ((KEEP == 0)) && [[ -n $RESTORE_PROJECT ]]; then
        step cleanup discard_target || true
    fi

    report=$FT_BACKUP_DRILL_DIR/$RUN_ID.json
    write_drill_report "$report" "$result" "$(($(now_ms) - started))" || true
    finish "$result" "$message; report $report"
}

cmd_discard() {
    TARGET=$1
    RESTORE_PROJECT=ft-restore-$TARGET

    if [[ ! $TARGET =~ ^[a-z0-9][a-z0-9-]{0,19}$ || $RESTORE_PROJECT == "$FT_COMPOSE_PROJECT" ]]; then
        die_usage "invalid target name: $TARGET"
    fi

    acquire_lock restore
    log_event discard started "" "$RESTORE_PROJECT"
    step check check_tools || finish failed "check: $STEP_MESSAGE"
    step discard discard_target || finish failed "discard: $STEP_MESSAGE"
    finish success "$STEP_MESSAGE"
}
