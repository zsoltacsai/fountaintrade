#!/usr/bin/env bats

bats_require_minimum_version 1.5.0

setup() {
    SCRIPT=$(cd -- "$BATS_TEST_DIRNAME/.." && pwd)/check-private-api-concealment.sh
    TREE=$BATS_TEST_TMPDIR/tree
    mkdir -p "$TREE/public/build/assets" "$TREE/resources/js/routes" "$TREE/resources/js/actions"
    printf 'const a = "/app/invoicing";\n' >"$TREE/public/build/assets/app.js"
    printf 'export const x = 1;\n' >"$TREE/resources/js/routes/index.ts"
}

@test "a clean build passes" {
    run "$SCRIPT" --root "$TREE"
    [ "$status" -eq 0 ]
    [[ "$output" == *"OK: 1 director"* ]]
}

@test "a private api path in the build fails" {
    printf 'fetch("/api/private/v1/self")\n' >"$TREE/public/build/assets/leak.js"
    run -1 "$SCRIPT" --root "$TREE"
    [[ "$output" == *'"api/private" found in:'* ]]
    [[ "$output" == *"leak.js"* ]]
}

@test "generated routes are not scanned by default but can be passed explicitly" {
    printf 'export const url = "/api/private/v1/invoices";
' >"$TREE/resources/js/actions/leak.ts"
    run "$SCRIPT" --root "$TREE"
    [ "$status" -eq 0 ]
    run -1 "$SCRIPT" --root "$TREE" resources/js/actions
    [[ "$output" == *"resources/js/actions/leak.ts"* ]]
}

@test "the hidden flag name in the build fails" {
    printf '["invoicing.private-api"]\n' >"$TREE/public/build/assets/flags.js"
    run -1 "$SCRIPT" --root "$TREE"
    [[ "$output" == *'"invoicing.private-api" found in:'* ]]
}

@test "a missing build directory fails" {
    rm -r "$TREE/public/build"
    run -1 "$SCRIPT" --root "$TREE"
    [[ "$output" == *"build the frontend first"* ]]
}

@test "an empty build directory fails" {
    rm -r "$TREE/public/build/assets"
    run -1 "$SCRIPT" --root "$TREE"
    [[ "$output" == *"has no files"* ]]
}

@test "explicit directories are scanned and must exist" {
    run -1 "$SCRIPT" --root "$TREE" nowhere
    [[ "$output" == *"nowhere does not exist"* ]]
}

@test "a custom needle is honoured" {
    printf 'secret-marker\n' >"$TREE/public/build/assets/app.js"
    run -1 "$SCRIPT" --root "$TREE" --needle secret-marker
    [[ "$output" == *'"secret-marker" found in:'* ]]
}
