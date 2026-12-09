#!/usr/bin/env bash
#
# api-test.sh: end-to-end tests of the backend API and the site rules: every endpoint,
# login, password hashes and throttling, sessions, CSRF, input validation, other users' data, and which
# files the web server will and won't serve.
#
# Needs bash, curl, jq and the mariadb (or mysql) client, a running copy of the app, and the
# THROWAWAY database that copy uses. The script EMPTIES that database and loads
# backend/schema.sql into it, so it refuses to run unless the database name contains "test".
#
#   BASE_URL=http://localhost:8000 \
#   DB_HOST=127.0.0.1 DB_PORT=3306 DB_NAME=spend_test DB_USER=me DB_PASS=secret \
#   tests/api-test.sh
#
# Optional: SESSION_DIR=<PHP's session folder> also tests that sessions expire;
#           INSECURE=1 accepts a self-signed HTTPS certificate.
# Exit status: 0 when every check passes. See docs/SETUP.md, "Testing".

set -u

BASE_URL=${BASE_URL:-http://localhost:8000}
BASE_URL=${BASE_URL%/}
API="$BASE_URL/backend/index.php"
DB_HOST=${DB_HOST:-127.0.0.1}
DB_PORT=${DB_PORT:-3306}
DB_PASS=${DB_PASS:-}
SESSION_DIR=${SESSION_DIR:-}
: "${DB_NAME:?Set DB_NAME to the throwaway test database}" "${DB_USER:?Set DB_USER}"

case "$DB_NAME" in
    *test*) ;;
    *) echo "Refusing to run: this script empties the database, so DB_NAME must contain 'test'."; exit 2 ;;
esac
for tool in curl jq; do
    command -v "$tool" >/dev/null || { echo "This script needs $tool."; exit 2; }
done
MYSQL=$(command -v mariadb || command -v mysql) || { echo "This script needs the mariadb or mysql client."; exit 2; }

ROOT=$(cd "$(dirname "$0")/.." && pwd)
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
CURL=(curl -s --max-time 30)
[ "${INSECURE:-}" = 1 ] && CURL+=(-k)

sql() { MYSQL_PWD="$DB_PASS" "$MYSQL" --no-defaults -N -B -h"$DB_HOST" -P"$DB_PORT" -u"$DB_USER" "$DB_NAME" -e "$1"; }

pass=0
fail=0
# ok <exit status> <name> [detail shown on failure]
ok() {
    if [ "$1" = 0 ]; then
        echo "PASS  $2"; pass=$((pass + 1))
    else
        echo "FAIL  $2${3:+   [$3]}"; fail=$((fail + 1))
    fi
}
# is <name> <actual> <expected>
is() { [ "$2" = "$3" ]; ok $? "$1" "got: $2 | want: $3"; }

# call <user> <METHOD> <route[&query]> [json body] [csrf token, "-" for none]
# Sets STATUS, BODY and HEADERS. Each user has their own cookie jar and saved token.
call() {
    local jar="$TMP/$1" method=$2 route=$3 body=${4:-} token=${5:-}
    local args=(-o "$TMP/out" -D "$TMP/hdr" -w '%{http_code}' -c "$jar" -b "$jar" -X "$method")
    if [ "$method" != GET ]; then
        [ -z "$token" ] && token=$(cat "$jar.token" 2>/dev/null)
        [ "$token" != "-" ] && args+=(-H "X-CSRF-Token: $token")
        [ -z "$body" ] && body='{}'
        args+=(-H 'Content-Type: application/json' --data-binary "$body")
    fi
    STATUS=$("${CURL[@]}" "${args[@]}" "$API?route=$route")
    BODY=$(cat "$TMP/out")
    HEADERS=$(tr -d '\r' < "$TMP/hdr")
}
j() { printf '%s' "$BODY" | jq -r "$1" 2>/dev/null; }
header() { printf '%s\n' "$HEADERS" | grep -i "^$1:" | head -1 | cut -d' ' -f2-; }
# Load the session and keep its CSRF token for the user's next changes.
fresh_token() { call "$1" GET session; j .csrfToken > "$TMP/$1.token"; }
login() {
    fresh_token "$1"
    call "$1" POST login "$(jq -nc --arg e "$2" --arg p "$3" '{email: $e, password: $p}')"
    [ "$STATUS" = 200 ] && j .csrfToken > "$TMP/$1.token"
}
sid() { awk '$6 == "PEXSESSID" { print $7 }' "$TMP/$1" | tail -1; }
spend() { jq -nc --arg t "$1" --arg ty "$2" --arg d "$3" --arg a "$4" --arg days "${5:-0}" \
    '{spendtimestamp: $t, spendtype: $ty, description: $d, amount: $a, days: $days}'; }
asset() { jq -nc --arg id "$1" --arg n "$2" --arg a "$3" --arg p "$4" '{id: $id, name: $n, amount: $a, percent: $p}'; }

