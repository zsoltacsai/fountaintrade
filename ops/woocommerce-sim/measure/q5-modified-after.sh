#!/bin/sh
. "$(dirname "$0")/lib.sh"
load_keys

O=/wp-json/wc/v3/orders
req q5m-touch read_write PUT "$O/16" '{"customer_note":"sim touch for modified_after"}'
local_time=$(sed -n 's/.*"date_modified":"\([^"]*\)".*/\1/p' "$RAW/q5m-touch.body" | head -1)
gmt_time=$(sed -n 's/.*"date_modified_gmt":"\([^"]*\)".*/\1/p' "$RAW/q5m-touch.body" | head -1)
echo "local=$local_time gmt=$gmt_time"

req q5m-equal-local read_write GET "$O?modified_after=$local_time&per_page=100"
req q5m-equal-gmt read_write GET "$O?modified_after=$gmt_time&dates_are_gmt=true&per_page=100"
req q5m-gmt-as-local read_write GET "$O?modified_after=$gmt_time&per_page=100"
req q5m-before-gmt read_write GET "$O?modified_after=2026-12-13T00:00:00&dates_are_gmt=true&per_page=100"
req q5m-with-z read_write GET "$O?modified_after=${gmt_time}Z&per_page=100"
req q5m-orderby-modified read_write GET "$O?orderby=modified&order=asc&per_page=100"

minus_one() { date -u -d "$(echo "$1" | sed 's/T/ /') UTC - 1 second" '+%Y-%m-%dT%H:%M:%S'; }
req q5m-gmt-minus-1 read_write GET "$O?modified_after=$(minus_one "$gmt_time")&dates_are_gmt=true&per_page=100"
req q5m-local-minus-1 read_write GET "$O?modified_after=$(minus_one "$local_time")&per_page=100"
req q5m-gmt-value-as-local-minus-1 read_write GET "$O?modified_after=$(minus_one "$gmt_time")&per_page=100"
