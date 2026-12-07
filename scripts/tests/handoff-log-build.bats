#!/usr/bin/env bats

bats_require_minimum_version 1.5.0

setup() {
    SCRIPT=$(cd -- "$BATS_TEST_DIRNAME/.." && pwd)/handoff-log-build.sh
    TREE=$BATS_TEST_TMPDIR/tree
    mkdir -p "$TREE/docs/handoff/entries" "$TREE/docs/modules/Alpha/handoff" "$TREE/modules/Alpha/changelog.d"
    NOTE='> **Archívum.** Archive note.'
    printf '%s\n\n### 2026-01-01, Claude, Old\n- old\n' "$NOTE" >"$TREE/docs/handoff-log.md"
    printf '# Alpha log\n\nIntro.\n\n%s\n\n### 2026-01-01, Claude, Old\n- old\n' "$NOTE" >"$TREE/docs/modules/Alpha/handoff-log.md"
    printf '# Alpha\n\n%s\n\n## 2.0.0 (dev)\n\n- old change\n' "$NOTE" >"$TREE/modules/Alpha/CHANGELOG.md"
}

@test "central view lists entries newest first before the archive without the note" {
    printf '### 2026-12-01, Claude, First\n- first\n' >"$TREE/docs/handoff/entries/2026-12-01-first.md"
    printf '### 2026-12-05, Codex, Second\n- second\n' >"$TREE/docs/handoff/entries/2026-12-05-second.md"
    run "$SCRIPT" --root "$TREE"
    [ "$status" -eq 0 ]
    expected=$'### 2026-12-05, Codex, Second\n- second\n### 2026-12-01, Claude, First\n- first\n### 2026-01-01, Claude, Old\n- old'
    [ "$output" == "$expected" ]
}

@test "an entry file without a trailing newline does not run into the next one" {
    printf '### 2026-12-01, Claude, First\n- first' >"$TREE/docs/handoff/entries/2026-12-01-first.md"
    printf '### 2026-12-05, Codex, Second\n- second' >"$TREE/docs/handoff/entries/2026-12-05-second.md"
    run "$SCRIPT" --root "$TREE"
    [[ "$output" == *$'- second\n### 2026-12-01'* ]]
}

@test "module view keeps the intro and puts entries before the archived ones" {
    printf '### 2026-12-05, Claude, New\n- new\n' >"$TREE/docs/modules/Alpha/handoff/2026-12-05-new.md"
    run "$SCRIPT" --root "$TREE" --module Alpha
    [ "$status" -eq 0 ]
    expected=$'# Alpha log\n\nIntro.\n\n### 2026-12-05, Claude, New\n- new\n### 2026-01-01, Claude, Old\n- old'
    [ "$output" == "$expected" ]
}

@test "changelog view puts fragments under the first version heading" {
    printf -- '- new change\n' >"$TREE/modules/Alpha/changelog.d/b-new.md"
    printf -- '- another change\n' >"$TREE/modules/Alpha/changelog.d/a-another.md"
    run "$SCRIPT" --root "$TREE" --changelog Alpha
    [ "$status" -eq 0 ]
    expected=$'# Alpha\n\n## 2.0.0 (dev)\n\n- new change\n- another change\n\n- old change'
    [ "$output" == "$expected" ]
}

@test "without entry files the view is the archive without the note" {
    run "$SCRIPT" --root "$TREE" --changelog Alpha
    [ "$status" -eq 0 ]
    [ "$output" == $'# Alpha\n\n## 2.0.0 (dev)\n\n- old change' ]
}

@test "entries are the whole output when there is no archive file" {
    rm "$TREE/docs/handoff-log.md"
    printf '### 2026-12-05, Codex, Second\n- second\n' >"$TREE/docs/handoff/entries/2026-12-05-second.md"
    run "$SCRIPT" --root "$TREE"
    [ "$status" -eq 0 ]
    [ "$output" == $'### 2026-12-05, Codex, Second\n- second' ]
}

@test "--out writes the file and leaves stdout empty" {
    printf '### 2026-12-05, Codex, Second\n- second\n' >"$TREE/docs/handoff/entries/2026-12-05-second.md"
    run "$SCRIPT" --root "$TREE" --out "$TREE/storage/view/log.md"
    [ "$status" -eq 0 ]
    [ -z "$output" ]
    [ "$(head -n1 "$TREE/storage/view/log.md")" == "### 2026-12-05, Codex, Second" ]
}

@test "an invalid module name is rejected" {
    run -2 "$SCRIPT" --root "$TREE" --module '../x'
    [[ "$output" == *"Invalid module name"* ]]
}

@test "an unknown option prints the usage" {
    run -2 "$SCRIPT" --nope
    [[ "$output" == *"Usage:"* ]]
}