echo "== Fresh test database: $DB_NAME"
sql "SET FOREIGN_KEY_CHECKS = 0;
     DROP TABLE IF EXISTS spendrecordsperiod, networthyield, networth, spendrecords, login_attempts, users, spendtype;
     SET FOREIGN_KEY_CHECKS = 1;" || { echo "Cannot reach the test database."; exit 2; }
MYSQL_PWD="$DB_PASS" "$MYSQL" --no-defaults -h"$DB_HOST" -P"$DB_PORT" -u"$DB_USER" "$DB_NAME" < "$ROOT/backend/schema.sql" || exit 2
# Password hashes, made with password_hash(). bob's uses cost 4, older settings than PHP's default,
# so his first login must re-save it. erin's password was typed in as plain text, so it must never work.
ALICE_HASH='$2y$10$W9KzVdC6WLtqHxmb.TOVru6RumfpdTw0CbT/nlTGd2KNZUoUsKTra'  # alice-secret-pw
BOB_HASH='$2y$04$7ndt08q7kD67ll.sOi9FtOh5cga3RMNAIX06UhZgOy7Zv9l1YV4kW'    # bob-secret-pw
CAROL_HASH='$2y$10$TzjLL8.Oglhir/19PiOf2.NHL01qwPBYZb83HzVmGjhrc0g6S/dXC'  # carol-secret-pw
sql "INSERT INTO spendtype(name) VALUES ('Travel'), ('Food'), ('Bills');
     -- bob is the other user for the ownership checks.
     INSERT INTO users(email, pwd) VALUES ('alice@example.com', '$ALICE_HASH'), ('bob@example.com', '$BOB_HASH'),
                                          ('carol@example.com', '$CAROL_HASH'), ('erin@example.com', 'erin-plain-pw');
     INSERT INTO spendrecords(spendtimestamp, spendtype, description, amount, user)
         VALUES ('2026-01-06 08:00:00', 'Food', 'bob lunch', 100.00, 'bob@example.com');
     INSERT INTO networth(name, amount, user) VALUES ('bob house', 5000000.00, 'bob@example.com');"
BOB_SPEND=$(sql "SELECT id FROM spendrecords WHERE user = 'bob@example.com'")
BOB_ASSET=$(sql "SELECT id FROM networth WHERE user = 'bob@example.com'")

echo "== Site: pages are served, private files are not"
site() { "${CURL[@]}" -o "$TMP/site" -D "$TMP/site.hdr" -w '%{http_code}' "$BASE_URL$1"; }
is "/ serves the Spendings page" "$(site /)" 200
grep -q '<title>Spend Analyser</title>' "$TMP/site"; ok $? "/ is frontend/index.html"
for page in /login.html /networth.html /index.html /frontend/ /frontend/login.html /css/app.css /js/api.js /js/login.js /js/spendings.js /js/networth.js; do
    is "$page is served" "$(site "$page")" 200
done
grep -qi '^content-type: text/javascript\|^content-type: application/javascript' "$TMP/site.hdr"; ok $? "scripts are served as JavaScript"
for img in /favicon.ico /images/logo.png /images/icon-192.png /images/apple-touch-icon.png; do
    is "$img is served" "$(site "$img")" 200
    grep -qi '^content-type: image/' "$TMP/site.hdr"; ok $? "$img is served as an image"
done
grep -q 'src="images/logo.png"' <(site / >/dev/null; cat "$TMP/site"); ok $? "the Spendings page shows the logo"
grep -q 'rel="icon" href="favicon.ico"' <(site /login.html >/dev/null; cat "$TMP/site"); ok $? "pages link the favicon"
site /login.html >/dev/null
grep -qi "^x-frame-options: DENY" "$TMP/site.hdr"; ok $? "pages send X-Frame-Options: DENY"
grep -qi "^content-security-policy: .*frame-ancestors 'none'" "$TMP/site.hdr"; ok $? "pages send a Content-Security-Policy"
grep -qi "^x-content-type-options: nosniff" "$TMP/site.hdr"; ok $? "pages send X-Content-Type-Options: nosniff"
for private in /backend/.env /backend/.env.example /backend/config.php /backend/bootstrap.php /backend/Controller.php \
               /backend/schema.sql /backend/.htaccess /.htaccess /.gitignore /dev-router.php /tests/api-test.sh \
               /tools/hash-password.php \
               /docs/README.md /.git/config /backend/ /frontend/../backend/.env "/backend/%2eenv"; do
    code=$(site "$private")
    [ "$code" != 200 ] && ! grep -q 'DB_PASS\|<?php\|pex-test-pw' "$TMP/site"; ok $? "$private is not served (status $code)"
done
code=$(site /index.php); loc=$(grep -i '^location:' "$TMP/site.hdr" | tr -d '\r' | cut -d' ' -f2)
[ "$code" = 301 ] && case "$loc" in */) true;; *) false;; esac; ok $? "old /index.php redirects to / ($code $loc)"
code=$(site /networth.php); loc=$(grep -i '^location:' "$TMP/site.hdr" | tr -d '\r' | cut -d' ' -f2)
[ "$code" = 301 ] && case "$loc" in */networth.html) true;; *) false;; esac; ok $? "old /networth.php redirects to /networth.html ($code $loc)"

