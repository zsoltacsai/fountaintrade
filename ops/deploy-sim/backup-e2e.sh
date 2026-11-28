#!/usr/bin/env bash
# shellcheck disable=SC2016
set -euo pipefail

BACKUP_SIM_HOME=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && { pwd -W 2>/dev/null || pwd; })

# shellcheck source=e2e.sh
source "$BACKUP_SIM_HOME/e2e.sh"

BACKUP_RESULTS=${SIM_RESULTS_DIR:-$SIM_HOME/results}/backup
BACKUP_SUMMARY=$BACKUP_RESULTS/summary.jsonl
TOOLS_IMAGE=fountaintrade-backup-tools:1
FB=/opt/fountaintrade/ops/backup/ft-backup
SYNTHETIC_SALES=${SIM_SYNTHETIC_SALES:-2000000}
WRITERS=${SIM_WRITERS:-4}

export SIM_BACKUP_S3_ACCESS_KEY=${SIM_BACKUP_S3_ACCESS_KEY:-ft-sim-backup}
export SIM_BACKUP_S3_SECRET_KEY=${SIM_BACKUP_S3_SECRET_KEY:-ft-sim-backup-secret-local-only}

readonly BACKUP_RELEASES=(
    "2.0.1 release 0.0.0"
    "2.0.2 expand 2.0.1"
)

backup_usage() {
    cat <<'USAGE'
Usage: ops/deploy-sim/backup-e2e.sh <command>

  all        up, images, prepare, scenarios, sizing, down
  up         start the simulated VPS, the registry, the application S3 and the external backup S3
  images     build the release images (2.0.1, 2.0.2) and the backup tools image, push them to the registry
  prepare    copy the deployer and the backup tool into the VPS, write the configuration and the age keys
  scenarios  install 2.0.1 and run the backup and restore scenarios (results/backup/summary.jsonl)
  sizing     generate a larger synthetic database and measure backup, drill, dump and reload
  scenario <name>  run one scenario function (e.g. retention, drill) against the prepared VPS
  down       remove the simulation (containers, networks, volumes, images)
USAGE
}

brecord() {
    printf '%s\n' "$1" >>"$BACKUP_SUMMARY"
    printf '    %s\n' "$1"
}

fb() {
    local status=0
    vps "$FB" "$@" >>"$BACKUP_RESULTS/runs.log" 2>&1 || status=$?
    printf '%s' "$status"
}

fb_env() {
    local status=0 assignment=$1
    shift
    vps env "$assignment" "$FB" "$@" >>"$BACKUP_RESULTS/runs.log" 2>&1 || status=$?
    printf '%s' "$status"
}

psql() {
    vps sim-sql "$@"
}

rsql() {
    local target=$1
    shift
    vps env SQL_CONTAINER="ft-restore-$target-mariadb-1" sim-sql "$@"
}

last_backup_result() {
    vps sh -c "grep '\"step\":\"result\"' /var/lib/fountaintrade/backup.log | tail -n 1"
}

backup_steps_of_last_run() {
    vps sh -c "id=\$(grep '\"step\":\"result\"' /var/lib/fountaintrade/backup.log | tail -n 1 | jq -r .deploy_id); grep \"\\\"deploy_id\\\":\\\"\$id\\\"\" /var/lib/fountaintrade/backup.log | jq -sc '[.[] | select(.status != \"started\" and .step != \"result\") | {step, status, duration_ms, message}]'"
}

result_record() {
    local name=$1 code=$2 extra=${3:-}
    brecord "{\"scenario\":\"$name\",\"exit\":$code${extra:+,$extra},\"result\":$(last_backup_result),\"steps\":$(backup_steps_of_last_run)}"
}

latest_backup() {
    vps "$FB" list 2>/dev/null | tail -n 1
}

target_exists() {
    [[ -n $(vps docker ps --all --quiet --filter "label=com.docker.compose.project=ft-restore-$1") ]]
}

posim_invariants() {
    local target=$1
    vps sh -c "grep -v '^#' /etc/fountaintrade/drill-checks.sql" | while IFS= read -r query; do
        rsql "$target" -e "$query" </dev/null
    done | paste -sd, -
}

posim_checksums() {
    "$@" -e 'CHECKSUM TABLE posim.registers, posim.products, posim.sales, posim.sale_items, posim.stock_movements, posim.notes' | awk '{print $2}' | paste -sd, -
}

