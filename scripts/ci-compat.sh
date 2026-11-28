#!/usr/bin/env bash
set -euo pipefail

export MSYS_NO_PATHCONV=1

repo_root=$(git rev-parse --show-toplevel)
cd "$repo_root"

base_ref=${1:-}

if [[ -z $base_ref ]]; then
    base_ref=$(git describe --tags --abbrev=0 --match 'v[0-9]*' HEAD 2>/dev/null || true)
fi
if [[ -z $base_ref ]]; then
    base_ref=$(git merge-base origin/main HEAD)
fi
if [[ $base_ref == "$(git rev-parse HEAD)" ]]; then
    base_ref=$(git rev-parse HEAD^)
fi

base_sha=$(git rev-parse --short "$base_ref^{commit}")
prepared=storage/ft-compat/base

rm -rf storage/ft-compat
mkdir -p "$prepared"
git archive "$base_sha" | tar -x -C "$prepared"

printf 'ci-compat: previous release %s (%s), extracted to %s\n' "$base_ref" "$base_sha" "$prepared"

status=0
docker compose run --rm -T \
    -e FT_COMPAT_BASE_DIR="$prepared" \
    -e FT_COMPAT_BASE_REF="$base_sha" \
    ci compat || status=$?

rm -rf storage/ft-compat
exit "$status"
