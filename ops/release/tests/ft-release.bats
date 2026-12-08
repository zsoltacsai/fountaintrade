#!/usr/bin/env bats

load helpers

@test "the first release has no previous tag and passes the check" {
    first_release_repo

    run release check 2.0.0
    [ "$status" -eq 0 ]
    [[ $output == *"previous: none"* ]]

    run release previous 2.0.0
    [ "$status" -eq 0 ]
    [ -z "$output" ]
}

@test "a leading v is accepted and a non-semantic version is a usage error" {
    first_release_repo

    run release check v2.0.0
    [ "$status" -eq 0 ]

    run release check 2.0
    [ "$status" -eq 2 ]
}

@test "the previous tag is the closest older release, not a newer one or a prerelease of the same version" {
    first_release_repo
    git -C "$FT_REPO_ROOT" tag v2.0.1-rc.1
    git -C "$FT_REPO_ROOT" tag v2.1.0
    git -C "$FT_REPO_ROOT" tag v1.9.0
    git -C "$FT_REPO_ROOT" tag not-a-release

    run release previous 2.0.1
    [ "$output" = v2.0.1-rc.1 ]

    run release previous 2.0.1-rc.1
    [ "$output" = v2.0.0 ]

    run release previous 2.1.0
    [ "$output" = v2.0.1-rc.1 ]
}

@test "build-args prints the image build arguments from release.json" {
    first_release_repo
    write_release_files 2.1.0 2.0.5
    commit "release 2.1.0"

    run release build-args 2.1.0
    [ "$status" -eq 0 ]
    [ "${lines[0]}" = FT_VERSION=2.1.0 ]
    [ "${lines[1]}" = FT_MIN_UPGRADE_FROM=2.0.5 ]
    [ "${lines[2]}" = FT_REQUIRES_MAINTENANCE=false ]
}

@test "the check refuses a minimum upgrade version newer than the release" {
    first_release_repo
    write_release_files 2.0.0 2.1.0
    commit "bad minimum"

    run release check 2.0.0
    [ "$status" -eq 1 ]
    [[ $output == *"min_upgrade_from (2.1.0) is newer than the release (2.0.0)"* ]]
}

@test "the check requires a reason when maintenance is needed and refuses a reason without it" {
    first_release_repo
    printf '{"min_upgrade_from": "0.0.0", "requires_maintenance": true, "maintenance_reason": ""}\n' >"$FT_REPO_ROOT/release.json"
    commit "maintenance without reason"

    run release check 2.0.0
    [ "$status" -eq 1 ]
    [[ $output == *"maintenance_reason is empty"* ]]

    printf '{"min_upgrade_from": "0.0.0", "requires_maintenance": false, "maintenance_reason": "because"}\n' >"$FT_REPO_ROOT/release.json"
    commit "reason without maintenance"

    run release check 2.0.0
    [ "$status" -eq 1 ]
    [[ $output == *"maintenance_reason is set but requires_maintenance is false"* ]]
}

@test "the check refuses an unknown release.json key" {
    first_release_repo
    printf '{"min_upgrade_from": "0.0.0", "requires_maintenance": false, "maintenance_reason": "", "extra": 1}\n' >"$FT_REPO_ROOT/release.json"
    commit "extra key"

    run release check 2.0.0
    [ "$status" -eq 1 ]
    [[ $output == *"exactly the keys"* ]]
}

@test "the check refuses a release missing from the manifest or not last in it" {
    first_release_repo
    printf '{"releases": ["2.0.0", "2.0.1"]}\n' >"$FT_REPO_ROOT/release-manifest.json"
    commit "manifest is ahead"

    run release check 2.0.0
    [ "$status" -eq 1 ]
    [[ $output == *"release-manifest.json must end with 2.0.0 (last entry: 2.0.1)"* ]]
}

@test "the check refuses a changed module whose version and changelog were not updated" {
    first_release_repo
    printf '<?php // changed\n' >"$FT_REPO_ROOT/modules/Pos/src/Thing.php"
    write_release_files 2.1.0
    commit "change pos"

    run release check 2.1.0
    [ "$status" -eq 1 ]
    [[ $output == *"modules/Pos changed since v2.0.0 but its version is still 2.0.0 (it must be newer than 2.0.0)"* ]]
    [[ $output != *"modules/Catalog"* ]]
}

@test "a test-only or changelog-only module change needs no version bump" {
    first_release_repo
    printf '<?php // test\n' >"$FT_REPO_ROOT/modules/Pos/tests/ThingTest.php"
    printf '\n- more words\n' >>"$FT_REPO_ROOT/modules/Pos/CHANGELOG.md"
    write_release_files 2.1.0
    commit "tests and changelog only"

    run release check 2.1.0
    [ "$status" -eq 0 ]
}

