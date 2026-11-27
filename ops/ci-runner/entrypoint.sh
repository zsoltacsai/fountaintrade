#!/bin/bash
set -euo pipefail

state_dir=/runner/state
runner_dir=/home/runner
state_files=(.runner .credentials .credentials_rsaparams)

restore_state() {
    for file in "${state_files[@]}"; do
        if [ -f "$state_dir/$file" ]; then
            cp "$state_dir/$file" "$runner_dir/$file"
        fi
    done
}

save_state() {
    for file in "${state_files[@]}"; do
        install -m 0600 "$runner_dir/$file" "$state_dir/$file"
    done
}

clear_state() {
    for file in "${state_files[@]}"; do
        rm -f "$state_dir/$file" "$runner_dir/$file"
    done
}

require_token() {
    if [ -z "${RUNNER_TOKEN:-}" ]; then
        echo "RUNNER_TOKEN is not set." >&2
        exit 64
    fi
}

register() {
    require_token
    if [ -f "$state_dir/.runner" ]; then
        echo "The runner is already registered; run 'unregister' first." >&2
        exit 65
    fi
    ACTIONS_RUNNER_INPUT_TOKEN="$RUNNER_TOKEN" "$runner_dir/config.sh" \
        --unattended \
        --replace \
        --url "$RUNNER_URL" \
        --name "$RUNNER_NAME" \
        --labels "$RUNNER_LABELS" \
        --work "$RUNNER_WORK_DIR"
    save_state
}

unregister() {
    require_token
    restore_state
    ACTIONS_RUNNER_INPUT_TOKEN="$RUNNER_TOKEN" "$runner_dir/config.sh" remove
    clear_state
}

run() {
    restore_state
    if [ ! -f "$runner_dir/.runner" ]; then
        echo "The runner is not registered; run 'register' first (see docs/ci-runner.md)." >&2
        exit 65
    fi
    exec "$runner_dir/run.sh"
}

case "${1:-run}" in
    register) register ;;
    unregister) unregister ;;
    run) run ;;
    *)
        echo "Unknown command: $1 (expected: register, unregister, run)" >&2
        exit 64
        ;;
esac
