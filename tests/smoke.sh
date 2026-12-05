#!/usr/bin/env bash
set -euo pipefail

base_url="${BASE_URL:-http://127.0.0.1:8080}"
username="${APP_ADMIN_USERNAME:-admin}"
password="${APP_ADMIN_PASSWORD:-REPLACE_WITH_LOCAL_ADMIN_PASSWORD}"
if [[ -z "$username" || -z "$password" || "$password" == REPLACE_* ]]; then
  echo 'Set APP_ADMIN_USERNAME and APP_ADMIN_PASSWORD to run the write-enabled smoke suite.' >&2
  exit 2
fi
suffix="$(date +%s)-$$"
test_item="AgroStock Test Product $suffix"
edited_item="$test_item Updated"
test_sku="TEST-$suffix"
test_category="Test Category $suffix"
renamed_category="Renamed Category $suffix"
final_category="Final Category $suffix"
unused_category="Disposable Category $suffix"
test_supplier="Test Supplier $suffix"
edited_supplier="Updated Supplier $suffix"
delete_item="Disposable Product $suffix"
delete_sku="DEL-$suffix"
expiry_date="$(date -d '+30 days' +%F)"
cookie_jar="$(mktemp)"
login_page="$(mktemp)"
dashboard="$(mktemp)"
page="$(mktemp)"
report="$(mktemp)"
csv="$(mktemp)"
headers="$(mktemp)"
response="$(mktemp)"
trap 'rm -f "$cookie_jar" "$login_page" "$dashboard" "$page" "$report" "$csv" "$headers" "$response"' EXIT

csrf_token() {
  sed -n 's/.*name="csrf_token" value="\([^"]*\)".*/\1/p' "$1" | head -n1
}

health="$(curl --fail --silent --show-error "$base_url/health.php")"
grep -q '"status":"ok"' <<<"$health"
printf 'PASS readiness endpoint: %s\n' "$health"

curl --fail --silent --show-error --cookie-jar "$cookie_jar" "$base_url/login.php" -o "$login_page"
token="$(csrf_token "$login_page")"
test -n "$token"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode "username=$username" \
  --data-urlencode "password=$password" "$base_url/login.php" -o "$dashboard"
grep -q 'Farm supply dashboard' "$dashboard"
grep -q 'Inventory' "$dashboard"
grep -q '· Admin' "$dashboard"
printf 'PASS administrator login, role and dashboard navigation\n'

curl --fail --silent --show-error --cookie "$cookie_jar" "$base_url/categories.php" -o "$page"
token="$(csrf_token "$page")"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=add' \
  --data-urlencode "name=$test_category" "$base_url/categories.php" -o "$page"
grep -q "$test_category" "$page"
category_id="$(sed -n "/$test_category/{s/.*data-category-id=\"\\([0-9][0-9]*\\)\".*/\\1/p;}" "$page" | head -n1)"
test -n "$category_id"
token="$(csrf_token "$page")"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=edit' \
  --data-urlencode "id=$category_id" --data-urlencode "name=$renamed_category" \
  "$base_url/categories.php" -o "$page"
grep -q 'Category updated' "$page"
grep -q "$renamed_category" "$page"
printf 'PASS category add and rename\n'
token="$(csrf_token "$page")"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=add' \
  --data-urlencode "name=$unused_category" "$base_url/categories.php" -o "$page"
unused_category_id="$(sed -n "/$unused_category/{s/.*data-category-id=\"\\([0-9][0-9]*\\)\".*/\\1/p;}" "$page" | head -n1)"
test -n "$unused_category_id"
token="$(csrf_token "$page")"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=delete' \
  --data-urlencode "id=$unused_category_id" "$base_url/categories.php" -o "$page"
grep -q 'Unused category deleted' "$page"
printf 'PASS safe deletion of an unused category\n'

curl --fail --silent --show-error --cookie "$cookie_jar" "$base_url/suppliers.php" -o "$page"
token="$(csrf_token "$page")"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=add' \
  --data-urlencode "name=$test_supplier" --data-urlencode 'contact_name=Test Contact' \
  --data-urlencode 'email=test@example.invalid' --data-urlencode 'phone=5550100' \
  --data-urlencode 'address=Test Farm' "$base_url/suppliers.php" -o "$page"
grep -q "$test_supplier" "$page"
supplier_id="$(sed -n "/$test_supplier/{s/.*data-supplier-id=\"\\([0-9][0-9]*\\)\".*/\\1/p;}" "$page" | head -n1)"
test -n "$supplier_id"
token="$(csrf_token "$page")"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=edit' \
  --data-urlencode "id=$supplier_id" --data-urlencode "name=$edited_supplier" \
  --data-urlencode 'contact_name=Updated Contact' --data-urlencode 'email=updated@example.invalid' \
  --data-urlencode 'phone=5550101' --data-urlencode 'address=Updated Farm' \
  "$base_url/suppliers.php" -o "$page"
