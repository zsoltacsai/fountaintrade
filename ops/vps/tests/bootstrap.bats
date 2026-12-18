#!/usr/bin/env bats

load helpers

@test "preflight passes on a prepared host" {
    run bootstrap preflight
    [ "$status" -eq 0 ]
    [[ $output == *"preflight: 0 failed"* ]]
}

@test "preflight fails without the docker compose plugin" {
    export STUB_NO_COMPOSE=1
    run bootstrap preflight
    [ "$status" -eq 1 ]
    [[ $output == *"FAIL  the docker compose plugin is missing"* ]]
}

@test "preflight fails when the docker daemon is unreachable" {
    export STUB_NO_DAEMON=1
    run bootstrap preflight
    [ "$status" -eq 1 ]
    [[ $output == *"the docker daemon is not reachable"* ]]
}

@test "preflight fails without systemd" {
    rmdir "$FT_ROOT/run/systemd/system"
    run bootstrap preflight
    [ "$status" -eq 1 ]
    [[ $output == *"systemd is not running"* ]]
}

@test "preflight fails when a project file is missing" {
    run bootstrap preflight --project-dir "$BATS_TEST_TMPDIR/empty"
    [ "$status" -eq 1 ]
    [[ $output == *"compose.prod.yaml is missing"* ]]
}

@test "preflight fails when run as a regular user" {
    unset FT_ALLOW_NON_ROOT
    if ((EUID == 0)); then
        skip "running as root"
    fi
    run bootstrap preflight
    [ "$status" -eq 1 ]
    [[ $output == *"run as root"* ]]
}

@test "install creates the directories with restrictive modes" {
    run bootstrap install
    [ "$status" -eq 0 ]
    [ "$(stat -c %a "$FT_ROOT/etc/fountaintrade")" = 750 ]
    [ "$(stat -c %a "$FT_ROOT/var/lib/fountaintrade")" = 700 ]
    [ "$(stat -c %a "$FT_ROOT/var/lib/fountaintrade/backups")" = 700 ]
}

@test "install copies the example configuration with the right modes" {
    run bootstrap install
    [ "$status" -eq 0 ]
    [ "$(stat -c %a "$FT_ROOT/etc/fountaintrade/deploy.env")" = 640 ]
    [ "$(stat -c %a "$FT_ROOT/etc/fountaintrade/backup.env")" = 600 ]
    [ "$(stat -c %a "$FT_ROOT/etc/fountaintrade/monitor.env")" = 640 ]
}

@test "install installs every unit and enables the timers and the agent" {
    run bootstrap install
    [ "$status" -eq 0 ]

    for unit in ft-deploy-agent.service ft-monitor.service ft-monitor.timer ft-backup-full.service ft-backup-full.timer ft-backup-binlog.service ft-backup-binlog.timer ft-backup-drill.service ft-backup-drill.timer; do
        [ -f "$FT_ROOT/etc/systemd/system/$unit" ]
    done

    grep -q '^systemctl daemon-reload' "$STUB_LOG"
    grep -q '^systemctl enable --now ft-deploy-agent.service' "$STUB_LOG"
    grep -q '^systemctl enable --now ft-monitor.timer' "$STUB_LOG"
    grep -q '^systemctl enable --now ft-backup-full.timer' "$STUB_LOG"
    grep -q '^systemctl enable --now ft-backup-binlog.timer' "$STUB_LOG"
    grep -q '^systemctl enable --now ft-backup-drill.timer' "$STUB_LOG"
    [ -f "$FT_ROOT/etc/logrotate.d/fountaintrade" ]
}

@test "install rewrites the project path in the units to the chosen directory" {
    run bootstrap install --project-dir "$PROJECT_HOME"
    [ "$status" -eq 0 ]
    grep -q "^ExecStart=$PROJECT_HOME/ops/deploy/ft-deploy agent" "$FT_ROOT/etc/systemd/system/ft-deploy-agent.service"
    ! grep -q '/opt/fountaintrade' "$FT_ROOT/etc/systemd/system/ft-monitor.service" || [ "$PROJECT_HOME" = /opt/fountaintrade ]
}

@test "install links the command line tools into /usr/local/bin" {
    run bootstrap install
    [ "$status" -eq 0 ]

    for tool in ft-deploy ft-backup ft-backup-report ft-monitor ft-tls ft-tenant-tls ft-bootstrap; do
        [ -L "$FT_ROOT/usr/local/bin/$tool" ]
        [ -x "$FT_ROOT/usr/local/bin/$tool" ]
    done

    [ "$(readlink "$FT_ROOT/usr/local/bin/ft-deploy")" = "$PROJECT_HOME/ops/deploy/ft-deploy" ]
}

