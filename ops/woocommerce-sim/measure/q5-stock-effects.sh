#!/bin/sh
. "$(dirname "$0")/lib.sh"
load_keys

P=/wp-json/wc/v3/products
O=/wp-json/wc/v3/orders
stock() { req "$1" read_write GET "$P/10"; sed -n 's/.*"stock_quantity":\(-\?[0-9]*\|null\),.*/\1/p' "$RAW/$1.body" | head -1; }

req q5s-reset read_write PUT "$P/10" '{"manage_stock":true,"stock_quantity":10}'
echo "stock start: $(stock q5s-0)"

req q5s-create-pending read_write POST "$O" '{"status":"pending","line_items":[{"product_id":10,"quantity":3}]}'
id=$(sed -n 's/^{"id":\([0-9]*\),.*/\1/p' "$RAW/q5s-create-pending.body")
echo "pending order $id; stock: $(stock q5s-1)"
req q5s-to-processing read_write PUT "$O/$id" '{"status":"processing"}'
echo "after processing: $(stock q5s-2)"
req q5s-to-cancelled read_write PUT "$O/$id" '{"status":"cancelled"}'
echo "after cancelled: $(stock q5s-3)"
req q5s-to-onhold read_write PUT "$O/$id" '{"status":"on-hold"}'
echo "after on-hold: $(stock q5s-4)"
req q5s-to-completed read_write PUT "$O/$id" '{"status":"completed"}'
echo "after completed: $(stock q5s-5)"
req q5s-refund read_write POST "$O/$id/refunds" '{"line_items":[{"id":'"$(sed -n 's/.*"line_items":\[{"id":\([0-9]*\),.*/\1/p' "$RAW/q5s-to-completed.body")"',"quantity":1,"refund_total":"1000","restock_items":true}],"amount":"1270","api_refund":false}'
echo "after refund restock: $(stock q5s-6)"
req q5s-create-processing read_write POST "$O" '{"status":"processing","set_paid":true,"line_items":[{"product_id":10,"quantity":2}]}'
echo "created processing directly: $(stock q5s-7)"
req q5s-order-after read_write GET "$O/$(sed -n 's/^{"id":\([0-9]*\),.*/\1/p' "$RAW/q5s-create-processing.body")"
