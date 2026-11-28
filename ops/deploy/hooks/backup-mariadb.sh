#!/usr/bin/env bash
set -euo pipefail

backup_dir=${FT_BACKUP_DIR:?FT_BACKUP_DIR is required}
deploy_id=${FT_DEPLOY_ID:?FT_DEPLOY_ID is required}

if [[ ! -d $backup_dir || ! -w $backup_dir ]]; then
    printf 'backup directory is missing or not writable: %s\n' "$backup_dir" >&2
    exit 1
fi

read -ra file_names <<<"${FT_COMPOSE_FILES:?FT_COMPOSE_FILES is required}"
file_args=()
for file_name in "${file_names[@]}"; do
    file_args+=(-f "${FT_PROJECT_DIR:?}/$file_name")
done

target=$backup_dir/mariadb-$deploy_id-${FT_FROM_VERSION:-none}.sql.gz
partial=$target.partial
trap 'rm -f "$partial"' EXIT

docker compose --project-name "${FT_COMPOSE_PROJECT:?}" --project-directory "$FT_PROJECT_DIR" "${file_args[@]}" \
    --env-file "${FT_ENV_FILE:?}" exec -T mariadb \
    sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb-dump --user=root --single-transaction --quick --routines --triggers --events --all-databases' |
    gzip -c >"$partial"

gzip -t "$partial"

if ! gzip -dc "$partial" | tail -n 1 | grep -q '^-- Dump completed'; then
    printf 'the dump is incomplete\n' >&2
    exit 1
fi

chmod 0600 "$partial"
mv -f "$partial" "$target"
printf '%s\n' "$target"
