#!/usr/bin/env bats

setup() {
    # shellcheck source=../lib/retention.sh
    source "$BATS_TEST_DIRNAME/../lib/retention.sh"
}

daily_ids() {
    local i
    for ((i = 0; i < $1; i++)); do
        date -u -d "2026-11-28 $i days ago" +%Y%m%dT023000Z
    done
}

@test "seven daily, four weekly and twelve monthly backups are kept from a year of daily backups" {
    run retention_keep 7 4 12 < <(daily_ids 400)

    [ "$status" -eq 0 ]
    kept=$(printf '%s\n' "$output" | sort | paste -sd' ' -)
    expected="20251231T023000Z 20260131T023000Z 20260228T023000Z 20260331T023000Z 20260430T023000Z 20260531T023000Z 20260630T023000Z 20260731T023000Z 20260831T023000Z 20260930T023000Z 20261031T023000Z 20261108T023000Z 20261115T023000Z 20261122T023000Z 20261123T023000Z 20261124T023000Z 20261125T023000Z 20261126T023000Z 20261127T023000Z 20261128T023000Z"
    [ "$kept" = "$expected" ]
}

@test "only the latest backup of a day counts for that day" {
    run retention_keep 2 0 0 <<'IDS'
20261128T120000Z
20261128T020000Z
20261127T230000Z
20261127T010000Z
20261126T010000Z
IDS

    [ "$status" -eq 0 ]
    [ "$(paste -sd' ' - <<<"$output")" = "20261128T120000Z 20261127T230000Z" ]
}

@test "the newest backup is always kept and invalid names are ignored" {
    run retention_keep 0 0 0 <<'IDS'
not-a-backup
20261128T120000Z
20261001T120000Z
IDS

    [ "$status" -eq 0 ]
    [ "$output" = "20261128T120000Z" ]
}

@test "binlog files older than the oldest needed one are selected, others are not" {
    run binlogs_to_delete mariadb-bin.000010 <<'NAMES'
mariadb-bin.000008.zst.age
mariadb-bin.000008.zst.age.sha256
mariadb-bin.000009.zst.age
mariadb-bin.000010.zst.age
mariadb-bin.000011.zst.age.sha256
other-bin.000001.zst.age
NAMES

    [ "$status" -eq 0 ]
    [ "$(paste -sd' ' - <<<"$output")" = "mariadb-bin.000008.zst.age mariadb-bin.000008.zst.age.sha256 mariadb-bin.000009.zst.age" ]
}
