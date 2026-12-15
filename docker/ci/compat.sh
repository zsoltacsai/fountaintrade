#!/bin/sh
set -eu

WORK_DIR=${FT_COMPAT_WORK_DIR:-/tmp/ft-compat/work}
BASE_DIR=$WORK_DIR/base
BASE_REF=${FT_COMPAT_BASE_REF:-}
PREPARED_DIR=${FT_COMPAT_BASE_DIR:-}
FORCE=${FT_COMPAT_FORCE:-0}
SMOKE_PORT=${FT_COMPAT_SMOKE_PORT:-8089}
SUMMARY=${FT_COMPAT_SUMMARY:-}
MODE=${FT_COMPAT_MODE:-run}
OUTPUT=${FT_COMPAT_OUTPUT:-}
SHARD=${FT_CI_SHARD:-}
ROOT_DIR=$PWD
BASE_SOURCE=""
if [ "$MODE" = resolve ] && [ -z "$OUTPUT" ]; then
    printf 'FT_COMPAT_MODE=resolve needs FT_COMPAT_OUTPUT\n' >&2
    exit 64
fi
CHANGE_PATTERN='^(database/migrations/|modules/[^/]+/database/migrations/|release-manifest\.json$|app/Database/|app/Deploy/|app/Console/Commands/|config/deploy\.php$|docker/ci/compat\.sh$)'

say() {
    printf '\n==> compat: %s\n' "$*"
}

summary() {
    printf '%s\n' "$*"
    if [ -n "$SUMMARY" ]; then
        printf '%s\n' "$*" >>"$SUMMARY"
    fi
}

skip() {
    printf '::warning title=compat skipped::%s\n' "$1"
    summary "compat: SKIPPED: $1"
    if [ "$MODE" = resolve ]; then
        printf 'compat=false\n' >>"$OUTPUT"
    fi
    exit 0
}

fail() {
    printf '::error title=compat failed::%s\n' "$*"
    summary "compat: FAILED: $*"
    exit 1
}

git_() {
    git -c safe.directory='*' "$@"
}

resolve_base() {
    if [ -n "$PREPARED_DIR" ]; then
        [ -d "$PREPARED_DIR" ] || fail "FT_COMPAT_BASE_DIR is not a directory: $PREPARED_DIR"
        BASE_REF=${BASE_REF:-prepared}
        BASE_SOURCE="prepared on the host (FT_COMPAT_BASE_DIR)"
        summary "compat: base $BASE_REF ($BASE_SOURCE)"
        return 0
    fi

    if ! git_ rev-parse --git-dir >/dev/null 2>&1; then
        [ "$MODE" != resolve ] || fail "the git history is not reachable, so the previous release cannot be resolved"
        skip "the git history is not reachable in this container (a git worktree); run scripts/ci-compat.sh on the host"
    fi

    if [ -n "$BASE_REF" ]; then
        BASE_SOURCE="FT_COMPAT_BASE_REF"
    else
        BASE_REF=$(git_ describe --tags --abbrev=0 --match 'v[0-9]*' HEAD^ 2>/dev/null || true)
        BASE_SOURCE="the latest v* tag before HEAD"
    fi
    if [ -z "$BASE_REF" ]; then
        if ! git_ rev-parse --verify --quiet origin/main >/dev/null; then
            fail "cannot find the previous release: no v* tag and no origin/main (the checkout needs fetch-depth: 0)"
        fi
        BASE_REF=$(git_ merge-base origin/main HEAD)
        BASE_SOURCE="merge-base origin/main HEAD"
        if [ "$BASE_REF" = "$(git_ rev-parse HEAD)" ]; then
            BASE_REF=$(git_ rev-parse HEAD^)
            BASE_SOURCE="HEAD^ (HEAD is on origin/main)"
        fi
    fi

    printf '::notice title=compat base::%s from %s\n' "$BASE_REF" "$BASE_SOURCE"
    summary "compat: base $BASE_REF ($BASE_SOURCE), HEAD $(git_ rev-parse HEAD)"

    if [ "$FORCE" != 1 ] && ! git_ diff --name-only "$BASE_REF" HEAD | grep -Eq "$CHANGE_PATTERN"; then
        skip "no migration change since $BASE_REF; the probe did not run"
    fi

    if [ "$MODE" = resolve ]; then
        printf 'compat=true\ncompat_base=%s\n' "$(git_ rev-parse --verify "$BASE_REF^{commit}")" >>"$OUTPUT"
        exit 0
    fi
}

