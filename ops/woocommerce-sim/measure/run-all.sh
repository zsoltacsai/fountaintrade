#!/bin/sh
set -eu
dir=$(dirname "$0")
rm -rf "$dir/../output/raw"
for step in q1-q2-auth q2-authorize q3-batch q7-q8-products q5-q6-orders-settings q5-stock-effects q5-modified-after q4-webhooks q4-failure-count; do
    echo "== $step"
    sh "$dir/$step.sh"
done
sh "$dir/build-fixtures.sh"