writers_start() {
    local i
    psql -e 'UPDATE posim.control SET stop = 0'
    for ((i = 1; i <= WRITERS; i++)); do
        vps docker run -d --name "posim-writer-$i" --network fountaintrade_backend --env-file /etc/fountaintrade/app.env \
            mariadb:12.3.3 sh -c 'MYSQL_PWD="$DB_ROOT_PASSWORD" exec mariadb -h mariadb -uroot -e "CALL posim.run()"' >/dev/null
    done
}

writers_stop() {
    local i
    psql -e 'UPDATE posim.control SET stop = 1'
    for ((i = 1; i <= WRITERS; i++)); do
        vps docker wait "posim-writer-$i" >/dev/null
        vps docker rm "posim-writer-$i" >/dev/null
    done
}

sales_count() {
    "$@" -e 'SELECT COUNT(*) FROM posim.sales'
}

sales_between() {
    psql -e "SELECT COUNT(*) FROM posim.sales WHERE created_at >= '$1' AND created_at < '$2'"
}

step_window() {
    vps sh -c "id=\$(grep '\"step\":\"result\"' /var/lib/fountaintrade/backup.log | tail -n 1 | jq -r .deploy_id); grep \"\\\"deploy_id\\\":\\\"\$id\\\"\" /var/lib/fountaintrade/backup.log | jq -r 'select(.step == \"$1\") | .ts' | sed 's/T/ /; s/Z//' | paste -sd'|' -"
}

