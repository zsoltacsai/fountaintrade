#!/usr/bin/env bats

bats_require_minimum_version 1.5.0

setup() {
    # shellcheck source=../lib/semver.sh
    source "$BATS_TEST_DIRNAME/../lib/semver.sh"
}

@test "valid and invalid versions" {
    semver_valid 2.0.1
    semver_valid 10.20.30
    semver_valid 2.1.0-rc.1
    run ! semver_valid 2.0
    run ! semver_valid v2.0.1
    run ! semver_valid 02.0.1
    run ! semver_valid '2.0.1; rm -rf /'
}

@test "versions compare numerically, not as text" {
    [ "$(semver_compare 2.0.10 2.0.9)" = 1 ]
    [ "$(semver_compare 2.0.9 2.0.10)" = -1 ]
    [ "$(semver_compare 2.1.0 2.0.99)" = 1 ]
    [ "$(semver_compare 3.0.0 2.99.99)" = 1 ]
    [ "$(semver_compare 2.0.1 2.0.1)" = 0 ]
}

@test "a pre-release is lower than its release" {
    [ "$(semver_compare 2.1.0-rc.1 2.1.0)" = -1 ]
    [ "$(semver_compare 2.1.0 2.1.0-rc.1)" = 1 ]
    [ "$(semver_compare 2.1.0-rc.2 2.1.0-rc.10)" = -1 ]
    [ "$(semver_compare 2.1.0-alpha 2.1.0-beta)" = -1 ]
    [ "$(semver_compare 2.1.0-rc.1 2.1.0-rc.1.1)" = -1 ]
}

@test "an invalid version cannot be compared" {
    run semver_compare 2.0 2.0.1
    [ "$status" -eq 2 ]
}
