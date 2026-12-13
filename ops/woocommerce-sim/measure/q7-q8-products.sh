#!/bin/sh
. "$(dirname "$0")/lib.sh"
load_keys

P=/wp-json/wc/v3/products
req q8-variations read_write GET "$P/13/variations"
req q3-variation-batch read_write POST "$P/13/variations/batch" '{"update":[{"id":14,"stock_quantity":6,"regular_price":"3200"},{"id":15,"stock_quantity":2},{"id":999,"stock_quantity":1}]}'
req q8-sku-duplicate read_write PUT "$P/11" '{"sku":"SIM-001"}'
req q8-sku-duplicate-create read_write POST "$P" '{"name":"Dup","sku":"SIM-001","regular_price":"1"}'
req q8-sku-duplicate-batch read_write POST "$P/batch" '{"update":[{"id":11,"sku":"SIM-001"}],"create":[{"name":"Dup2","sku":"SIM-001"}]}'
req q8-meta-write read_write PUT "$P/10" '{"meta_data":[{"key":"_ft_publish_key","value":"sim-publish-key-1"}]}'
req q8-meta-read read_write GET "$P/10"
req q8-meta-filter read_write GET "$P?meta_key=_ft_publish_key&meta_value=sim-publish-key-1"
req q8-meta-filter-unknown read_write GET "$P?meta_key=_ft_publish_key&meta_value=nothing"
req q8-sku-filter read_write GET "$P?sku=SIM-001"
req q8-sku-filter-missing read_write GET "$P?sku=NOPE"
req q8-sale-set read_write PUT "$P/12" '{"sale_price":"3810","date_on_sale_from":null}'
req q8-sale-regular-update read_write PUT "$P/12" '{"regular_price":"5500"}'
req q8-sale-price-update read_write PUT "$P/12" '{"sale_price":"3000"}'
req q8-sale-scheduled read_write PUT "$P/12" '{"sale_price":"3000","date_on_sale_from":"2030-01-01T00:00:00","date_on_sale_to":"2030-02-01T00:00:00"}'
req q7-stock-decimal read_write PUT "$P/10" '{"stock_quantity":1.5}'
req q7-stock-string read_write PUT "$P/10" '{"stock_quantity":"4"}'
req q7-stock-negative read_write PUT "$P/10" '{"stock_quantity":-3}'
req q7-stock-null read_write PUT "$P/10" '{"stock_quantity":null}'
req q7-stock-reset read_write PUT "$P/10" '{"manage_stock":true,"stock_quantity":10}'
req q7-stock-unmanaged read_write PUT "$P/11" '{"stock_quantity":5}'
req q7-stock-unmanaged-read read_write GET "$P/11"
req q8-routes-keys read_write GET /wp-json/wc/v3
