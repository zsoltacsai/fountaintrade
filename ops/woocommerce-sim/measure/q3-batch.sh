#!/bin/sh
. "$(dirname "$0")/lib.sh"
load_keys

P=/wp-json/wc/v3/products
req q3-sku-lookup read_write GET "$P?sku=SIM-001"
id=$(sed -n 's/^\[{"id":\([0-9]*\),.*/\1/p' "$RAW/q3-sku-lookup.body")
other=$(( id + 1 ))

req q3-batch-mixed read_write POST "$P/batch" '{"update":[{"id":99999,"regular_price":"1"},{"id":'"$id"',"regular_price":"1300","stock_quantity":11},{"id":'"$other"',"sku":"SIM-001"}]}'

items() { i=1; while [ "$i" -le "$1" ]; do printf '{"id":%s,"regular_price":"1300"}' "$id"; [ "$i" -lt "$1" ] && printf ','; i=$((i+1)); done; }
req q3-batch-101 read_write POST "$P/batch" '{"update":['"$(items 101)"']}'
req q3-batch-100 read_write POST "$P/batch" '{"update":['"$(items 100)"']}'
req q3-batch-create read_write POST "$P/batch" '{"create":[{"name":"Batch created","sku":"SIM-NEW-1","regular_price":"900"}],"update":[{"id":'"$id"',"regular_price":"1270"}]}'
