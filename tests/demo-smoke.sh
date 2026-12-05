#!/usr/bin/env bash
set -euo pipefail

base_url="${BASE_URL:-http://127.0.0.1:8080}"
username="${APP_DEMO_USERNAME:-trainer}"
password="${APP_DEMO_PASSWORD:-AgroStockDemo2026}"
test_item="Read Only Demo Must Not Add $(date +%s)-$$"
cookie_jar="$(mktemp)"
login_page="$(mktemp)"
dashboard="$(mktemp)"
mutation_response="$(mktemp)"
trap 'rm -f "$cookie_jar" "$login_page" "$dashboard" "$mutation_response"' EXIT

csrf_token() {
  sed -n 's/.*name="csrf_token" value="\([^"]*\)".*/\1/p' "$1" | head -n1
}

curl --fail --silent --show-error --cookie-jar "$cookie_jar" \
  "$base_url/login.php" -o "$login_page"
token="$(csrf_token "$login_page")"
test -n "$token"
grep -q 'Enter trainer demo' "$login_page"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=demo' \
  "$base_url/login.php" -o "$dashboard"
grep -q 'Trainer access is read-only' "$dashboard"
for page in inventory.php movements.php categories.php suppliers.php; do
  curl --fail --silent --show-error --cookie "$cookie_jar" "$base_url/$page" -o "$dashboard"
  if grep -q 'name="action" value="add"' "$dashboard"; then
    echo "Read-only trainer must not render write controls on $page." >&2
    exit 1
  fi
done
printf 'PASS trainer role is visible and write controls are hidden across management pages\n'

token="$(csrf_token "$dashboard")"
for path in / /inventory.php /movements.php /categories.php /suppliers.php; do
  status="$(curl --silent --output "$mutation_response" --write-out '%{http_code}' \
    --cookie "$cookie_jar" \
    --data-urlencode "csrf_token=$token" --data-urlencode 'action=add' \
    --data-urlencode "name=$test_item" --data-urlencode 'sku=TRAINER-BLOCKED' \
    --data-urlencode 'category=Seed' --data-urlencode 'quantity=2' \
    --data-urlencode 'unit=kg' --data-urlencode 'reorder_level=3' \
    "$base_url$path")"
  test "$status" = "403"
done
curl --fail --silent --show-error --get --cookie "$cookie_jar" \
  --data-urlencode "q=$test_item" "$base_url/inventory.php" -o "$dashboard"
grep -q 'No products match these filters' "$dashboard"
printf 'PASS server returns HTTP 403 for crafted writes on dashboard, inventory, movement and admin pages\n'

curl --fail --silent --show-error --cookie "$cookie_jar" \
  "$base_url/reports.php" -o "$dashboard"
grep -q 'Stock movement report' "$dashboard"
printf 'PASS trainer demo can review stock reports\n'