echo "== API basics"
call anon GET session
is "GET session -> 200" "$STATUS" 200
is "not logged in" "$(j .loggedIn)" false
j .csrfToken | grep -qE '^[0-9a-f]{64}$'; ok $? "session gives a 64-character CSRF token"
header content-type | grep -qi '^application/json'; ok $? "answers are JSON"
header cache-control | grep -q "no-store"; ok $? "answers are never cached (Cache-Control: no-store)"
is "answers send nosniff" "$(header x-content-type-options)" "nosniff"
header content-security-policy | grep -q "default-src 'none'"; ok $? "answers send CSP default-src 'none'"
COOKIE=$(header set-cookie)
echo "$COOKIE" | grep -qi 'httponly'; ok $? "session cookie is HttpOnly"
echo "$COOKIE" | grep -qi 'samesite=lax'; ok $? "session cookie is SameSite=Lax"
echo "$COOKIE" | grep -qi 'path=/backend/'; ok $? "session cookie is limited to /backend/" "$COOKIE"
case "$BASE_URL" in https:*) echo "$COOKIE" | grep -qi 'secure'; ok $? "session cookie is Secure over HTTPS";; esac
call anon GET nope;                 is "unknown route -> 404" "$STATUS" 404
is "404 has a JSON error" "$(j .error)" "Unknown endpoint."
call anon GET "";                   is "no route -> 404" "$STATUS" 404
call anon GET login;                is "GET login -> 405" "$STATUS" 405
is "405 says POST is allowed" "$(header allow)" "POST"
call anon POST session '{}' -;      is "POST session -> 405" "$STATUS" 405
call anon DELETE spends;            is "DELETE spends -> 405" "$STATUS" 405
is "405 lists GET, POST for spends" "$(header allow)" "GET, POST"

echo "== Endpoints refuse visitors who are not logged in (401 before anything else)"
for r in "GET spend-types" "GET spends&from=2026-01-01&to=2026-12-31" "GET totals/daily&limit=all" "GET totals/weekday&limit=all" "GET networth"; do
    call anon ${r% *} "${r#* }"; is "$r -> 401" "$STATUS" 401
done
is "401 has a JSON error" "$(j .error)" "Not logged in."
for r in spends spends/discard networth networth/delete unlock lock logout; do
    call anon POST "$r" '{"id": 1}' -; is "POST $r (no token) -> 401" "$STATUS" 401
done
is "nothing was changed" "$(sql "SELECT CONCAT(COUNT(*), '|', SUM(amount)) FROM spendrecords")" "1|100.00"

echo "== Login"
fresh_token alice
call alice POST login '{"email": "alice@example.com", "password": "alice-secret-pw"}' -
is "login without the CSRF token -> 403" "$STATUS" 403
is "403 message" "$(j .error)" "This page has expired. Refresh the page and try again."
call alice POST login '{"email": "alice@example.com", "password": "alice-secret-pw"}' wrong-token
is "login with a wrong token -> 403" "$STATUS" 403
STATUS=$("${CURL[@]}" -o /dev/null -w '%{http_code}' -c "$TMP/alice" -b "$TMP/alice" -H "X-CSRF-Token: $(cat "$TMP/alice.token")" \
    --data 'email=alice@example.com&password=alice-secret-pw' "$API?route=login")
is "login sent as a form, not JSON -> 415" "$STATUS" 415
call alice POST login 'not json';                  is "invalid JSON -> 400" "$STATUS" 400
call alice POST login '"just a string"';           is "JSON that isn't an object -> 400" "$STATUS" 400
call alice POST login '{"email": "alice@example.com", "password": "wrong"}'
is "wrong password -> 401" "$STATUS" 401
is "wrong password message" "$(j .error)" "Invalid email or password."
call alice POST login '{"email": "nobody@example.com", "password": "x"}'
is "unknown email -> same 401 message" "$STATUS|$(j .error)" "401|Invalid email or password."
BEFORE=$(sql "SELECT COUNT(*) FROM login_attempts")
call alice POST login '{"email": "not-an-email", "password": "x"}'
is "malformed email -> same 401 message" "$STATUS|$(j .error)" "401|Invalid email or password."
call alice POST login '{"email": "alice@example.com", "password": ""}'
is "empty password -> 401" "$STATUS" 401
call alice POST login '{"email": "alice@example.com", "password": 12345}'
is "password that isn't text -> 401" "$STATUS" 401
is "malformed attempts are not counted" "$(sql "SELECT COUNT(*) FROM login_attempts")" "$BEFORE"
is "the two real failures were counted" "$BEFORE" 2
call alice POST login "$(jq -nc --arg p "$ALICE_HASH" '{email: "alice@example.com", password: $p}')"
is "the stored hash itself doesn't work as the password" "$STATUS" 401
OLD_TOKEN=$(cat "$TMP/alice.token"); OLD_SID=$(sid alice)
call alice POST login '{"email": "alice@example.com", "password": "alice-secret-pw"}'
is "correct password -> 200" "$STATUS" 200
is "login answers with the email" "$(j .email)" "alice@example.com"
[ "$OLD_SID" != "$(sid alice)" ]; ok $? "session ID changes at login (no session fixation)"
j .csrfToken > "$TMP/alice.token"
[ "$OLD_TOKEN" != "$(cat "$TMP/alice.token")" ]; ok $? "login gives a new CSRF token"
is "alice's failed attempts were cleared" "$(sql "SELECT COUNT(*) FROM login_attempts WHERE email = 'alice@example.com'")" 0
call alice GET session
is "session shows alice logged in" "$(j .loggedIn)|$(j .email)" "true|alice@example.com"
call alice POST spends/discard '{"id": 1}' "$OLD_TOKEN"
is "the token from before login no longer works" "$STATUS" 403
call alice POST login '{"email": "bob@example.com", "password": "bob-secret-pw"}'
is "login while logged in keeps the current user" "$STATUS|$(j .email)" "200|alice@example.com"
login erin erin@example.com erin-plain-pw
is "a password stored as plain text never works, and gets the usual message" "$STATUS|$(j .error)" "401|Invalid email or password."

