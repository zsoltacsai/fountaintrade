#!/bin/sh
set -eu

script_dir=$(cd -- "$(dirname -- "$0")" && pwd)
# shellcheck source=lib/handoff-log.sh
. "$script_dir/lib/handoff-log.sh"

usage() {
    cat <<'USAGE'
Usage: scripts/check-handoff-log.sh [--root DIR] [--write-manifest]

Checks the per-PR handoff entry files and the frozen archive files.

  archive files   docs/handoff-log.md, docs/modules/*/handoff-log.md, modules/*/CHANGELOG.md
                  must carry the archive note and, apart from the note, match the
                  SHA-256 in docs/handoff/archive.sha256 (a new module may add a stub
                  with only a title)
  entry files     docs/handoff/entries/*.md and docs/modules/*/handoff/*.md:
                  name YYYY-MM-DD-slug.md, first line "### YYYY-MM-DD, author, topic"
                  (same date as the file name), non-empty body
  changelog       modules/*/changelog.d/*.md: name slug.md, body starts with "- "

  --write-manifest  regenerate docs/handoff/archive.sha256 (only for a deliberate archive change)
USAGE
}

root=.
write_manifest=0

while [ "$#" -gt 0 ]; do
    case "$1" in
        --root)
            [ "$#" -ge 2 ] || { usage >&2; exit 2; }
            root=$2
            shift 2
            ;;
        --write-manifest)
            write_manifest=1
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

root=${root%/}
[ -n "$root" ] || root=/
manifest=$root/docs/handoff/archive.sha256
errors=0

fail() {
    printf 'error: %s\n' "$1" >&2
    errors=$((errors + 1))
}

rel() {
    printf '%s' "${1#"$root"/}"
}

archive_files() {
    for file in "$root/docs/handoff-log.md" "$root"/docs/modules/*/handoff-log.md "$root"/modules/*/CHANGELOG.md; do
        [ -f "$file" ] && printf '%s\n' "$file"
    done
    return 0
}

archive_hash() {
    handoff_strip_note "$1" | handoff_hash
}

if [ "$write_manifest" -eq 1 ]; then
    mkdir -p "$(dirname -- "$manifest")"
    : >"$manifest"
    archive_files | while IFS= read -r file; do
        printf '%s  %s\n' "$(archive_hash "$file")" "$(rel "$file")" >>"$manifest"
    done
    printf 'Wrote %s\n' "$(rel "$manifest")"
    exit 0
fi

if [ ! -f "$manifest" ]; then
    printf 'Missing %s\n' "$manifest" >&2
    exit 2
fi

archives=0
while IFS= read -r file; do
    [ -n "$file" ] || continue
    archives=$((archives + 1))
    path=$(rel "$file")
    notes=$(grep -c -F -- "$HANDOFF_ARCHIVE_MARK" "$file" || true)
    if [ "$notes" -ne 1 ]; then
        fail "$path must carry exactly one archive note starting with '$HANDOFF_ARCHIVE_MARK' (found $notes)"
    fi
    pinned=$(awk -v path="$path" '$2 == path { print $1; exit }' "$manifest")
    if [ -n "$pinned" ]; then
        if [ "$(archive_hash "$file")" != "$pinned" ]; then
            fail "$path is a frozen archive and was changed beyond its note: put the new entry in a separate file (docs/handoff/README.md)"
        fi
    elif [ "$(handoff_strip_note "$file" | grep -c '[^[:space:]]' || true)" -gt 1 ]; then
        fail "$path is not in docs/handoff/archive.sha256: a new log or changelog starts as a title-only stub, entries go to separate files (docs/handoff/README.md)"
    fi
done <<EOT
$(archive_files)
EOT

while IFS= read -r pinned_path; do
    [ -n "$pinned_path" ] || continue
    [ -f "$root/$pinned_path" ] || fail "$pinned_path is listed in docs/handoff/archive.sha256 but missing"
done <<EOT
$(awk '{ print $2 }' "$manifest")
EOT

valid_date() {
    year=${1%%-*}
    rest=${1#*-}
    month=${rest%%-*}
    day=${rest#*-}
    [ "$year" -ge 2000 ] && [ "$month" -ge 1 ] && [ "$month" -le 12 ] && [ "$day" -ge 1 ] && [ "$day" -le 31 ]
}

first_line() {
    sed -n '1{s/\r$//;p;}' "$1"
}

body_lines() {
    sed '1d' "$1" | grep -c '[^[:space:]]' || true
}

check_entry() {
    file=$1
    path=$(rel "$file")
    base=$(basename -- "$file")
    if ! printf '%s\n' "$base" | grep -Eq '^[0-9]{4}-[0-9]{2}-[0-9]{2}-[a-z0-9]+(-[a-z0-9]+)*\.md$'; then
        fail "$path: the file name must be YYYY-MM-DD-slug.md (lowercase ASCII slug)"
        return 0
    fi
    file_date=$(printf '%s' "$base" | cut -c1-10)
    if ! valid_date "$file_date"; then
        fail "$path: invalid date in the file name"
    fi
    header=$(first_line "$file")
    if ! printf '%s\n' "$header" | grep -Eq '^### [0-9]{4}-[0-9]{2}-[0-9]{2}, [^,]+, .+$'; then
        fail "$path: the first line must be '### YYYY-MM-DD, author, topic'"
        return 0
    fi
    header_date=$(printf '%s' "$header" | cut -c5-14)
    if [ "$header_date" != "$file_date" ]; then
        fail "$path: the header date $header_date differs from the file name date $file_date"
    fi
    if [ "$(body_lines "$file")" -lt 1 ]; then
        fail "$path: the entry has no body"
    fi
}

check_fragment() {
    file=$1
    path=$(rel "$file")
    base=$(basename -- "$file")
    if ! printf '%s\n' "$base" | grep -Eq '^[a-z0-9]+(-[a-z0-9]+)*\.md$'; then
        fail "$path: the file name must be slug.md (lowercase ASCII slug)"
        return 0
    fi
    first=$(grep -m1 '[^[:space:]]' "$file" || true)
    case "$first" in
        '- '*) ;;
        *) fail "$path: the changelog fragment must start with a '- ' list item" ;;
    esac
}

entries=0
fragments=0

for dir in "$root/docs/handoff/entries" "$root"/docs/modules/*/handoff; do
    [ -d "$dir" ] || continue
    for file in "$dir"/*; do
        [ -e "$file" ] || continue
        if [ -d "$file" ]; then
            fail "$(rel "$file"): directories are not allowed in an entry directory"
            continue
        fi
        entries=$((entries + 1))
        check_entry "$file"
    done
done

for dir in "$root"/modules/*/changelog.d; do
    [ -d "$dir" ] || continue
    for file in "$dir"/*; do
        [ -e "$file" ] || continue
        if [ -d "$file" ]; then
            fail "$(rel "$file"): directories are not allowed in a changelog.d directory"
            continue
        fi
        fragments=$((fragments + 1))
        check_fragment "$file"
    done
done

if [ "$errors" -gt 0 ]; then
    printf 'Handoff log check failed with %s error(s)\n' "$errors" >&2
    exit 1
fi

printf 'OK: %s archive file(s), %s entry file(s), %s changelog fragment(s)\n' "$archives" "$entries" "$fragments"
