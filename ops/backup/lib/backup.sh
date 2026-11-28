# shellcheck shell=bash

WORK=""
BINLOG_FILE=""
BINLOG_POSITION=""
BINLOG_GTID=""
MARIADB_VERSION=""
OBJECT_COUNT=0
OBJECT_BYTES=0

remove_work() {
    if [[ -n $WORK && -d $WORK ]]; then
        rm -rf -- "$WORK"
    fi
}

make_work() {
    WORK=$FT_BACKUP_WORK_DIR/$1
    rm -rf -- "$WORK"
    mkdir -p "$WORK"
    chmod 700 "$FT_BACKUP_WORK_DIR" "$WORK"
    trap remove_work EXIT
}

check_backup_prerequisites() {
    check_tools || return 1

    if [[ ! -s $FT_BACKUP_RECIPIENTS_FILE ]]; then
        STEP_MESSAGE="no age recipients in $FT_BACKUP_RECIPIENTS_FILE"
        return 1
    fi

    if [[ ! -r $FT_BACKUP_SIGNING_KEY_FILE || ! -s $FT_BACKUP_SIGNING_KEY_FILE ]]; then
        STEP_MESSAGE="the manifest signing key is missing or unreadable: $FT_BACKUP_SIGNING_KEY_FILE"
        return 1
    fi
}

sign_manifest() {
    if ! sign_file "$WORK/manifest.json"; then
        STEP_MESSAGE="signing the manifest failed"
        return 1
    fi
    STEP_MESSAGE="manifest.json.sig (Ed25519)"
}

capture_tables() {
    if ! MARIADB_VERSION=$(mariadb_query 'SELECT VERSION()' 2>/dev/null) || [[ -z $MARIADB_VERSION ]]; then
        STEP_MESSAGE="cannot reach the production MariaDB"
        return 1
    fi

    if ! mariadb_query "SELECT table_schema, table_name, COALESCE(table_rows, 0) FROM information_schema.tables WHERE table_type = 'BASE TABLE' AND table_schema NOT IN ('mysql', 'information_schema', 'performance_schema', 'sys') ORDER BY 1, 2" >"$WORK/tables.tsv" 2>/dev/null; then
        STEP_MESSAGE="cannot list the tables"
        return 1
    fi

    STEP_MESSAGE="$(wc -l <"$WORK/tables.tsv") tables, $MARIADB_VERSION"
}