echo "== Spend types"
call alice GET spend-types
is "types in alphabetical order" "$(j '.types | join(",")')" "Bills,Food,Travel"

echo "== Recording spends"
call alice POST spends "$(spend 2026-01-05T10:30 Food '<script>alert(1)</script>' '10+20.5')" -
is "record without the token -> 403" "$STATUS" 403
is "nothing recorded" "$(sql "SELECT COUNT(*) FROM spendrecords WHERE user = 'alice@example.com'")" 0
call alice POST spends "$(spend 2026-01-05T10:30 Food '<script>alert(1)</script>' '10+20.5')"
is "record a spend -> 200" "$STATUS" 200
S1=$(j .id)
is "10+20.5 saved as 30.50, date and time parsed" "$(sql "SELECT CONCAT(amount, '|', spendtimestamp) FROM spendrecords WHERE id = $S1")" "30.50|2026-01-05 10:30:00"
call alice POST spends "$(spend 2026-01-06T09:00 Travel 'Train' '1,250.75')"
is "commas are ignored: 1,250.75" "$STATUS|$(sql "SELECT amount FROM spendrecords WHERE id = $(j .id)")" "200|1250.75"
call alice POST spends '{"spendtimestamp": "2026-01-11T20:00", "spendtype": "Bills", "description": "Internet", "amount": 12.5, "days": 0}'
is "amount and days sent as JSON numbers" "$STATUS|$(sql "SELECT amount FROM spendrecords WHERE id = $(j .id)")" "200|12.50"
call alice POST spends "$(spend 2026-01-06T12:00 Bills 'Gym, 30 days' 3000 30)"
S4=$(j .id)
is "spend over 30 days is recorded" "$STATUS|$(sql "SELECT days FROM spendrecordsperiod WHERE spendrecordsid = $S4")" "200|30"
call alice POST spends "$(spend '2026-01-11 21:00:00' Food 'Snack' 7.25 1)"
is "1 distribution day is an ordinary spend" "$STATUS|$(sql "SELECT COUNT(*) FROM spendrecordsperiod WHERE spendrecordsid = $(j .id)")" "200|0"
call alice POST spends "$(spend 2026-01-05T11:00 Travel 'Mistake' 99)"
S6=$(j .id)
call alice POST spends '{"spendtimestamp": "2026-01-05T12:00", "spendtype": "Food", "description": "no days field", "amount": "1"}'
is "days may be left out" "$STATUS" 200
NODAYS=$(j .id)
call alice POST spends/discard "{\"id\": $NODAYS}"

echo "== Recording spends: what is refused"
bad() { # name, json, expected message
    call alice POST spends "$2"
    is "$1 -> 400" "$STATUS|$(j .error)" "400|$3"
}
bad "no date" "$(spend '' Food x 5)" "Enter when you spent."
bad "impossible date" "$(spend 2026-02-30T10:00 Food x 5)" "Enter when you spent."
bad "date in another format" "$(spend 05/01/2026 Food x 5)" "Enter when you spent."
bad "no description" "$(spend 2026-01-05T10:00 Food '   ' 5)" "Enter a description of up to 100 characters."
bad "description of 101 characters" "$(spend 2026-01-05T10:00 Food "$(printf 'x%.0s' $(seq 1 101))" 5)" "Enter a description of up to 100 characters."
bad "amount with letters" "$(spend 2026-01-05T10:00 Food x abc)" "Enter the amount as a number, e.g. 250 or 120.50."
bad "amount 1.2.3" "$(spend 2026-01-05T10:00 Food x 1.2.3)" "Enter the amount as a number, e.g. 250 or 120.50."
bad "amount ending in +" "$(spend 2026-01-05T10:00 Food x 100+)" "Enter the amount as a number, e.g. 250 or 120.50."
bad "negative amount" "$(spend 2026-01-05T10:00 Food x -5)" "Enter the amount as a number, e.g. 250 or 120.50."
bad "amount over 99,999,999.99" "$(spend 2026-01-05T10:00 Food x 100000000)" "Enter the amount as a number, e.g. 250 or 120.50."
bad "sum over the limit" "$(spend 2026-01-05T10:00 Food x 99999999+1)" "Enter the amount as a number, e.g. 250 or 120.50."
bad "days with letters" "$(spend 2026-01-05T10:00 Food x 5 abc)" "Expense distribution days must be a whole number from 0 to 36500."
bad "negative days" "$(spend 2026-01-05T10:00 Food x 5 -1)" "Expense distribution days must be a whole number from 0 to 36500."
bad "days over 36500" "$(spend 2026-01-05T10:00 Food x 5 36501)" "Expense distribution days must be a whole number from 0 to 36500."
bad "days 2.5" '{"spendtimestamp": "2026-01-05T10:00", "spendtype": "Food", "description": "x", "amount": "5", "days": 2.5}' "Expense distribution days must be a whole number from 0 to 36500."
bad "type not in the list" "$(spend 2026-01-05T10:00 Hacked x 5)" "Pick a type of spend from the list."
bad "no type" '{"spendtimestamp": "2026-01-05T10:00", "description": "x", "amount": "5"}' "Pick a type of spend from the list."
bad "empty JSON list" '[]' "Enter when you spent."
is "none of those were saved" "$(sql "SELECT COUNT(*) FROM spendrecords WHERE user = 'alice@example.com'")" 7