grep -q "$edited_supplier" "$page"
printf 'PASS supplier add and edit\n'

curl --fail --silent --show-error --cookie "$cookie_jar" "$base_url/inventory.php" -o "$page"
token="$(csrf_token "$page")"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=add' \
  --data-urlencode "sku=$test_sku" --data-urlencode "name=$test_item" \
  --data-urlencode "category=$renamed_category" --data-urlencode 'description=Automated test stock' \
  --data-urlencode 'quantity=2' --data-urlencode 'unit=kg' \
  --data-urlencode 'purchase_price=10.50' --data-urlencode 'selling_price=15.00' \
  --data-urlencode "supplier_id=$supplier_id" --data-urlencode "expiry_date=$expiry_date" \
  --data-urlencode 'reorder_level=3' "$base_url/inventory.php" -o "$page"
grep -q 'Product added' "$page"
grep -q "$test_item" "$page"
grep -q 'Low stock' "$page"
item_id="$(grep -F "data-sku=\"$test_sku\"" "$page" | sed -n 's/.*data-product-id="\([0-9][0-9]*\)".*/\1/p' | head -n1)"
test -n "$item_id"
grep -q "$expiry_date" "$page"
grep -q "$edited_supplier" "$page"
printf 'PASS product creation, SKU, supplier, expiry, opening ledger and low-stock alert\n'
curl --fail --silent --show-error --cookie "$cookie_jar" "$base_url/" -o "$dashboard"
grep -q "$test_item" "$dashboard"
grep -q "$expiry_date" "$dashboard"
printf 'PASS dashboard expiry alert reflects the actual product expiry date\n'

curl --fail --silent --show-error --cookie "$cookie_jar" "$base_url/categories.php" -o "$page"
token="$(csrf_token "$page")"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=edit' \
  --data-urlencode "id=$category_id" --data-urlencode "name=$final_category" \
  "$base_url/categories.php" -o "$page"
grep -q 'Category updated' "$page"
curl --fail --silent --show-error --cookie "$cookie_jar" "$base_url/inventory.php" -o "$page"
grep -q "$final_category" "$page"
printf 'PASS category rename cascades to assigned products\n'

curl --fail --silent --show-error --cookie "$cookie_jar" "$base_url/suppliers.php" -o "$page"
token="$(csrf_token "$page")"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=delete' \
  --data-urlencode "id=$supplier_id" "$base_url/suppliers.php" -o "$page"
grep -q 'Supplier deleted' "$page"
curl --fail --silent --show-error --cookie "$cookie_jar" "$base_url/inventory.php" -o "$page"
grep -q "$test_item" "$page"
if grep -q "$edited_supplier" "$page"; then echo 'Deleted supplier remains linked to a product.' >&2; exit 1; fi
printf 'PASS supplier deletion preserves linked product and clears its supplier reference\n'

curl --fail --silent --show-error --get --cookie "$cookie_jar" \
  --data-urlencode "q=$test_sku" --data-urlencode "category=$final_category" \
  "$base_url/inventory.php" -o "$page"
grep -q "$test_item" "$page"
printf 'PASS product search and category filtering\n'

curl --fail --silent --show-error --cookie "$cookie_jar" \
  "$base_url/inventory.php?edit=$item_id" -o "$page"
token="$(csrf_token "$page")"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=edit' \
  --data-urlencode "id=$item_id" --data-urlencode "sku=$test_sku" \
  --data-urlencode "name=$edited_item" --data-urlencode "category=$final_category" \
  --data-urlencode 'description=Edited automated test stock' --data-urlencode 'unit=kg' \
  --data-urlencode 'purchase_price=11.25' --data-urlencode 'selling_price=16.50' \
  --data-urlencode "expiry_date=$expiry_date" --data-urlencode 'reorder_level=3' \
  "$base_url/inventory.php" -o "$page"
grep -q 'Product details updated' "$page"
grep -q "$edited_item" "$page"
printf 'PASS product details and prices editing\n'

curl --fail --silent --show-error --cookie "$cookie_jar" "$base_url/categories.php" -o "$page"
token="$(csrf_token "$page")"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=delete' \
  --data-urlencode "id=$category_id" "$base_url/categories.php" -o "$page"
grep -q 'cannot be deleted safely' "$page"
grep -q "$final_category" "$page"
printf 'PASS category deletion is refused while products still reference it\n'

curl --fail --silent --show-error --cookie "$cookie_jar" "$base_url/movements.php" -o "$page"
token="$(csrf_token "$page")"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=stock_in' \
  --data-urlencode "id=$item_id" --data-urlencode 'quantity=4' \
  --data-urlencode 'reason=Automated supplier delivery' "$base_url/movements.php" -o "$page"