@test "install does not overwrite an existing configuration file" {
    mkdir -p "$FT_ROOT/etc/fountaintrade"
    printf 'FT_KEEP=1\n' >"$FT_ROOT/etc/fountaintrade/deploy.env"
    run bootstrap install
    [ "$status" -eq 0 ]
    [ "$(cat "$FT_ROOT/etc/fountaintrade/deploy.env")" = "FT_KEEP=1" ]
}

@test "install is idempotent" {
    run bootstrap install
    [ "$status" -eq 0 ]
    first=$(find "$FT_ROOT" -type f -exec sha256sum {} + | sort)
    run bootstrap install
    [ "$status" -eq 0 ]
    second=$(find "$FT_ROOT" -type f -exec sha256sum {} + | sort)
    [ "$first" = "$second" ]
}

@test "install with --no-enable installs the units without enabling them" {
    run bootstrap install --no-enable
    [ "$status" -eq 0 ]
    [ -f "$FT_ROOT/etc/systemd/system/ft-monitor.timer" ]
    ! grep -q '^systemctl enable' "$STUB_LOG"
}

@test "install with --with-tls adds the renewal timer and the tls configuration" {
    run bootstrap install --with-tls
    [ "$status" -eq 0 ]
    [ -f "$FT_ROOT/etc/systemd/system/ft-tls-renew.timer" ]
    [ -f "$FT_ROOT/etc/systemd/system/ft-tls-renew.service" ]
    [ -f "$FT_ROOT/etc/fountaintrade/tls.env" ]
    [ -f "$FT_ROOT/etc/systemd/system/ft-tenant-tls-renew.timer" ]
    [ -f "$FT_ROOT/etc/systemd/system/ft-tenant-tls-renew.service" ]
    grep -q '^systemctl enable --now ft-tls-renew.timer' "$STUB_LOG"
    grep -q '^systemctl enable --now ft-tenant-tls-renew.timer' "$STUB_LOG"
}

@test "install without --with-tls leaves the renewal timer out" {
    run bootstrap install
    [ "$status" -eq 0 ]
    [ ! -e "$FT_ROOT/etc/systemd/system/ft-tls-renew.timer" ]
    [ ! -e "$FT_ROOT/etc/systemd/system/ft-tenant-tls-renew.timer" ]
}

@test "install --dry-run changes nothing" {
    run bootstrap install --dry-run
    [ "$status" -eq 0 ]
    [[ $output == *"would create"* ]]
    [ ! -e "$FT_ROOT/etc/fountaintrade" ]
    [ ! -e "$FT_ROOT/etc/systemd/system/ft-monitor.timer" ]
    [ ! -s "$STUB_LOG" ] || ! grep -q '^systemctl' "$STUB_LOG"
}

@test "secrets creates app.env with mode 600 and does not print the values" {
    run bootstrap secrets
    [ "$status" -eq 0 ]
    target=$FT_ROOT/etc/fountaintrade/app.env
    [ "$(stat -c %a "$target")" = 600 ]
    grep -q '^APP_KEY=base64:' "$target"
    grep -Eq '^DB_PASSWORD=[0-9a-f]{48}$' "$target"
    grep -Eq '^REDIS_PASSWORD=[0-9a-f]{48}$' "$target"
    password=$(sed -n 's/^DB_PASSWORD=//p' "$target")
    [[ $output != *"$password"* ]]
    key=$(sed -n 's/^APP_KEY=//p' "$target")
    [[ $output != *"$key"* ]]
}

@test "secrets pins the passkey handle secret to the initial application key" {
    run bootstrap secrets
    [ "$status" -eq 0 ]
    target=$FT_ROOT/etc/fountaintrade/app.env
    key=$(sed -n 's/^APP_KEY=//p' "$target")
    [ -n "$key" ]
    [ "$(sed -n 's/^PASSKEYS_USER_HANDLE_SECRET=//p' "$target")" = "$key" ]
}

@test "secrets never overwrites an existing app.env" {
    mkdir -p "$FT_ROOT/etc/fountaintrade"
    printf 'APP_KEY=base64:mine\n' >"$FT_ROOT/etc/fountaintrade/app.env"
    run bootstrap secrets
    [ "$status" -eq 0 ]
    [ "$(cat "$FT_ROOT/etc/fountaintrade/app.env")" = "APP_KEY=base64:mine" ]
}

