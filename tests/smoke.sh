#!/usr/bin/env bash
set -euo pipefail

base_url="${BASE_URL:-http://127.0.0.1:8080}"
username="${APP_ADMIN_USERNAME:-admin}"
password="${APP_ADMIN_PASSWORD:-REPLACE_WITH_LOCAL_ADMIN_PASSWORD}"
if [[ -z "$username" || -z "$password" || "$password" == REPLACE_* ]]; then
  echo 'Set APP_ADMIN_USERNAME and APP_ADMIN_PASSWORD to run the write-enabled smoke suite.' >&2
  exit 2
fi
test_item="CI Demo Seed $(date +%s)-$$"
edited_item="$test_item Updated"
cookie_jar="$(mktemp)"
login_page="$(mktemp)"
dashboard="$(mktemp)"
report="$(mktemp)"
csv="$(mktemp)"
headers="$(mktemp)"
trap 'rm -f "$cookie_jar" "$login_page" "$dashboard" "$report" "$csv" "$headers"' EXIT

csrf_token() {
  sed -n 's/.*name="csrf_token" value="\([^"]*\)".*/\1/p' "$1" | head -n1
}

health="$(curl --fail --silent --show-error "$base_url/health.php")"
grep -q '"status":"ok"' <<<"$health"
printf 'PASS readiness endpoint: %s\n' "$health"

curl --fail --silent --show-error --cookie-jar "$cookie_jar" \
  "$base_url/login.php" -o "$login_page"
token="$(csrf_token "$login_page")"
test -n "$token"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode "username=$username" \
  --data-urlencode "password=$password" "$base_url/login.php" -o "$dashboard"
grep -q 'Farm supply dashboard' "$dashboard"
printf 'PASS administrator login and dashboard\n'

token="$(csrf_token "$dashboard")"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=add' \
  --data-urlencode "name=$test_item" --data-urlencode 'category=Seed' \
  --data-urlencode 'quantity=2' --data-urlencode 'unit=kg' \
  --data-urlencode 'reorder_level=3' "$base_url/" -o "$dashboard"
grep -q 'opening quantity is recorded' "$dashboard"
grep -q "$test_item" "$dashboard"
grep -q 'Low stock' "$dashboard"
printf 'PASS product creation, opening-balance ledger and low-stock alert\n'

token="$(csrf_token "$dashboard")"
curl --fail --silent --show-error --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=add' \
  --data-urlencode "name=$test_item" --data-urlencode 'category=Seed' \
  --data-urlencode 'quantity=2' --data-urlencode 'unit=kg' \
  --data-urlencode 'reorder_level=3' "$base_url/" -o "$dashboard"
grep -q 'already exists in this category' "$dashboard"
printf 'PASS duplicate product validation\n'

item_id="$(sed -n '/name="action" value="stock_in"/,/name="id"/{s/.*name="id" value="\([0-9][0-9]*\)".*/\1/p;}' "$dashboard" | head -n1)"
test -n "$item_id"
token="$(csrf_token "$dashboard")"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=edit' \
  --data-urlencode "id=$item_id" --data-urlencode "name=$edited_item" \
  --data-urlencode 'category=Seed' --data-urlencode 'unit=kg' \
  --data-urlencode 'reorder_level=3' --data-urlencode 'quantity=2' "$base_url/" -o "$dashboard"
grep -q 'Product details updated' "$dashboard"
grep -q "$edited_item" "$dashboard"
printf 'PASS product detail editing\n'

token="$(csrf_token "$dashboard")"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=stock_in' \
  --data-urlencode "id=$item_id" --data-urlencode 'quantity=4' \
  --data-urlencode 'reason=Supplier delivery' "$base_url/" -o "$dashboard"
grep -q 'Stock received and recorded' "$dashboard"
grep -q 'In stock' "$dashboard"
printf 'PASS transactional stock-in and alert clearance\n'

token="$(csrf_token "$dashboard")"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=stock_out' \
  --data-urlencode "id=$item_id" --data-urlencode 'quantity=2' \
  --data-urlencode 'reason=Field application' "$base_url/" -o "$dashboard"
grep -q 'Stock issued and recorded' "$dashboard"
grep -q 'Supplier delivery' "$dashboard"
grep -q 'Field application' "$dashboard"
printf 'PASS transactional stock-out and recent movement history\n'

token="$(csrf_token "$dashboard")"
curl --fail --silent --show-error --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=stock_out' \
  --data-urlencode "id=$item_id" --data-urlencode 'quantity=99' \
  --data-urlencode 'reason=Must not overdraw' "$base_url/" -o "$dashboard"
grep -q 'exceeds the available stock' "$dashboard"
grep -q "$edited_item" "$dashboard"
printf 'PASS reject stock issue that exceeds available quantity\n'

token="$(csrf_token "$dashboard")"
curl --fail --silent --show-error --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=stock_in' \
  --data-urlencode "id=$item_id" --data-urlencode 'quantity=-1' \
  --data-urlencode 'reason=Invalid test quantity' "$base_url/" -o "$dashboard"
grep -q 'positive whole-number quantity' "$dashboard"
printf 'PASS reject negative stock transaction input\n'

curl --fail --silent --show-error --cookie "$cookie_jar" \
  "$base_url/reports.php" -o "$report"
grep -q 'Stock movement report' "$report"
grep -q 'Transaction ledger' "$report"
grep -q 'Supplier delivery' "$report"
grep -q "$test_item" "$report"
status="$(curl --silent --output /dev/null --write-out '%{http_code}' \
  --cookie "$cookie_jar" "$base_url/reports.php?from=2026-02-31&to=2026-03-01")"
test "$status" = "400"
curl --fail --silent --show-error --cookie "$cookie_jar" --dump-header "$headers" \
  "$base_url/reports.php?format=csv" -o "$csv"
grep -qi '^content-type: text/csv' "$headers"
grep -q '"Date and time",Product,Category,Movement' "$csv"
grep -q "$edited_item" "$csv"
printf 'PASS date-filtered transaction report, invalid date rejection and CSV export\n'

token="$(csrf_token "$dashboard")"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=stock_out' \
  --data-urlencode "id=$item_id" --data-urlencode 'quantity=4' \
  --data-urlencode 'reason=Clear stock for archive' "$base_url/" -o "$dashboard"
grep -q 'Low stock' "$dashboard"

token="$(csrf_token "$dashboard")"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=archive' \
  --data-urlencode "id=$item_id" "$base_url/" -o "$dashboard"
grep -q 'product archived' "$dashboard"
curl --fail --silent --show-error --get --cookie "$cookie_jar" \
  --data-urlencode "q=$edited_item" "$base_url/" -o "$dashboard"
grep -q 'No products match this search' "$dashboard"
grep -q "$edited_item" "$dashboard"
curl --fail --silent --show-error --cookie "$cookie_jar" \
  "$base_url/reports.php?format=csv" -o "$csv"
grep -q "$edited_item" "$csv"
printf 'PASS archive zero-stock product while retaining searchable audit history\n'

status="$(curl --silent --output /dev/null --write-out '%{http_code}' \
  --cookie "$cookie_jar" --data 'csrf_token=invalid&action=stock_in' "$base_url/")"
test "$status" = "400"
printf 'PASS reject invalid CSRF token (HTTP %s)\n' "$status"
