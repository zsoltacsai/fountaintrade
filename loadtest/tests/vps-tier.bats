#!/usr/bin/env bats

setup() {
    SCRIPT=$BATS_TEST_DIRNAME/../vps-tier.sh
    export LT_TIERS_DIR=$BATS_TEST_TMPDIR/tiers
    export LT_MEMINFO=$BATS_TEST_TMPDIR/meminfo
}

meminfo() {
    printf 'MemTotal:       %s kB\nMemFree:         100000 kB\n' "$1" >"$LT_MEMINFO"
}

@test "an 8 GB, 4 vCPU machine gets a tier close to the vps-4c-8g tier, with every core shared with k6" {
    meminfo 8061952
    export LT_NPROC=4

    run "$SCRIPT"

    [ "$status" -eq 0 ]
    file=$LT_TIERS_DIR/vps-local.env
    grep -q '^LT_CPUSET=0-3$' "$file"
    grep -q '^LT_K6_CPUSET=0-3$' "$file"
    grep -q '^LT_WEB_MEM=256m$' "$file"
    grep -q '^LT_DB_FLUSH=1$' "$file"
    grep -q '^LT_FPM_CHILDREN=24$' "$file"
    app=$(sed -n 's/^LT_APP_MEM=\([0-9]*\)m$/\1/p' "$file")
    db=$(sed -n 's/^LT_DB_MEM=\([0-9]*\)m$/\1/p' "$file")
    buffer=$(sed -n 's/^LT_DB_BUFFER_POOL=\([0-9]*\)M$/\1/p' "$file")
    [ "$app" -ge 1900 ] && [ "$app" -le 2200 ]
    [ "$db" -ge 4300 ] && [ "$db" -le 4700 ]
    [ "$buffer" -lt "$db" ]
    [ $((app + db + 256)) -le $((7873 - 1024)) ]
}

@test "the php-fpm worker count follows the core count within its bounds" {
    meminfo 33554432
    export LT_NPROC=8
    run "$SCRIPT" big
    [ "$status" -eq 0 ]
    grep -q '^LT_FPM_CHILDREN=48$' "$LT_TIERS_DIR/big.env"

    meminfo 6291456
    export LT_NPROC=2
    run "$SCRIPT" small
    [ "$status" -eq 0 ]
    grep -q '^LT_FPM_CHILDREN=12$' "$LT_TIERS_DIR/small.env"
}

@test "a machine that is too small is refused and nothing is written" {
    meminfo 3145728
    export LT_NPROC=4

    run "$SCRIPT"

    [ "$status" -eq 75 ]
    [ ! -e "$LT_TIERS_DIR/vps-local.env" ]

    meminfo 8061952
    export LT_NPROC=1

    run "$SCRIPT"

    [ "$status" -eq 75 ]
}

@test "a dry run prints the tier and writes nothing" {
    meminfo 8061952
    export LT_NPROC=4

    run "$SCRIPT" --dry-run

    [ "$status" -eq 0 ]
    [[ $output == *"LT_CPUSET=0-3"* ]]
    [ ! -e "$LT_TIERS_DIR/vps-local.env" ]
}

@test "the generate and smoke tiers cannot be overwritten and names are validated" {
    meminfo 8061952
    export LT_NPROC=4

    run "$SCRIPT" generate
    [ "$status" -eq 64 ]

    run "$SCRIPT" smoke
    [ "$status" -eq 64 ]

    run "$SCRIPT" "../evil"
    [ "$status" -eq 64 ]
}

@test "an unknown option is a usage error" {
    run "$SCRIPT" --frobnicate
    [ "$status" -eq 64 ]
}

@test "the written tier passes the vps-500.sh cpu check on a machine of that size and not on a smaller one" {
    meminfo 8061952
    export LT_NPROC=4
    work=$BATS_TEST_TMPDIR/work
    mkdir -p "$work"
    cp "$BATS_TEST_DIRNAME/../vps-500.sh" "$work/"

    run "$SCRIPT"
    [ "$status" -eq 0 ]
    mkdir -p "$work/tiers"
    cp "$LT_TIERS_DIR/vps-local.env" "$work/tiers/"

    run "$work/vps-500.sh" vps-local --dry-run
    [ "$status" -eq 0 ]

    LT_NPROC=2 run "$work/vps-500.sh" vps-local --dry-run
    [ "$status" -eq 75 ]
}

@test "a meminfo without a MemTotal line is a clear 75 error and writes nothing" {
    printf 'MemFree:         100000 kB\n' >"$LT_MEMINFO"
    export LT_NPROC=4

    run "$SCRIPT"

    [ "$status" -eq 75 ]
    [[ $output == *"MemTotal"* ]]
    [ ! -e "$LT_TIERS_DIR/vps-local.env" ]
}

@test "a missing meminfo file is the same clear 75 error" {
    export LT_NPROC=4
    rm -f "$LT_MEMINFO"

    run "$SCRIPT"

    [ "$status" -eq 75 ]
    [[ $output == *"MemTotal"* ]]
}
