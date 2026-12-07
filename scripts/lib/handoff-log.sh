# shellcheck shell=sh
HANDOFF_ARCHIVE_MARK='> **Archívum.**'

handoff_strip_note() {
    awk -v mark="$HANDOFF_ARCHIVE_MARK" '
        skip_blank && $0 == "" { skip_blank = 0; next }
        { skip_blank = 0 }
        index($0, mark) == 1 { skip_blank = 1; next }
        { print }
    ' "$1"
}

handoff_hash() {
    if command -v sha256sum >/dev/null 2>&1; then
        sha256sum | cut -d' ' -f1
    else
        shasum -a 256 | cut -d' ' -f1
    fi
}
