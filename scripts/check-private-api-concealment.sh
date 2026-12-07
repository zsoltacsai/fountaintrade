#!/bin/sh
set -eu

usage() {
    cat <<'EOF2'
Usage: scripts/check-private-api-concealment.sh [--root DIR] [--needle TEXT]... [DIR...]

Fails when the built frontend or the generated route files mention the hidden
private API. Scans public/build and the Wayfinder output (resources/js/routes,
resources/js/actions, resources/js/wayfinder) under --root unless DIR arguments
are given (relative to --root). A missing public/build fails the check, so the
step cannot pass before the frontend was built.

Default needles: api/private, invoicing.private-api
EOF2
}

root=.
needles=
dirs=

while [ "$#" -gt 0 ]; do
    case "$1" in
        --root)
            [ "$#" -ge 2 ] || { usage >&2; exit 2; }
            root=$2
            shift 2
            ;;
        --needle)
            [ "$#" -ge 2 ] || { usage >&2; exit 2; }
            needles="$needles
$2"
            shift 2
            ;;
        -h | --help)
            usage
            exit 0
            ;;
        -*)
            usage >&2
            exit 2
            ;;
        *)
            dirs="$dirs
$1"
            shift
            ;;
    esac
done

if [ -z "$needles" ]; then
    needles='api/private
invoicing.private-api'
fi

if [ -z "$dirs" ]; then
    dirs='public/build
resources/js/routes
resources/js/actions
resources/js/wayfinder'
    required='public/build'
else
    required=
fi

root=${root%/}
[ -n "$root" ] || root=/

if [ -n "$required" ] && [ ! -d "$root/$required" ]; then
    printf 'error: %s/%s does not exist; build the frontend first\n' "$root" "$required" >&2
    exit 1
fi

status=0
scanned=0

printf 'Private API concealment check\n'

old_ifs=$IFS
IFS='
'
for dir in $dirs; do
    path=$root/$dir
    if [ ! -d "$path" ]; then
        if [ -n "$required" ]; then
            printf 'skip: %s (not generated)\n' "$path"
            continue
        fi
        printf 'error: %s does not exist\n' "$path" >&2
        status=1
        continue
    fi
    scanned=$((scanned + 1))
    for needle in $needles; do
        if matches=$(grep -rlF -- "$needle" "$path" 2>/dev/null); then
            printf 'error: "%s" found in:\n%s\n' "$needle" "$matches" >&2
            status=1
        fi
    done
done
IFS=$old_ifs

if [ "$status" -eq 0 ]; then
    printf 'OK: %s director(y/ies) scanned, no private API reference\n' "$scanned"
fi

exit "$status"
