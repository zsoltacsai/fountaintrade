#!/usr/bin/env bash
set -euo pipefail

usage() {
    cat <<'EOF'
Usage: scripts/ci-plan.sh                 decide what the CI run has to do (the workflow's plan job)
       scripts/ci-plan.sh --docs-path P   exit 0 if the path P alone is documentation-only, 1 if not
       scripts/ci-plan.sh --classify      read paths from stdin, print "docs" or "code"

The plan job writes these outputs (GITHUB_OUTPUT):
  heavy        true when static, tests, frontend, deploy (and compat) have to run
  reuse        true when this push to main has the same tree as an already green pull request
  docs_only    true when every changed path is documentation-only
  compat       true when the previous-release probe has to run
  compat_base  the commit of the previous release the probe uses
  shards       the number of parallel PHPUnit shards (tests and compat), from the test count

The shard count is ceil(tests / CI_TESTS_PER_SHARD), at least 2 and at most CI_SHARDS_MAX
(defaults 800 and 6); a positive CI_SHARDS fixes it. The tests are counted with grep, so the
count needs no PHP and grows with the suite.

A change is documentation-only when every path is under docs/, one of the root documents
(AGENTS.md, CLAUDE.md, README.md, CHANGELOG.md), the pull request template, or a module's
AGENTS.md, CHANGELOG.md or changelog.d entry, except the documents that tests read (below).
Everything else (code, config, migrations, composer and npm files, resources, .ai skills, the
workflows and this script) is code, and so is a change that cannot be classified.
EOF
}

docs_patterns=(
    '^docs/'
    '^(AGENTS|CLAUDE|README|CHANGELOG)\.md$'
    '^\.github/pull_request_template\.md$'
    '^modules/[^/]+/(AGENTS|CHANGELOG)\.md$'
    '^modules/[^/]+/changelog\.d/[^/]+\.md$'
)

test_read_patterns=(
    '^docs/permissions\.md$'
    '^docs/project-skills\.md$'
    '^docs/internal/'
)

matches_any() {
    local path=$1
    shift
    local pattern
    for pattern in "$@"; do
        if [[ $path =~ $pattern ]]; then
            return 0
        fi
    done
    return 1
}

is_docs_path() {
    local path=$1
    matches_any "$path" "${test_read_patterns[@]}" && return 1
    matches_any "$path" "${docs_patterns[@]}"
}

classify_stdin() {
    local path seen=0
    while IFS= read -r path; do
        [ -n "$path" ] || continue
        seen=1
        if ! is_docs_path "$path"; then
            echo code
            return 0
        fi
    done
    if [ "$seen" -eq 1 ]; then
        echo docs
    else
        echo code
    fi
}

positive_integer() {
    local value=$1 fallback=$2
    if [[ $value =~ ^[1-9][0-9]*$ ]]; then
        echo "$value"
    else
        echo "$fallback"
    fi
}

count_tests() {
    local directories=(tests loadtest/tests) directory
    for directory in modules/*/tests; do
        directories+=("$directory")
    done
    local existing=()
    for directory in "${directories[@]}"; do
        [ -d "$directory" ] && existing+=("$directory")
    done
    [ "${#existing[@]}" -gt 0 ] || { echo 0; return 0; }
    { grep -rhE --include='*Test.php' '^[[:space:]]*(public function test|#\[Test\])' "${existing[@]}" 2>/dev/null || true; } | wc -l | tr -d '[:space:]'
}

shard_count() {
    local fixed per maximum tests shards
    fixed=$(positive_integer "${CI_SHARDS:-}" 0)
    if [ "$fixed" -gt 0 ]; then
        echo "$fixed"
        return 0
    fi
    per=$(positive_integer "${CI_TESTS_PER_SHARD:-}" 800)
    maximum=$(positive_integer "${CI_SHARDS_MAX:-}" 6)
    tests=$(count_tests)
    shards=$(((tests + per - 1) / per))
    [ "$shards" -ge 2 ] || shards=2
    [ "$shards" -le "$maximum" ] || shards=$maximum
    echo "plan: $tests tests, $per per shard, at most $maximum shards" >&2
    echo "$shards"
}

emit() {
    printf '%s=%s\n' "$1" "$2" >>"$output"
    printf 'plan: %s=%s\n' "$1" "$2"
}

api() {
    "${FT_PLAN_CURL:-curl}" --fail --silent --show-error \
        --header "Authorization: Bearer ${GH_TOKEN:-}" \
        --header 'Accept: application/vnd.github+json' \
        "https://api.github.com/repos/${GITHUB_REPOSITORY}/$1"
}

tree_of() {
    api "commits/$1" | jq -r '.commit.tree.sha'
}

find_verified_head() {
    local pushed_tree head head_tree green
    pushed_tree=$(tree_of "$GITHUB_SHA") || return 1
    [ -n "$pushed_tree" ] && [ "$pushed_tree" != null ] || return 1

    while read -r head; do
        [ -n "$head" ] || continue
        head_tree=$(tree_of "$head") || continue
        [ "$head_tree" = "$pushed_tree" ] || continue
        green=$(api "commits/$head/check-runs?check_name=CI%20Gate&per_page=100" |
            jq '[.check_runs[] | select(.app.slug == "github-actions" and .conclusion == "success")] | length') || continue
        if [ "$green" -ge 1 ]; then
            echo "$head"
            return 0
        fi
    done < <(api "commits/$GITHUB_SHA/pulls" | jq -r '.[] | select(.merged_at != null) | .head.sha')

    return 1
}

changed_paths() {
    local before=${GITHUB_EVENT_BEFORE:-}

    case "${GITHUB_EVENT_NAME:-}" in
        pull_request)
            git diff --name-only --no-renames HEAD^1 HEAD
            ;;
        push)
            if [ -n "$before" ] && [ "${before//0/}" != "" ] && git cat-file -e "$before^{commit}" 2>/dev/null; then
                git diff --name-only --no-renames "$before" HEAD
            else
                git diff --name-only --no-renames HEAD^ HEAD
            fi
            ;;
        *)
            return 1
            ;;
    esac
}

plan() {
    local event=${GITHUB_EVENT_NAME:-} ref=${GITHUB_REF:-}
    local docs_only=false reuse=false heavy=true compat=false compat_base="" paths verified

    if [ "$event" = push ] && [[ $ref == refs/tags/* ]]; then
        echo 'plan: a tag push always runs everything'
    elif paths=$(changed_paths 2>/dev/null) && [ -n "$paths" ]; then
        if [ "$(classify_stdin <<<"$paths")" = docs ]; then
            docs_only=true
            heavy=false
        fi
        printf 'plan: %s changed paths\n' "$(wc -l <<<"$paths")"
    else
        echo 'plan: the changed paths are unknown, so everything runs'
    fi

    if [ "$event" = push ] && [ "$ref" = refs/heads/main ]; then
        if verified=$(find_verified_head 2>/dev/null); then
            reuse=true
            heavy=false
            echo "plan: the tree equals the green pull request head $verified"
        else
            echo 'plan: no green pull request with the same tree, the full run goes on'
        fi
    fi

    local compat_output compat_summary
    compat_output=$(mktemp)
    compat_summary=$(mktemp)

    if [ "$heavy" = true ]; then
        FT_COMPAT_MODE=resolve FT_COMPAT_OUTPUT=$compat_output FT_COMPAT_SUMMARY=$compat_summary \
            FT_COMPAT_FORCE=$([[ $ref == refs/tags/* ]] && echo 1 || echo 0) \
            sh docker/ci/compat.sh
        compat=$(sed -n 's/^compat=//p' "$compat_output")
        compat_base=$(sed -n 's/^compat_base=//p' "$compat_output")
    fi

    local shards
    shards=$(shard_count)

    emit heavy "$heavy"
    emit reuse "$reuse"
    emit docs_only "$docs_only"
    emit compat "${compat:-false}"
    emit compat_base "$compat_base"
    emit shards "$shards"

    if [ -n "${GITHUB_STEP_SUMMARY:-}" ]; then
        {
            echo '### plan'
            echo "- heavy: $heavy (docs only: $docs_only, reused: $reuse)"
            echo "- compat: ${compat:-false} ${compat_base:+(base $compat_base)}"
            echo "- shards: $shards"
            sed 's/^/- /' "$compat_summary"
        } >>"$GITHUB_STEP_SUMMARY"
    fi
    rm -f "$compat_output" "$compat_summary"
}

case "${1:-}" in
    -h | --help)
        usage
        exit 0
        ;;
    --docs-path)
        [ "$#" -eq 2 ] || { usage >&2; exit 2; }
        if is_docs_path "$2"; then
            exit 0
        fi
        exit 1
        ;;
    --classify)
        classify_stdin
        exit 0
        ;;
    '')
        ;;
    *)
        usage >&2
        exit 2
        ;;
esac

output=${GITHUB_OUTPUT:-/dev/stdout}
plan
