#!/bin/sh
set -eu

usage() {
    cat <<'EOF'
Usage: scripts/check-agents-size.sh [--root DIR] [--limit BYTES] [--strict]

Checks the AGENTS.md sizes against the Codex project_doc_max_bytes limit
(default 32768 bytes, counted over the whole AGENTS.md chain).

  error   (exit 1): the root AGENTS.md is larger than the limit
  warning (exit 0): root + the AGENTS.md files down to a directory exceed the limit
                    (--strict turns warnings into a failure)
EOF
}

root=.
limit=32768
strict=0

while [ "$#" -gt 0 ]; do
    case "$1" in
        --root)
            [ "$#" -ge 2 ] || { usage >&2; exit 2; }
            root=$2
            shift 2
            ;;
        --limit)
            [ "$#" -ge 2 ] || { usage >&2; exit 2; }
            limit=$2
            shift 2
            ;;
        --strict)
            strict=1
            shift
            ;;
        -h | --help)
            usage
            exit 0
            ;;
        *)
            usage >&2
            exit 2
            ;;
    esac
done

case "$limit" in
    '' | *[!0-9]*)
        printf 'Invalid --limit: %s\n' "$limit" >&2
        exit 2
        ;;
esac

root=${root%/}
[ -n "$root" ] || root=/
root_file=$root/AGENTS.md

if [ ! -f "$root_file" ]; then
    printf 'Missing %s\n' "$root_file" >&2
    exit 2
fi

file_size() {
    wc -c <"$1" | tr -d ' '
}

chain_size() {
    total=$(file_size "$root_file")
    dir=$(dirname "$1")
    while [ "$dir" != "$root" ] && [ "$dir" != "." ] && [ "$dir" != "/" ]; do
        if [ -f "$dir/AGENTS.md" ]; then
            total=$((total + $(file_size "$dir/AGENTS.md")))
        fi
        dir=$(dirname "$dir")
    done
    printf '%s' "$total"
}

status=0
warnings=0
root_size=$(file_size "$root_file")

printf 'AGENTS.md size check (Codex project_doc_max_bytes = %s)\n' "$limit"
printf '%8s  %8s  %s\n' 'file' 'chain' 'path'
printf '%8s  %8s  %s\n' "$root_size" "$root_size" "$root_file"

if [ "$root_size" -gt "$limit" ]; then
    printf 'error: %s is %s bytes, over the %s byte limit by %s\n' \
        "$root_file" "$root_size" "$limit" "$((root_size - limit))" >&2
    status=1
fi

files=$(find "$root" \
    \( -name vendor -o -name node_modules -o -name .git -o -name .claude -o -name .agents -o -name storage \) -prune \
    -o -name AGENTS.md -type f -print | sort)

for file in $files; do
    [ "$file" = "$root_file" ] && continue
    size=$(file_size "$file")
    chain=$(chain_size "$file")
    printf '%8s  %8s  %s\n' "$size" "$chain" "$file"
    if [ "$chain" -gt "$limit" ]; then
        printf 'warning: the AGENTS.md chain of %s is %s bytes, over the %s byte limit by %s: Codex cuts it\n' \
            "$file" "$chain" "$limit" "$((chain - limit))" >&2
        warnings=$((warnings + 1))
    fi
done

if [ "$warnings" -gt 0 ] && [ "$strict" -eq 1 ]; then
    status=1
fi

if [ "$status" -eq 0 ]; then
    printf 'OK: root %s of %s bytes, %s chain warning(s)\n' "$root_size" "$limit" "$warnings"
fi

exit "$status"
