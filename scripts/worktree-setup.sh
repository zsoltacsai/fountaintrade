#!/usr/bin/env bash
set -euo pipefail

export MSYS_NO_PATHCONV=1

readonly PORT_BASE=20000
readonly PORT_BLOCK=10
readonly SLOT_COUNT=900
readonly PORT_KEYS=(APP_PORT FORWARD_DB_PORT FORWARD_MAILPIT_DASHBOARD_PORT FORWARD_RUSTFS_PORT FORWARD_RUSTFS_CONSOLE_PORT VITE_PORT)

start_stack=0

usage() {
    cat <<'USAGE'
Usage: scripts/worktree-setup.sh [--up]

Prepares this git worktree for FountainTrade development in Docker:
  - .env from .env.example with a unique COMPOSE_PROJECT_NAME and free ports
  - composer install, npm ci and APP_KEY inside the container
  - Laravel Boost guidelines and skills (.claude/skills, .agents/skills)
  - fails if the generation changed a versioned file
  - writes its output to storage/logs/worktree-setup.log and the result
    (running, ok, failed <exit code>) to storage/worktree-setup.status;
    scripts/worktree-wait.sh waits for it

Options:
  --up    also build the assets, start app and web, and run the migrations
  -h      show this help
USAGE
}

section() {
    printf '\n==> %s\n' "$1"
}

fail() {
    printf 'worktree-setup: %s\n' "$1" >&2
    exit 1
}

for argument in "$@"; do
    case "$argument" in
        --up) start_stack=1 ;;
        -h | --help) usage; exit 0 ;;
        *) usage >&2; exit 64 ;;
    esac
done

command -v git >/dev/null || fail 'git is required'

root=$(git rev-parse --show-toplevel)
cd "$root"

readonly STATUS_FILE=storage/worktree-setup.status
readonly LOG_FILE=storage/logs/worktree-setup.log

write_status() {
    mkdir -p "$(dirname "$STATUS_FILE")"
    printf '%s %s
' "$*" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" >"$STATUS_FILE.tmp"
    mv -f "$STATUS_FILE.tmp" "$STATUS_FILE"
}

if [ -z "${FT_WORKTREE_SETUP_LOGGED:-}" ]; then
    mkdir -p "$(dirname "$LOG_FILE")"
    write_status running
    trap 'write_status failed 130; exit 130' INT TERM
    set +e
    FT_WORKTREE_SETUP_LOGGED=1 bash "$root/scripts/worktree-setup.sh" "$@" 2>&1 | tee "$LOG_FILE"
    exit_code=${PIPESTATUS[0]}
    set -e
    if [ "$exit_code" -eq 0 ]; then
        write_status ok
    else
        write_status failed "$exit_code"
    fi
    exit "$exit_code"
fi

command -v docker >/dev/null || fail 'docker is required'
docker compose version >/dev/null 2>&1 || fail 'docker compose v2 is required'

git_dir=$(git rev-parse --path-format=absolute --git-dir)
common_dir=$(git rev-parse --path-format=absolute --git-common-dir)
is_main_worktree=0
if [ "$git_dir" = "$common_dir" ]; then
    is_main_worktree=1
fi

env_value() {
    local file=$1 key=$2
    [ -f "$file" ] || return 0
    sed -n "s/^${key}=//p" "$file" | tail -n 1 | tr -d '\r"'
}

set_env_value() {
    local file=$1 key=$2 value=$3 temporary
    temporary=$(mktemp)
    awk -v key="$key" -v value="$value" '
        BEGIN { done = 0 }
        index($0, key "=") == 1 { if (!done) { print key "=" value; done = 1 } next }
        { print }
        END { if (!done) print key "=" value }
    ' "$file" >"$temporary"
    cat "$temporary" >"$file"
    rm -f "$temporary"
}

other_worktree_env_files() {
    local entry
    while IFS= read -r -d '' entry; do
        case "$entry" in
            worktree\ *)
                local path=${entry#worktree }
                if [ "$path" != "$root" ] && [ -f "$path/.env" ]; then
                    printf '%s\n' "$path/.env"
                fi
                ;;
        esac
    done < <(git worktree list --porcelain -z)
}

listening_ports() {
    if command -v ss >/dev/null 2>&1; then
        ss -Htln | awk '{ print $4 }'
    elif command -v netstat >/dev/null 2>&1; then
        netstat -an | awk '/LISTEN/ { if ($1 == "TCP") print $2; else print $4 }'
    fi | sed -E 's/.*[:.]([0-9]+)$/\1/' | grep -E '^[0-9]+$' | sort -un || true
}

excluded_port_ranges() {
    if command -v netsh >/dev/null 2>&1; then
        netsh interface ipv4 show excludedportrange protocol=tcp 2>/dev/null \
            | awk '$1 ~ /^[0-9]+$/ && $2 ~ /^[0-9]+$/ { print $1, $2 }'
    fi
}

reserved_ports() {
    local file key value
    while IFS= read -r file; do
        for key in "${PORT_KEYS[@]}"; do
            value=$(env_value "$file" "$key")
            [ -n "$value" ] && printf '%s\n' "$value"
        done
    done < <(other_worktree_env_files)
    printf '%s\n' 8080 3307 8025 9000 9001 5173
}

