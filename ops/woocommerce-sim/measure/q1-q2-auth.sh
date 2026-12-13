#!/bin/sh
. "$(dirname "$0")/lib.sh"
load_keys

req q1-index none GET /wp-json/wc/v3
req q1-index-read read GET /wp-json/wc/v3
req q1-products-read-with-read read GET '/wp-json/wc/v3/products?per_page=1'
req q1-products-read-with-write write GET '/wp-json/wc/v3/products?per_page=1'
req q1-products-read-noauth none GET '/wp-json/wc/v3/products?per_page=1'
req q1-write-with-read read PUT /wp-json/wc/v3/products/batch '{"update":[]}'
req q1-batch-with-write write POST /wp-json/wc/v3/products/batch '{"update":[]}'
req q1-orders-with-read read GET '/wp-json/wc/v3/orders?per_page=1'
req q1-webhooks-list-with-read read GET /wp-json/wc/v3/webhooks
req q1-webhooks-create-with-read read POST /wp-json/wc/v3/webhooks '{"name":"x","topic":"order.created","delivery_url":"http://receiver.sim.test:8080/x"}'
req q1-webhooks-list-with-write write GET /wp-json/wc/v3/webhooks
req q1-settings-with-read read GET /wp-json/wc/v3/settings/general
req q1-system-status-with-read read GET /wp-json/wc/v3/system_status
