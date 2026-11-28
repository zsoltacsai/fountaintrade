# shellcheck shell=bash

backup_id_valid() {
    [[ $1 =~ ^[0-9]{8}T[0-9]{6}Z$ ]]
}

backup_id_day() {
    printf '%s' "${1:0:8}"
}

backup_id_month() {
    printf '%s' "${1:0:6}"
}

backup_id_week() {
    date -u -d "${1:0:4}-${1:4:2}-${1:6:2}" +%G-W%V
}

retention_keep() {
    local daily=$1 weekly=$2 monthly=$3
    local -a ids
    local -A kept=() days=() weeks=() months=()
    local id day week month

    mapfile -t ids < <(grep -E '^[0-9]{8}T[0-9]{6}Z$' | sort -r -u)

    if ((${#ids[@]} == 0)); then
        return 0
    fi

    kept[${ids[0]}]=1

    for id in "${ids[@]}"; do
        day=$(backup_id_day "$id")
        week=$(backup_id_week "$id")
        month=$(backup_id_month "$id")

        if [[ ! -v days[$day] ]] && ((${#days[@]} < daily)); then
            days[$day]=$id
            kept[$id]=1
        fi
        if [[ ! -v weeks[$week] ]] && ((${#weeks[@]} < weekly)); then
            weeks[$week]=$id
            kept[$id]=1
        fi
        if [[ ! -v months[$month] ]] && ((${#months[@]} < monthly)); then
            months[$month]=$id
            kept[$id]=1
        fi
    done

    for id in "${ids[@]}"; do
        if [[ -v kept[$id] ]]; then
            printf '%s\n' "$id"
        fi
    done
}

binlog_sequence() {
    [[ $1 =~ \.([0-9]{6,})(\.|$) ]] || return 1
    printf '%s' "$((10#${BASH_REMATCH[1]}))"
}

binlog_base() {
    printf '%s' "${1%%.[0-9][0-9][0-9][0-9][0-9][0-9]*}"
}

binlogs_to_delete() {
    local oldest_needed=$1 name base minimum sequence

    minimum=$(binlog_sequence "$oldest_needed") || return 1
    base=$(binlog_base "$oldest_needed")

    while IFS= read -r name; do
        [[ $(binlog_base "$name") == "$base" ]] || continue
        sequence=$(binlog_sequence "$name") || continue
        if ((sequence < minimum)); then
            printf '%s\n' "$name"
        fi
    done
}