write_rates() {
    local window started finished before during seconds
    window=$(step_window database)
    started=${window%%|*}
    finished=${window##*|}
    seconds=$(($(vps date -u -d "$finished" +%s) - $(vps date -u -d "$started" +%s)))
    ((seconds > 0)) || seconds=1
    before=$(sales_between "$(vps date -u -d "$started 10 seconds ago" '+%F %T')" "$started")
    during=$(sales_between "$started" "$finished")
    printf '"writes_per_s_before":%s,"writes_per_s_during_database_step":%s,"database_step_s":%s' \
        "$((before / 10))" "$((during / seconds))" "$seconds"
}

cmd_backup_up() {
    say "starting the simulated VPS, the registry, the application S3 and the external backup S3"
    sim up -d --build --wait vps registry s3 backup-s3
    sim run --rm s3-init >/dev/null
    sim run --rm backup-s3-init >/dev/null
}

cmd_backup_images() {
    local release version variant minimum

    say "building the base images (Dockerfile, targets prod and web)"
    docker build -q --target prod -t "$SIM_PROJECT/app:base" "$REPO_ROOT"
    docker build -q --target web -t "$SIM_PROJECT/web:base" "$REPO_ROOT"

    for release in "${BACKUP_RELEASES[@]}"; do
        read -r version variant minimum <<<"$release"
        say "release $version ($variant)"
        docker build -q -f "$SIM_HOME/images/Dockerfile" --target "$variant" \
            --build-arg FT_VERSION="$version" --build-arg FT_MIN_UPGRADE_FROM="$minimum" --build-arg BASE_APP="$SIM_PROJECT/app:base" --build-arg BASE_WEB="$SIM_PROJECT/web:base" \
            -t "$PUSH_REGISTRY/fountaintrade-app:$version" "$SIM_HOME/images"
        docker build -q -f "$SIM_HOME/images/Dockerfile" --target web \
            --build-arg FT_VERSION="$version" --build-arg FT_MIN_UPGRADE_FROM="$minimum" --build-arg BASE_APP="$SIM_PROJECT/app:base" --build-arg BASE_WEB="$SIM_PROJECT/web:base" \
            -t "$PUSH_REGISTRY/fountaintrade-web:$version" "$SIM_HOME/images"
        docker push -q "$PUSH_REGISTRY/fountaintrade-app:$version"
        docker push -q "$PUSH_REGISTRY/fountaintrade-web:$version"
    done

    say "backup tools image (ops/backup/tools/Dockerfile)"
    docker build -q -t "$PUSH_REGISTRY/$TOOLS_IMAGE" "$REPO_ROOT/ops/backup/tools"
    docker push -q "$PUSH_REGISTRY/$TOOLS_IMAGE"
}

cmd_backup_prepare() {
    local public

    cmd_prepare

    say "copying ops/backup and the simulation helpers into the VPS"
    (cd "$REPO_ROOT" && tar -cf - ops/backup) | vps tar -C /opt/fountaintrade -xf -
    (cd "$BACKUP_SIM_HOME/backup" && tar -cf - .) | vps sh -c 'mkdir -p /opt/sim && tar -C /opt/sim -xf -'
    vps cp /opt/sim/drill-checks.sql /etc/fountaintrade/drill-checks.sql

    vps sh -c 'cat >> /etc/fountaintrade/deploy.env' <<CONFIG
FT_BACKUP_COMMAND="/opt/fountaintrade/ops/backup/ft-backup full"
FT_BACKUP_TOOLS_IMAGE=registry:5000/$TOOLS_IMAGE
FT_BACKUP_PULL=1
FT_BACKUP_DRILL_CHECKS=/etc/fountaintrade/drill-checks.sql
FT_BACKUP_ZSTD_THREADS=2
CONFIG

    say "writing /etc/fountaintrade/backup.env (not printed)"
    vps env KEY="$SIM_BACKUP_S3_ACCESS_KEY" SECRET="$SIM_BACKUP_S3_SECRET_KEY" SIM_NET="$SIM_NET" sh -c '
        umask 077
        {
            printf "FT_BACKUP_S3_ENDPOINT=http://$SIM_NET.11:9000\n"
            printf "FT_BACKUP_S3_REGION=us-east-1\n"
            printf "FT_BACKUP_S3_BUCKET=ft-backups\n"
            printf "FT_BACKUP_S3_PREFIX=sim\n"
            printf "FT_BACKUP_S3_PATH_STYLE=true\n"
            printf "FT_BACKUP_S3_ACCESS_KEY_ID=%s\n" "$KEY"
            printf "FT_BACKUP_S3_SECRET_ACCESS_KEY=%s\n" "$SECRET"
        } > /etc/fountaintrade/backup.env
    '

    vps sh -c 'cat > /usr/local/bin/sim-sql && chmod 755 /usr/local/bin/sim-sql' <<'SCRIPT'
#!/bin/sh
exec docker exec -i "${SQL_CONTAINER:-fountaintrade-mariadb-1}" sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb -uroot -N -B "$@"' sh "$@"
SCRIPT
    vps sh -c 'cat > /usr/local/bin/sim-rclone && chmod 755 /usr/local/bin/sim-rclone' <<SCRIPT
#!/bin/sh
exec docker run --rm -i --env-file /etc/fountaintrade/app.env --env-file /etc/fountaintrade/backup.env -v /tmp/sim:/tmp/sim \\
    --entrypoint sh registry:5000/$TOOLS_IMAGE -c '
    export RCLONE_CONFIG_SRC_TYPE=s3 RCLONE_CONFIG_SRC_PROVIDER=Other RCLONE_CONFIG_SRC_ENDPOINT="\$AWS_ENDPOINT" \\
        RCLONE_CONFIG_SRC_ACCESS_KEY_ID="\$AWS_ACCESS_KEY_ID" RCLONE_CONFIG_SRC_SECRET_ACCESS_KEY="\$AWS_SECRET_ACCESS_KEY" \\
        RCLONE_CONFIG_SRC_FORCE_PATH_STYLE=true
    export RCLONE_CONFIG_BAK_TYPE=s3 RCLONE_CONFIG_BAK_PROVIDER=Other RCLONE_CONFIG_BAK_ENDPOINT="\$FT_BACKUP_S3_ENDPOINT" \\
        RCLONE_CONFIG_BAK_ACCESS_KEY_ID="\$FT_BACKUP_S3_ACCESS_KEY_ID" RCLONE_CONFIG_BAK_SECRET_ACCESS_KEY="\$FT_BACKUP_S3_SECRET_ACCESS_KEY" \\
        RCLONE_CONFIG_BAK_FORCE_PATH_STYLE=true RCLONE_CONFIG_BAK_NO_CHECK_BUCKET=true
    exec rclone "\$@"' sh "\$@"
SCRIPT

    say "age keys: an on-host drill key and a simulated offline key (private keys are not printed)"
    vps sh -c "mkdir -p /tmp/sim && docker pull -q registry:5000/$TOOLS_IMAGE >/dev/null"
    vps sh -c 'rm -f /etc/fountaintrade/backup-identity.txt /root/offline-identity.txt /etc/fountaintrade/backup-recipients.txt'
    public=$(vps env FT_BACKUP_TOOLS_IMAGE="registry:5000/$TOOLS_IMAGE" "$FB" keygen /etc/fountaintrade/backup-identity.txt | sed -n 's/^Public key: //p')
    printf '%s\n' "$public" | vps sh -c 'cat > /etc/fountaintrade/backup-recipients.txt'
    public=$(vps env FT_BACKUP_TOOLS_IMAGE="registry:5000/$TOOLS_IMAGE" "$FB" keygen /root/offline-identity.txt | sed -n 's/^Public key: //p')
    printf '%s\n' "$public" | vps sh -c 'cat >> /etc/fountaintrade/backup-recipients.txt'
    vps sh -c 'wc -l < /etc/fountaintrade/backup-recipients.txt'

    say "manifest signing key (Ed25519; the private key is not printed)"
    vps sh -c 'rm -f /etc/fountaintrade/backup-signing.key /etc/fountaintrade/backup-signing.key.pub'
    vps env FT_BACKUP_TOOLS_IMAGE="registry:5000/$TOOLS_IMAGE" "$FB" signing-keygen /etc/fountaintrade/backup-signing.key >/dev/null
    vps sh -c 'stat -c "%a %n" /etc/fountaintrade/backup-signing.key /etc/fountaintrade/backup-signing.key.pub'
}

scenario_reset() {
    say "0. reset the simulated VPS, install 2.0.1, create the POS simulation schema"
    vps sh -c 'docker ps -aq --filter name=posim-writer | xargs -r docker rm -f >/dev/null; for p in $(docker compose ls -aq | grep "^ft-restore-"); do docker compose -p "$p" down -v --remove-orphans >/dev/null 2>&1; done; cd /opt/fountaintrade && docker compose -p fountaintrade --profile blue --profile green -f compose.prod.yaml --env-file /etc/fountaintrade/app.env down --volumes --remove-orphans >/dev/null 2>&1; rm -rf /var/lib/fountaintrade/* /tmp/sim/*; mkdir -p /var/lib/fountaintrade/backups /tmp/sim'
    vps sim-rclone purge bak:ft-backups/sim >/dev/null 2>&1 || true
    : >"$BACKUP_RESULTS/runs.log"

    local code
    code=$(run_deploy ft-deploy install 2.0.1)
    brecord "{\"scenario\":\"install\",\"exit\":$code,\"binlog\":\"$(psql -e 'SELECT @@log_bin, @@binlog_format, @@sync_binlog' | tr '\t' ' ')\"}"
    vps sh -c 'cat /opt/sim/posim.sql' | psql
    vps sh -c 'head -c 262144 /dev/urandom > /tmp/sim/logo.bin'
    vps sim-rclone copyto /tmp/sim/logo.bin src:fountaintrade/tenants/1/logo.bin
}

scenario_consistency() {
    local before after_backup final code restored invariants checksum_prod checksum_replay rates id object_sha original_sha

    say "1. full backup under POS-like write traffic; restore without and with the binlog"
    writers_start
    sleep 10
    before=$(sales_count psql)
    code=$(fb full)
    after_backup=$(sales_count psql)
    rates=$(write_rates)
    result_record backup-under-writes "$code" "\"sales_before\":$before,\"sales_after\":$after_backup,$rates"
    sleep 5
    writers_stop
    final=$(sales_count psql)
    code=$(fb binlog)
    result_record binlog-ship "$code" "\"sales_final\":$final"
    id=$(latest_backup)

    say "7. the uploaded object is lost in production before the restore"
    original_sha=$(vps sha256sum /tmp/sim/logo.bin | cut -d' ' -f1)
    vps sim-rclone deletefile src:fountaintrade/tenants/1/logo.bin

    code=$(fb restore "$id" --target consist)
    restored=$(sales_count rsql consist)
    invariants=$(posim_invariants consist)
    object_sha=$(vps sh -c "docker run --rm --env-file /etc/fountaintrade/backup.env --env-file /etc/fountaintrade/app.env -v /opt/fountaintrade/ops/backup/tools/ft-backup-tools:/usr/local/bin/ft-backup-tools:ro registry:5000/$TOOLS_IMAGE ft-backup-tools objects-sha256 consist tenants/1/logo.bin" 2>/dev/null || true)
    result_record restore-backup-point "$code" "\"backup\":\"$id\",\"sales_restored\":$restored,\"sales_window\":[$before,$after_backup],\"check_results\":\"$invariants\",\"object_sha256_match\":$([[ $object_sha == "$original_sha" ]] && echo true || echo false)"

    code=$(fb restore "$id" --target replay --until end)
    checksum_prod=$(posim_checksums psql)
    checksum_replay=$(posim_checksums rsql replay)
    result_record restore-with-binlog "$code" "\"sales_prod\":$final,\"sales_restored\":$(sales_count rsql replay),\"checksums_equal\":$([[ $checksum_prod == "$checksum_replay" ]] && echo true || echo false),\"prod_production_project_untouched\":\"$(vps docker ps --filter label=com.docker.compose.project=fountaintrade --format '{{.Names}}' | sort | paste -sd, -)\""

    fb discard consist >/dev/null
    fb discard replay >/dev/null
}

scenario_pitr() {
    local point code kept later prod_kept prod_later

    say "2. point-in-time recovery to just before an accidental delete"
    psql -e "INSERT INTO posim.notes (label, created_at) SELECT 'before-accident', NOW(6) FROM posim.seq_1_to_50"
    sleep 2
    point=$(vps date -u '+%F %T')
    sleep 2
    psql -e "DELETE FROM posim.notes WHERE label = 'before-accident'"
    sleep 1
    psql -e "INSERT INTO posim.notes (label, created_at) SELECT 'after-accident', NOW(6) FROM posim.seq_1_to_20"
    code=$(fb binlog)
    prod_kept=$(psql -e "SELECT COUNT(*) FROM posim.notes WHERE label = 'before-accident'")
    prod_later=$(psql -e "SELECT COUNT(*) FROM posim.notes WHERE label = 'after-accident'")

    code=$(fb restore latest --target pitr --until "$point")
    kept=$(rsql pitr -e "SELECT COUNT(*) FROM posim.notes WHERE label = 'before-accident'")
    later=$(rsql pitr -e "SELECT COUNT(*) FROM posim.notes WHERE label = 'after-accident'")
    result_record pitr "$code" "\"until\":\"$point\",\"production\":{\"before_accident\":$prod_kept,\"after_accident\":$prod_later},\"restored\":{\"before_accident\":$kept,\"after_accident\":$later}"
    fb discard pitr >/dev/null
}

scenario_corrupt() {
    local id code size partial

    say "3. corrupted, tampered, replayed and incomplete backups"
    code=$(fb_env FT_BACKUP_PRUNE=0 full)
    id=$(latest_backup)
    vps sh -c "rm -rf /tmp/sim/original /tmp/sim/corrupt && mkdir -p /tmp/sim/original"
    vps sim-rclone copy "bak:ft-backups/sim/full/$id" /tmp/sim/original
    vps cp -R /tmp/sim/original /tmp/sim/corrupt
    size=$(vps stat -c %s /tmp/sim/corrupt/mariadb.mbstream.zst.age)
    vps sh -c "printf 'X' | dd of=/tmp/sim/corrupt/mariadb.mbstream.zst.age bs=1 seek=$((size / 2)) conv=notrunc 2>/dev/null"
    vps sim-rclone copy /tmp/sim/corrupt "bak:ft-backups/sim/full/$id"
    code=$(fb restore "$id" --target corrupt)
    result_record corrupt-checksum "$code" "\"backup\":\"$id\",\"target_created\":$(target_exists corrupt && echo true || echo false)"

    vps sh -c "sum=\$(sha256sum /tmp/sim/corrupt/mariadb.mbstream.zst.age | cut -d' ' -f1); jq --arg sum \"\$sum\" '(.files[] | select(.name == \"mariadb.mbstream.zst.age\") | .sha256) = \$sum' /tmp/sim/corrupt/manifest.json > /tmp/sim/corrupt/m && mv /tmp/sim/corrupt/m /tmp/sim/corrupt/manifest.json"
    vps sim-rclone copy /tmp/sim/corrupt "bak:ft-backups/sim/full/$id"
    code=$(fb restore "$id" --target corrupt)
    result_record corrupt-matching-checksum "$code" "\"target_created\":$(target_exists corrupt && echo true || echo false)"

    vps sh -c "jq '.app_image = \"registry:5000/evil-app:1\"' /tmp/sim/original/manifest.json > /tmp/sim/corrupt/manifest.json && cp /tmp/sim/original/mariadb.mbstream.zst.age /tmp/sim/corrupt/"
    vps sim-rclone copy /tmp/sim/corrupt "bak:ft-backups/sim/full/$id"
    code=$(fb restore "$id" --target corrupt)
    result_record tampered-image "$code" "\"evil_image_used\":$(vps sh -c 'docker ps -a --format "{{.Image}}" | grep -q evil-app && echo true || echo false')"

    vps sim-rclone copy /tmp/sim/original "bak:ft-backups/sim/full/20991231T235959Z"
    code=$(fb restore 20991231T235959Z --target corrupt)
    result_record replayed-under-other-id "$code"
    vps sim-rclone purge bak:ft-backups/sim/full/20991231T235959Z

    vps sim-rclone copy /tmp/sim/original "bak:ft-backups/sim/full/$id"
    partial=20991231T235959Z
    vps sim-rclone copyto /tmp/sim/original/mariadb.mbstream.zst.age "bak:ft-backups/sim/full/$partial/mariadb.mbstream.zst.age"
    vps sim-rclone copyto /tmp/sim/original/mariadb.mbstream.zst.age "bak:ft-backups/sim/full/20200101T000000Z/mariadb.mbstream.zst.age"
    code=$(fb restore latest --target partial)
    result_record incomplete-latest-skipped "$code" "\"listed\":\"$(vps "$FB" list 2>/dev/null | paste -sd, -)\",\"restored_backup\":$(last_backup_result | vps jq .backup_id)"
    fb discard partial >/dev/null || true
    code=$(fb prune)
    result_record incomplete-prune "$code" "\"remaining_dirs\":\"$(vps sim-rclone lsf --dirs-only bak:ft-backups/sim/full | tr -d / | paste -sd, -)\""

    fb discard corrupt >/dev/null || true
    vps sim-rclone purge "bak:ft-backups/sim/full/$partial"
}

scenario_keys() {
    local code

    say "4. a wrong key is refused, the offline key works"
    vps sh -c 'rm -f /tmp/sim/wrong-identity.txt'
    vps env FT_BACKUP_TOOLS_IMAGE="registry:5000/$TOOLS_IMAGE" "$FB" keygen /tmp/sim/wrong-identity.txt >/dev/null
    code=$(fb_env FT_BACKUP_IDENTITY_FILE=/tmp/sim/wrong-identity.txt restore latest --target wrongkey)
    result_record wrong-key "$code" "\"key_in_logs\":$(vps sh -c 'grep -lE "AGE-SECRET-KEY|PRIVATE KEY" /var/lib/fountaintrade/*.log /var/lib/fountaintrade/drills/*.json >/dev/null 2>&1 && echo true || echo false')"
    fb discard wrongkey >/dev/null || true

    code=$(fb_env FT_BACKUP_IDENTITY_FILE=/root/offline-identity.txt restore latest --target offline)
    result_record offline-key "$code"
    fb discard offline >/dev/null || true
}

scenario_unreachable() {
    local code green

    say "5. the external location is unreachable: the backup fails, and with it the deploy"
    docker stop "$(sim ps -q backup-s3)" >/dev/null
    code=$(fb full)
    result_record unreachable-backup "$code"

    code=$(run_deploy ft-deploy deploy 2.0.2)
    green=$(vps docker ps --all --filter name=fountaintrade-app-green --format '{{.Names}}')
    brecord "{\"scenario\":\"unreachable-deploy\",\"exit\":$code,\"active\":\"$(active_release)\",\"green_containers\":\"$green\",\"result\":$(last_result),\"steps\":$(steps_of_last_run)}"

    sim up -d --wait backup-s3
    code=$(run_deploy ft-deploy deploy 2.0.2)
    brecord "{\"scenario\":\"deploy-with-backup\",\"exit\":$code,\"active\":\"$(active_release)\",\"result\":$(last_result),\"steps\":$(steps_of_last_run),\"manifest\":$(vps sim-rclone cat "bak:ft-backups/sim/full/$(latest_backup)/manifest.json" | vps jq -c '{reason, deploy_id, app_version, binlog, objects, files: [.files[] | {name, size}]}')}"
}

expected_retention() {
    local today=$1 i month_end
    printf '%s\n' "$2"
    for ((i = 1; i <= 6; i++)); do
        vps date -u -d "$today $i days ago" +%Y%m%dT023000Z
    done
    for ((i = 1; i <= 3; i++)); do
        vps date -u -d "$today $(vps date -u -d "$today" +%u) days ago $(((i - 1) * 7)) days ago" +%Y%m%dT023000Z
    done
    for ((i = 1; i <= 11; i++)); do
        month_end=$(vps date -u -d "$(vps date -u -d "$today" +%Y-%m-01) $((i - 1)) months ago 1 day ago" +%Y%m%dT023000Z)
        printf '%s\n' "$month_end"
    done
}

scenario_retention() {
    local today latest code expected kept before binlogs_before binlogs_after oldest_binlog

    say "6. retention: 400 days of synthetic daily backups, keep 7 daily, 4 weekly, 12 monthly"
    latest=$(latest_backup)
    today=$(vps date -u +%F)
    vps sim-rclone copyto "bak:ft-backups/sim/full/$latest/manifest.json" /tmp/sim/manifest.json
    vps sh -c "rm -rf /tmp/sim/synthetic && for i in \$(seq 1 400); do id=\$(date -u -d \"$today \$i days ago\" +%Y%m%dT023000Z); mkdir -p /tmp/sim/synthetic/\$id; jq --arg id \"\$id\" '.id = \$id | .files = []' /tmp/sim/manifest.json > /tmp/sim/synthetic/\$id/manifest.json; done"
    vps sh -c "docker run --rm -v /tmp/sim:/tmp/sim -v /etc/fountaintrade/backup-signing.key:/run/ft/signing-key:ro --entrypoint sh registry:5000/$TOOLS_IMAGE -c 'for f in /tmp/sim/synthetic/*/manifest.json; do openssl pkeyutl -sign -rawin -inkey /run/ft/signing-key -in \$f | base64 -w0 > \$f.sig; done'"
    vps sim-rclone copy /tmp/sim/synthetic bak:ft-backups/sim/full
    before=$(vps sim-rclone lsf --dirs-only bak:ft-backups/sim/full | wc -l)
    code=$(fb binlog)
    binlogs_before=$(vps sim-rclone lsf bak:ft-backups/sim/binlog | grep -c '\.zst\.age$' || true)

    code=$(fb prune)
    kept=$(vps "$FB" list | sort | paste -sd, -)
    expected=$(expected_retention "$today" "$latest" | sort -u | paste -sd, -)
    binlogs_after=$(vps sim-rclone lsf bak:ft-backups/sim/binlog | grep -c '\.zst\.age$' || true)
    oldest_binlog=$(vps sim-rclone lsf bak:ft-backups/sim/binlog | grep '\.zst\.age$' | sort | head -n 1)
    result_record retention "$code" "\"before\":$before,\"kept_count\":$(tr ',' '\n' <<<"$kept" | grep -c .),\"kept_matches_expected\":$([[ $kept == "$expected" ]] && echo true || echo false),\"kept\":\"$kept\",\"expected\":\"$expected\",\"binlogs_before\":$binlogs_before,\"binlogs_after\":$binlogs_after,\"oldest_binlog\":\"$oldest_binlog\",\"latest_binlog_start\":$(vps sim-rclone cat "bak:ft-backups/sim/full/$latest/manifest.json" | vps jq .binlog.file)"
}

scenario_drill() {
    local code

    say "8. restore drill of the latest backup"
    code=$(fb drill)
    result_record drill "$code" "\"target_left\":$(target_exists drill && echo true || echo false),\"report\":$(vps sh -c 'cat "$(ls -t /var/lib/fountaintrade/drills/*.json | head -n 1)"' | vps jq -c '{result, duration_ms, restored_until, tables: (.tables | length), rows: ([.tables[].rows] | add), checks: [.checks[].result]}')"
}

cmd_backup_scenarios() {
    mkdir -p "$BACKUP_RESULTS"
    : >"$BACKUP_SUMMARY"

    scenario_reset
    scenario_consistency
    scenario_pitr
    scenario_corrupt
    scenario_keys
    scenario_unreachable
    scenario_retention
    scenario_drill

    vps cat /var/lib/fountaintrade/backup.log >"$BACKUP_RESULTS/backup.log"
    vps cat /var/lib/fountaintrade/deploy.log >"$BACKUP_RESULTS/deploy.log"
    say "summary: $BACKUP_SUMMARY"
}

cmd_backup_sizing() {
    local started generated code size_mb datadir rates dump_s dump_bytes reload_s

    mkdir -p "$BACKUP_RESULTS"
    generated=0
    if [[ $SYNTHETIC_SALES != 0 ]]; then
        say "9. sizing: synthetic database with $SYNTHETIC_SALES sales (x3 items, x3 movements), binlog off for the generation"
        psql -e 'DROP DATABASE IF EXISTS synthetic'
        vps sh -c 'cat /opt/sim/synthetic.sql' | psql
        started=$(date +%s)
        psql -e "SET SESSION sql_log_bin = 0; CALL synthetic.generate($SYNTHETIC_SALES)"
        generated=$(($(date +%s) - started))
    else
        say "9. sizing: the existing synthetic database (SIM_SYNTHETIC_SALES=0)"
    fi
    size_mb=$(psql -e "SELECT ROUND(SUM(data_length + index_length) / 1048576) FROM information_schema.tables WHERE table_schema NOT IN ('mysql', 'information_schema', 'performance_schema', 'sys')")
    datadir=$(vps docker exec fountaintrade-mariadb-1 du -sm /var/lib/mysql | cut -f1)
    brecord "{\"scenario\":\"sizing-generate\",\"seconds\":$generated,\"rows\":$(psql -e "SELECT SUM(table_rows) FROM information_schema.tables WHERE table_schema = 'synthetic'"),\"data_index_mib\":$size_mb,\"datadir_mib\":$datadir}"

    writers_start
    sleep 10
    code=$(fb full)
    rates=$(write_rates)
    writers_stop
    result_record sizing-backup "$code" "$rates,\"manifest\":$(vps sim-rclone cat "bak:ft-backups/sim/full/$(latest_backup)/manifest.json" | vps jq -c '{files: [.files[] | {name, size}]}')"
    code=$(fb binlog)

    code=$(fb drill)
    result_record sizing-drill "$code"

    say "comparison: mariadb-dump --single-transaction and reload into an empty MariaDB"
    started=$(date +%s)
    vps sh -c 'docker exec fountaintrade-mariadb-1 sh -c "MYSQL_PWD=\"\$MARIADB_ROOT_PASSWORD\" mariadb-dump -uroot --single-transaction --quick --routines --triggers --events --all-databases" | docker run --rm -i registry:5000/'"$TOOLS_IMAGE"' zstd -q -3 -T2 > /tmp/sim/dump.sql.zst'
    dump_s=$(($(date +%s) - started))
    dump_bytes=$(vps stat -c %s /tmp/sim/dump.sql.zst)
    vps sh -c 'docker rm -f sim-reload >/dev/null 2>&1; docker run -d --name sim-reload -e MARIADB_ROOT_PASSWORD=reload-only mariadb:12.3.3 >/dev/null; for i in $(seq 1 60); do docker exec sim-reload mariadb -uroot -preload-only -e "select 1" >/dev/null 2>&1 && break; sleep 2; done'
    started=$(date +%s)
    vps sh -c 'docker run --rm -i registry:5000/'"$TOOLS_IMAGE"' zstd -q -d < /tmp/sim/dump.sql.zst | docker exec -i sim-reload mariadb -uroot -preload-only'
    reload_s=$(($(date +%s) - started))
    vps sh -c 'docker rm -f sim-reload >/dev/null; rm -f /tmp/sim/dump.sql.zst'
    brecord "{\"scenario\":\"sizing-dump-comparison\",\"dump_seconds\":$dump_s,\"dump_bytes\":$dump_bytes,\"reload_seconds\":$reload_s}"

    vps cat /var/lib/fountaintrade/backup.log >"$BACKUP_RESULTS/backup.log"
    say "summary: $BACKUP_SUMMARY"
}

cmd_backup_down() {
    local release version variant minimum

    cmd_down
    for release in "${BACKUP_RELEASES[@]}"; do
        read -r version variant minimum <<<"$release"
        docker image rm "$PUSH_REGISTRY/fountaintrade-app:$version" "$PUSH_REGISTRY/fountaintrade-web:$version" >/dev/null 2>&1 || true
    done
    docker image rm "$PUSH_REGISTRY/$TOOLS_IMAGE" >/dev/null 2>&1 || true
}

backup_main() {
    case ${1:-} in
        up) cmd_backup_up ;;
        images) cmd_backup_images ;;
        prepare) cmd_backup_prepare ;;
        scenarios) cmd_backup_scenarios ;;
        sizing) cmd_backup_sizing ;;
        scenario)
            mkdir -p "$BACKUP_RESULTS"
            "scenario_${2:?scenario name}"
            ;;
        down) cmd_backup_down ;;
        all)
            cmd_backup_up
            cmd_backup_images
            cmd_backup_prepare
            cmd_backup_scenarios
            cmd_backup_sizing
            cmd_backup_down
            ;;
        *)
            backup_usage
            exit 2
            ;;
    esac
}

backup_main "$@"