reserved_project_names() {
    local file
    while IFS= read -r file; do
        env_value "$file" COMPOSE_PROJECT_NAME
    done < <(other_worktree_env_files)
}

port_is_taken() {
    local port=$1 start end
    if grep -qx "$port" <<<"$taken_ports"; then
        return 0
    fi
    while read -r start end; do
        [ -n "$start" ] || continue
        if [ "$port" -ge "$start" ] && [ "$port" -le "$end" ]; then
            return 0
        fi
    done <<<"$excluded_ranges"
    return 1
}

choose_port_block() {
    local seed=$1 slot attempt offset port free
    slot=$(($(printf '%s' "$seed" | cksum | cut -d ' ' -f 1) % SLOT_COUNT + 1))
    for ((attempt = 0; attempt < SLOT_COUNT; attempt++)); do
        free=1
        for ((offset = 0; offset < ${#PORT_KEYS[@]}; offset++)); do
            port=$((PORT_BASE + slot * PORT_BLOCK + offset))
            if port_is_taken "$port"; then
                free=0
                break
            fi
        done
        if [ "$free" -eq 1 ]; then
            printf '%s\n' "$((PORT_BASE + slot * PORT_BLOCK))"
            return 0
        fi
        slot=$((slot % SLOT_COUNT + 1))
    done
    return 1
}

project_slug() {
    local branch
    branch=$(git symbolic-ref --quiet --short HEAD || basename "$root")
    printf '%s' "$branch" | tr '[:upper:]' '[:lower:]' | sed -E 's/[^a-z0-9]+/-/g; s/^-+//; s/-+$//' | cut -c 1-40 | sed -E 's/-+$//'
}

configure_worktree_env() {
    local slug name candidate suffix block offset
    slug=$(project_slug)
    [ -n "$slug" ] || slug=worktree
    name="ft-$slug"
    candidate=$name
    suffix=2
    while grep -qx "$candidate" <<<"$(reserved_project_names)"; do
        candidate="$name-$suffix"
        suffix=$((suffix + 1))
    done
    name=$candidate

    taken_ports=$( { listening_ports; reserved_ports; } | sort -un)
    excluded_ranges=$(excluded_port_ranges)
    block=$(choose_port_block "$name") || fail 'no free port block found'

    set_env_value .env COMPOSE_PROJECT_NAME "$name"
    for ((offset = 0; offset < ${#PORT_KEYS[@]}; offset++)); do
        set_env_value .env "${PORT_KEYS[$offset]}" "$((block + offset))"
    done
    set_env_value .env APP_URL "http://localhost:$block"
}

section '.env'
if [ ! -f .env ]; then
    cp .env.example .env
    printf 'created .env from .env.example\n'
fi
if [ "$is_main_worktree" -eq 1 ]; then
    printf 'main worktree: keeping the default project name and ports\n'
elif [ -n "$(env_value .env COMPOSE_PROJECT_NAME)" ]; then
    printf 'already configured, keeping the existing project name and ports\n'
else
    configure_worktree_env
fi
for key in COMPOSE_PROJECT_NAME APP_URL "${PORT_KEYS[@]}"; do
    value=$(env_value .env "$key")
    printf '  %s=%s\n' "$key" "${value:-<compose default>}"
done

tree_state() {
    local path
    git ls-files --modified --deleted --others --exclude-standard -z | sort -zu | while IFS= read -r -d '' path; do
        if [ -e "$path" ]; then
            printf '%s %s\n' "$(git hash-object -- "$path")" "$path"
        else
            printf 'deleted %s\n' "$path"
        fi
    done
}

state_before=$(tree_state)

section 'composer install'
docker compose run --rm --no-deps -T app composer install --no-interaction --no-progress --prefer-dist

if [ -z "$(env_value .env APP_KEY)" ]; then
    section 'php artisan key:generate'
    docker compose run --rm --no-deps -T app php artisan key:generate --no-interaction
fi

section 'npm ci'
docker compose run --rm --no-deps -T app npm ci --no-audit --no-fund

section 'boost:update'
docker compose run --rm --no-deps -T boost

state_after=$(tree_state)
if [ "$state_before" != "$state_after" ]; then
    printf '\nworktree-setup: the generation changed versioned files:\n' >&2
    diff <(printf '%s\n' "$state_before") <(printf '%s\n' "$state_after") | sed -n 's/^[<>] [^ ]* /  /p' | sort -u >&2
    printf 'Inspect them with git diff; do not commit generated changes without review.\n' >&2
    exit 1
fi
printf '\nno versioned file changed\n'

if [ "$start_stack" -eq 1 ]; then
    section 'npm run build'
    docker compose run --rm --no-deps -T app npm run build
    section 'docker compose up -d app web'
    docker compose up -d app web
    section 'php artisan migrate'
    docker compose exec -T app php artisan migrate --force --no-interaction
    printf '\napp: %s\n' "$(env_value .env APP_URL)"
fi

section 'worktree ready'