parse_binlog_position() {
    local line
    line=$(grep -oE "binlog position: filename '[^']+', position '[0-9]+'(, GTID of the last change '[^']*')?" "$1" | tail -n 1)

    if [[ $line =~ filename\ \'([^\']+)\',\ position\ \'([0-9]+)\'(,\ GTID\ of\ the\ last\ change\ \'([^\']*)\')? ]]; then
        BINLOG_FILE=${BASH_REMATCH[1]##*/}
        BINLOG_POSITION=${BASH_REMATCH[2]}
        BINLOG_GTID=${BASH_REMATCH[4]}
        return 0
    fi

    return 1
}

backup_database() {
    local archive=$WORK/mariadb.mbstream.zst.age log=$WORK/mariadb-backup.log
    local -a status

    with_recipients
    mariadb_exec sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb-backup --backup --stream=mbstream --target-dir=/tmp/ft-backup --user=root' 2>"$log" |
        tools_pipe encrypt >"$archive" 2>"$WORK/encrypt.log"
    status=("${PIPESTATUS[@]}")
    without_mounts

    if ((status[0] != 0)) || ! grep -q 'completed OK!' "$log"; then
        STEP_MESSAGE="mariadb-backup failed (exit ${status[0]}): $(tail -n 1 "$log")"
        return 1
    fi
    if ((status[1] != 0)) || [[ ! -s $archive ]]; then
        STEP_MESSAGE="compression or encryption failed (exit ${status[1]}): $(tail -n 1 "$WORK/encrypt.log")"
        return 1
    fi
    if ! parse_binlog_position "$log"; then
        STEP_MESSAGE="mariadb-backup reported no binlog position; the binary log must be enabled for point-in-time recovery"
        return 1
    fi

    STEP_MESSAGE="$(file_size "$archive") bytes, binlog $BINLOG_FILE:$BINLOG_POSITION"
}

backup_objects() {
    local archive=$WORK/objects.tar.zst.age log=$WORK/objects.log status line

    mkdir -p "$FT_BACKUP_WORK_DIR/objects-mirror"
    with_recipients
    TOOLS_MOUNTS+=(-v "$FT_BACKUP_WORK_DIR/objects-mirror:/cache/objects")
    tools objects-archive >"$archive" 2>"$log"
    status=$?
    without_mounts

    line=$(grep -E '^ft-objects: count=[0-9]+ bytes=[0-9]+$' "$log" | tail -n 1)

    if ((status != 0)) || [[ -z $line ]]; then
        STEP_MESSAGE="object storage snapshot failed (exit $status): $(tail -n 1 "$log")"
        return 1
    fi

    OBJECT_COUNT=$(sed -E 's/.*count=([0-9]+).*/\1/' <<<"$line")
    OBJECT_BYTES=$(sed -E 's/.*bytes=([0-9]+).*/\1/' <<<"$line")
    STEP_MESSAGE="$OBJECT_COUNT objects, $OBJECT_BYTES bytes, archive $(file_size "$archive") bytes"
}

write_manifest() {
    local active files tables

    active=$(state_value ACTIVE_COLOR)
    files=$(
        for file in "$WORK"/*.age; do
            jq -n --arg name "${file##*/}" --argjson size "$(file_size "$file")" --arg sha256 "$(file_sha256 "$file")" \
                '{name: $name, size: $size, sha256: $sha256}'
        done | jq -s .
    ) || return 1
    tables=$(jq -R -s 'split("\n") | map(select(length > 0) | split("\t") | {schema: .[0], table: .[1], rows_estimate: (.[2] | tonumber)})' "$WORK/tables.tsv") || return 1

    jq -n \
        --arg id "$BACKUP_ID" \
        --arg created_at "$BACKUP_STARTED_AT" \
        --arg completed_at "$(timestamp)" \
        --arg reason "$BACKUP_REASON" \
        --arg deploy_id "${FT_DEPLOY_ID:-}" \
        --arg app_version "${FT_FROM_VERSION:-${active:+$(state_value "${active^^}_VERSION")}}" \
        --arg app_image "${active:+$(state_value "${active^^}_APP_IMAGE")}" \
        --arg web_image "${active:+$(state_value "${active^^}_WEB_IMAGE")}" \
        --arg mariadb_version "$MARIADB_VERSION" \
        --arg binlog_file "$BINLOG_FILE" \
        --argjson binlog_position "$BINLOG_POSITION" \
        --arg binlog_gtid "$BINLOG_GTID" \
        --argjson object_count "$OBJECT_COUNT" \
        --argjson object_bytes "$OBJECT_BYTES" \
        --argjson files "$files" \
        --argjson tables "$tables" \
        '{
            format: 1,
            id: $id,
            created_at: $created_at,
            completed_at: $completed_at,
            reason: $reason,
            deploy_id: $deploy_id,
            app_version: $app_version,
            app_image: $app_image,
            web_image: $web_image,
            method: "mariadb-backup",
            mariadb_version: $mariadb_version,
            binlog: {file: $binlog_file, position: $binlog_position, gtid: $binlog_gtid},
            compression: "zstd",
            encryption: "age",
            objects: {count: $object_count, bytes: $object_bytes},
            files: $files,
            tables: $tables
        }' >"$WORK/manifest.json" || return 1

    rm -f "$WORK"/*.log "$WORK/tables.tsv"
    STEP_MESSAGE="$(jq -r '[.files[].size] | add' "$WORK/manifest.json") bytes in $(jq '.files | length' "$WORK/manifest.json") files"
}

upload_backup() {
    local log=$FT_BACKUP_WORK_DIR/upload-$BACKUP_ID.log

    TOOLS_MOUNTS=(-v "$WORK:/work:ro")
    if ! tools put /work "full/$BACKUP_ID" >"$log" 2>&1; then
        without_mounts
        STEP_MESSAGE="upload to the external location failed: $(grep -v '^[[:space:]]*$' "$log" | tail -n 1)"
        rm -f "$log"
        return 1
    fi
    without_mounts
    rm -f "$log"
    STEP_MESSAGE="full/$BACKUP_ID"
}

COMPLETE_IDS=()
INCOMPLETE_IDS=()

remote_backup_listing() {
    local directories files path id
    local -A markers=()

    COMPLETE_IDS=()
    INCOMPLETE_IDS=()

    directories=$(tools ls full/ --dirs-only 2>/dev/null) || return 1
    files=$(tools ls full/ --recursive --files-only --include manifest.json --include manifest.json.sig 2>/dev/null) || return 1

    while IFS= read -r path; do
        [[ $path == */* ]] || continue
        markers[${path%%/*}]+=" ${path#*/}"
    done <<<"$files"

    while IFS= read -r id; do
        backup_id_valid "$id" || continue
        if [[ " ${markers[$id]:-} " == *" manifest.json "* && " ${markers[$id]:-} " == *" manifest.json.sig "* ]]; then
            COMPLETE_IDS+=("$id")
        else
            INCOMPLETE_IDS+=("$id")
        fi
    done < <(tr -d '/' <<<"$directories" | sort)
}

