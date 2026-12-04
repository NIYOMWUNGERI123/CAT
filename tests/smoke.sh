#!/usr/bin/env bash
set -euo pipefail

base_url="${BASE_URL:-http://127.0.0.1:8080}"
username="${APP_ADMIN_USERNAME:-admin}"
password="${APP_ADMIN_PASSWORD:-REPLACE_WITH_LOCAL_ADMIN_PASSWORD}"
cookie_jar="$(mktemp)"
login_page="$(mktemp)"
dashboard="$(mktemp)"
trap 'rm -f "$cookie_jar" "$login_page" "$dashboard"' EXIT

health="$(curl --fail --silent --show-error "$base_url/health.php")"
grep -q '"status":"ok"' <<<"$health"
printf 'PASS health endpoint: %s\n' "$health"

curl --fail --silent --show-error --cookie-jar "$cookie_jar" \
  "$base_url/login.php" -o "$login_page"
token="$(sed -n 's/.*name="csrf_token" value="\([^"]*\)".*/\1/p' "$login_page" | head -n1)"
test -n "$token"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode "username=$username" \
  --data-urlencode "password=$password" "$base_url/login.php" -o "$dashboard"
grep -q 'Inventory overview' "$dashboard"
printf 'PASS administrator login and authenticated dashboard\n'

token="$(sed -n 's/.*name="csrf_token" value="\([^"]*\)".*/\1/p' "$dashboard" | head -n1)"
test -n "$token"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=add' \
  --data-urlencode 'name=CI Demo Seed' --data-urlencode 'category=Seed' \
  --data-urlencode 'quantity=1' --data-urlencode 'unit=kg' \
  --data-urlencode 'reorder_level=3' "$base_url/" -o "$dashboard"
grep -q 'CI Demo Seed' "$dashboard"
grep -q 'Low stock' "$dashboard"
printf 'PASS create inventory item and low-stock notification\n'

token="$(sed -n 's/.*name="csrf_token" value="\([^"]*\)".*/\1/p' "$dashboard" | head -n1)"
curl --fail --silent --show-error --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=add' \
  --data-urlencode 'name=CI Demo Seed' --data-urlencode 'category=Seed' \
  --data-urlencode 'quantity=2' --data-urlencode 'unit=kg' \
  --data-urlencode 'reorder_level=3' "$base_url/" -o "$dashboard"
grep -q 'already exists in this category' "$dashboard"
printf 'PASS reject duplicate inventory item with clear validation\n'

item_id="$(sed -n '/name="action" value="update"/,/name="id"/{s/.*name="id" value="\([0-9][0-9]*\)".*/\1/p;}' "$dashboard" | head -n1)"
test -n "$item_id"
token="$(sed -n 's/.*name="csrf_token" value="\([^"]*\)".*/\1/p' "$dashboard" | head -n1)"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=update' \
  --data-urlencode "id=$item_id" --data-urlencode 'quantity=10' "$base_url/" -o "$dashboard"
grep -q 'Stock quantity updated' "$dashboard"
grep -q 'In stock' "$dashboard"
printf 'PASS update quantity and clear low-stock notification\n'

token="$(sed -n 's/.*name="csrf_token" value="\([^"]*\)".*/\1/p' "$dashboard" | head -n1)"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=add' \
  --data-urlencode 'name=Invalid Quantity' --data-urlencode 'category=Seed' \
  --data-urlencode 'quantity=-1' --data-urlencode 'unit=kg' \
  --data-urlencode 'reorder_level=0' "$base_url/" -o "$dashboard"
grep -q 'non-negative whole-number quantities' "$dashboard"
printf 'PASS reject negative stock quantity\n'

item_id="$(sed -n '/name="action" value="remove"/,/name="id"/{s/.*name="id" value="\([0-9][0-9]*\)".*/\1/p;}' "$dashboard" | head -n1)"
token="$(sed -n 's/.*name="csrf_token" value="\([^"]*\)".*/\1/p' "$dashboard" | head -n1)"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=remove' \
  --data-urlencode "id=$item_id" "$base_url/" -o "$dashboard"
grep -q 'Inventory item removed' "$dashboard"
if grep -q 'CI Demo Seed' "$dashboard"; then
  echo "FAIL removed item remains in inventory" >&2
  exit 1
fi
printf 'PASS remove inventory item\n'

status="$(curl --silent --output /dev/null --write-out '%{http_code}' \
  --cookie "$cookie_jar" --data 'csrf_token=invalid&action=add' "$base_url/")"
test "$status" = "400"
printf 'PASS reject invalid CSRF token (HTTP %s)\n' "$status"
