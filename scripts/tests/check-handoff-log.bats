#!/usr/bin/env bats

bats_require_minimum_version 1.5.0

setup() {
    SCRIPT=$(cd -- "$BATS_TEST_DIRNAME/.." && pwd)/check-handoff-log.sh
    LIB_DIR=$(cd -- "$BATS_TEST_DIRNAME/.." && pwd)
    TREE=$BATS_TEST_TMPDIR/tree
    mkdir -p "$TREE/scripts" "$TREE/docs/handoff/entries" "$TREE/docs/modules/Alpha" "$TREE/modules/Alpha"
    NOTE='> **Archívum.** Archive note.'
    printf '%s\n\n### 2026-01-01, Claude, Old\n- old\n' "$NOTE" >"$TREE/docs/handoff-log.md"
    printf '# Alpha\n\n%s\n\n### 2026-01-01, Claude, Old\n- old\n' "$NOTE" >"$TREE/docs/modules/Alpha/handoff-log.md"
    printf '# Alpha\n\n%s\n\n## 2.0.0\n\n- old\n' "$NOTE" >"$TREE/modules/Alpha/CHANGELOG.md"
    run "$SCRIPT" --root "$TREE" --write-manifest
    [ "$status" -eq 0 ]
}

entry() {
    mkdir -p "$(dirname "$1")"
    printf '%s\n' "### 2026-12-07, Claude, Topic" "- done" >"$1"
}

@test "an untouched tree with valid entries passes" {
    entry "$TREE/docs/handoff/entries/2026-12-07-topic.md"
    entry "$TREE/docs/modules/Alpha/handoff/2026-12-07-topic.md"
    mkdir -p "$TREE/modules/Alpha/changelog.d"
    printf -- '- change\n' >"$TREE/modules/Alpha/changelog.d/topic.md"
    run "$SCRIPT" --root "$TREE"
    [ "$status" -eq 0 ]
    [[ "$output" == "OK: 3 archive file(s), 2 entry file(s), 1 changelog fragment(s)" ]]
}

@test "the manifest records every archive file" {
    [ "$(wc -l <"$TREE/docs/handoff/archive.sha256")" -eq 3 ]
}

@test "an edited archive note alone is allowed" {
    sed -i 's/Archive note\./Another note./' "$TREE/docs/handoff-log.md"
    run "$SCRIPT" --root "$TREE"
    [ "$status" -eq 0 ]
}

@test "an entry added to the archive is rejected" {
    printf '### 2026-12-07, Claude, New\n- new\n%s\n' "$(cat "$TREE/docs/handoff-log.md")" >"$TREE/docs/handoff-log.md"
    run -1 "$SCRIPT" --root "$TREE"
    [[ "$output" == *"docs/handoff-log.md is a frozen archive and was changed beyond its note"* ]]
}

@test "a changed module log and a changed changelog are rejected" {
    printf -- '- extra\n' >>"$TREE/docs/modules/Alpha/handoff-log.md"
    printf -- '- extra\n' >>"$TREE/modules/Alpha/CHANGELOG.md"
    run -1 "$SCRIPT" --root "$TREE"
    [[ "$output" == *"docs/modules/Alpha/handoff-log.md is a frozen archive"* ]]
    [[ "$output" == *"modules/Alpha/CHANGELOG.md is a frozen archive"* ]]
    [[ "$output" == *"2 error(s)"* ]]
}

@test "an archive file without the note is rejected" {
    sed -i '1,2d' "$TREE/docs/handoff-log.md"
    run -1 "$SCRIPT" --root "$TREE"
    [[ "$output" == *"docs/handoff-log.md must carry exactly one archive note"* ]]
}

@test "a missing archive file listed in the manifest is rejected" {
    rm "$TREE/modules/Alpha/CHANGELOG.md"
    run -1 "$SCRIPT" --root "$TREE"
    [[ "$output" == *"modules/Alpha/CHANGELOG.md is listed in docs/handoff/archive.sha256 but missing"* ]]
}

