#!/usr/bin/env bash
set -euo pipefail

usage() {
    cat <<'EOF'
Usage: scripts/ci-shards.sh [--no-deps] [--compat-base REF] [-e NAME[=VALUE]]... STEP COUNT

Runs one CI step (docker/ci/run.sh) as COUNT parallel shards inside one job. Every shard gets
its own copy of the checkout and its own Compose project (COMPOSE_PROJECT_NAME-sN), so it has its
own MariaDB, RustFS, Redis, vendor volume and files; shards share nothing. Each shard sees
FT_CI_SHARD=I/COUNT and runs its part of the step.

  --no-deps          do not start the database services (steps that need none)
  --compat-base REF  extract the previous release REF into every shard (compat step)
  -e NAME[=VALUE]    pass an environment variable to every shard container

Run from the repository root. COMPOSE_PROJECT_NAME must be set. The exit code is non-zero if any
shard fails; every shard's output is printed in its own log group.
EOF
}

no_deps=0
compat_base=""
environment=()

while [ "$#" -gt 0 ]; do
    case "$1" in
        --no-deps)
            no_deps=1
            shift
            ;;
        --compat-base)
            [ "$#" -ge 2 ] || { usage >&2; exit 2; }
            compat_base=$2
            shift 2
            ;;
        -e)
            [ "$#" -ge 2 ] || { usage >&2; exit 2; }
            environment+=(-e "$2")
            shift 2
            ;;
        -h | --help)
            usage
            exit 0
            ;;
        *)
            break
            ;;
    esac
done

if [ "$#" -ne 2 ]; then
    usage >&2
    exit 2
fi

step=$1
count=$2

case "$count" in
    '' | *[!0-9]* | 0)
        echo "ci-shards: the shard count must be a positive integer, got '$count'" >&2
        exit 2
        ;;
esac

base_project=${COMPOSE_PROJECT_NAME:?COMPOSE_PROJECT_NAME must be set}
root=$(pwd)
shard_root=$root/.ci-shards
pids=()
projects=()
heartbeat=""

for ((index = 1; index <= count; index++)); do
    projects+=("$base_project-s$index")
done

cleanup() {
    trap - EXIT INT TERM
    local pid
    for pid in "${pids[@]}" "${heartbeat:-}"; do
        [ -z "$pid" ] || kill "$pid" 2>/dev/null || true
    done
    bash "$root/scripts/ci-down.sh" "${projects[@]}" || true
    rm -rf "$shard_root" 2>/dev/null || true
}
trap cleanup EXIT
trap 'exit 130' INT TERM

rm -rf "$shard_root" 2>/dev/null || true
mkdir -p "$shard_root"

run_args=(--rm -T)
if [ "$no_deps" -eq 1 ]; then
    run_args+=(--no-deps)
fi

for ((index = 1; index <= count; index++)); do
    directory=$shard_root/s$index
    mkdir -p "$directory"
    tar -C "$root" --exclude=./.ci-shards --exclude=./.git -cf - . | tar -C "$directory" -xf -

    shard_environment=("${environment[@]}" -e "FT_CI_SHARD=$index/$count")

    if [ -n "$compat_base" ]; then
        mkdir -p "$directory/storage/ft-compat/base"
        git -C "$root" archive "$compat_base" | tar -C "$directory/storage/ft-compat/base" -xf -
        shard_environment+=(-e FT_COMPAT_BASE_DIR=storage/ft-compat/base -e "FT_COMPAT_BASE_REF=$(git -C "$root" rev-parse --short "$compat_base")")
    fi

    (
        cd "$directory"
        exec docker compose -p "${projects[index - 1]}" run "${run_args[@]}" "${shard_environment[@]}" ci "$step" >"$shard_root/shard-$index.log" 2>&1
    ) &
    pids+=("$!")
done

echo "ci-shards: $step in $count parallel shards ($base_project-s1 .. $base_project-s$count)"

(
    elapsed=0
    sleeper=""
    trap 'kill "$sleeper" 2>/dev/null || true; exit 0' TERM
    while true; do
        sleep 60 &
        sleeper=$!
        wait "$sleeper"
        elapsed=$((elapsed + 60))
        echo "ci-shards: $step still running after ${elapsed}s"
    done
) &
heartbeat=$!

failed=0
for ((index = 1; index <= count; index++)); do
    status=0
    wait "${pids[index - 1]}" || status=$?
    if [ "$index" -eq "$count" ]; then
        kill "$heartbeat" 2>/dev/null || true
    fi
    if [ "$status" -ne 0 ]; then
        failed=1
        echo "::error title=$step shard $index/$count failed::exit code $status"
    fi
    echo "::group::$step shard $index/$count (exit code $status)"
    cat "$shard_root/shard-$index.log"
    echo "::endgroup::"
done

if [ -n "$compat_base" ]; then
    : >"$root/storage/ft-compat-summary.md"
    for ((index = 1; index <= count; index++)); do
        summary=$shard_root/s$index/storage/ft-compat-summary.md
        if [ -f "$summary" ]; then
            sed "s|^|shard $index/$count: |" "$summary" >>"$root/storage/ft-compat-summary.md"
        fi
    done
fi

if [ "$failed" -ne 0 ]; then
    echo "ci-shards: $step failed" >&2
    exit 1
fi

echo "ci-shards: $step passed in all $count shards"
