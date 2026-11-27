#!/usr/bin/env bash
set -euo pipefail

export MSYS_NO_PATHCONV=1

fail() {
    printf 'worktree-teardown: %s\n' "$1" >&2
    exit 1
}

case "${1:-}" in
    '') ;;
    -h | --help)
        printf 'Usage: scripts/worktree-teardown.sh\n\nStops this worktree'"'"'s Compose project and removes its containers and volumes.\nRefuses to run in the main worktree.\n'
        exit 0
        ;;
    *) fail "unknown argument: $1" ;;
esac

root=$(git rev-parse --show-toplevel)
cd "$root"

git_dir=$(git rev-parse --path-format=absolute --git-dir)
common_dir=$(git rev-parse --path-format=absolute --git-common-dir)
[ "$git_dir" != "$common_dir" ] || fail 'refusing to run in the main worktree'

[ -f .env ] || fail 'no .env, run scripts/worktree-setup.sh first'
project=$(sed -n 's/^COMPOSE_PROJECT_NAME=//p' .env | tail -n 1 | tr -d '\r"')
case "$project" in
    ft-?*) ;;
    *) fail "COMPOSE_PROJECT_NAME in .env is not a worktree project (ft-*): '${project}'" ;;
esac

printf '==> docker compose -p %s down --volumes --remove-orphans\n' "$project"
docker compose -p "$project" --profile '*' down --volumes --remove-orphans