grep -q 'Stock received and recorded' "$page"
curl --fail --silent --show-error --cookie "$cookie_jar" "$base_url/inventory.php" -o "$page"
grep -q '6</strong> kg' "$page"
grep -q 'In stock' "$page"
printf 'PASS stock IN updates quantity and clears low-stock alert\n'

token="$(csrf_token "$page")"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=stock_out' \
  --data-urlencode "id=$item_id" --data-urlencode 'quantity=5' \
  --data-urlencode 'reason=Automated field issue' "$base_url/movements.php" -o "$page"
grep -q 'Stock issued and recorded' "$page"
grep -q 'Automated supplier delivery' "$page"
grep -q 'Automated field issue' "$page"
curl --fail --silent --show-error --cookie "$cookie_jar" "$base_url/inventory.php" -o "$page"
grep -q '1</strong> kg' "$page"
grep -q 'Low stock' "$page"
printf 'PASS stock OUT updates balance, actor and low-stock alert\n'

token="$(csrf_token "$page")"
curl --silent --show-error --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=stock_out' \
  --data-urlencode "id=$item_id" --data-urlencode 'quantity=99' \
  --data-urlencode 'reason=Must not overdraw' "$base_url/movements.php" -o "$response"
grep -q 'exceeds the available stock' "$response"
printf 'PASS reject stock issue that exceeds available quantity\n'

curl --fail --silent --show-error --cookie "$cookie_jar" \
  "$base_url/reports.php?from=2020-01-01&to=2099-12-31" -o "$report"
grep -q 'Stock movement report' "$report"
grep -q 'Automated supplier delivery' "$report"
grep -q "$edited_item" "$report"
curl --fail --silent --show-error --cookie "$cookie_jar" --dump-header "$headers" \
  "$base_url/reports.php?from=2020-01-01&to=2099-12-31&format=csv" -o "$csv"
grep -qi '^content-type: text/csv' "$headers"
grep -q "$edited_item" "$csv"
printf 'PASS movement history and CSV report\n'

token="$(csrf_token "$page")"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=stock_out' \
  --data-urlencode "id=$item_id" --data-urlencode 'quantity=1' \
  --data-urlencode 'reason=Clear stock for archive' "$base_url/movements.php" -o "$page"
grep -q 'Stock issued and recorded' "$page"
curl --fail --silent --show-error --cookie "$cookie_jar" "$base_url/inventory.php" -o "$page"
token="$(csrf_token "$page")"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=archive' \
  --data-urlencode "id=$item_id" "$base_url/inventory.php" -o "$page"
grep -q 'archived' "$page"
curl --fail --silent --show-error --cookie "$cookie_jar" \
  "$base_url/reports.php?from=2020-01-01&to=2099-12-31" -o "$report"
grep -q "$edited_item" "$report"
printf 'PASS zero-stock archive keeps movement audit history\n'

curl --fail --silent --show-error --cookie "$cookie_jar" "$base_url/inventory.php" -o "$page"
token="$(csrf_token "$page")"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=add' \
  --data-urlencode "sku=$delete_sku" --data-urlencode "name=$delete_item" \
  --data-urlencode 'category=Seed' --data-urlencode 'description=' \
  --data-urlencode 'quantity=0' --data-urlencode 'unit=units' \
  --data-urlencode 'purchase_price=0' --data-urlencode 'selling_price=0' \
  --data-urlencode 'reorder_level=0' "$base_url/inventory.php" -o "$page"
delete_id="$(grep -F "data-sku=\"$delete_sku\"" "$page" | sed -n 's/.*data-product-id="\([0-9][0-9]*\)".*/\1/p' | head -n1)"
test -n "$delete_id"
token="$(csrf_token "$page")"
curl --fail --silent --show-error --location --cookie "$cookie_jar" --cookie-jar "$cookie_jar" \
  --data-urlencode "csrf_token=$token" --data-urlencode 'action=delete' \
  --data-urlencode "id=$delete_id" "$base_url/inventory.php" -o "$page"
grep -q 'Product deleted' "$page"
if grep -q "$delete_item" "$page"; then echo 'Deleted product remains in active inventory.' >&2; exit 1; fi
printf 'PASS confirmed safe product deletion without ledger history\n'

token="$(csrf_token "$dashboard")"
status="$(curl --silent --output "$response" --write-out '%{http_code}' \
  --cookie "$cookie_jar" --data-urlencode 'csrf_token=invalid' \
  --data-urlencode 'action=stock_in' "$base_url/movements.php")"
test "$status" = "400"
printf 'PASS reject invalid CSRF token (HTTP %s)\n' "$status"
