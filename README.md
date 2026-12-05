# AgroStock — Agricultural Inventory Management

AgroStock is a PHP 8.3 and MariaDB application for a small agricultural
cooperative. It manages seeds, fertilizers, pesticides and equipment; records
stock receipts/issues in an auditable ledger; flags low stock; and exports
date-filtered movement reports as CSV. Existing Docker and Kubernetes resource
identifiers retain the `fieldstock` name for continuity.

## Features

- Authenticated dashboard with category/product counts and low-stock alerts.
- Product creation, metadata editing, search and safe archiving of zero-stock
  products.
- Transaction-safe stock-in/stock-out entries with before/after balances,
  reason, actor and timestamp. Stock cannot be overdrawn.
- Date-filtered movement report and spreadsheet-safe CSV export.
- CSRF-protected state changes, parameterized SQL, escaped HTML and private
  database networking.

## Run locally with Docker Compose

Requirements: Git, Docker Engine or Docker Desktop, and the Docker Compose v2
plugin. No GitHub login, repository invitation, `.env` file or real credential
is needed to review and run the public trainer demo.

```sh
git clone https://github.com/NIYOMWUNGERI123/CAT.git
cd CAT
docker compose up --build --detach --wait
```

Open `http://127.0.0.1:8080/login.php` and use the read-only trainer account:

- Username: `trainer`
- Password: `AgroStockDemo2026`

The demo credentials are deliberately public and only enabled when
`APP_ENV=development`. The demo user can view the seeded inventory, low-stock
alerts, stock history and reports. The UI hides write controls, and the server
rejects write requests with HTTP 403. The app port is bound to loopback only;
do not expose this development setup to the internet. Check readiness with
`curl -i http://127.0.0.1:8080/health.php`. Stop services with
`docker compose down`; this keeps the database volume.

To run a local writable administrator environment with randomly generated
credentials and a private ignored `.env` file:

```sh
./scripts/dev_setup.sh
```

The script refuses to overwrite an existing `.env`, creates it with mode 0600,
generates unique admin/database passwords, and starts the Compose stack. The
admin password remains in your local `.env`; it is never printed or committed.
Use the trainer account when a read-only review is sufficient.

For TLS-terminated deployments, set `APP_FORCE_SECURE_COOKIES=1` and place an
approved TLS proxy in front. Kubernetes sets `APP_ENV=production`, where the
development demo account is disabled. Manage production credentials outside
the repository; never reuse development values.

## Database initialization and upgrades

On a new volume, MariaDB runs `database/schema.sql` automatically. The schema
adds `is_active` with an idempotent additive migration and creates
`inventory_transactions`; it does not reset existing inventory counts.

MariaDB only runs initialization files when its data directory is empty. Back
up existing data before applying a schema update manually:

```sh
docker compose exec -T db sh -c \
  '
    set -eu
    client_defaults="$(mktemp)"
    trap "rm -f \"$client_defaults\"" EXIT
    chmod 600 "$client_defaults"
    printf "[client]\nuser=%s\npassword=%s\n" "$MARIADB_USER" "$MARIADB_PASSWORD" > "$client_defaults"
    mariadb --defaults-extra-file="$client_defaults" "$MARIADB_DATABASE"
  ' < database/schema.sql
```

Existing product quantities are preserved. Historical movements begin when
this ledger is installed; previous quantity changes cannot be reconstructed.

## Kubernetes lab

Build and load the same image used by Compose:

```sh
docker compose build app
minikube start --driver=docker
minikube image load agrostock:dev
```

Replace every placeholder in `k8s/secrets.example.yaml` before applying it.
For real deployments, use an external secret manager rather than a checked-in
Kubernetes Secret.

```sh
kubectl apply -f k8s/namespace.yaml
kubectl apply -f k8s/config.yaml
kubectl apply -f k8s/secrets.example.yaml
kubectl apply -f k8s/database.yaml
kubectl rollout status deployment/fieldstock-db -n fieldstock --timeout=180s
kubectl apply -f k8s/app.yaml
kubectl rollout status deployment/fieldstock -n fieldstock --timeout=180s
kubectl scale deployment/fieldstock --replicas=3 -n fieldstock
kubectl get deployments,pods,services,pvc -n fieldstock -o wide
kubectl port-forward service/fieldstock-web 8080:80 -n fieldstock
```

The lab uses two web replicas, an internal database Service and a persistent
single-replica MariaDB claim. The database ConfigMap SQL initializes only a new
volume; back up and apply `database/schema.sql` explicitly when upgrading an
existing claim. Production use needs tested backups, recovery drills, ingress
TLS, managed identity/secrets and a high-availability database.

## Tests and CI

After starting the stack above, the read-only demo can be tested independently:

```sh
bash tests/demo-smoke.sh
```

For the full write-enabled integration suite, first create a private local
administrator environment and start Compose:

```sh
./scripts/dev_setup.sh
set -a
. ./.env
set +a
bash tests/smoke.sh
bash tests/demo-smoke.sh
```

`tests/smoke.sh` covers product creation/edit, duplicate validation,
stock-in/out, overdraw and invalid-quantity rejection, reporting, CSV, archive
history and CSRF rejection. `tests/demo-smoke.sh` verifies the public demo
login, read-only presentation, server-side write denial and report access.
GitHub Actions runs PHP lint, Compose validation/build, shell checks and both
HTTP suites on pushes to `main` and pull requests.

The write-enabled suite previously passed against Compose and Minikube. The
new no-`.env` setup and all 3 read-only demo checks passed in a clean Compose
project; the full generated-admin setup passed both suites. I also verified
that the public demo account is rejected in production mode. See
[docs/ci.md](docs/ci.md) and the [evidence directory](evidence/) for captured
results. The latest published GitHub Actions run is linked from the
repository's Actions tab.

## Repository layout

| Path | Purpose |
|---|---|
| `app/` and `public/` | PHP application, dashboard, auth, reports and health endpoints |
| `database/schema.sql` | MariaDB schema, additive migration and starting inventory |
| `Dockerfile`, `compose.yaml` | Image and hardened local app/database stack |
| `k8s/` | Namespace, configuration, Secret template, Deployments, Services and PVC |
| `.github/workflows/ci.yml` | PHP, Docker Compose and HTTP integration validation |
| `tests/smoke.sh` | Repeatable end-to-end test suite |
| `tests/demo-smoke.sh` | Read-only trainer-demo access and write-denial tests |
| `scripts/dev_setup.sh` | Generates ignored local credentials and starts Compose |
| `scripts/provision_linux.sh` | Root-run Linux user/group, permissions and systemd provisioning |
| `evidence/` | Captured command outputs and sanitized configuration snapshots |

## GitHub status and security

The target repository is
`https://github.com/NIYOMWUNGERI123/CAT` and is public. The source, Docker
files, Kubernetes manifests, docs, setup script, tests and sanitized evidence
are tracked in the repository. No invitation or GitHub credentials are needed
to clone or review it.

`.env`, local credentials and real secret files are ignored. Compose defaults
are explicitly for a loopback-only development lab; the predictable database
values are not production credentials and the database port is not published.
The public trainer password is intentionally read-only, is available only in
development mode, and is not a substitute for production authentication. For
production, configure unique credentials through a secret manager, TLS, backups
and least-privilege infrastructure.

The Linux provisioning script requires an operator-prepared
`/etc/fieldstock/production.env`; it does not create credentials. Membership
of the Docker group is effectively root access and is not granted by the
script. The single environment-based administrator is for a controlled course
demo, not multi-user production identity.