@test "a new module changelog with only a title and the note passes" {
    mkdir -p "$TREE/modules/Beta"
    printf '# Beta\n\n%s\n' "$NOTE" >"$TREE/modules/Beta/CHANGELOG.md"
    run "$SCRIPT" --root "$TREE"
    [ "$status" -eq 0 ]
}

@test "a new module changelog with content is rejected" {
    mkdir -p "$TREE/modules/Beta"
    printf '# Beta\n\n%s\n\n## 2.0.0\n- new\n' "$NOTE" >"$TREE/modules/Beta/CHANGELOG.md"
    run -1 "$SCRIPT" --root "$TREE"
    [[ "$output" == *"modules/Beta/CHANGELOG.md is not in docs/handoff/archive.sha256"* ]]
}

@test "an entry with a bad file name is rejected" {
    entry "$TREE/docs/handoff/entries/topic.md"
    entry "$TREE/docs/handoff/entries/2026-12-07-Bad_Slug.md"
    run -1 "$SCRIPT" --root "$TREE"
    [[ "$output" == *"entries/topic.md: the file name must be YYYY-MM-DD-slug.md"* ]]
    [[ "$output" == *"Bad_Slug.md: the file name must be YYYY-MM-DD-slug.md"* ]]
}

@test "an entry with an impossible date is rejected" {
    printf '%s\n' "### 2026-13-40, Claude, Topic" "- done" >"$TREE/docs/handoff/entries/2026-13-40-topic.md"
    run -1 "$SCRIPT" --root "$TREE"
    [[ "$output" == *"invalid date in the file name"* ]]
}

@test "an entry header must have date, author and topic" {
    printf '%s\n' "### 2026-12-07, Claude" "- done" >"$TREE/docs/handoff/entries/2026-12-07-no-topic.md"
    printf '%s\n' "## 2026-12-07, Claude, Topic" "- done" >"$TREE/docs/handoff/entries/2026-12-07-wrong-level.md"
    printf '%s\n' "- done" >"$TREE/docs/handoff/entries/2026-12-07-no-header.md"
    run -1 "$SCRIPT" --root "$TREE"
    [[ "$output" == *"no-topic.md: the first line must be"* ]]
    [[ "$output" == *"wrong-level.md: the first line must be"* ]]
    [[ "$output" == *"no-header.md: the first line must be"* ]]
    [[ "$output" == *"3 error(s)"* ]]
}

@test "the header date must match the file name date" {
    printf '%s\n' "### 2026-12-08, Claude, Topic" "- done" >"$TREE/docs/handoff/entries/2026-12-07-topic.md"
    run -1 "$SCRIPT" --root "$TREE"
    [[ "$output" == *"the header date 2026-12-08 differs from the file name date 2026-12-07"* ]]
}

@test "an entry without a body is rejected" {
    printf '%s\n\n' "### 2026-12-07, Claude, Topic" >"$TREE/docs/handoff/entries/2026-12-07-empty.md"
    run -1 "$SCRIPT" --root "$TREE"
    [[ "$output" == *"2026-12-07-empty.md: the entry has no body"* ]]
}

@test "a changelog fragment must be a list and have a slug name" {
    mkdir -p "$TREE/modules/Alpha/changelog.d"
    printf 'plain text\n' >"$TREE/modules/Alpha/changelog.d/topic.md"
    printf -- '- ok\n' >"$TREE/modules/Alpha/changelog.d/Bad Name.md"
    run -1 "$SCRIPT" --root "$TREE"
    [[ "$output" == *"changelog.d/topic.md: the changelog fragment must start with a '- ' list item"* ]]
    [[ "$output" == *"Bad Name.md: the file name must be slug.md"* ]]
}

@test "a missing manifest is a usage error" {
    rm "$TREE/docs/handoff/archive.sha256"
    run -2 "$SCRIPT" --root "$TREE"
    [[ "$output" == *"Missing"* ]]
}

@test "the real repository passes" {
    run "$SCRIPT" --root "$LIB_DIR/.."
    [ "$status" -eq 0 ]
    [[ "$output" == OK:* ]]
}
