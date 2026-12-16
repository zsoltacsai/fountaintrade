#!/usr/bin/env bash
set -euo pipefail

usage() {
    cat <<'EOF2'
Usage: scripts/ci-retry.sh COMMAND [ARGUMENT]...

Runs COMMAND, and runs it again when it fails, up to FT_CI_RETRY_ATTEMPTS times in total (default 3).
The pause before attempt N+1 is FT_CI_RETRY_DELAY seconds (default 10) multiplied by 3 for every
earlier retry (10 s, 30 s, ...). The exit code is the one of the last attempt, so a command that keeps
failing still fails the step; the retry only absorbs transient registry and network errors (for
example the Docker Hub 429 on an anonymous pull).
EOF2
}

if [ "$#" -eq 0 ] || [ "$1" = "-h" ] || [ "$1" = "--help" ]; then
    usage
    [ "$#" -eq 0 ] && exit 2
    exit 0
fi

attempts=${FT_CI_RETRY_ATTEMPTS:-3}
delay=${FT_CI_RETRY_DELAY:-10}

case "$attempts$delay" in
    '' | *[!0-9]*)
        echo "ci-retry: FT_CI_RETRY_ATTEMPTS and FT_CI_RETRY_DELAY must be non-negative integers" >&2
        exit 2
        ;;
esac

if [ "$attempts" -lt 1 ]; then
    echo "ci-retry: FT_CI_RETRY_ATTEMPTS must be at least 1" >&2
    exit 2
fi

attempt=1
while true; do
    status=0
    "$@" || status=$?

    if [ "$status" -eq 0 ]; then
        exit 0
    fi

    if [ "$attempt" -ge "$attempts" ]; then
        echo "ci-retry: '$1' failed with exit code $status on attempt $attempt of $attempts, giving up" >&2
        exit "$status"
    fi

    echo "::warning::ci-retry: '$1' failed with exit code $status on attempt $attempt of $attempts, retrying in ${delay}s" >&2
    sleep "$delay"
    delay=$((delay * 3))
    attempt=$((attempt + 1))
done
