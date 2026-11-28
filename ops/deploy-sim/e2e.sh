#!/usr/bin/env bash
# shellcheck disable=SC2016
set -euo pipefail

export MSYS_NO_PATHCONV=1

SIM_HOME=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && { pwd -W 2>/dev/null || pwd; })
REPO_ROOT=$(cd -- "$SIM_HOME/../.." && { pwd -W 2>/dev/null || pwd; })
SIM_REGISTRY_PORT=${SIM_REGISTRY_PORT:-5055}
SIM_PROJECT=${SIM_PROJECT:-ft-deploy-sim}
SIM_NET=${SIM_NET:-10.250.77}
PUSH_REGISTRY=127.0.0.1:$SIM_REGISTRY_PORT
RATE=${SIM_RATE:-20}
RESULTS_DIR=${SIM_RESULTS_DIR:-$SIM_HOME/results}
SUMMARY=$RESULTS_DIR/summary.jsonl

export SIM_REGISTRY_PORT SIM_PROJECT SIM_NET
export SIM_S3_ACCESS_KEY=${SIM_S3_ACCESS_KEY:-ft-sim-access}
export SIM_S3_SECRET_KEY=${SIM_S3_SECRET_KEY:-ft-sim-secret-local-only}

readonly RELEASES=(
    "2.0.1 release 0.0.0 -"
    "2.0.2 expand 2.0.1 -"
    "2.0.3 broken-redis 2.0.2 -"
    "2.0.4 expand 2.0.2 -"
    "2.0.5 contract 2.0.2 -"
    "2.1.0 expand 2.0.9 -"
    "2.2.0 rename-v1 2.0.2 \"2.2.0\""
    "2.2.1 rename-v2 2.2.0 \"2.2.0\",\"2.2.1\""
    "2.2.2 rename-v3 2.2.1 \"2.2.0\",\"2.2.1\",\"2.2.2\""
    "2.2.3 rename-v4 2.2.2 \"2.2.0\",\"2.2.1\",\"2.2.2\",\"2.2.3\""
    "2.2.4 rename-later 2.2.3 \"2.2.0\",\"2.2.1\",\"2.2.2\",\"2.2.3\",\"2.2.4\""
    "2.2.5 rename-unmarked 2.2.4 \"2.2.0\",\"2.2.1\",\"2.2.2\",\"2.2.3\",\"2.2.4\",\"2.2.5\""
    "2.2.6 rename-later 2.2.5 \"2.2.0\",\"2.2.1\",\"2.2.2\",\"2.2.3\",\"2.2.4\",\"2.2.5\",\"2.2.6\""
)

readonly RENAME_PATHS=/,/login,/sim/items,/sim/items
TRAFFIC_PATHS=/,/login

usage() {
    cat <<'USAGE'
Usage: ops/deploy-sim/e2e.sh <command>

  all        up, images, prepare, scenarios, down
  up         start the simulated VPS (dind), the registry and the S3 service
  images     build the release images on the host and push them to the registry
  prepare    copy the deployer and compose.prod.yaml into the VPS, write the configuration
  scenarios  run every scenario and write results/summary.jsonl
  down       remove the simulation (containers, networks, volumes, images)
USAGE
}

sim() {
    docker compose --project-directory "$SIM_HOME" -f "$SIM_HOME/compose.yaml" "$@"
}

vps() {
    sim exec -T vps "$@"
}

ftd() {
    vps ft-deploy "$@"
}

say() {
    printf '\n==> %s\n' "$*"
}

record() {
    printf '%s\n' "$1" >>"$SUMMARY"
    printf '    %s\n' "$1"
}

cmd_up() {
    say "starting the simulated VPS, the registry and S3"
    sim up -d --build --wait vps registry s3
    sim run --rm s3-init >/dev/null
}

cmd_images() {
    local release version variant minimum releases

    say "building the base images (Dockerfile, targets prod and web)"
    docker build --target prod -t "$SIM_PROJECT/app:base" "$REPO_ROOT"
    docker build --target web -t "$SIM_PROJECT/web:base" "$REPO_ROOT"

    for release in "${RELEASES[@]}"; do
        read -r version variant minimum releases <<<"$release"
        say "release $version ($variant, min-upgrade-from $minimum)"
        docker build -q -f "$SIM_HOME/images/Dockerfile" --target "$variant" \
            --build-arg FT_VERSION="$version" --build-arg FT_MIN_UPGRADE_FROM="$minimum" \
            --build-arg BASE_APP="$SIM_PROJECT/app:base" --build-arg BASE_WEB="$SIM_PROJECT/web:base" \
            --build-arg FT_RELEASES="${releases#-}" \
            -t "$PUSH_REGISTRY/fountaintrade-app:$version" "$SIM_HOME/images"
        docker build -q -f "$SIM_HOME/images/Dockerfile" --target web \
            --build-arg FT_VERSION="$version" --build-arg FT_MIN_UPGRADE_FROM="$minimum" --build-arg BASE_APP="$SIM_PROJECT/app:base" --build-arg BASE_WEB="$SIM_PROJECT/web:base" \
            -t "$PUSH_REGISTRY/fountaintrade-web:$version" "$SIM_HOME/images"
        docker push -q "$PUSH_REGISTRY/fountaintrade-app:$version"
        docker push -q "$PUSH_REGISTRY/fountaintrade-web:$version"
    done
}

