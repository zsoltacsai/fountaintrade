#!/bin/sh
set -eu

script_dir=$(cd -- "$(dirname -- "$0")" && pwd)
# shellcheck source=lib/handoff-log.sh
. "$script_dir/lib/handoff-log.sh"

usage() {
    cat <<'USAGE'
Usage: scripts/handoff-log-build.sh [--root DIR] [--module NAME | --changelog NAME] [--out FILE]

Builds the merged view of a handoff log from the per-PR entry files, newest first,
followed by the unchanged archive file. The result is never committed.

  (no option)         docs/handoff/entries/*.md + docs/handoff-log.md
  --module NAME       docs/modules/NAME/handoff/*.md + docs/modules/NAME/handoff-log.md
  --changelog NAME    modules/NAME/changelog.d/*.md + modules/NAME/CHANGELOG.md
  --out FILE          write to FILE (e.g. storage/handoff-view/handoff-log.md) instead of stdout
USAGE
}

root=.
kind=central
name=
out=

while [ "$#" -gt 0 ]; do
    case "$1" in
        --root)
            [ "$#" -ge 2 ] || { usage >&2; exit 2; }
            root=$2
            shift 2
            ;;
        --module)
            [ "$#" -ge 2 ] || { usage >&2; exit 2; }
            kind=module
            name=$2
            shift 2
            ;;
        --changelog)
            [ "$#" -ge 2 ] || { usage >&2; exit 2; }
            kind=changelog
            name=$2
            shift 2
            ;;
        --out)
            [ "$#" -ge 2 ] || { usage >&2; exit 2; }
            out=$2
            shift 2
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

case "$name" in
    *[!A-Za-z0-9]*)
        printf 'Invalid module name: %s\n' "$name" >&2
        exit 2
        ;;
esac

root=${root%/}
[ -n "$root" ] || root=/

case "$kind" in
    central)
        entries_dir=$root/docs/handoff/entries
        archive=$root/docs/handoff-log.md
        placement=before
        ;;
    module)
        entries_dir=$root/docs/modules/$name/handoff
        archive=$root/docs/modules/$name/handoff-log.md
        placement=before
        ;;
    changelog)
        entries_dir=$root/modules/$name/changelog.d
        archive=$root/modules/$name/CHANGELOG.md
        placement=after
        ;;
esac

work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT HUP INT TERM

: >"$work/entries"
if [ -d "$entries_dir" ]; then
    find "$entries_dir" -maxdepth 1 -type f -name '*.md' | LC_ALL=C sort -r | while IFS= read -r file; do
        awk 1 "$file" >>"$work/entries"
    done
fi

if [ -f "$archive" ]; then
    handoff_strip_note "$archive" >"$work/archive"
else
    : >"$work/archive"
fi

merge() {
    if [ ! -s "$work/entries" ]; then
        cat "$work/archive"
        return
    fi
    awk -v entries="$work/entries" -v placement="$placement" '
        function emit_entries(   line) {
            while ((getline line < entries) > 0) {
                print line
            }
            close(entries)
        }
        !done && /^##/ {
            done = 1
            if (placement == "before") {
                emit_entries()
                print
            } else {
                print
                print ""
                emit_entries()
            }
            next
        }
        { print }
        END {
            if (!done) {
                emit_entries()
            }
        }
    ' "$work/archive"
}

if [ -n "$out" ]; then
    mkdir -p "$(dirname -- "$out")"
    merge >"$out"
else
    merge
fi