remote_backup_ids() {
    remote_backup_listing || return 1
    if ((${#COMPLETE_IDS[@]} > 0)); then
        printf '%s\n' "${COMPLETE_IDS[@]}"
    fi
}

backup_id_epoch() {
    date -u -d "${1:0:4}-${1:4:2}-${1:6:2} ${1:9:2}:${1:11:2}:${1:13:2}" +%s
}

stale_incomplete_ids() {
    local id now limit
    now=$(printf '%(%s)T' -1)
    limit=$((FT_BACKUP_INCOMPLETE_HOURS * 3600))

    for id in "${INCOMPLETE_IDS[@]}"; do
        if ((now - $(backup_id_epoch "$id") > limit)); then
            printf '%s\n' "$id"
        fi
    done
}

prune_backups() {
    local keep_list oldest oldest_binlog binlogs binlog_note=""
    local -a ids delete_ids=() delete_binlogs=() stale=()
    local -A keep=()
    local id

    if ! remote_backup_listing; then
        STEP_MESSAGE="cannot list the backups at the external location"
        return 1
    fi
    ids=("${COMPLETE_IDS[@]}")
    mapfile -t stale < <(stale_incomplete_ids)

    if ((${#ids[@]} == 0)); then
        STEP_MESSAGE="no complete backup at the external location; nothing deleted"
        return 1
    fi

    keep_list=$(printf '%s\n' "${ids[@]}" | retention_keep "$FT_BACKUP_KEEP_DAILY" "$FT_BACKUP_KEEP_WEEKLY" "$FT_BACKUP_KEEP_MONTHLY")
    while IFS= read -r id; do
        [[ -n $id ]] && keep[$id]=1
    done <<<"$keep_list"

    if ((${#keep[@]} == 0)); then
        STEP_MESSAGE="the retention rule would keep nothing; refusing to delete"
        return 1
    fi

    for id in "${ids[@]}"; do
        if [[ ! -v keep[$id] ]]; then
            delete_ids+=("full/$id")
        fi
    done
    for id in "${stale[@]}"; do
        [[ -n $id ]] && delete_ids+=("full/$id")
    done

    if ((${#delete_ids[@]} > 0)) && ! tools purge "${delete_ids[@]}" >/dev/null 2>&1; then
        STEP_MESSAGE="deleting expired backups failed"
        return 1
    fi

    oldest=$(sort <<<"$keep_list" | head -n 1)
    oldest_binlog=$(tools cat "full/$oldest/manifest.json" 2>/dev/null | jq -r '.binlog.file // empty' 2>/dev/null)

    if [[ -z $oldest_binlog ]] || ! binlog_sequence "$oldest_binlog" >/dev/null; then
        binlog_note=", binlog files kept (the manifest of $oldest is unreadable)"
    elif binlogs=$(tools ls binlog/ 2>/dev/null); then
        mapfile -t delete_binlogs < <(binlogs_to_delete "$oldest_binlog" <<<"$binlogs" | sed 's|^|binlog/|')
        if ((${#delete_binlogs[@]} > 0)) && ! tools deletefile "${delete_binlogs[@]}" >/dev/null 2>&1; then
            STEP_MESSAGE="deleting expired binlog files failed"
            return 1
        fi
    else
        binlog_note=", binlog files kept (cannot list them)"
    fi

    STEP_MESSAGE="kept ${#keep[@]} backups (oldest $oldest), deleted $((${#delete_ids[@]} - ${#stale[@]})) backups, ${#stale[@]} incomplete and ${#delete_binlogs[@]} binlog files$binlog_note"
}

cmd_full() {
    acquire_lock backup
    BACKUP_ID=$(new_backup_id)
    BACKUP_STARTED_AT=$(timestamp)
    make_work "full-$BACKUP_ID"
    BACKUP_REASON=${FT_BACKUP_REASON:-${FT_DEPLOY_ID:+deploy}}
    BACKUP_REASON=${BACKUP_REASON:-manual}
    log_event full started "" "$BACKUP_REASON"

    step check check_backup_prerequisites || finish failed "check: $STEP_MESSAGE"
    step tables capture_tables || finish failed "tables: $STEP_MESSAGE"
    step database backup_database || finish failed "database: $STEP_MESSAGE"
    if [[ $FT_BACKUP_OBJECTS == 1 ]]; then
        step objects backup_objects || finish failed "objects: $STEP_MESSAGE"
    fi
    step manifest write_manifest || finish failed "manifest: $STEP_MESSAGE"
    step sign sign_manifest || finish failed "sign: $STEP_MESSAGE"
    step upload upload_backup || finish failed "upload: $STEP_MESSAGE"

    local summary
    summary="backup $BACKUP_ID uploaded ($(jq -r '[.files[].size] | add' "$WORK/manifest.json") bytes, binlog $BINLOG_FILE:$BINLOG_POSITION)"

    if [[ $FT_BACKUP_PRUNE == 1 ]]; then
        step prune prune_backups || summary+="; pruning failed: $STEP_MESSAGE"
    fi

    finish success "$summary"
}

flush_binlogs() {
    local basename

    if ! basename=$(mariadb_query 'SELECT @@log_bin_basename' 2>/dev/null) || [[ -z $basename || $basename == NULL ]]; then
        STEP_MESSAGE="the binary log is not enabled"
        return 1
    fi
    BINLOG_DIR=$(dirname -- "$basename")

    if ! mariadb_query 'FLUSH BINARY LOGS' >/dev/null 2>&1; then
        STEP_MESSAGE="FLUSH BINARY LOGS failed"
        return 1
    fi

    mapfile -t SERVER_BINLOGS < <(mariadb_query 'SHOW BINARY LOGS' 2>/dev/null | cut -f1)

    if ((${#SERVER_BINLOGS[@]} == 0)); then
        STEP_MESSAGE="SHOW BINARY LOGS returned nothing"
        return 1
    fi

    CLOSED_BINLOGS=("${SERVER_BINLOGS[@]:0:${#SERVER_BINLOGS[@]}-1}")
    STEP_MESSAGE="${#CLOSED_BINLOGS[@]} closed, current ${SERVER_BINLOGS[-1]}"
}

ship_binlogs() {
    local listing name archive
    local -A remote=()
    local -a pending=()

    if ! listing=$(tools ls binlog/ 2>/dev/null); then
        STEP_MESSAGE="cannot list the binlog files at the external location"
        return 1
    fi
    while IFS= read -r name; do
        [[ -n $name ]] && remote[$name]=1
    done <<<"$listing"

    for name in "${CLOSED_BINLOGS[@]}"; do
        if [[ ! -v remote[$name.zst.age] || ! -v remote[$name.zst.age.sha256] || ! -v remote[$name.zst.age.sha256.sig] ]]; then
            pending+=("$name")
        fi
    done

    if ((${#pending[@]} == 0)); then
        STEP_MESSAGE="nothing new to ship"
        return 0
    fi

    with_recipients
    for name in "${pending[@]}"; do
        archive=$WORK/$name.zst.age
        if ! mariadb_exec cat "$BINLOG_DIR/$name" | tools_pipe encrypt >"$archive" 2>/dev/null; then
            without_mounts
            STEP_MESSAGE="cannot copy or encrypt $name"
            return 1
        fi
        printf '%s  %s\n' "$(file_sha256 "$archive")" "${archive##*/}" >"$archive.sha256"
    done
    without_mounts

    for name in "${pending[@]}"; do
        if ! sign_file "$WORK/$name.zst.age.sha256"; then
            STEP_MESSAGE="cannot sign the checksum of $name"
            return 1
        fi
    done

    TOOLS_MOUNTS=(-v "$WORK:/work:ro")
    if ! tools put /work binlog >/dev/null 2>&1; then
        without_mounts
        STEP_MESSAGE="upload to the external location failed"
        return 1
    fi
    without_mounts

    STEP_MESSAGE="${#pending[@]} file(s): ${pending[0]}..${pending[-1]}"
}

cmd_binlog() {
    acquire_lock backup
    make_work "binlog-$RUN_ID"
    log_event binlog started

    step check check_backup_prerequisites || finish failed "check: $STEP_MESSAGE"
    step flush flush_binlogs || finish failed "flush: $STEP_MESSAGE"
    step ship ship_binlogs || finish failed "ship: $STEP_MESSAGE"
    finish success "binlog: $STEP_MESSAGE"
}

cmd_prune() {
    acquire_lock backup
    log_event prune started
    step check check_tools || finish failed "check: $STEP_MESSAGE"
    step prune prune_backups || finish failed "prune: $STEP_MESSAGE"
    finish success "$STEP_MESSAGE"
}

cmd_list() {
    local id

    check_tools || {
        printf 'ft-backup: %s\n' "$STEP_MESSAGE" >&2
        exit "$EXIT_FAILED"
    }

    if ! remote_backup_listing; then
        printf 'ft-backup: cannot list the backups at the external location\n' >&2
        exit "$EXIT_FAILED"
    fi

    for id in "${COMPLETE_IDS[@]}"; do
        printf '%s\n' "$id"
    done
    for id in "${INCOMPLETE_IDS[@]}"; do
        printf '%s incomplete\n' "$id" >&2
    done
}