cmd_prepare() {
    say "copying compose.prod.yaml and ops/deploy into /opt/fountaintrade"
    (cd "$REPO_ROOT" && tar -cf - compose.prod.yaml ops/deploy) | vps tar -C /opt/fountaintrade -xf -

    vps sh -c 'cat > /etc/fountaintrade/deploy.env' <<'CONFIG'
FT_PROJECT_DIR=/opt/fountaintrade
FT_COMPOSE_PROJECT=fountaintrade
FT_COMPOSE_FILES=compose.prod.yaml
FT_ENV_FILE=/etc/fountaintrade/app.env
FT_STATE_DIR=/var/lib/fountaintrade
FT_APP_REPOSITORY=registry:5000/fountaintrade-app
FT_WEB_REPOSITORY=registry:5000/fountaintrade-web
FT_PULL=1
FT_COSIGN_VERIFY=0
FT_MIN_FREE_MB=1024
FT_READY_ATTEMPTS=10
FT_READY_INTERVAL=2
FT_OBSERVE_SECONDS=20
FT_OBSERVE_INTERVAL=1
FT_OBSERVE_MAX_FAILURES=2
FT_BACKUP_COMMAND=/opt/fountaintrade/ops/deploy/hooks/backup-mariadb.sh
CONFIG

    say "writing /etc/fountaintrade/app.env with generated secrets (not printed)"
    vps env S3_KEY="$SIM_S3_ACCESS_KEY" S3_SECRET="$SIM_S3_SECRET_KEY" SIM_NET="$SIM_NET" sh -c '
        set -eu
        secret() { head -c 24 /dev/urandom | od -An -tx1 | tr -d " \n"; }
        umask 077
        {
            printf "APP_KEY=base64:%s\n" "$(head -c 32 /dev/urandom | base64)"
            printf "APP_URL=http://vps:8080\n"
            printf "HTTP_PORT=8080\n"
            printf "DB_PASSWORD=%s\n" "$(secret)"
            printf "DB_ROOT_PASSWORD=%s\n" "$(secret)"
            printf "REDIS_PASSWORD=%s\n" "$(secret)"
            printf "AWS_ACCESS_KEY_ID=%s\n" "$S3_KEY"
            printf "AWS_SECRET_ACCESS_KEY=%s\n" "$S3_SECRET"
            printf "AWS_DEFAULT_REGION=us-east-1\n"
            printf "AWS_BUCKET=fountaintrade\n"
            printf "AWS_ENDPOINT=http://$SIM_NET.10:9000\n"
            printf "AWS_USE_PATH_STYLE_ENDPOINT=true\n"
        } > /etc/fountaintrade/app.env
        mkdir -p /var/lib/fountaintrade/backups
    '
}

traffic_start() {
    local name=$1
    sim run -d --name "$SIM_PROJECT-k6-$name" -e RATE="$RATE" -e PATHS="$TRAFFIC_PATHS" k6 \
        run --quiet --no-usage-report /scripts/traffic.js >/dev/null
    sleep 5
}

traffic_stop() {
    local name=$1
    sleep 5
    docker kill --signal=SIGINT "$SIM_PROJECT-k6-$name" >/dev/null
    docker wait "$SIM_PROJECT-k6-$name" >/dev/null
    docker logs "$SIM_PROJECT-k6-$name" 2>/dev/null | grep -F '{"requests"' | tail -n 1
    docker rm "$SIM_PROJECT-k6-$name" >/dev/null
}

edge_versions_since() {
    vps sh -c "docker logs --since '$1' fountaintrade-edge-1 2>/dev/null | jq -sc 'map(select(.uri != null)) | group_by(.version + \" \" + (.status|tostring)) | map({version: .[0].version, status: .[0].status, requests: length})'"
}

active_release() {
    ftd status | sed -n 's/^active: //p'
}

