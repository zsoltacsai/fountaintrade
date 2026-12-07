#!/usr/bin/env bats

bats_require_minimum_version 1.5.0

setup() {
    SCRIPT=$(cd -- "$BATS_TEST_DIRNAME/.." && pwd)/check-public-build.sh
    BUILD=$BATS_TEST_TMPDIR/build
    mkdir -p "$BUILD/assets"
}

@test "a clean build passes" {
    printf 'console.log("hello")' >"$BUILD/assets/app.js"
    run "$SCRIPT" "$BUILD"
    [ "$status" -eq 0 ]
    [[ "$output" == *"does not mention the concealed API"* ]]
}

@test "a route prefix in a bundle fails" {
    printf 'fetch("/api/private/v1/self")' >"$BUILD/assets/app.js"
    run -1 "$SCRIPT" "$BUILD"
    [[ "$output" == *"app.js"* ]]
}

@test "the flag name in a bundle fails" {
    printf 'features.includes("invoicing.private-api")' >"$BUILD/assets/chunk.js"
    run -1 "$SCRIPT" "$BUILD"
    [[ "$output" == *"chunk.js"* ]]
}

@test "a missing build directory is a usage error" {
    run -2 "$SCRIPT" "$BATS_TEST_TMPDIR/nothing"
    [[ "$output" == *"Missing build directory"* ]]
}