@test "secrets generates different values on every run" {
    run bootstrap secrets
    first=$(sed -n 's/^DB_ROOT_PASSWORD=//p' "$FT_ROOT/etc/fountaintrade/app.env")
    rm "$FT_ROOT/etc/fountaintrade/app.env"
    run bootstrap secrets
    second=$(sed -n 's/^DB_ROOT_PASSWORD=//p' "$FT_ROOT/etc/fountaintrade/app.env")
    [ "$first" != "$second" ]
}

@test "check-env lists the variables that are still empty, by name only" {
    run bootstrap secrets
    run bootstrap check-env
    [ "$status" -eq 1 ]
    [[ $output == *"FAIL  APP_URL is empty or missing"* ]]
    [[ $output == *"FAIL  AWS_BUCKET is empty or missing"* ]]
    [[ $output == *"ok    APP_KEY is set"* ]]
    password=$(sed -n 's/^DB_PASSWORD=//p' "$FT_ROOT/etc/fountaintrade/app.env")
    [[ $output != *"$password"* ]]
}

@test "check-env passes when every required variable is set and the file is private" {
    run bootstrap secrets
    target=$FT_ROOT/etc/fountaintrade/app.env
    for variable in APP_URL AWS_ACCESS_KEY_ID AWS_SECRET_ACCESS_KEY AWS_DEFAULT_REGION AWS_BUCKET AWS_ENDPOINT UPDATE_REQUEST_SIGNING_KEY; do
        sed -i "s#^$variable=.*#$variable=value#" "$target"
    done
    run bootstrap check-env
    [ "$status" -eq 0 ]
    [[ $output == *"check-env: complete"* ]]
}

@test "check-env rejects an app.env that is not mode 600" {
    run bootstrap secrets
    target=$FT_ROOT/etc/fountaintrade/app.env
    for variable in APP_URL AWS_ACCESS_KEY_ID AWS_SECRET_ACCESS_KEY AWS_DEFAULT_REGION AWS_BUCKET AWS_ENDPOINT; do
        sed -i "s#^$variable=.*#$variable=value#" "$target"
    done
    chmod 644 "$target"
    run bootstrap check-env
    [ "$status" -eq 1 ]
    [[ $output == *"must be mode 600"* ]]
}

@test "check-env flags the OWNER placeholder left in deploy.env" {
    run bootstrap install --no-enable
    run bootstrap secrets
    run bootstrap check-env
    [ "$status" -eq 1 ]
    [[ $output == *"OWNER placeholder"* ]]
}

@test "check-env fails when app.env does not exist" {
    run bootstrap check-env
    [ "$status" -eq 1 ]
    [[ $output == *"does not exist"* ]]
}

@test "status reports installed units and configuration files" {
    run bootstrap install
    run bootstrap status
    [ "$status" -eq 0 ]
    [[ $output == *"ft-monitor.timer"*"enabled"* ]]
    [[ $output == *"ft-tls-renew.timer"*"missing"* ]]
    [[ $output == *"deploy.env"*"present"* ]]
    [[ $output == *"app.env"*"missing"* ]]
}

@test "status prints a disabled unit once even when systemctl exits non-zero (real systemctl does)" {
    run bootstrap install --no-enable
    export STUB_UNIT_STATE=disabled
    run bootstrap status
    [ "$status" -eq 0 ]
    [ "$(grep -c '^ft-monitor.timer ' <<<"$output")" -eq 1 ]
    [[ $output == *"ft-monitor.timer"*"disabled"* ]]
    [ "$(grep -c '^disabled$' <<<"$output")" -eq 0 ]
}

@test "an unknown command and an unknown option are usage errors" {
    run bootstrap frobnicate
    [ "$status" -eq 2 ]
    run bootstrap install --frobnicate
    [ "$status" -eq 2 ]
}

project_copy() {
    local directory=$1

    mkdir -p "$directory"
    cp "$PROJECT_HOME/compose.prod.yaml" "$directory/"
    cp -r "$PROJECT_HOME/ops" "$directory/ops"
}

@test "a unit that cannot be enabled is counted, the others are still enabled, and the exit code is 1" {
    export STUB_SYSTEMCTL_FAIL=ft-monitor.timer

    run bootstrap install

    [ "$status" -eq 1 ]
    [[ $output == *"FAIL  systemctl enable --now ft-monitor.timer failed"* ]]
    grep -q 'systemctl enable --now ft-deploy-agent.service' "$STUB_LOG"
    grep -q 'systemctl enable --now ft-backup-full.timer' "$STUB_LOG"
    grep -q 'systemctl enable --now ft-backup-drill.timer' "$STUB_LOG"
}