run_deploy() {
    local status=0
    vps "$@" >>"$RESULTS_DIR/runs.log" 2>&1 || status=$?
    printf '%s' "$status"
}

last_result() {
    vps sh -c "grep '\"step\":\"result\"' /var/lib/fountaintrade/deploy.log | tail -n 1"
}

last_lock_refusal() {
    vps sh -c "grep '\"step\":\"lock\"' /var/lib/fountaintrade/deploy.log | tail -n 1"
}

steps_of_last_run() {
    vps sh -c "id=\$(grep '\"step\":\"result\"' /var/lib/fountaintrade/deploy.log | tail -n 1 | jq -r .deploy_id); grep \"\$id\" /var/lib/fountaintrade/deploy.log | jq -sc '[.[] | select(.status != \"started\") | {step, status, duration_ms, message}]'"
}

scenario_with_traffic() {
    local name=$1 since code traffic
    shift

    since=$(vps date -u +%Y-%m-%dT%H:%M:%SZ)
    traffic_start "$name"
    code=$(run_deploy "$@")
    traffic=$(traffic_stop "$name")

    record "{\"scenario\":\"$name\",\"command\":\"$*\",\"exit\":$code,\"active\":\"$(active_release)\",\"traffic\":$traffic,\"edge\":$(edge_versions_since "$since"),\"result\":$(last_result),\"steps\":$(steps_of_last_run)}"
}

scenario_plain() {
    local name=$1 code
    shift

    code=$(run_deploy "$@")
    record "{\"scenario\":\"$name\",\"command\":\"$*\",\"exit\":$code,\"active\":\"$(active_release)\",\"result\":$(last_result),\"steps\":$(steps_of_last_run)}"
}

inject_crash_after_switch() {
    vps sh -c '
        tail -n 0 -F /var/lib/fountaintrade/deploy.log | while read -r line; do
            case $line in
                *\"step\":\"switch\",\"status\":\"ok\"*)
                    color=$(printf "%s" "$line" | jq -r .color)
                    sleep 3
                    docker stop "fountaintrade-app-$color-1" >/dev/null
                    printf "%s\n" "$(date -u +%H:%M:%S) stopped app-$color" > /tmp/injected
                    pkill -f "tail -n 0 -F /var/lib/fountaintrade/deploy.log"
                    exit 0
                    ;;
            esac
        done
    ' &
    INJECTOR_PID=$!
}

sim_sql() {
    vps docker exec fountaintrade-mariadb-1 sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot -N fountaintrade -e "$1"' sh "$1"
}

sim_items_columns() {
    sim_sql "select group_concat(column_name order by ordinal_position) from information_schema.columns where table_schema='fountaintrade' and table_name='sim_items'"
}

rollback_floor() {
    ftd status | sed -n 's/^rollback floor: //p'
}

active_color() {
    ftd status | sed -n 's/^active: \([a-z]*\) .*/\1/p'
}

record_schema() {
    record "{\"scenario\":\"$1-schema\",\"sim_items_columns\":\"$(sim_items_columns)\",\"rows\":$(sim_sql 'select count(*) from sim_items'),\"rollback_floor\":\"$(rollback_floor)\",\"contract_steps\":$(vps sh -c "id=\$(grep '\"step\":\"result\"' /var/lib/fountaintrade/deploy.log | tail -n 1 | jq -r .deploy_id); grep \"\$id\" /var/lib/fountaintrade/deploy.log | jq -sc '[.[] | select(.step | test(\"contract|rollback_floor\")) | select(.status != \"started\") | {step, status, message}]'")}"
}

backfill_names() {
    local name=$1 started pending attempt

    started=$(date +%s)
    vps docker exec "fountaintrade-app-$(active_color)-1" php artisan sim:backfill --no-interaction >>"$RESULTS_DIR/runs.log" 2>&1
    for ((attempt = 1; attempt <= 60; attempt++)); do
        pending=$(sim_sql 'select count(*) from sim_items where name is null')
        if [[ $pending == 0 ]]; then
            break
        fi
        sleep 1
    done
    record "{\"scenario\":\"$name\",\"pending_after\":$pending,\"seconds\":$(($(date +%s) - started)),\"rows\":$(sim_sql 'select count(*) from sim_items'),\"mismatched\":$(sim_sql 'select count(*) from sim_items where name <> title')}"
}

