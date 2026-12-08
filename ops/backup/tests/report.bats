#!/usr/bin/env bats

setup() {
    REPORT=$BATS_TEST_DIRNAME/../ft-backup-report
    export FT_BACKUP_LOG=$BATS_TEST_TMPDIR/backup.log
    NOW_ISO=2026-12-08T12:00:00Z
    NOW=$(date -u -d "$NOW_ISO" +%s)
    export FT_REPORT_NOW=$NOW
    : >"$FT_BACKUP_LOG"
}

event() {
    local ago=$1 command=$2 step=$3 status=$4 duration=${5:-null} run=${6:-run-1}
    jq -nc --arg ts "$(date -u -d "@$((NOW - ago))" +%Y-%m-%dT%H:%M:%SZ)" --arg command "$command" --arg step "$step" --arg status "$status" \
        --argjson duration "$duration" --arg run "$run" \
        '{ts: $ts, deploy_id: $run, command: $command, step: $step, status: $status, backup_id: "20261208T023000Z"} + (if $duration == null then {} else {duration_ms: $duration} end)' >>"$FT_BACKUP_LOG"
}

healthy_log() {
    event 34200 full result success 600000 full-1
    local ago
    for ago in $(seq 0 300 90000); do
        event "$ago" binlog result success 4000 "binlog-$ago"
    done
    event 40000 drill fetch ok 8400 drill-1
    event 39990 drill replay ok 23300 drill-1
    event 39900 drill result success 125300 drill-1
}

@test "a healthy log passes and reports the measured values" {
    healthy_log

    run "$REPORT"

    [ "$status" -eq 0 ]
    [[ $output == *"**Eredmény: PASS.**"* ]]
    [[ $output == *"a futás 600 s"* ]]
    [[ $output == *"Visszaállítási próba (2026-12-08T00:55:00Z) | success, 125 s"* ]]
    [[ $output == *"| fetch | 8.4 |"* ]]
    [[ $output == *"| replay | 23.3 |"* ]]
}

@test "a missing log is an error" {
    rm -f "$FT_BACKUP_LOG"

    run "$REPORT"

    [ "$status" -eq 1 ]
    [[ $output == *"does not exist or is not readable"* ]]
}

@test "an empty log fails every criterion" {
    run "$REPORT"

    [ "$status" -eq 1 ]
    [[ $output == *"| Utolsó sikeres teljes mentés | nincs"* ]]
    [[ $output == *"| Binlog-feltöltések az ablakban | nincs"* ]]
    [[ $output == *"| Visszaállítási próba | nincs"* ]]
    [[ $output == *"FAIL (3 kritérium sérült)"* ]]
}

@test "lines that are not JSON are ignored" {
    healthy_log
    printf 'garbage\n{"broken"\n' >>"$FT_BACKUP_LOG"

    run "$REPORT"

    [ "$status" -eq 0 ]
}

@test "a restore drill slower than the RTO fails, and the limit can be raised" {
    healthy_log
    event 39000 drill result success 2000000 drill-2

    run "$REPORT"
    [ "$status" -eq 1 ]
    [[ $output == *"success, 2000 s | sikeres, legfeljebb 1800 s | FAIL"* ]]

    run "$REPORT" --rto-seconds 2400
    [ "$status" -eq 0 ]
}

@test "a failed restore drill fails" {
    healthy_log
    event 39000 drill result failed 5000 drill-2

    run "$REPORT"

    [ "$status" -eq 1 ]
    [[ $output == *"failed, 5 s"* ]]
}

@test "a gap between binlog shipments longer than the RPO fails" {
    event 34200 full result success 600000 full-1
    event 39900 drill result success 125300 drill-1
    local ago
    for ago in $(seq 0 300 1500) $(seq 3600 300 90000); do
        event "$ago" binlog result success 4000 "binlog-$ago"
    done

    run "$REPORT"

    [ "$status" -eq 1 ]
    [[ $output == *"A leghosszabb rés két feltöltés között"*"2100 s"*"FAIL"* ]]
}

@test "a stale latest binlog shipment fails" {
    event 34200 full result success 600000 full-1
    event 1500 binlog result success 4000 binlog-1
    event 900 drill result success 100000 drill-1

    run "$REPORT"

    [ "$status" -eq 1 ]
    [[ $output == *"Az utolsó binlog-feltöltés kora | 1500 s"*"FAIL"* ]]
}

@test "a full backup older than the limit fails" {
    healthy_log
    jq -c 'select(.command != "full")' "$FT_BACKUP_LOG" >"$BATS_TEST_TMPDIR/rest.log"
    mv "$BATS_TEST_TMPDIR/rest.log" "$FT_BACKUP_LOG"
    event 108000 full result success 600000 full-old

    run "$REPORT"

    [ "$status" -eq 1 ]
    [[ $output == *"| Utolsó sikeres teljes mentés"*"FAIL"* ]]

    run "$REPORT" --full-max-hours 48
    [ "$status" -eq 0 ]
}

@test "a failed or refused run inside the window fails, outside it does not" {
    healthy_log
    event 7200 binlog result failed 1000 binlog-failed

    run "$REPORT"
    [ "$status" -eq 1 ]
    [[ $output == *"Sikertelen vagy megtagadott mentés/próba az ablakban | 1 | 0 | FAIL"* ]]

    run "$REPORT" --hours 1
    [ "$status" -eq 0 ]
}

@test "invalid options are usage errors" {
    run "$REPORT" --hours abc
    [ "$status" -eq 2 ]

    run "$REPORT" --bogus
    [ "$status" -eq 2 ]

    run "$REPORT" --rto-seconds
    [ "$status" -eq 2 ]
}