@test "a failing daemon-reload is reported" {
    export STUB_SYSTEMCTL_FAIL=daemon-reload

    run bootstrap install

    [ "$status" -eq 1 ]
    [[ $output == *"FAIL  systemctl daemon-reload failed"* ]]
}

@test "the project path is written into the units literally, whatever characters it has" {
    directory=$BATS_TEST_TMPDIR'/we#ird&dir\x'
    project_copy "$directory"

    run bootstrap install --no-enable --project-dir "$directory"

    [ "$status" -eq 0 ]
    grep -qF "ExecStart=$directory/ops/deploy/ft-deploy agent" "$FT_ROOT/etc/systemd/system/ft-deploy-agent.service"
    ! grep -qF '/opt/fountaintrade' "$FT_ROOT/etc/systemd/system/ft-deploy-agent.service"
}

@test "a percent sign in the project path is escaped for systemd" {
    directory=$BATS_TEST_TMPDIR/pct%dir
    project_copy "$directory"

    run bootstrap install --no-enable --project-dir "$directory"

    [ "$status" -eq 0 ]
    grep -qF "ExecStart=$BATS_TEST_TMPDIR/pct%%dir/ops/deploy/ft-deploy agent" "$FT_ROOT/etc/systemd/system/ft-deploy-agent.service"
}

@test "a project path with whitespace is refused" {
    directory="$BATS_TEST_TMPDIR/with space"
    project_copy "$directory"

    run bootstrap install --no-enable --project-dir "$directory"

    [ "$status" -eq 1 ]
    [[ $output == *"without whitespace or control characters"* ]]
}

@test "status says the update agent is running when its unit is enabled and active" {
    run bootstrap install
    run bootstrap status

    [ "$status" -eq 0 ]
    [[ $output == *"update agent: running (ft-deploy-agent.service is enabled, active)"* ]]
}

@test "status says the update agent is not running when it was installed with --no-enable, and how to start it" {
    run bootstrap install --no-enable
    export STUB_UNIT_STATE=disabled STUB_UNIT_ACTIVE=inactive

    run bootstrap status

    [ "$status" -eq 0 ]
    [[ $output == *"update agent: NOT RUNNING (ft-deploy-agent.service: disabled, inactive)"* ]]
    [[ $output == *"systemctl enable --now ft-deploy-agent.service"* ]]
}

@test "status reports an agent whose unit is not installed" {
    run bootstrap status

    [[ $output == *"update agent: NOT RUNNING (ft-deploy-agent.service: missing, "* ]]
}

@test "status does not start or enable anything" {
    run bootstrap install --no-enable
    export STUB_UNIT_STATE=disabled STUB_UNIT_ACTIVE=inactive
    : >"$STUB_LOG"

    run bootstrap status

    ! grep -qE '^systemctl (enable|start|restart|try-restart)' "$STUB_LOG"
}

@test "check-env warns about an agent that is not running without failing" {
    run bootstrap secrets
    target=$FT_ROOT/etc/fountaintrade/app.env
    for variable in APP_URL AWS_ACCESS_KEY_ID AWS_SECRET_ACCESS_KEY AWS_DEFAULT_REGION AWS_BUCKET AWS_ENDPOINT UPDATE_REQUEST_SIGNING_KEY; do
        sed -i "s#^$variable=.*#$variable=value#" "$target"
    done
    export STUB_UNIT_STATE=disabled STUB_UNIT_ACTIVE=inactive

    run bootstrap check-env

    [ "$status" -eq 0 ]
    [[ $output == *"warn  the update agent ft-deploy-agent.service is not enabled and running"* ]]
    [[ $output == *"no update agent heartbeat"* ]]
}

@test "check-env stays silent about the agent when it runs" {
    run bootstrap install
    sed -i "s#ghcr.io/OWNER/#ghcr.io/acme/#; s#github.com/OWNER/#github.com/acme/#; s#=OWNER/#=acme/#" "$FT_ROOT/etc/fountaintrade/deploy.env"
    run bootstrap secrets
    target=$FT_ROOT/etc/fountaintrade/app.env
    for variable in APP_URL AWS_ACCESS_KEY_ID AWS_SECRET_ACCESS_KEY AWS_DEFAULT_REGION AWS_BUCKET AWS_ENDPOINT UPDATE_REQUEST_SIGNING_KEY; do
        sed -i "s#^$variable=.*#$variable=value#" "$target"
    done

    run bootstrap check-env

    [ "$status" -eq 0 ]
    [[ $output != *"update agent"* ]]
}
