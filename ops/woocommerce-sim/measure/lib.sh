#!/bin/sh
set -eu

SIM_DIR=$(cd "$(dirname "$0")/.." && pwd)
BASE="https://localhost:${SIM_HTTPS_PORT:-18443}"
RAW="$SIM_DIR/output/raw"
mkdir -p "$RAW"

compose() { (cd "$SIM_DIR" && MSYS_NO_PATHCONV=1 docker compose "$@"); }

load_keys() {
    compose run --rm --no-deps --entrypoint sh setup -c 'cat /output/keys.json' 2>/dev/null | tr -d '\n ' >"$SIM_DIR/output/keys.min"
}

key_value() {
    sed -n "s/.*\"$1\":{\"key\":\"\([^\"]*\)\",\"secret\":\"\([^\"]*\)\".*/\\$2/p" "$SIM_DIR/output/keys.min"
}

req() {
    name=$1
    keylabel=$2
    method=$3
    path=$4
    data=${5-}

    if [ "$keylabel" = none ]; then
        auth=
    else
        auth="$(key_value "$keylabel" 1):$(key_value "$keylabel" 2)"
    fi

    if [ -n "$data" ]; then
        curl -ssk ${auth:+-u "$auth"} -X "$method" -H 'Content-Type: application/json' -d "$data" -D "$RAW/$name.headers" -o "$RAW/$name.body" -w '%{http_code}\n' "$BASE$path" >"$RAW/$name.status"
    else
        curl -ssk ${auth:+-u "$auth"} -X "$method" -D "$RAW/$name.headers" -o "$RAW/$name.body" -w '%{http_code}\n' "$BASE$path" >"$RAW/$name.status"
    fi

    printf '%s %s %s -> %s\n' "$name" "$method" "$path" "$(cat "$RAW/$name.status")"
}

wp_cli() { compose run --rm -T --no-deps --entrypoint wp setup --path=/var/www/html "$@"; }
