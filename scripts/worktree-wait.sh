#!/usr/bin/env bash
set -euo pipefail

readonly STATUS_FILE=storage/worktree-setup.status
readonly LOG_FILE=storage/logs/worktree-setup.log
readonly START_GRACE=60
readonly POLL_INTERVAL=2

timeout=600

usage() {
    cat <<'USAGE'
Usage: scripts/worktree-wait.sh [--timeout SECONDS]

Waits until scripts/worktree-setup.sh has finished in this worktree.
Reads storage/worktree-setup.status (running, ok, failed <exit code>).

Exit codes:
  0   the setup finished with ok
  1   the setup failed, timed out (default 600 s), or did not start within 60 s
USAGE
}

while [ "$#" -gt 0 ]; do
    case "$1" in
        --timeout)
            if [ "$#" -lt 2 ] || ! [[ "$2" =~ ^[0-9]+$ ]]; then
                usage >&2
                exit 64
            fi
            timeout=$2
            shift 2
            ;;
        -h | --help) usage; exit 0 ;;
        *) usage >&2; exit 64 ;;
    esac
done

root=$(git rev-parse --show-toplevel)
cd "$root"

show_log_tail() {
    if [ -f "$LOG_FILE" ]; then
        printf '\n--- last lines of %s ---\n' "$LOG_FILE" >&2
        tail -n 40 "$LOG_FILE" >&2
    fi
}

status=''
announced=0
SECONDS=0
while :; do
    status=''
    [ -f "$STATUS_FILE" ] && status=$(tr -d '\r' <"$STATUS_FILE")
    case "$status" in
        ok\ *)
            printf 'worktree-wait: setup %s\n' "$status"
            exit 0
            ;;
        failed\ *)
            printf 'worktree-wait: setup %s\n' "$status" >&2
            show_log_tail
            exit 1
            ;;
        '')
            if [ "$SECONDS" -ge "$START_GRACE" ]; then
                printf 'worktree-wait: no %s after %ss; run scripts/worktree-setup.sh\n' "$STATUS_FILE" "$START_GRACE" >&2
                exit 1
            fi
            ;;
    esac
    if [ "$SECONDS" -ge "$timeout" ]; then
        printf 'worktree-wait: timed out after %ss, status: %s\n' "$timeout" "${status:-<none>}" >&2
        show_log_tail
        exit 1
    fi
    if [ "$announced" -eq 0 ]; then
        printf 'worktree-wait: waiting for the setup (%s)\n' "${status:-not started}"
        announced=1
    fi
    sleep "$POLL_INTERVAL"
done