cmd_rename() {
    vps sh -c 'cat >/usr/local/bin/ft-sim-backup-fails-second && chmod 755 /usr/local/bin/ft-sim-backup-fails-second' <<'HOOK'
#!/bin/sh
calls=/tmp/backup-calls-$FT_DEPLOY_ID
count=$(cat "$calls" 2>/dev/null || echo 0)
echo $((count + 1)) >"$calls"
if [ "$count" -ge 1 ]; then
    echo "simulated backup failure before the contract phase" >&2
    exit 1
fi
exec /opt/fountaintrade/ops/deploy/hooks/backup-mariadb.sh
HOOK

    say "11. rename v1: deploy 2.2.0 (sim_items.title)"
    TRAFFIC_PATHS=/,/login
    scenario_with_traffic rename-v1 ft-deploy deploy 2.2.0
    record_schema rename-v1
    TRAFFIC_PATHS=$RENAME_PATHS

    say "12. rename v2 (expand): new nullable name column, dual write, backfill job"
    scenario_with_traffic rename-v2 ft-deploy deploy 2.2.1
    record_schema rename-v2
    backfill_names rename-v2-backfill

    say "13. rollback one release (2.2.1 -> 2.2.0) and forward again"
    scenario_with_traffic rename-v2-rollback ft-deploy rollback
    scenario_with_traffic rename-v2-again ft-deploy deploy 2.2.1
    backfill_names rename-v2-again-backfill

    say "14. rename v3: writes only name; rollback one release and forward again"
    scenario_with_traffic rename-v3 ft-deploy deploy 2.2.2
    scenario_with_traffic rename-v3-rollback ft-deploy rollback
    scenario_with_traffic rename-v3-again ft-deploy deploy 2.2.2
    record_schema rename-v3

    say "15. rename v4 (contract) with a failing backup before the contract phase (expected: success, warning, title kept)"
    scenario_with_traffic rename-v4-backup-fails env FT_BACKUP_COMMAND=/usr/local/bin/ft-sim-backup-fails-second ft-deploy deploy 2.2.3
    record_schema rename-v4-backup-fails

    say "16. rollback one release (2.2.3 -> 2.2.2), then the contract on the next deploy"
    scenario_with_traffic rename-v4-rollback-before-contract ft-deploy rollback
    scenario_with_traffic rename-v4 ft-deploy deploy 2.2.3
    record_schema rename-v4

    say "17. after the contract: rollback one release works, rollback to 2.2.1 is refused"
    scenario_with_traffic rename-v4-rollback ft-deploy rollback
    scenario_with_traffic rename-v4-again ft-deploy deploy 2.2.3
    scenario_plain rename-rollback-below-floor ft-deploy rollback 2.2.1
    record_schema rename-rollback-below-floor

    say "18. contract with UnusedSince 2.2.3 in 2.2.4 (expected: deferred, note kept)"
    scenario_with_traffic rename-too-early ft-deploy deploy 2.2.4
    record_schema rename-too-early

    say "19. unmarked contract migration in 2.2.5 (expected: refused, nothing dropped)"
    scenario_with_traffic rename-unmarked ft-deploy deploy 2.2.5
    record_schema rename-unmarked

    say "20. 2.2.6 without the unmarked migration (expected: the deferred contract runs)"
    scenario_with_traffic rename-retry ft-deploy deploy 2.2.6
    record_schema rename-retry
    TRAFFIC_PATHS=/,/login
}

