#!/usr/bin/env bash
set -euo pipefail

if [[ "${EUID}" -ne 0 ]]; then
  echo "Run with sudo: $0 /path/to/fieldstock" >&2
  exit 1
fi

source_dir="${1:-}"
if [[ -z "$source_dir" || ! -f "$source_dir/compose.yaml" ]]; then
  echo "Usage: $0 /path/to/fieldstock (source directory must contain compose.yaml)" >&2
  exit 2
fi
source_dir="$(cd "$source_dir" && pwd)"
if [[ ! -f /etc/fieldstock/production.env ]]; then
  echo "Create /etc/fieldstock/production.env with unique production secrets first." >&2
  exit 3
fi

groupadd --force fieldstock
if ! id fieldstock >/dev/null 2>&1; then
  useradd --system --gid fieldstock --home-dir /var/lib/fieldstock \
    --create-home --shell /usr/sbin/nologin fieldstock
fi
install -d -o root -g fieldstock -m 0750 /opt/fieldstock
install -d -o root -g fieldstock -m 0750 /opt/fieldstock/app /opt/fieldstock/public \
  /opt/fieldstock/database
install -o root -g fieldstock -m 0640 "$source_dir/compose.yaml" /opt/fieldstock/
install -o root -g fieldstock -m 0640 "$source_dir/Dockerfile" /opt/fieldstock/
install -o root -g fieldstock -m 0640 "$source_dir/app/"*.php /opt/fieldstock/app/
install -o root -g fieldstock -m 0640 "$source_dir/public/"*.php /opt/fieldstock/public/
install -o root -g fieldstock -m 0640 "$source_dir/public/"*.css /opt/fieldstock/public/
install -o root -g fieldstock -m 0640 "$source_dir/database/schema.sql" /opt/fieldstock/database/
chown root:root /etc/fieldstock/production.env
chmod 0600 /etc/fieldstock/production.env

cat > /etc/systemd/system/fieldstock.service <<'UNIT'
[Unit]
Description=FieldStock agricultural inventory application
Requires=docker.service
After=docker.service network-online.target

[Service]
Type=oneshot
RemainAfterExit=yes
User=fieldstock
Group=fieldstock
WorkingDirectory=/opt/fieldstock
ExecStart=/usr/bin/docker compose --env-file /etc/fieldstock/production.env up --detach --remove-orphans
ExecStop=/usr/bin/docker compose --env-file /etc/fieldstock/production.env down
TimeoutStartSec=0

[Install]
WantedBy=multi-user.target
UNIT

systemctl daemon-reload
systemctl enable --now fieldstock.service
echo "FieldStock provisioned. Confirm the fieldstock account can access the Docker socket."
