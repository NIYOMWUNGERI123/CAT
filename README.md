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

1. Copy `.env.example` to `.env` and replace every `REPLACE_WITH_...` value
   with a unique local value. Do not commit `.env`.
2. Start the stack: `docker compose up --build --detach --wait`.
3. Open `http://127.0.0.1:8080/login.php` and sign in with the values in `.env`.
4. Check readiness: `curl -i http://127.0.0.1:8080/health.php`.
5. Open `/` for the dashboard or `/reports.php` for movement history and CSV.
6. Stop the services with `docker compose down`. Add `-v` only when intentionally
   deleting the database volume.

The web port is bound to host loopback only. For TLS-terminated deployments,
set `APP_FORCE_SECURE_COOKIES=1` in `.env` and place an approved TLS proxy in
front. `.env.example` contains placeholders, not production credentials.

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

Run the end-to-end HTTP suite against the running Compose stack:

```sh
bash tests/smoke.sh
```

It verifies readiness/login, product creation/edit, low-stock alerts, stock-in
and stock-out, insufficient/negative quantity rejection, reports, CSV export,
archival and CSRF rejection. `.github/workflows/ci.yml` runs PHP lint, Compose
validation/build, shell syntax and the HTTP suite on pushes to `main` and pull
requests. Review the current Actions result before submission.

Local validation completed on 4 December 2026: PHP lint passed in the PHP 8.3
container, the `agrostock:dev` image built, Compose health checks passed, and
all 11 HTTP smoke checks passed. The SQL upgrade preserved legacy stock and
was repeatable. Minikube is installed, but its Docker-driver start is blocked
by an extremely slow 507.61 MiB base-image download; no Kubernetes deployment
or GitHub Actions run has been verified. See [docs/ci.md](docs/ci.md) for the
publication and runtime status.

## Repository layout

| Path | Purpose |
|---|---|
| `app/` and `public/` | PHP application, dashboard, auth, reports and health endpoints |
| `database/schema.sql` | MariaDB schema, additive migration and starting inventory |
| `Dockerfile`, `compose.yaml` | Image and hardened local app/database stack |
| `k8s/` | Namespace, configuration, Secret template, Deployments, Services and PVC |
| `.github/workflows/ci.yml` | PHP, Docker Compose and HTTP integration validation |
| `tests/smoke.sh` | Repeatable end-to-end test suite |
| `scripts/provision_linux.sh` | Root-run Linux user/group, permissions and systemd provisioning |
| `evidence/` | Captured command outputs and sanitized configuration snapshots |

## GitHub status and security

The target repository is
`https://github.com/NIYOMWUNGERI123/CAT`. Its current public tree contains the
initial six root files; the full local branch still requires an authenticated
push. No push is performed without the owner's confirmation. The remote
`.env.example` still has old canned demo defaults; the local template is
sanitized. Never paste passwords or access tokens into chat.

The Linux provisioning script requires an operator-prepared
`/etc/fieldstock/production.env`; it does not create credentials. Membership
of the Docker group is effectively root access and is not granted by the
script. The single environment-based administrator is for a controlled course
demo, not multi-user production identity.
