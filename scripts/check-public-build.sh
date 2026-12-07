#!/bin/sh
set -eu

root=${1:-public/build}

if [ ! -d "$root" ]; then
    printf 'Missing build directory: %s\n' "$root" >&2
    exit 2
fi

if grep -rIlE 'api/private|private-api|private_api' "$root" >/dev/null 2>&1; then
    printf 'error: the built frontend mentions the concealed API:\n' >&2
    grep -rIlE 'api/private|private-api|private_api' "$root" >&2
    exit 1
fi

printf 'OK: %s does not mention the concealed API\n' "$root"
