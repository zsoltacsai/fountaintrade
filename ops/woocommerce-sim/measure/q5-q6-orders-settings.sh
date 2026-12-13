#!/bin/sh
. "$(dirname "$0")/lib.sh"
load_keys

O=/wp-json/wc/v3/orders
S=/wp-json/wc/v3/settings
req q6-general read_write GET "$S/general"
req q6-tax read_write GET "$S/tax"
req q6-products read_write GET "$S/products"
req q6-inventory-option read_write GET "$S/products/woocommerce_manage_stock"
req q6-currency read_write GET "$S/general/woocommerce_currency"
req q6-prices-include-tax read_write GET "$S/tax/woocommerce_prices_include_tax"
req q6-tax-rates read_write GET /wp-json/wc/v3/taxes
req q5-orders read_write GET "$O?per_page=100"
req q5-order-one read_write GET "$O/$(sed -n 's/.*"id":\([0-9]*\),"parent_id".*/\1/p' "$RAW/q5-orders.body" | head -1)"
req q5-statuses read_write GET /wp-json/wc/v3/reports/orders/totals
req q5-modified-after read_write GET "$O?modified_after=2000-01-01T00:00:00&orderby=modified&order=asc&dates_are_gmt=true"
req q5-modified-after-future read_write GET "$O?modified_after=2099-01-01T00:00:00&dates_are_gmt=true"
req q5-modified-after-offset read_write GET "$O?modified_after=2000-01-01T00:00:00%2B09:00"
req q5-status-filter read_write GET "$O?status=processing,on-hold"
req q5-etag read_write GET "$O/$(sed -n 's/.*"id":\([0-9]*\),"parent_id".*/\1/p' "$RAW/q5-orders.body" | head -1)"
