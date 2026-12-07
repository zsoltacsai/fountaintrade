# shellcheck shell=bash

RELEASE_HOME=$(cd -- "$BATS_TEST_DIRNAME/.." && pwd)

setup() {
    export FT_REPO_ROOT=$BATS_TEST_TMPDIR/repo
    export FT_RELEASE_DATE=2026-12-07T10:00:00Z
    export GIT_AUTHOR_NAME=test GIT_AUTHOR_EMAIL=test@example.test
    export GIT_COMMITTER_NAME=test GIT_COMMITTER_EMAIL=test@example.test
    export GIT_CONFIG_GLOBAL=/dev/null GIT_CONFIG_SYSTEM=/dev/null
    mkdir -p "$FT_REPO_ROOT"
    git -C "$FT_REPO_ROOT" init -q -b main
}

release() {
    "$RELEASE_HOME/ft-release" "$@"
}

commit() {
    git -C "$FT_REPO_ROOT" add -A
    git -C "$FT_REPO_ROOT" commit -q -m "$1"
}

write_module() {
    local directory=$1 version=$2 heading=${3:-$2}
    local path=$FT_REPO_ROOT/modules/$directory

    mkdir -p "$path/src" "$path/tests"
    printf '{"name": "%s", "version": "%s"}\n' "$(printf '%s' "$directory" | tr '[:upper:]' '[:lower:]')" "$version" >"$path/module.json"
    printf '{"name": "fountaintrade/module-%s", "version": "%s"}\n' "$(printf '%s' "$directory" | tr '[:upper:]' '[:lower:]')" "$version" >"$path/composer.json"
    printf '# %s\n\n## %s\n\n- first change\n' "$directory" "$heading" >"$path/CHANGELOG.md"
}

write_release_files() {
    local version=$1 minimum=${2:-0.0.0}

    printf '{"min_upgrade_from": "%s", "requires_maintenance": false, "maintenance_reason": ""}\n' "$minimum" >"$FT_REPO_ROOT/release.json"
    printf '{"releases": ["%s"]}\n' "$version" >"$FT_REPO_ROOT/release-manifest.json"
}

first_release_repo() {
    write_module Catalog 2.0.0
    write_module Pos 2.0.0
    write_release_files 2.0.0
    mkdir -p "$FT_REPO_ROOT/database/migrations" "$FT_REPO_ROOT/modules/Catalog/database/migrations"
    printf '<?php\n' >"$FT_REPO_ROOT/database/migrations/2026_01_01_000000_create_a.php"
    printf '<?php\n' >"$FT_REPO_ROOT/modules/Catalog/database/migrations/2026_01_01_000001_create_b.php"
    commit "first release"
    git -C "$FT_REPO_ROOT" tag v2.0.0
}