cmd_scenarios() {
    local first second

    mkdir -p "$RESULTS_DIR"
    : >"$SUMMARY"

    say "0. reset the simulated VPS to an empty machine"
    vps sh -c 'cd /opt/fountaintrade && docker compose -p fountaintrade --profile blue --profile green -f compose.prod.yaml --env-file /etc/fountaintrade/app.env down --volumes --remove-orphans >/dev/null 2>&1; rm -rf /var/lib/fountaintrade/* /tmp/injected; mkdir -p /var/lib/fountaintrade/backups'
    : >"$RESULTS_DIR/runs.log"

    say "1. install 2.0.1"
    scenario_plain install ft-deploy install 2.0.1

    say "2. deploy 2.0.2 under traffic (expected: success, 0 failed requests)"
    scenario_with_traffic deploy-v2 ft-deploy deploy 2.0.2
    record "{\"scenario\":\"deploy-v2-schema\",\"sim_notes_columns\":\"$(vps sh -c 'docker exec fountaintrade-mariadb-1 sh -c "MYSQL_PWD=\"\$MARIADB_ROOT_PASSWORD\" mariadb -uroot -N -e \"select group_concat(column_name order by ordinal_position) from information_schema.columns where table_schema=\\\"fountaintrade\\\" and table_name=\\\"sim_notes\\\"\""')\"}"

    say "3. deploy 2.0.3 with a broken Redis configuration (expected: ready fails, rollback, traffic stays on 2.0.2)"
    scenario_with_traffic ready-fails ft-deploy deploy 2.0.3

    say "4. deploy 2.0.4, app crashes after the switch (expected: observation fails, rollback to 2.0.2)"
    inject_crash_after_switch
    scenario_with_traffic observe-fails ft-deploy deploy 2.0.4
    wait "$INJECTOR_PID" 2>/dev/null || true
    record "{\"scenario\":\"observe-fails-injection\",\"injected\":\"$(vps cat /tmp/injected 2>/dev/null)\"}"

    say "5. failing backup (expected: refused, nothing started)"
    scenario_plain backup-fails env FT_BACKUP_DIR=/var/lib/fountaintrade/backups-missing ft-deploy deploy 2.0.4
    record "{\"scenario\":\"backup-fails-containers\",\"inactive_running\":\"$(vps docker ps --filter name=fountaintrade-app-blue --format '{{.Names}}')\"}"

    say "6. destructive migration in 2.0.5 (expected: refused, rollback, column kept)"
    scenario_with_traffic destructive ft-deploy deploy 2.0.5
    record "{\"scenario\":\"destructive-schema\",\"sim_notes_columns\":\"$(vps sh -c 'docker exec fountaintrade-mariadb-1 sh -c "MYSQL_PWD=\"\$MARIADB_ROOT_PASSWORD\" mariadb -uroot -N -e \"select group_concat(column_name order by ordinal_position) from information_schema.columns where table_schema=\\\"fountaintrade\\\" and table_name=\\\"sim_notes\\\"\""')\"}"

    say "7. older and intermediate-skipping versions (expected: refused)"
    scenario_plain older ft-deploy deploy 2.0.1
    scenario_plain skips-intermediate ft-deploy deploy 2.1.0

    say "8. second install (expected: refused)"
    scenario_plain second-install ft-deploy install 2.0.4

    say "9. parallel deploys (expected: the lock refuses the second and a rollback)"
    since=$(vps date -u +%Y-%m-%dT%H:%M:%SZ)
    traffic_start parallel
    vps sh -c 'ft-deploy deploy 2.0.4 >/tmp/parallel-first.log 2>&1; echo $? >/tmp/parallel-first.exit' &
    first=$!
    vps sh -c 'while flock -n /var/lib/fountaintrade/deploy.lock true; do sleep 0.2; done'
    second=$(run_deploy ft-deploy deploy 2.0.4)
    record "{\"scenario\":\"parallel-second-deploy\",\"exit\":$second,\"lock\":$(last_lock_refusal)}"
    second=$(run_deploy ft-deploy rollback)
    record "{\"scenario\":\"parallel-rollback\",\"exit\":$second,\"lock\":$(last_lock_refusal)}"
    wait "$first"
    record "{\"scenario\":\"parallel-first-deploy\",\"exit\":$(vps cat /tmp/parallel-first.exit),\"active\":\"$(active_release)\",\"traffic\":$(traffic_stop parallel),\"edge\":$(edge_versions_since "$since"),\"result\":$(last_result)}"

    say "10. manual rollback under traffic (expected: back to 2.0.2)"
    scenario_with_traffic manual-rollback ft-deploy rollback

    cmd_rename

    say "status"
    ftd status | tee "$RESULTS_DIR/status.txt"
    vps sh -c 'ls -l /var/lib/fountaintrade/backups' | tee "$RESULTS_DIR/backups.txt"
    vps cat /var/lib/fountaintrade/deploy.log >"$RESULTS_DIR/deploy.log"

    say "summary: $SUMMARY"
}

cmd_down() {
    local release version variant minimum releases

    say "removing the simulation"
    sim --profile init --profile traffic down --volumes --remove-orphans
    for release in "${RELEASES[@]}"; do
        read -r version variant minimum releases <<<"$release"
        docker image rm "$PUSH_REGISTRY/fountaintrade-app:$version" "$PUSH_REGISTRY/fountaintrade-web:$version" >/dev/null 2>&1 || true
    done
    docker image rm "$SIM_PROJECT/app:base" "$SIM_PROJECT/web:base" "$SIM_PROJECT/vps:29.9.3" >/dev/null 2>&1 || true
}

main() {
    case ${1:-} in
        up) cmd_up ;;
        images) cmd_images ;;
        prepare) cmd_prepare ;;
        scenarios) cmd_scenarios ;;
        down) cmd_down ;;
        all)
            cmd_up
            cmd_images
            cmd_prepare
            cmd_scenarios
            cmd_down
            ;;
        *)
            usage
            exit 2
            ;;
    esac
}

if [[ ${BASH_SOURCE[0]} == "$0" ]]; then
    main "$@"
fi
