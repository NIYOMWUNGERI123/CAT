# FieldStock — Agricultural Inventory Management

FieldStock is a PHP 8.3 / MariaDB inventory application for a small agricultural
cooperative. It tracks seeds, fertilizers, pesticides and equipment, and flags
quantities at or below their reorder thresholds.

## Run locally with Docker Compose

1. Copy `.env.example` to `.env` and replace its development-only values.
2. Run `docker compose up --build -d --wait`.
3. Visit `http://127.0.0.1:8080/login.php`.
4. Sign in with `APP_ADMIN_USERNAME` and `APP_ADMIN_PASSWORD` from `.env`.
5. Check health with `curl -i http://127.0.0.1:8080/health.php`.
6. Stop with `docker compose down` (add `-v` only when intentionally deleting
   the local database volume).

The published port binds to loopback only. Put a TLS-terminating reverse proxy
in front of it for remote access. `.env.example` contains conspicuous
placeholders, not usable credentials. Replace them with unique local values
before starting the stack. For TLS-terminated deployments set
`APP_FORCE_SECURE_COOKIES=1`; leave it at `0` for a plain local HTTP lab.

## Repository map

| Path | Purpose |
|---|---|
| `app/` and `public/` | PHP application, authentication, health endpoint and UI |
| `database/schema.sql` | MariaDB schema and representative starting data |
| `Dockerfile`, `compose.yaml` | Container image and local multi-service deployment |
| `k8s/` | Namespace, ConfigMaps, example Secret, database and app manifests |
| `docs/` | Architecture/network plan and CI/release workflow |
| `.github/workflows/ci.yml` | PHP lint, Compose validation and live HTTP smoke tests |
| `tests/smoke.sh` | Login, health, stock alert, validation and CSRF integration checks |
| `scripts/provision_linux.sh` | Root-run Linux user/group, permissions and systemd provisioning |

## Kubernetes lab

Build `fieldstock:dev` and load it into the local cluster (for example,
`kind load docker-image fieldstock:dev` or `minikube image load fieldstock:dev`).
For a remote cluster, publish it to an approved registry and update the
deployment image. Review `k8s/secrets.example.yaml` and replace all placeholder
values; for real
deployments use a secret manager, not a checked-in Secret. Set
`APP_FORCE_SECURE_COOKIES` to `1` when TLS is terminated in front of the web
service.
Then apply:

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

The database has one replica and a persistent volume claim. The readiness check
requires database connectivity; process liveness does not depend on the
database, avoiding application restarts during a database outage. A production
database needs tested backups, recovery drills, managed credentials and
availability planning. The provided manifests are a small-cluster lab
deployment, not a high-availability database design.

## Tests and operational notes

GitHub Actions starts the Compose stack and runs `bash tests/smoke.sh`. The
Linux provisioning script requires an operator-prepared
`/etc/fieldstock/production.env`; it does not invent or install credentials.
The `fieldstock` service account may need administrator-approved Docker socket
access on the target host; membership of the `docker` group is root-equivalent
and is deliberately not granted by the script.

## Git workflow

Use short-lived feature branches, run the checks above, and merge reviewed
changes into `main`. The CI workflow runs automatically on pushes to `main`
and pull requests. The `docs/ci.md` file describes what the workflow verifies.
The exercise repository is `https://github.com/NIYOMWUNGERI123/CAT`. Its
public remote has an initial root-file upload; the application subdirectories
still need to be published. I fetched and merged the initial remote commit into
local `main`; the final push was rejected because no valid GitHub credential is
configured. After completing GitHub CLI or SSH authentication privately, run:

```sh
git push -u origin main
```

Do not paste a password or access token into chat. Confirm the repository tree
is complete and the Actions run is green before submission. The remote
`.env.example` still contains its original canned demo defaults; the sanitized
local template has not yet been pushed.

## Security boundaries

Use unique secrets and TLS, restrict network exposure, back up the database,
and set an explicit update/patch policy before operational use. The single
administrator account and initial-sample-data workflow are appropriate for a
controlled course demonstration; a multi-user production service needs managed
identity, audit trails, role-based permissions and password hashing.
