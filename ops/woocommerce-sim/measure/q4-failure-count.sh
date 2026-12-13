#!/bin/sh
. "$(dirname "$0")/lib.sh"
load_keys

W=/wp-json/wc/v3/webhooks
O=/wp-json/wc/v3/orders
count() { wp_cli db query "select status,failure_count from wp_wc_webhooks where webhook_id=$1" 2>/dev/null | sed -n 2p | tr '\t' ' '; }
queue() { wp_cli action-scheduler run --force >/dev/null 2>&1 || true; }

req q4f-create read_write POST "$W" '{"name":"sim failing count","topic":"order.updated","delivery_url":"http://receiver.sim.test:8080/fail","secret":"sim-webhook-secret-4"}'
id=$(sed -n 's/^{"id":\([0-9]*\),.*/\1/p' "$RAW/q4f-create.body")
queue
echo "after create and ping: $(count "$id")" | tee "$RAW/q4f-counts.txt"
i=1
while [ "$i" -le 7 ]; do
    req "q4f-touch-$i" read_write PUT "$O/16" '{"customer_note":"sim failure count '"$i"'"}'
    queue
    echo "after failing delivery $i: $(count "$id")" | tee -a "$RAW/q4f-counts.txt"
    i=$((i+1))
done
req q4f-reenable read_write PUT "$W/$id" '{"status":"active"}'
echo "after re-enable: $(count "$id")" | tee -a "$RAW/q4f-counts.txt"
req q4f-touch-after-reenable read_write PUT "$O/16" '{"customer_note":"sim failure count after re-enable"}'
queue
echo "after one more failing delivery: $(count "$id")" | tee -a "$RAW/q4f-counts.txt"
req q4f-delete read_write DELETE "$W/$id?force=true"