echo "== Discarding spends"
call alice POST spends/discard "{\"id\": $BOB_SPEND}"
is "discarding bob's spend answers like any other id" "$STATUS" 200
is "but bob's spend is unchanged" "$(sql "SELECT CONCAT(description, '|', amount) FROM spendrecords WHERE id = $BOB_SPEND")" "bob lunch|100.00"
call alice GET "spends/discard&id=$S1";                  is "discard via GET -> 405" "$STATUS" 405
call alice POST spends/discard '{"id": "x"}';            is "discard with a bad id -> 400" "$STATUS|$(j .error)" "400|Invalid record."
call alice POST spends/discard '{}';                     is "discard without an id -> 400" "$STATUS" 400
call alice POST spends/discard "{\"id\": \"$S6\"}"
is "alice discards her own spend (id as text)" "$STATUS|$(sql "SELECT CONCAT(description, '|', amount) FROM spendrecords WHERE id = $S6")" "200|discarded|0.00"

echo "== Hidden numbers"
call alice GET "spends&from=2026-01-05&to=2026-01-11"
is "spends are hidden until the password is entered" "$STATUS|$(j .locked)" "200|true"
is "hidden: no amounts and no total" "$(j '[.details[], .summary[] | has("amount")] | any')|$(j 'has("total")')" "false|false"
is "hidden: the rest of each spend is still there" "$(j '.details | length')|$(j '.details[0].description')|$(j '[.summary[].type] | join(",")')" "4|Snack|Bills,Food,Travel"
call alice GET "totals/daily&limit=all"
is "totals hidden: dates without amounts, no total or average" \
   "$(j .locked)|$(j '[.rows[].label] | join(",")')|$(j '[.rows[] | has("amount")] | any')|$(j 'has("total") or has("average")')" \
   "true|2026-01-11,2026-01-06,2026-01-05|false|false"
call alice POST unlock '{"password": "wrong"}'
is "show numbers with a wrong password -> 400" "$STATUS|$(j .error)" "400|Wrong password."
is "the wrong password counts as a failed login" "$(sql "SELECT COUNT(*) FROM login_attempts WHERE email = 'alice@example.com'")" 1
call alice POST unlock '{"password": ""}'
is "show numbers with no password -> 400" "$STATUS|$(j .error)" "400|Enter your password."
call alice POST unlock '{"password": "alice-secret-pw"}' -
is "show numbers without the CSRF token -> 403" "$STATUS" 403
call alice GET "totals/weekday&limit=all";           is "still hidden" "$(j .locked)" true
call alice POST unlock '{"password": "alice-secret-pw"}'
is "show numbers with the login password -> 200" "$STATUS|$(j .ok)|$(j '.unlockedFor > 0')" "200|true|true"
is "and the failed attempt is cleared" "$(sql "SELECT COUNT(*) FROM login_attempts WHERE email = 'alice@example.com'")" 0

echo "== Spends for a date range"
call alice GET "spends&from=2026-01-05&to=2026-01-11"
is "range -> 200, with the numbers and the seconds left" "$STATUS|$(j .locked)|$(j '.unlockedFor > 0')" "200|false|true"
is "details: newest first, without the spread and the discarded spends" \
   "$(j '[.details[] | .when + " " + .type + " " + .amount] | join(", ")')" \
   "2026-01-11 21:00:00 Food 7.25, 2026-01-11 20:00:00 Bills 12.50, 2026-01-06 09:00:00 Travel 1250.75, 2026-01-05 10:30:00 Food 30.50"
