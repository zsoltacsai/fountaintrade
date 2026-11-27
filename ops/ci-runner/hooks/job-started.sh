#!/bin/sh
set -eu

docker run --rm --network none \
    --volume "${RUNNER_WORK_DIR}:/work" \
    "${WORKSPACE_OWNER_IMAGE}" \
    chown -R "$(id -u):$(id -g)" /work