@test "a changelog fragment alone needs no version bump" {
    first_release_repo
    mkdir -p "$FT_REPO_ROOT/modules/Pos/changelog.d"
    printf -- '- a noted change
' >"$FT_REPO_ROOT/modules/Pos/changelog.d/noted.md"
    write_release_files 2.1.0
    commit "changelog fragment only"

    run release check 2.1.0
    [ "$status" -eq 0 ]
}

@test "the check refuses a changed module with no changelog section or a development marker" {
    first_release_repo
    write_module Pos 2.1.0 "2.0.9"
    write_release_files 2.1.0
    commit "bump without changelog section"

    run release check 2.1.0
    [ "$status" -eq 1 ]
    [[ $output == *"modules/Pos/CHANGELOG.md has no section for 2.1.0"* ]]

    write_module Pos 2.1.0 "2.1.0 (fejlesztés alatt)"
    commit "still in development"

    run release check 2.1.0
    [ "$status" -eq 1 ]
    [[ $output == *"still marks 2.1.0 as in development"* ]]

    write_module Pos 2.1.0
    commit "ready"

    run release check 2.1.0
    [ "$status" -eq 0 ]
}

@test "the check refuses a module whose module.json and composer.json versions differ" {
    first_release_repo
    printf '{"name": "fountaintrade/module-pos", "version": "2.0.1"}\n' >"$FT_REPO_ROOT/modules/Pos/composer.json"
    commit "versions drift"

    run release check 2.0.0
    [ "$status" -eq 1 ]
    [[ $output == *"module.json version (2.0.0) differs from composer.json (2.0.1)"* ]]
}

@test "the first release marks every module as changed and lists every migration" {
    first_release_repo

    run release meta 2.0.0
    [ "$status" -eq 0 ]
    [ "$(jq -r '.previous_tag' <<<"$output")" = null ]
    [ "$(jq -r '[.modules[].changed] | all' <<<"$output")" = true ]
    [ "$(jq -r '.migrations.expand | length' <<<"$output")" = 2 ]
    [ "$(jq -r '.migrations.contract | length' <<<"$output")" = 0 ]
    [ "$(jq -r '.released_at' <<<"$output")" = 2026-12-07T10:00:00Z ]
}

@test "the meta fails with a message and no output when the release manifest cannot be read" {
    first_release_repo
    git -C "$FT_REPO_ROOT" rm -q release.json
    git -C "$FT_REPO_ROOT" commit -q -m "drop release.json"

    run release meta 2.0.0
    [ "$status" -ne 0 ]
    [ -z "$output" ]
}

@test "the meta fails when the repository has no modules" {
    write_release_files 2.0.0
    commit "empty"

    run release meta 2.0.0
    [ "$status" -ne 0 ]
    [[ $output == *"no modules found"* ]]
}

@test "the notes fail instead of printing a partial document when the meta fails" {
    first_release_repo
    git -C "$FT_REPO_ROOT" rm -q release.json
    git -C "$FT_REPO_ROOT" commit -q -m "drop release.json"

    run release notes 2.0.0
    [ "$status" -ne 0 ]
    [ -z "$output" ]
}

@test "the meta lists only the migrations added since the previous tag and reads UnusedSince from contract migrations" {
    first_release_repo
    mkdir -p "$FT_REPO_ROOT/modules/Catalog/database/migrations/contract"
    printf '<?php\n' >"$FT_REPO_ROOT/modules/Catalog/database/migrations/2026_02_01_000000_add_c.php"
    cat >"$FT_REPO_ROOT/modules/Catalog/database/migrations/contract/2026_02_01_000001_drop_old.php" <<'PHP'
<?php

#[UnusedSince('2.0.0')]
return new class {};
PHP
    write_module Catalog 2.1.0
    write_release_files 2.1.0 2.0.0
    commit "release 2.1.0"

    run release meta 2.1.0 --app-ref ghcr.io/o/app@sha256:aaa --web-ref ghcr.io/o/web@sha256:bbb
    [ "$status" -eq 0 ]
    [ "$(jq -r '.previous_tag' <<<"$output")" = v2.0.0 ]
    [ "$(jq -r '.min_upgrade_from' <<<"$output")" = 2.0.0 ]
    [ "$(jq -r '.images.app' <<<"$output")" = ghcr.io/o/app@sha256:aaa ]
    [ "$(jq -r '.images.backup_tools' <<<"$output")" = null ]
    [ "$(jq -r '.migrations.expand | length' <<<"$output")" = 1 ]
    [ "$(jq -r '.migrations.expand[0].path' <<<"$output")" = modules/Catalog/database/migrations/2026_02_01_000000_add_c.php ]
    [ "$(jq -r '.migrations.contract[0].unused_since' <<<"$output")" = 2.0.0 ]
    [ "$(jq -r '.modules[] | select(.directory == "Catalog") | .changed' <<<"$output")" = true ]
    [ "$(jq -r '.modules[] | select(.directory == "Pos") | .changed' <<<"$output")" = false ]
    [ "$(jq -r '.modules[] | select(.directory == "Catalog") | .previous_version' <<<"$output")" = 2.0.0 ]
}

