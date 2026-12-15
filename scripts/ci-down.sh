#!/usr/bin/env bash
set -euo pipefail

usage() {
    cat <<'EOF'
Usage: scripts/ci-down.sh PROJECT...

Removes the containers, networks and volumes of the given Compose projects. The shared dependency
cache volume (ft-ci-cache, external) is not a project volume and stays. Only exact project names
are used (the label filter is an exact match), never a name substring.
EOF
}

if [ "$#" -eq 0 ] || [ "${1:-}" = "-h" ] || [ "${1:-}" = "--help" ]; then
    usage
    [ "$#" -eq 0 ] && exit 2
    exit 0
fi

for project in "$@"; do
    docker compose -p "$project" --profile ci down --remove-orphans || true

    while read -r volume; do
        if [ -n "$volume" ]; then
            docker volume rm --force "$volume" >/dev/null || true
        fi
    done < <(docker volume ls --quiet --filter "label=com.docker.compose.project=$project")
done
