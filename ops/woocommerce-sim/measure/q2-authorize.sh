#!/bin/sh
. "$(dirname "$0")/lib.sh"

JAR="$SIM_DIR/output/cookies.txt"
rm -f "$JAR"
CALLBACK='https://receiver-tls.sim.test/wc-callback'
RETURN='https://example.invalid/return'
Q="app_name=FountainSim&scope=read_write&user_id=sim-tenant-1&return_url=$RETURN&callback_url=$CALLBACK"

curl -ssk -c "$JAR" -b "$JAR" -o /dev/null "$BASE/wp-login.php"
curl -ssk -c "$JAR" -b "$JAR" -o "$RAW/q2-login.body" -D "$RAW/q2-login.headers" -w '%{http_code}\n' \
    --data-urlencode 'log=simadmin' --data-urlencode 'pwd=sim-only-admin-password' --data-urlencode 'wp-submit=Log In' --data-urlencode "redirect_to=$BASE/wp-admin/" \
    -H 'Cookie: wordpress_test_cookie=WP%20Cookie%20check' "$BASE/wp-login.php" >"$RAW/q2-login.status"
echo "login: $(cat "$RAW/q2-login.status")"

curl -ssk -o "$RAW/q2-noauth.body" -D "$RAW/q2-noauth.headers" -w '%{http_code}\n' "$BASE/wc-auth/v1/authorize?$Q" >"$RAW/q2-noauth.status"
echo "authorize (no session): $(cat "$RAW/q2-noauth.status")"

curl -ssk -b "$JAR" -c "$JAR" -o "$RAW/q2-authorize.body" -D "$RAW/q2-authorize.headers" -w '%{http_code}\n' "$BASE/wc-auth/v1/authorize?$Q" >"$RAW/q2-authorize.status"
echo "authorize (admin session): $(cat "$RAW/q2-authorize.status")"

grant=$(sed -n 's/.*href="\([^"]*access_granted[^"]*\)".*/\1/p' "$RAW/q2-authorize.body" | head -1 | sed 's/&#038;/\&/g; s/&amp;/\&/g')
echo "grant url: ${grant%%\?*}"
curl -ssk -b "$JAR" -c "$JAR" -o "$RAW/q2-grant.body" -D "$RAW/q2-grant.headers" -w '%{http_code}\n' "$grant" >"$RAW/q2-grant.status"
echo "grant: $(cat "$RAW/q2-grant.status")"

curl -ssk -b "$JAR" -o "$RAW/q2-http-callback.body" -w '%{http_code}\n' "$BASE/wc-auth/v1/authorize?app_name=x&scope=read&user_id=1&return_url=$RETURN&callback_url=http://receiver.sim.test:8080/cb" >"$RAW/q2-http-callback.status"
echo "authorize with http callback: $(cat "$RAW/q2-http-callback.status")"
curl -ssk -b "$JAR" -o "$RAW/q2-bad-scope.body" -w '%{http_code}\n' "$BASE/wc-auth/v1/authorize?app_name=x&scope=admin&user_id=1&return_url=$RETURN&callback_url=$CALLBACK" >"$RAW/q2-bad-scope.status"
echo "authorize with bad scope: $(cat "$RAW/q2-bad-scope.status")"
