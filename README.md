# AgroStock — Agricultural Inventory Management

AgroStock is a PHP 8.3 and MariaDB application for a small agricultural
cooperative. It manages seeds, fertilizers, pesticides and equipment; records
stock receipts/issues in an auditable ledger; flags low stock; and exports
date-filtered movement reports as CSV. Existing Docker and Kubernetes resource
identifiers retain the `fieldstock` name for continuity.

## Features

- Database-backed Admin and Trainer roles. Passwords are stored as hashes;
  trainers can review but cannot change records.
- Live dashboard metrics, expiry reminders, categories and low-stock alerts.
- Product catalog with SKU, category, description, quantity, unit, prices,
  supplier, expiry date and minimum stock level; search and category filters.
- Category and supplier management with safe reference handling.
- Product creation, editing and deletion. Products with stock or movement
  history cannot be hard-deleted; zero-stock records with history can be
  archived without losing their audit trail.
- Transaction-safe stock-in/stock-out entries with before/after balances,
  reason, responsible user and timestamp. Stock cannot be overdrawn.
- Date-filtered movement report and spreadsheet-safe CSV export.
- CSRF-protected state changes, parameterized SQL, escaped HTML and private
  database networking.

The authenticated navigation includes Dashboard, Inventory, Stock movements,
Categories, Suppliers and Reports.

## Run locally with Docker Compose

Requirements: Git, Docker Engine or Docker Desktop, and the Docker Compose v2
plugin. No GitHub login, repository invitation, `.env` file or real credential
is needed to review and run the public trainer demo.

```sh
git clone https://github.com/NIYOMWUNGERI123/CAT.git
cd CAT
docker compose up --build --detach --wait
```

Open `http://127.0.0.1:8080/login.php` and select **Enter trainer demo**.
The trainer entry needs no username or password. It is deliberately enabled
only when `APP_ENV=development`. Trainers can view inventory, alerts, suppliers,
stock history and reports; the UI hides write controls and the server rejects
mutations. For Admin access, create a database-backed account as described
below. The app port is bound to loopback only; do not expose this development
setup to the internet. Check readiness with
`curl -i http://127.0.0.1:8080/health.php`. Stop services with
`docker compose down`; this keeps the database volume.

To run a local writable administrator environment with randomly generated
credentials and a private ignored `.env` file:

```sh
./scripts/dev_setup.sh
```

The script refuses to overwrite an existing `.env`, creates it with mode 0600,
generates a unique Admin password, starts the Compose stack, applies the
forward-only schema migration and creates the Admin account with a password
hash. The password remains in your local `.env`; it is never printed or
committed. To display it locally when needed, run
`sed -n 's/^APP_ADMIN_PASSWORD=//p' .env`.

To create an Admin or Trainer manually on an already running stack:

```sh
docker compose exec app php /var/www/html/app/migrate.php
docker compose exec app php /var/www/html/app/create_user.php admin
# or create a read-only named trainer:
docker compose exec app php /var/www/html/app/create_user.php trainer
```

The CLI prompts for the username and password without echoing the password.
It is available only in the container's CLI; there is no public registration
endpoint. Access to Docker/CLI is the trust boundary for initial account
creation. The legacy environment-configured Admin login remains supported
until a database user with that same username exists.

For TLS-terminated deployments, set `APP_FORCE_SECURE_COOKIES=1` and place an
approved TLS proxy in front. Kubernetes sets `APP_ENV=production`, where the
development demo account is disabled. Manage production credentials outside
the repository; never reuse development values.

## Database initialization and upgrades

On a new volume, MariaDB runs `database/schema.sql` automatically. On an
existing volume, run `docker compose exec app php /var/www/html/app/migrate.php`
after updating the app image. Migration `001-inventory-management` adds users,
categories, suppliers and product fields, backfills stable SKUs, and expands
category types without resetting quantities or transaction history. The
migration is safe to rerun. Never remove the named database volume to apply a
schema update.

Hard deletion is limited to zero-stock products that have no movement history.
Use archive for any product with audit records; stock movements keep their
product snapshots and remain reportable.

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
kubectl exec deployment/fieldstock -n fieldstock -- php /var/www/html/app/migrate.php
kubectl scale deployment/fieldstock --replicas=3 -n fieldstock
kubectl get deployments,pods,services,pvc -n fieldstock -o wide
kubectl port-forward service/fieldstock-web 8080:80 -n fieldstock
```

The lab uses two web replicas, an internal database Service and a persistent
single-replica MariaDB claim. The database ConfigMap SQL initializes only a new
volume; after rolling out the updated image, run the migration command above
against an existing claim. Back up the PVC before production schema changes.
Production use needs tested backups, recovery drills, ingress TLS, managed
identity/secrets and a high-availability database.

## Tests and CI

After starting the stack above, the read-only demo can be tested independently:

```sh
bash tests/demo-smoke.sh
```

For the full write-enabled integration suite, create the local Admin account
and start Compose:

```sh
./scripts/dev_setup.sh
set -a
. ./.env
set +a
bash tests/smoke.sh
bash tests/demo-smoke.sh
```

`tests/smoke.sh` exercises Admin login, product create/edit/delete, category
and supplier CRUD, stock-in/out, quantity safeguards, alerts, movement reports
and CSV. `tests/demo-smoke.sh` verifies that the Trainer can view records but
gets HTTP 403 on all write endpoints. These scripts create test records; use a
disposable Compose project/volume for testing rather than production data.
GitHub Actions runs PHP lint, Compose validation/build, migrations and both
HTTP suites on pushes to `main` and pull requests.

See [docs/ci.md](docs/ci.md) and the [evidence directory](evidence/) for
captured results. The latest hosted Actions result is linked from the
repository's Actions tab.

## Repository layout

| Path | Purpose |
|---|---|
| `app/` and `public/` | PHP application, role auth, migration CLI, management pages and reports |
| `database/schema.sql` | Fresh-install MariaDB schema and starting inventory |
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
script. Database-backed local accounts are intended for a controlled
course/demo deployment, not as a replacement for production SSO or central
identity management.
