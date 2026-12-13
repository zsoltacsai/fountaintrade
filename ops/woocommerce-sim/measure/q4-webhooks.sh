#!/bin/sh
. "$(dirname "$0")/lib.sh"
load_keys

W=/wp-json/wc/v3/webhooks
O=/wp-json/wc/v3/orders
run_queue() { wp_cli action-scheduler run --force >/dev/null 2>&1 || wp_cli cron event run --due-now >/dev/null 2>&1 || true; }

req q4-create read_write POST "$W" '{"name":"sim order updated","topic":"order.updated","delivery_url":"http://receiver.sim.test:8080/hook","secret":"sim-webhook-secret-1"}'
id=$(sed -n 's/^{"id":\([0-9]*\),.*/\1/p' "$RAW/q4-create.body")
echo "webhook $id"
req q4-create-bad-topic read_write POST "$W" '{"name":"x","topic":"nope.nope","delivery_url":"http://receiver.sim.test:8080/hook"}'
req q4-create-no-secret read_write POST "$W" '{"name":"no secret","topic":"order.created","delivery_url":"http://receiver.sim.test:8080/hook-nosecret"}'
req q4-get read_write GET "$W/$id"
req q4-secret-change read_write PUT "$W/$id" '{"secret":"sim-webhook-secret-2"}'
req q4-get-after-secret read_write GET "$W/$id"

req q4-order-trigger read_write POST "$O" '{"status":"pending","line_items":[{"product_id":10,"quantity":1}]}'
oid=$(sed -n 's/^{"id":\([0-9]*\),.*/\1/p' "$RAW/q4-order-trigger.body")
req q4-order-update read_write PUT "$O/$oid" '{"customer_note":"sim touch"}'
run_queue
sleep 3
run_queue
req q4-get-after-delivery read_write GET "$W/$id"

req q4-fail-create read_write POST "$W" '{"name":"sim failing","topic":"order.updated","delivery_url":"http://receiver.sim.test:8080/fail","secret":"sim-webhook-secret-3"}'
fid=$(sed -n 's/^{"id":\([0-9]*\),.*/\1/p' "$RAW/q4-fail-create.body")
i=1
while [ $i -le 7 ]; do
    req "q4-fail-touch-$i" read_write PUT "$O/$oid" '{"customer_note":"sim touch '"$i"'"}'
    run_queue
    sleep 2
    run_queue
    req "q4-fail-state-$i" read_write GET "$W/$fid"
    i=$((i+1))
done
req q4-deliveries read_write GET "$W/$fid/deliveries"
req q4-delete read_write DELETE "$W/$fid?force=true"

compose run --rm --no-deps --entrypoint php setup -r '$o=[]; foreach (glob("/output/received/*.json") as $f) { $o[]=json_decode(file_get_contents($f),true); } echo json_encode($o);' 2>/dev/null >"$SIM_DIR/output/received.json"