is "weekday is three letters" "$(j '[.details[].weekday] | join(",")')" "Sun,Sun,Tue,Mon"
is "description comes back exactly as typed" "$(j '.details[3].description')" "<script>alert(1)</script>"
printf '%s' "$BODY" | grep -q '<script>'; [ $? = 1 ]; ok $? "no raw <script> in the answer (escaped as \\u003C)"
is "summary per type (discarded spend counts as 0, spread spend left out)" \
   "$(j '[.summary[] | .type + "=" + (.amount | tostring)] | join(", ")')" "Bills=12.5, Food=37.75, Travel=1250.75"
is "summary total" "$(j .total)" "1301"
printf '%s' "$BODY" | grep -q 'bob lunch'; [ $? = 1 ]; ok $? "bob's spends are not visible to alice"
call alice GET "spends&from=2026-01-06&to=2026-01-06"
is "one-day range includes that day" "$(j '[.details[].description] | join(",")')|$(j .total)" "Train|1250.75"
call alice GET "spends&from=2026-01-07&to=2026-01-10"
is "range with no spends" "$(j '.details | length')|$(j '.summary | length')|$(j .total)" "0|0|0"
call alice GET "spends&from=x&to=2026-01-11";            is "bad From -> 400" "$STATUS|$(j .error)" "400|Pick a valid From and To date."
call alice GET "spends&from=2026-01-05";                 is "missing To -> 400" "$STATUS" 400
call alice GET "spends&from=2026-02-30&to=2026-03-01";   is "impossible date -> 400" "$STATUS" 400
call alice GET "spends&from[]=1&to=2026-03-01";          is "From as a list -> 400" "$STATUS" 400

echo "== Daily and weekday totals"
call alice GET "totals/daily&limit=all"
is "daily totals, newest first; spread spends count in full" \
   "$(j '[.rows[] | .label + "=" + (.amount | tostring)] | join(", ")')" "2026-01-11=19.75, 2026-01-06=4250.75, 2026-01-05=30.5"
is "daily total and average per day shown" "$(j .total)|$(j .average)" "4301|1433.67"
call alice GET "totals/daily&limit=30";   is "last 30 days with spends" "$(j '.rows | length')" 3
call alice GET "totals/daily&limit=1";    is "limit 1: latest day only, its own total and average" "$(j '.rows[0].label')|$(j .total)|$(j .average)" "2026-01-11|19.75|19.75"
call alice GET "totals/weekday&limit=all"
is "weekday totals, Sunday first" "$(j '[.rows[] | .label + "=" + (.amount | tostring)] | join(", ")')" "Sunday=19.75, Tuesday=4250.75, Monday=30.5"
is "weekday total and average per weekday" "$(j .total)|$(j .average)" "4301|1433.67"
call alice GET "totals/weekday&limit=30"; is "weekday with limit 30 is the same" "$(j '.rows | length')" 3
call alice GET "totals/daily&limit=1;DROP"; is "bad limit -> 400" "$STATUS|$(j .error)" "400|Invalid limit."
call alice GET "totals/daily&limit=0";      is "limit 0 -> 400" "$STATUS" 400
call alice GET "totals/daily";              is "no limit -> 400" "$STATUS" 400
call alice GET "totals/weekday&limit=-3";   is "negative limit -> 400" "$STATUS" 400

echo "== A new user with no data"
login carol carol@example.com carol-secret-pw;  is "carol logs in" "$STATUS" 200
call carol GET networth;                       is "no assets, hidden: nothing listed, no numbers" "$(j .locked)|$(j '.assets | length')|$(j 'has("total")')" "true|0|false"
call carol POST unlock '{"password": "carol-secret-pw"}'
call carol GET "totals/daily&limit=30";        is "no spends: empty totals, no divide-by-zero" "$STATUS|$(j '.rows | length')|$(j .total)|$(j .average)" "200|0|0|0"
call carol GET networth;                       is "no assets: zero totals" "$(j '.assets | length')|$(j .total)|$(j .amortization)|$(j .profit)" "0|0|0|0"
call carol POST spends "$(spend 2026-01-05T10:00 Bills 'Largest allowed' 99999999.99)"
is "largest amount 99,999,999.99 is accepted" "$STATUS|$(sql "SELECT amount FROM spendrecords WHERE user = 'carol@example.com'")" "200|99999999.99"

