#!/bin/sh
set -eu

php_ready=0
node_ready=0
shard=${FT_CI_SHARD:-}

section() {
    printf '\n==> %s\n' "$1"
}

php_dependencies() {
    if [ "$php_ready" -eq 0 ]; then
        if [ ! -f .env ]; then
            section 'cp .env.example .env'
            cp .env.example .env
        fi
        section 'composer validate'
        composer validate --strict --no-check-publish
        section 'composer install'
        composer install --no-interaction --no-progress --prefer-dist
        php_ready=1
    fi
}

node_dependencies() {
    if [ "$node_ready" -eq 0 ]; then
        section 'npm ci'
        npm ci --no-audit --no-fund
        node_ready=1
    fi
}

lint() {
    php_dependencies
    section 'pint --test'
    vendor/bin/pint --test
    section 'composer audit'
    composer audit --locked --no-interaction
    section 'i18n translation keys'
    php artisan ft:i18n:check --no-interaction
    section 'phpunit shards cover every test file exactly once'
    php docker/ci/phpunit-shard.php --verify="${FT_CI_SHARDS:-2}"
    section 'AGENTS.md size (Codex 32 KiB chain)'
    sh scripts/check-agents-size.sh
    section 'handoff log entries and frozen archives'
    sh scripts/check-handoff-log.sh
    if [ -n "${FT_RELEASE_TAG:-}" ]; then
        section "release manifest lists ${FT_RELEASE_TAG}"
        php artisan ft:release:manifest "${FT_RELEASE_TAG}" --check --no-interaction
    fi
}

static_analysis() {
    php_dependencies
    section 'phpstan (larastan + phpat architecture rules)'
    vendor/bin/phpstan analyse --memory-limit=1G --no-progress
}

tests() {
    php_dependencies
    if [ -n "$shard" ]; then
        section 'migrate:fresh (a shard may start with a test that does not migrate)'
        php artisan migrate:fresh --force --no-interaction
        section 'object store bucket (created by whichever s3 test runs first in a full run)'
        sh docker/ci/ensure-bucket.sh
        section "phpunit shard $shard"
        php docker/ci/phpunit-shard.php --shard="$shard" --out=phpunit.shard.xml
        vendor/bin/phpunit --configuration=phpunit.shard.xml --do-not-cache-result
    else
        section 'phpunit'
        php artisan test
    fi
}

bats_directories='ops/backup/tests ops/deploy/tests ops/vps/tests loadtest/tests ops/release/tests ops/monitor/tests scripts/tests docker/php/tests'

shard_bats_directories() {
    if [ -z "$shard" ]; then
        printf '%s' "$bats_directories"
        return 0
    fi

    index=${shard%/*}
    count=${shard#*/}
    position=0
    selected=''
    for directory in $bats_directories; do
        if [ $((position % count + 1)) -eq "$index" ]; then
            selected="$selected $directory"
        fi
        position=$((position + 1))
    done
    printf '%s' "$selected"
}

shellchecks() {
    section 'shellcheck (deployer, backup, release, monitor, load test, hooks, simulation, compatibility probe)'
    shellcheck -x -P ops/deploy ops/deploy/ft-deploy ops/deploy/hooks/*.sh ops/deploy/tests/stubs/* docker/php/entrypoint-prod.sh docker/ci/compat.sh docker/ci/ensure-bucket.sh scripts/ci-compat.sh scripts/check-agents-size.sh scripts/check-private-api-concealment.sh scripts/ci-plan.sh scripts/ci-shards.sh scripts/ci-down.sh scripts/ci-gate.sh scripts/ci-retry.sh
    shellcheck -x -P docker/php docker/php/ft-worker docker/php/tests/stubs/*
    shellcheck -x -P scripts scripts/check-handoff-log.sh scripts/handoff-log-build.sh scripts/lib/handoff-log.sh
    shellcheck -x -P ops/backup ops/backup/ft-backup ops/backup/ft-backup-report ops/backup/tools/ft-backup-tools ops/backup/tests/stubs/*
    shellcheck -x -P ops/deploy-sim ops/deploy-sim/e2e.sh ops/deploy-sim/backup-e2e.sh
    shellcheck -x -P ops/release ops/release/ft-release ops/release/tests/helpers.bash
    shellcheck -x -P ops/monitor ops/monitor/ft-monitor ops/monitor/ft-alert-webhook ops/monitor/tests/helpers.bash ops/monitor/tests/stubs/*
    shellcheck -x -P ops/vps ops/vps/ft-bootstrap ops/vps/ft-tls ops/vps/ft-tenant-tls ops/vps/tests/helpers.bash ops/vps/tests/stubs/*
    shellcheck -x -P loadtest loadtest/verdict.sh loadtest/vps-500.sh loadtest/vps-tier.sh
}

deploy_scripts() {
    if [ -z "$shard" ] || [ "${shard%/*}" = "${shard#*/}" ]; then
        shellchecks
    fi
    directories=$(shard_bats_directories)
    if [ -n "$directories" ]; then
        section "bats ($directories)"
        # shellcheck disable=SC2086
        bats $directories
    fi
}

compat() {
    php_dependencies
    section 'compat (the previous release on the new schema)'
    sh docker/ci/compat.sh
}

frontend() {
    php_dependencies
    node_dependencies
    section 'vite build'
    npm run build
    section 'vp check'
    npm run check
    section 'vue-tsc'
    npm run types:check
    section 'vitest (POS terminal)'
    npm run test:js
    section 'private API concealment (built frontend)'
    sh scripts/check-private-api-concealment.sh
}

run_step() {
    case "$1" in
        lint) lint ;;
        static) static_analysis ;;
        tests) tests ;;
        frontend) frontend ;;
        deploy) deploy_scripts ;;
        compat) compat ;;
        all)
            lint
            static_analysis
            tests
            frontend
            deploy_scripts
            compat
            ;;
        *)
            printf 'Unknown CI step: %s (expected: lint, static, tests, frontend, deploy, compat, all)\n' "$1" >&2
            exit 64
            ;;
    esac
}

if [ "$#" -eq 0 ]; then
    set -- all
fi

for step in "$@"; do
    run_step "$step"
done

section 'CI passed'
