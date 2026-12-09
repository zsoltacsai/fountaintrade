#!/usr/bin/env bash
set -euo pipefail

export MSYS_NO_PATHCONV=1

cd "$(dirname "$0")"

PROJECT=ft-loadtest
MEASURED=(ft-loadtest-app-1 ft-loadtest-web-1 ft-loadtest-mariadb-1)

usage() {
    cat <<'USAGE'
Usage: loadtest/run.sh <command> [args]

  build                      build the prod base image and the load-test image
  generate [generator args]  start MariaDB with tiers/generate.env and fill the loadtest database
  size                       row counts and table sizes
  measure <tier> [scenario…] restart with tiers/<tier>.env, check the limits, run k6 (default: warmup baseline peak stress)
  k6 <tier> <scenario>       run one k6 scenario against the running stack
                             scenarios: warmup baseline peak stress (pos.js); feeds sync combined fairness (mixed.js)
  full <tier>                warmup baseline peak stress feeds sync combined fairness in one go
  down                       stop the stack and delete its volumes
USAGE
}

compose() {
    docker compose --env-file "tiers/${TIER}.env" "$@"
}

wait_for_http() {
    for _ in $(seq 1 60); do
        if compose exec -T web wget -q -O /dev/null http://127.0.0.1/up 2>/dev/null; then
            return 0
        fi
        sleep 2
    done
    echo "web did not become ready" >&2
    return 1
}

check_limits() {
    local out="$1"
    {
        echo "# docker inspect (HostConfig)"
        for container in "${MEASURED[@]}"; do
            docker inspect --format '{{.Name}} cpuset={{.HostConfig.CpusetCpus}} memory={{.HostConfig.Memory}} memory_swap={{.HostConfig.MemorySwap}} nano_cpus={{.HostConfig.NanoCpus}}' "$container"
        done
        echo
        echo "# inside the containers (cgroup v2)"
        for service in app web mariadb; do
            printf '%s: nproc=%s cpus=%s memory.max=%s\n' "$service" \
                "$(compose exec -T "$service" nproc | tr -d '\r')" \
                "$(compose exec -T "$service" cat /sys/fs/cgroup/cpuset.cpus.effective | tr -d '\r')" \
                "$(compose exec -T "$service" cat /sys/fs/cgroup/memory.max | tr -d '\r')"
        done
        echo
        echo "# mariadb"
        compose exec -T mariadb sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" -N -e "SELECT @@innodb_buffer_pool_size, @@innodb_flush_log_at_trx_commit, @@max_connections"'
        echo
        echo "# docker stats (idle)"
        docker stats --no-stream --format '{{.Name}} cpu={{.CPUPerc}} mem={{.MemUsage}}' "${MEASURED[@]}"
    } > "$out"
    cat "$out"
}

db_status() {
    compose exec -T mariadb sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" -N -e "SHOW GLOBAL STATUS WHERE Variable_name IN (\"Innodb_buffer_pool_read_requests\",\"Innodb_buffer_pool_reads\",\"Innodb_row_lock_waits\",\"Innodb_row_lock_time\",\"Innodb_deadlocks\",\"Threads_connected\",\"Max_used_connections\",\"Questions\")"'
}

sample_stats() {
    local out="$1" flag="$2"
    : > "$out"
    while [ -f "$flag" ]; do
        local now
        now="$(date +%s)"
        docker stats --no-stream --format '{{.Name}};{{.CPUPerc}};{{.MemUsage}}' "${MEASURED[@]}" ft-loadtest-k6 2>/dev/null \
            | sed "s/^/${now};/" >> "$out" || true
    done
}

summarize_stats() {
    awk -F';' '
        function bytes(v,   n, u) {
            n = v + 0; u = v; gsub(/[0-9.]/, "", u)
            if (u == "KiB") return n * 1024
            if (u == "MiB") return n * 1048576
            if (u == "GiB") return n * 1073741824
            return n
        }
        {
            cpu = $3; sub(/%/, "", cpu); cpu += 0
            split($4, mem, " / "); used = bytes(mem[1])
            sum[$2] += cpu; n[$2]++
            if (cpu > maxcpu[$2]) maxcpu[$2] = cpu
            if (used > maxmem[$2]) maxmem[$2] = used
            limit[$2] = mem[2]
            if ($2 != "ft-loadtest-k6") { group[$1] += cpu }
        }
        END {
            printf "container\tsamples\tcpu_avg_%%\tcpu_max_%%\tmem_max_MiB\tmem_limit\n"
            for (c in n) printf "%s\t%d\t%.0f\t%.0f\t%.0f\t%s\n", c, n[c], sum[c] / n[c], maxcpu[c], maxmem[c] / 1048576, limit[c]
            gs = 0; gm = 0; gn = 0
            for (t in group) { gs += group[t]; gn++; if (group[t] > gm) gm = group[t] }
            if (gn > 0) printf "app+web+mariadb\t%d\t%.0f\t%.0f\t\t\n", gn, gs / gn, gm
        }' "$1"
}

K6_PASSTHROUGH=(POS_RATE FEEDS_PER_MINUTE SYNC_RATE SYNC_BATCH SYNC_LATENCY_MS DURATION BASELINE_DURATION NOISY_DURATION NOISY_CONCURRENCY NOISY_TENANT VICTIM_RATE LIMIT_POS_P95_MS LIMIT_POS_FAILED LIMIT_FEED_P95_MS LIMIT_SYNC_P95_MS LIMIT_FAILED LIMIT_VICTIM_RATIO)

k6_script() {
    case "$1" in
        feeds | sync | combined | fairness) echo mixed.js ;;
        *) echo pos.js ;;
    esac
}