echo "== Net worth"
NAME="x');alert(1);//\"<b>"
call alice POST networth "$(asset '' "$NAME" 1000 7.5)"
is "add an asset -> 200" "$STATUS" 200
A1=$(j .id)
call alice POST networth "$(asset '' 'Car loan' -280000 9)"
A2=$(j .id)
call alice POST lock;                                is "hide numbers -> 200" "$STATUS|$(j .ok)" "200|true"
call alice GET networth
is "list -> 200, hidden until the password is entered" "$STATUS|$(j .locked)" "200|true"
is "hidden: ids only, no names or totals" "$(j '[.assets[] | keys] | flatten | unique | join(",")')|$(j '.assets | length')|$(j 'has("total")')" "id|2|false"
call alice POST unlock '{"password": "alice-secret-pw"}'; is "show the numbers again" "$STATUS" 200
call alice GET networth
is "list -> 200" "$STATUS" 200
is "unlocked, with the seconds left" "$(j .locked)|$(j '.unlockedFor > 0')" "false|true"
is "name comes back exactly as typed" "$(j '.assets[0].name')" "$NAME"
is "asset: amount, yield and value after yield" "$(j '.assets[0] | .amount + "|" + .percent + "|" + (.amortized | tostring)')" "1000.00|7.50|1075"
is "debt: negative amount and value" "$(j '.assets[1] | .amount + "|" + (.amortized | tostring)')" "-280000.00|-305200"
is "total, amortization and profit" "$(j .total)|$(j .amortization)|$(j .profit)" "-279000|-304125|-25125"
printf '%s' "$BODY" | grep -q 'bob house'; [ $? = 1 ]; ok $? "bob's assets are not visible to alice"
call alice POST networth "$(asset "$A1" Savings -250.25 0)"
is "edit own asset" "$STATUS|$(sql "SELECT CONCAT(n.name, '|', n.amount, '|', y.percent) FROM networth n JOIN networthyield y ON y.networthid = n.id WHERE n.id = $A1")" "200|Savings|-250.25|0.00"
call alice POST networth "{\"id\": $A2, \"name\": \"Car loan\", \"amount\": -270000, \"percent\": 9.25}"
is "edit with JSON numbers" "$STATUS|$(sql "SELECT CONCAT(n.amount, '|', y.percent) FROM networth n JOIN networthyield y ON y.networthid = n.id WHERE n.id = $A2")" "200|-270000.00|9.25"
call alice POST networth "$(asset "$BOB_ASSET" stolen 1 0)"
is "editing bob's asset -> 404" "$STATUS|$(j .error)" "404|Asset not found."
call alice POST networth "$(asset abc x 1 0)";       is "edit with a bad id -> 404" "$STATUS" 404
call alice POST networth "$(asset 999999 x 1 0)";    is "edit an id that doesn't exist -> 404" "$STATUS" 404
call alice POST networth/delete "{\"id\": $BOB_ASSET}"
is "deleting bob's asset answers like any other id" "$STATUS" 200
is "bob's asset is unchanged and still there" "$(sql "SELECT CONCAT(name, '|', amount, '|', user) FROM networth WHERE id = $BOB_ASSET")" "bob house|5000000.00|bob@example.com"
call alice POST networth/delete '{"id": "x"}';       is "delete with a bad id -> 400" "$STATUS|$(j .error)" "400|Invalid asset."
call alice POST networth/delete "{\"id\": $A2}"
is "delete own asset, with its yield" "$STATUS|$(sql "SELECT COUNT(*) FROM networth WHERE id = $A2")|$(sql "SELECT COUNT(*) FROM networthyield WHERE networthid = $A2")" "200|0|0"
nw_bad() { call alice POST networth "$2"; is "$1 -> 400" "$STATUS|$(j .error)" "400|$3"; }
nw_bad "no name" "$(asset '' '' 5 0)" "Enter an asset name of up to 100 characters."
nw_bad "name of 101 characters" "$(asset '' "$(printf 'n%.0s' $(seq 1 101))" 5 0)" "Enter an asset name of up to 100 characters."
nw_bad "amount with letters" "$(asset '' x abc 0)" "Amount and yield must be numbers."
nw_bad "empty yield" "$(asset '' x 5 '')" "Amount and yield must be numbers."
nw_bad "amount over the limit" "$(asset '' x 100000000 0)" "Amount and yield must be numbers."
call alice POST networth "$(asset '' 'Two parts' 5+5.5 0)"
is "amounts may be sums, like on the spend form" "$STATUS|$(sql "SELECT amount FROM networth WHERE id = $(j .id)")" "200|10.50"
call alice POST networth/delete "{\"id\": $(j .id)}"
is "only the edited asset is left" "$(sql "SELECT COUNT(*) FROM networth WHERE user = 'alice@example.com'")" 1
call alice POST lock
call alice GET networth;                             is "hidden again: no name or numbers" "$(j .locked)|$(j '.assets[0] | has("name") or has("amount")')" "true|false"
call alice GET "spends&from=2026-01-05&to=2026-01-11"
is "one Hide numbers hides the spends too" "$(j .locked)|$(j 'has("total")')" "true|false"