extract_base() {
    say "previous release: $BASE_REF"
    rm -rf "$WORK_DIR"
    mkdir -p "$BASE_DIR"

    if [ -n "$PREPARED_DIR" ]; then
        cp -a "$PREPARED_DIR/." "$BASE_DIR/"
    else
        git_ archive "$BASE_REF" | tar -x -C "$BASE_DIR"
    fi

    cp "$BASE_DIR/.env.example" "$BASE_DIR/.env"
    say "composer install for $BASE_REF"
    (cd "$BASE_DIR" && composer install --no-interaction --no-progress --prefer-dist --quiet)
}

contract_names() {
    for directory in "$1"/database/migrations/contract "$1"/modules/*/database/migrations/contract; do
        [ -d "$directory" ] || continue
        for file in "$directory"/*_*.php; do
            [ -f "$file" ] && basename "$file"
        done
    done | sort
}

new_contract_migrations() {
    contract_names "$PWD" >"$WORK_DIR/contracts.new"
    contract_names "$BASE_DIR" >"$WORK_DIR/contracts.base"
    comm -23 "$WORK_DIR/contracts.new" "$WORK_DIR/contracts.base"
}

base_smoke() {
    if ! (cd "$BASE_DIR" && php artisan list --raw 2>/dev/null | grep -q '^ft:smoke '); then
        say "the previous release has no ft:smoke; smoke test skipped"
        return 0
    fi

    printf 'http://127.0.0.1:5173' >"$BASE_DIR/public/hot"
    (cd "$BASE_DIR" && HEALTH_STORAGE_DISK=local exec php artisan serve --host=127.0.0.1 --port="$SMOKE_PORT" --no-reload >"$WORK_DIR/serve.log" 2>&1) &
    server=$!

    attempt=0
    # shellcheck disable=SC2016
    until php -r 'exit(@file_get_contents($argv[1]) === false ? 1 : 0);' "http://127.0.0.1:$SMOKE_PORT/up" 2>/dev/null; do
        attempt=$((attempt + 1))
        if [ "$attempt" -ge 30 ]; then
            kill "$server" 2>/dev/null || true
            fail "the previous release did not start on the new schema"
        fi
        sleep 1
    done

    status=0
    (cd "$BASE_DIR" && HEALTH_STORAGE_DISK=local php artisan ft:smoke --url="http://127.0.0.1:$SMOKE_PORT" --no-interaction) || status=$?
    kill "$server" 2>/dev/null || true
    wait "$server" 2>/dev/null || true
    rm -f "$BASE_DIR/public/hot"

    [ "$status" -eq 0 ] || fail "the smoke test of $BASE_REF fails on the $1 schema"
}

probe() {
    phase=$1

    say "new schema ($phase) from this tree"
    php artisan migrate:fresh --force --no-interaction
    if [ "$phase" = contract ]; then
        php artisan ft:migrate --contract --all --no-interaction
    fi

    say "schema dump of the $phase schema for $BASE_REF"
    (cd "$BASE_DIR" && rm -f database/schema/*-schema.sql && php artisan schema:dump --no-interaction)

    say "smoke test of $BASE_REF on the $phase schema"
    base_smoke "$phase"

    say "test suite of $BASE_REF on the $phase schema${SHARD:+ (shard $SHARD)}"
    base_tests || fail "the test suite of $BASE_REF fails on the $phase schema"
}

base_tests() {
    if [ -z "$SHARD" ]; then
        (cd "$BASE_DIR" && php artisan test)
        return
    fi

    sh "$ROOT_DIR/docker/ci/ensure-bucket.sh"
    php "$ROOT_DIR/docker/ci/phpunit-shard.php" --root="$BASE_DIR" --shard="$SHARD" --out=phpunit.shard.xml || return 1
    (cd "$BASE_DIR" && php vendor/bin/phpunit --configuration=phpunit.shard.xml --do-not-cache-result)
}

resolve_base
extract_base
probe expand

if [ -n "$(new_contract_migrations)" ]; then
    say "new contract migrations: $(new_contract_migrations | paste -sd' ' -)"
    probe contract
else
    say "no new contract migration; the contract schema equals the expand schema"
fi

say "the previous release ($BASE_REF) passes on the new schema"
summary "compat: PASSED: $BASE_REF passes its smoke test and test suite on the new schema"