validate_scenarios() {
    local scenario
    for scenario in "$@"; do
        case "$scenario" in
            warmup | baseline | peak | stress | feeds | sync | combined | fairness) ;;
            *)
                echo "unknown scenario: ${scenario} (known: warmup baseline peak stress feeds sync combined fairness)" >&2
                exit 64
                ;;
        esac
    done
}

k6_extra_env() {
    local name
    for name in "${K6_PASSTHROUGH[@]}"; do
        if [ -n "${!name:-}" ]; then
            printf -- '-e\n%s=%s\n' "$name" "${!name}"
        fi
    done
}

run_k6() {
    local scenario="$1" dir="results/${TIER}"
    local script
    local -a extra=()
    script="$(k6_script "$scenario")"
    while IFS= read -r line; do
        extra+=("$line")
    done < <(k6_extra_env)
    mkdir -p "$dir"
    chmod 0777 "$dir"
    local flag="${dir}/.sampling"
    db_status > "${dir}/${scenario}.db-before.txt"
    touch "$flag"
    sample_stats "${dir}/${scenario}.stats.csv" "$flag" &
    local sampler=$!
    local status=0
    compose --profile k6 run --rm -T --name ft-loadtest-k6 \
        -e SCENARIO="$scenario" -e OUT="${TIER}/${scenario}" -e TENANTS="${LT_TENANTS:-500}" \
        -e STRESS_FACTORS="${LT_STRESS_FACTORS:-0.25,0.5,0.75,1,1.25,1.5,2,2.5,3}" \
        ${extra[@]+"${extra[@]}"} \
        k6 run --quiet "/scripts/${script}" || status=$?
    rm -f "$flag"
    wait "$sampler" || true
    db_status > "${dir}/${scenario}.db-after.txt"
    summarize_stats "${dir}/${scenario}.stats.csv" | tee "${dir}/${scenario}.stats.txt"
    for container in "${MEASURED[@]}"; do
        printf '%s oom_killed=%s restarts=%s\n' "$container" \
            "$(docker inspect --format '{{.State.OOMKilled}}' "$container")" \
            "$(docker inspect --format '{{.RestartCount}}' "$container")"
    done | tee -a "${dir}/${scenario}.stats.txt"
    echo "k6 exit status: ${status}" | tee -a "${dir}/${scenario}.stats.txt"
}

command="${1:-}"
shift || true

case "$command" in
    build)
        TIER=generate
        docker build --target prod -t fountaintrade-app:loadtest-base ..
        compose build app
        ;;
    generate)
        TIER=generate
        compose up -d --wait mariadb
        start=$(date +%s)
        compose run --rm -T app php artisan loadtest:generate --no-interaction "$@"
        echo "generate wall time: $(( $(date +%s) - start )) s"
        compose run --rm -T app php artisan loadtest:size --no-interaction
        compose exec -T mariadb du -sh /var/lib/mysql
        ;;
    size)
        TIER=generate
        compose run --rm -T app php artisan loadtest:size --no-interaction
        compose exec -T mariadb du -sh /var/lib/mysql
        ;;
    measure)
        TIER="${1:?tier}"
        shift
        scenarios=("$@")
        if [ "${#scenarios[@]}" -eq 0 ]; then
            scenarios=(warmup baseline peak stress)
        fi
        validate_scenarios "${scenarios[@]}"
        [ -f "tiers/${TIER}.env" ] || { echo "unknown tier: ${TIER}" >&2; exit 64; }
        compose up -d --wait --force-recreate mariadb
        compose up -d --force-recreate app web
        wait_for_http
        mkdir -p "results/${TIER}"
        chmod 0777 "results/${TIER}"
        check_limits "results/${TIER}/limits.txt"
        for scenario in "${scenarios[@]}"; do
            run_k6 "$scenario"
        done
        ;;
    full)
        "$0" measure "${1:?tier}" warmup baseline peak stress feeds sync combined fairness
        ;;
    k6)
        TIER="${1:?tier}"
        validate_scenarios "${2:?scenario}"
        run_k6 "$2"
        ;;
    down)
        TIER=generate
        compose --profile k6 down --volumes --remove-orphans
        ;;
    *)
        usage
        exit 64
        ;;
esac