@test "the last shipment before the window anchors the first gap" {
    event 90000 full result success 600000 full-1
    event 3900 drill result success 100000 drill-1
    event 3900 binlog result success 4000 binlog-anchor
    for ago in $(seq 0 300 3600); do
        event "$ago" binlog result success 4000 "binlog-$ago"
    done

    run "$REPORT" --hours 1
    [ "$status" -eq 0 ]

    jq -c 'select(.deploy_id != "binlog-anchor")' "$FT_BACKUP_LOG" >"$BATS_TEST_TMPDIR/x.log"
    mv "$BATS_TEST_TMPDIR/x.log" "$FT_BACKUP_LOG"
    event 7200 binlog result success 4000 binlog-anchor

    run "$REPORT" --hours 1
    [ "$status" -eq 1 ]
    [[ $output == *"A leghosszabb rés két feltöltés között"*"3600 s"*"FAIL"* ]]
}

@test "a gap that opens right at the start of the window is not hidden by the shipments after it" {
    event 90000 full result success 600000 full-1
    event 3000 drill result success 100000 drill-1
    event 3900 binlog result success 4000 binlog-anchor
    event 3300 binlog result success 4000 binlog-reopen
    for ago in $(seq 0 300 3000); do
        event "$ago" binlog result success 4000 "binlog-$ago"
    done

    run "$REPORT" --hours 1

    [ "$status" -eq 1 ]
    [[ $output == *"A leghosszabb rés két feltöltés között"*"FAIL"* ]]
}

@test "without an anchor the first gap is measured from the window start" {
    event 90000 full result success 600000 full-1
    event 2000 drill result success 100000 drill-1
    for ago in $(seq 0 300 1200); do
        event "$ago" binlog result success 4000 "binlog-$ago"
    done

    run "$REPORT" --hours 1

    [ "$status" -eq 1 ]
    [[ $output == *"A leghosszabb rés két feltöltés között"*"2400 s"*"FAIL"* ]]
}

@test "a line with an unparseable timestamp is skipped and the rest is reported" {
    healthy_log
    printf '{"ts":"yesterday","command":"full","step":"result","status":"failed"}\n{"ts":"2026-13-45T99:99:99Z","command":"binlog","step":"result","status":"failed"}\n' >>"$FT_BACKUP_LOG"

    run "$REPORT"

    [ "$status" -eq 0 ]
    [[ $output == *"**Eredmény: PASS.**"* ]]
}

@test "fractional seconds and UTC offsets in the timestamp are understood" {
    healthy_log
    printf '{"ts":"2026-12-08T13:30:00.250+02:00","deploy_id":"x","command":"binlog","step":"result","status":"failed"}\n' >>"$FT_BACKUP_LOG"

    run "$REPORT"

    [ "$status" -eq 1 ]
    [[ $output == *"Sikertelen vagy megtagadott mentés/próba az ablakban | 1 | 0 | FAIL"* ]]
}

@test "a drill result without a duration fails" {
    healthy_log
    jq -c 'select(.command != "drill")' "$FT_BACKUP_LOG" >"$BATS_TEST_TMPDIR/x.log"
    mv "$BATS_TEST_TMPDIR/x.log" "$FT_BACKUP_LOG"
    event 39900 drill result success null drill-9

    run "$REPORT"

    [ "$status" -eq 1 ]
    [[ $output == *"success, ismeretlen"*"FAIL"* ]]
}

@test "the age of the drill is judged only when asked for" {
    healthy_log
    jq -c 'select(.command != "drill")' "$FT_BACKUP_LOG" >"$BATS_TEST_TMPDIR/x.log"
    mv "$BATS_TEST_TMPDIR/x.log" "$FT_BACKUP_LOG"
    event 3000000 drill result success 100000 drill-old

    run "$REPORT"
    [ "$status" -eq 0 ]

    run "$REPORT" --drill-max-age-days 35
    [ "$status" -eq 0 ]

    run "$REPORT" --drill-max-age-days 30
    [ "$status" -eq 1 ]
    [[ $output == *"| A próba kora | 34 nap | legfeljebb 30 nap | FAIL |"* ]]
}

@test "help prints the usage and succeeds" {
    run "$REPORT" --help
    [ "$status" -eq 0 ]
    [[ $output == *"--full-max-hours"* ]]
    [[ $output == *"--drill-max-age-days"* ]]

    run "$REPORT" -h
    [ "$status" -eq 0 ]
}

@test "a ten minute gap that straddles the window start is reported (11:55Z to 12:05Z, then every five minutes)" {
    export FT_REPORT_NOW=$(date -u -d 2026-12-08T13:00:00Z +%s)
    local minute stamp
    {
        printf '{"ts":"2026-12-07T13:30:00Z","deploy_id":"f","command":"full","step":"result","status":"success","duration_ms":600000}\n'
        printf '{"ts":"2026-12-08T12:20:00Z","deploy_id":"d","command":"drill","step":"result","status":"success","duration_ms":100000}\n'
        printf '{"ts":"2026-12-08T11:55:00Z","deploy_id":"b0","command":"binlog","step":"result","status":"success","duration_ms":4000}\n'
        for minute in $(seq 5 5 60); do
            stamp=$(printf '2026-12-08T12:%02d:00Z' "$minute")
            [ "$minute" -eq 60 ] && stamp=2026-12-08T13:00:00Z
            printf '{"ts":"%s","deploy_id":"b%s","command":"binlog","step":"result","status":"success","duration_ms":4000}\n' "$stamp" "$minute"
        done
    } >"$FT_BACKUP_LOG"

    run "$REPORT" --hours 1

    [ "$status" -eq 1 ]
    [[ $output == *"A leghosszabb rés két feltöltés között"*"600 s"*"FAIL"* ]]
}
