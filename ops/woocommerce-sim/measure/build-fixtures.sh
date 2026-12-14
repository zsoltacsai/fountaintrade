#!/bin/sh
set -eu
. "$(dirname "$0")/lib.sh"
out="$SIM_DIR/../../modules/ChannelsWooCommerce/tests/Fixtures/WooCommerceResponses"
mkdir -p "$out"
compose run --rm --no-deps -v "$SIM_DIR:/sim:ro" -v "$out:/fixtures" --user 0:0 --entrypoint php setup /sim/measure/build-fixtures.php /sim/output /fixtures