@test "the notes show the install rules, the changed modules' changelog sections and the migrations" {
    first_release_repo
    write_module Pos 2.1.0
    printf '\n- a visible change\n' >>"$FT_REPO_ROOT/modules/Pos/CHANGELOG.md"
    write_release_files 2.1.0 2.0.0
    commit "release 2.1.0"

    run release notes 2.1.0 --app-ref ghcr.io/o/app@sha256:aaa
    [ "$status" -eq 0 ]
    [[ $output == *"# FountainTrade 2.1.0"* ]]
    [[ $output == *'Előző kiadás: `v2.0.0`.'* ]]
    [[ $output == *'frissíthető: `2.0.0`'* ]]
    [[ $output == *"Karbantartási mód nem kell"* ]]
    [[ $output == *'- app: `ghcr.io/o/app@sha256:aaa`'* ]]
    [[ $output == *"### Pos 2.1.0"* ]]
    [[ $output == *"- a visible change"* ]]
    [[ $output != *"### Catalog"* ]]
    [[ $output == *"Bővítő (expand)"* ]]
}

@test "the notes announce the maintenance mode and the reason" {
    first_release_repo
    printf '{"min_upgrade_from": "0.0.0", "requires_maintenance": true, "maintenance_reason": "primary key change"}\n' >"$FT_REPO_ROOT/release.json"
    commit "maintenance release"

    run release notes 2.0.0
    [ "$status" -eq 0 ]
    [[ $output == *"Karbantartási mód kell"* ]]
    [[ $output == *"primary key change"* ]]
}

@test "the check cannot compare with a previous tag that is not fetched" {
    first_release_repo

    run release check 2.1.0 --previous v1.0.0
    [ "$status" -eq 1 ]
    [[ $output == *"the previous tag v1.0.0 does not exist"* ]]
}

@test "the meta lists the host files that changed since the previous tag" {
    first_release_repo
    mkdir -p "$FT_REPO_ROOT/ops/deploy"
    printf 'services: {}\n' >"$FT_REPO_ROOT/compose.prod.yaml"
    printf '#!/bin/sh\n' >"$FT_REPO_ROOT/ops/deploy/ft-deploy"
    commit "host files"
    git -C "$FT_REPO_ROOT" tag -f v2.0.0
    printf 'services: {a: {}}\n' >"$FT_REPO_ROOT/compose.prod.yaml"
    printf '#!/bin/sh\n' >"$FT_REPO_ROOT/ops/deploy/ft-new"
    write_module Catalog 2.1.0
    write_release_files 2.1.0 2.0.0
    commit "release 2.1.0"

    run release meta 2.1.0
    [ "$status" -eq 0 ]
    [ "$(jq -r '.host_files.requires_update' <<<"$output")" = true ]
    [ "$(jq -r '.host_files.changed | length' <<<"$output")" = 2 ]
    [ "$(jq -r '.host_files.changed[] | select(.path == "compose.prod.yaml") | .change' <<<"$output")" = modified ]
    [ "$(jq -r '.host_files.changed[] | select(.path == "ops/deploy/ft-new") | .change' <<<"$output")" = added ]
}

@test "a release that leaves the host files alone does not ask for a host update" {
    first_release_repo
    write_module Catalog 2.1.0
    write_release_files 2.1.0 2.0.0
    commit "release 2.1.0"

    run release meta 2.1.0
    [ "$status" -eq 0 ]
    [ "$(jq -r '.host_files.requires_update' <<<"$output")" = false ]
    [ "$(jq -r '.host_files.changed | length' <<<"$output")" = 0 ]
}

@test "the first release has no host file list to compare" {
    first_release_repo

    run release meta 2.0.0
    [ "$status" -eq 0 ]
    [ "$(jq -r '.host_files.requires_update' <<<"$output")" = false ]
}

@test "the notes name the host files and the sync command when they changed" {
    first_release_repo
    printf 'services: {}\n' >"$FT_REPO_ROOT/compose.prod.yaml"
    write_module Catalog 2.1.0
    write_release_files 2.1.0 2.0.0
    commit "release 2.1.0"

    run release notes 2.1.0
    [ "$status" -eq 0 ]
    [[ $output == *"## Gazdagép-fájlok"* ]]
    [[ $output == *"ft-bootstrap sync 2.1.0"* ]]
    [[ $output == *'`compose.prod.yaml` (added)'* ]]
}

@test "the notes say that the image swap is enough when the host files did not change" {
    first_release_repo
    write_module Catalog 2.1.0
    write_release_files 2.1.0 2.0.0
    commit "release 2.1.0"

    run release notes 2.1.0
    [ "$status" -eq 0 ]
    [[ $output == *"az image-csere elég"* ]]
}