echo "== Login throttling"
sql "DELETE FROM login_attempts"
for i in 1 2 3 4 5; do login bob bob@example.com "guess$i"; done
is "5th wrong password -> 401" "$STATUS" 401
login bob bob@example.com bob-secret-pw
is "6th try is paused, even with the right password" "$STATUS|$(j .error)" "429|Too many failed attempts. Try again in 15 minutes."
is "and bob was not logged in (his hash is untouched)" "$(sql "SELECT pwd FROM users WHERE email = 'bob@example.com'")" "$BOB_HASH"
sql "DELETE FROM login_attempts WHERE email = 'bob@example.com'"
login bob bob@example.com bob-secret-pw
is "bob logs in once the window has passed" "$STATUS|$(j .email)" "200|bob@example.com"
P=$(sql "SELECT pwd FROM users WHERE email = 'bob@example.com'")
[ "$P" != "$BOB_HASH" ] && case "$P" in '$2y$04$'*) false;; '$2y$'*) true;; *) false;; esac
ok $? "bob's cost-4 hash was re-saved as a hash with the current settings" "$P"
call bob POST unlock '{"password": "bob-secret-pw"}'; is "and his password works with the new hash" "$STATUS" 200
call bob POST lock
for i in 1 2 3 4 5; do call bob POST unlock "{\"password\": \"guess$i\"}"; done
is "5th wrong password to show net worth -> 400" "$STATUS|$(j .error)" "400|Wrong password."
call bob POST unlock '{"password": "bob-secret-pw"}'
is "6th is paused like a login, even with the right password" "$STATUS|$(j .error)" "429|Too many failed attempts. Try again in 15 minutes."
call bob GET networth;                    is "and bob's numbers stay hidden" "$(j .locked)" true
sql "DELETE FROM login_attempts"
for i in 1 2 3 4 5 6 7 8 9 10; do login anon "user$i@example.com" wrong; done
login dave alice@example.com alice-secret-pw
is "10 failures on any accounts pause logins from that network" "$STATUS" 429
sql "DELETE FROM login_attempts"

echo "== tools/hash-password.php"
if command -v php >/dev/null; then
    HASH_PW=(php "$ROOT/tools/hash-password.php")
    H=$(printf 'frank-secret-pw\nfrank-secret-pw\n' | "${HASH_PW[@]}" 2>/dev/null)
    case "$H" in '$2y$'*) r=0;; *) r=1;; esac; ok $r "prints a bcrypt hash" "$H"
    sql "INSERT INTO users(email, pwd) VALUES ('frank@example.com', '$H')"
    login frank frank@example.com frank-secret-pw
    is "an account added with that hash logs in" "$STATUS|$(j .email)" "200|frank@example.com"
    OUT=$(printf 'one-pw\nanother-pw\n' | "${HASH_PW[@]}" 2>/dev/null); r=$?
    [ "$r" != 0 ] && [ -z "$OUT" ]; ok $? "two different entries: prints nothing and fails"
    OUT=$(printf '\n\n' | "${HASH_PW[@]}" 2>/dev/null); r=$?
    [ "$r" != 0 ] && [ -z "$OUT" ]; ok $? "an empty password: prints nothing and fails"
else
    echo "SKIP  tools/hash-password.php (needs php)"
fi

echo "== Sessions"
F=$("${CURL[@]}" -D - -o /dev/null -b 'PEXSESSID=attackerchosen123' "$API?route=session" | tr -d '\r' | grep -i '^set-cookie: PEXSESSID' | sed 's/.*PEXSESSID=//; s/;.*//')
[ -n "$F" ] && [ "$F" != "attackerchosen123" ]; ok $? "a made-up session ID is replaced (strict mode)"
if [ -n "$SESSION_DIR" ] && [ -f "$SESSION_DIR/sess_$(sid bob)" ]; then
    sed -i 's/last_activity|i:[0-9]*/last_activity|i:1000/' "$SESSION_DIR/sess_$(sid bob)"
    call bob GET networth
    is "idle session expires: 401 with the message for the login page" "$STATUS|$(j .message)" "401|Your session expired. Please log in again."
    call bob GET session
    is "the message is shown only once" "$(j .loggedIn)|$(j .message)" "false|null"
    login bob bob@example.com bob-secret-pw
    sed -i 's/login_time|i:[0-9]*/login_time|i:1000/' "$SESSION_DIR/sess_$(sid bob)"
    call bob GET session
    is "a session older than 12 hours expires, even if active" "$(j .loggedIn)|$(j .message)" "false|Your session expired. Please log in again."
else
    echo "SKIP  session expiry (set SESSION_DIR to PHP's session folder to test it)"
fi

echo "== Logout"
call alice POST logout '{}' -;            is "logout without the token -> 403" "$STATUS" 403
call alice GET session;                   is "still logged in" "$(j .loggedIn)" true
call alice POST unlock '{"password": "alice-secret-pw"}'
is "numbers shown before logging out" "$STATUS" 200
call alice POST logout
is "logout -> 200" "$STATUS" 200
header set-cookie | grep -qi 'PEXSESSID=deleted\|PEXSESSID=;'; ok $? "logout clears the session cookie"
printf '%s\n' "$HEADERS" | grep -i '^set-cookie: PEXSESSID' | grep -qi 'path=/;\|path=/$'; ok $? "and also an old cookie from before the split (path /)"
call alice GET networth;                  is "logged out: data -> 401" "$STATUS" 401
call alice POST logout;                   is "logout again -> 401" "$STATUS" 401
login alice ALICE@example.com alice-secret-pw
is "log in again; email is not case-sensitive" "$STATUS|$(j .email)" "200|alice@example.com"
call alice GET networth;                  is "a new login starts with the numbers hidden" "$(j .locked)" true

echo
echo "passed: $pass  failed: $fail"
[ "$fail" = 0 ]
