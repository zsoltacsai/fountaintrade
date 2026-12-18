#!/usr/bin/env bats

bats_require_minimum_version 1.5.0

load helpers

ghcr_setup() {
    export FT_APP_REPOSITORY=ghcr.io/acme/fountaintrade-app
    export FT_WEB_REPOSITORY=ghcr.io/acme/fountaintrade-web
    export FT_GHCR_TOKEN_FILE=$BATS_TEST_TMPDIR/ghcr-read.token
    export STUB_LOGIN_STDIN=$BATS_TEST_TMPDIR/login-stdin
    export STUB_CONFIG_LOG=$BATS_TEST_TMPDIR/config.log
    printf 'ghp_registry_secret_value\n' >"$FT_GHCR_TOKEN_FILE"
    chmod 600 "$FT_GHCR_TOKEN_FILE"
    : >"$STUB_CONFIG_LOG"
}

first_line() {
    grep -nF -- "$1" "$STUB_LOG" | head -n 1 | cut -d: -f1
}

@test "the deploy logs in to ghcr.io from the token file before the first pull" {
    ghcr_setup
    installed_at 2.0.1

    run ft deploy 2.0.2

    [ "$status" -eq 0 ]
    docker_called "login ghcr.io --username acme --password-stdin"
    [ "$(cat "$STUB_LOGIN_STDIN")" = ghp_registry_secret_value ]
    [ "$(first_line "login ghcr.io")" -lt "$(first_line "pull --quiet")" ]
    docker_called "pull --quiet ghcr.io/acme/fountaintrade-app:2.0.2"
    grep -q '"step":"registry","status":"ok"' "$FT_STATE_DIR/deploy.log"
}

@test "the token never reaches a command line, the log, the status files or the output" {
    ghcr_setup
    installed_at 2.0.1

    run ft deploy 2.0.2

    [ "$status" -eq 0 ]
    [[ $output != *ghp_registry_secret_value* ]]
    run grep -rF ghp_registry_secret_value "$STUB_LOG" "$FT_STATE_DIR"
    [ "$status" -eq 1 ]
}

@test "the login and the pull use a private docker configuration that is removed afterwards" {
    ghcr_setup
    installed_at 2.0.1

    run ft deploy 2.0.2

    [ "$status" -eq 0 ]
    config=$(awk '$1 == "pull" {print $2; exit}' "$STUB_CONFIG_LOG")
    [[ $config == "$FT_STATE_DIR"/docker-config.* ]]
    [ ! -e "$config" ]
    [ -z "$(find "$FT_STATE_DIR" -maxdepth 1 -name 'docker-config.*')" ]
    run awk '$1 == "compose" && $2 != "" {found = 1} END {exit !found}' "$STUB_CONFIG_LOG"
    [ "$status" -eq 1 ]
}

@test "FT_GHCR_USER overrides the owner taken from the image reference" {
    ghcr_setup
    export FT_GHCR_USER=robot-reader
    installed_at 2.0.1

    run ft deploy 2.0.2

    [ "$status" -eq 0 ]
    docker_called "login ghcr.io --username robot-reader --password-stdin"
}

@test "a registry other than ghcr.io is never logged in to" {
    ghcr_setup
    export FT_APP_REPOSITORY=registry.test/fountaintrade-app
    export FT_WEB_REPOSITORY=registry.test/fountaintrade-web
    installed_at 2.0.1

    run ft deploy 2.0.2

    [ "$status" -eq 0 ]
    docker_not_called " login "
}

@test "a missing token file means no login, and the deploy still goes ahead for a public image" {
    ghcr_setup
    rm "$FT_GHCR_TOKEN_FILE"
    installed_at 2.0.1

    run ft deploy 2.0.2

    [ "$status" -eq 0 ]
    docker_not_called " login "
    grep -q '"step":"registry","status":"skipped"' "$FT_STATE_DIR/deploy.log"
}

@test "an unauthorized pull without a token file names the file to create" {
    ghcr_setup
    rm "$FT_GHCR_TOKEN_FILE"
    installed_at 2.0.1
    export STUB_PULL_ERROR="Error response from daemon: unauthorized: authentication required"

    run ft deploy 2.0.2

    [ "$status" -eq 3 ]
    grep -q "cannot pull ghcr.io/acme/fountaintrade-app:2.0.2: the registry requires authentication. no registry token file at $FT_GHCR_TOKEN_FILE" "$FT_STATE_DIR/deploy.log"
}

@test "a pull the registry refuses despite the token says the token has no access or expired" {
    ghcr_setup
    installed_at 2.0.1
    export STUB_PULL_ERROR="Error response from daemon: denied: permission_denied: read_package"

    run ft deploy 2.0.2

    [ "$status" -eq 3 ]
    grep -q "the registry refused the token in $FT_GHCR_TOKEN_FILE" "$FT_STATE_DIR/deploy.log"
    run grep -rF ghp_registry_secret_value "$FT_STATE_DIR"
    [ "$status" -eq 1 ]
    [ -z "$(find "$FT_STATE_DIR" -maxdepth 1 -name 'docker-config.*')" ]
}

@test "a rejected login is refused with a message about the token, and nothing is pulled" {
    ghcr_setup
    installed_at 2.0.1
    export STUB_LOGIN_FAIL=1

    run ft deploy 2.0.2

    [ "$status" -eq 3 ]
    grep -q "login to ghcr.io as acme failed: the token in $FT_GHCR_TOKEN_FILE is expired" "$FT_STATE_DIR/deploy.log"
    docker_not_called "pull --quiet"
    [ -z "$(find "$FT_STATE_DIR" -maxdepth 1 -name 'docker-config.*')" ]
}

@test "an empty token file is refused with a message" {
    ghcr_setup
    installed_at 2.0.1
    : >"$FT_GHCR_TOKEN_FILE"

    run ft deploy 2.0.2

    [ "$status" -eq 3 ]
    grep -q "the registry token file $FT_GHCR_TOKEN_FILE is empty" "$FT_STATE_DIR/deploy.log"
    docker_not_called " login "
}

@test "an unreadable token file is refused with a message" {
    [ "$(id -u)" -ne 0 ] || skip "root reads every file"
    ghcr_setup
    installed_at 2.0.1
    chmod 000 "$FT_GHCR_TOKEN_FILE"

    run ft deploy 2.0.2

    [ "$status" -eq 3 ]
    grep -q "is not readable by" "$FT_STATE_DIR/deploy.log"
}

@test "the first installation logs in as well" {
    ghcr_setup

    run ft install 2.0.1

    [ "$status" -eq 0 ]
    docker_called "login ghcr.io --username acme --password-stdin"
    docker_called "pull --quiet ghcr.io/acme/fountaintrade-web:2.0.1"
}

@test "the login happens once per run even though two images are pulled" {
    ghcr_setup
    installed_at 2.0.1

    run ft deploy 2.0.2

    [ "$status" -eq 0 ]
    [ "$(grep -c ' --password-stdin' "$STUB_LOG")" -eq 1 ]
}
