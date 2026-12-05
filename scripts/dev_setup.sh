#!/usr/bin/env bash
set -euo pipefail

if [[ -e .env ]]; then
  echo 'Refusing to overwrite existing .env. Keep it, or move it aside yourself before retrying.' >&2
  exit 1
fi

if ! command -v openssl >/dev/null 2>&1; then
  echo 'OpenSSL is required to generate local development passwords.' >&2
  exit 1
fi

umask 077
admin_password="$(openssl rand -hex 24)"
port="${APP_PORT:-8080}"

{
  printf 'APP_ENV=development\n'
  printf 'APP_FORCE_SECURE_COOKIES=0\n'
  printf 'APP_ADMIN_USERNAME=admin\n'
  printf 'APP_ADMIN_PASSWORD=%s\n' "$admin_password"
  printf 'APP_DEMO_USERNAME=trainer\n'
  printf 'APP_DEMO_PASSWORD=AgroStockDemo2026\n'
  printf 'APP_PORT=8080\n'
  printf 'DB_NAME=fieldstock\n'
  printf 'DB_USER=fieldstock\n'
  printf 'DB_PASSWORD=\n'
  printf 'DB_ROOT_PASSWORD=\n'
} > .env
chmod 600 .env

docker compose up --build --detach --wait
docker compose exec -T app php /var/www/html/app/migrate.php
docker compose exec -T app php /var/www/html/app/create_user.php admin --from-env
printf 'AgroStock is ready at http://127.0.0.1:%s/login.php\n' "$port"
printf 'Local administrator username: admin\n'
printf 'A random administrator password is stored in the ignored .env file.\n'
printf 'To display it locally, run: sed -n '\''s/^APP_ADMIN_PASSWORD=//p'\'' .env\n'
