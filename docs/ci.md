# CI and release workflow

The `main` branch represents the integration baseline. Feature changes are
developed on short-lived branches and merged back after review; pull requests
and pushes to `main` trigger `.github/workflows/ci.yml`.

The workflow lints every PHP file, validates the Compose model, checks shell
scripts, generates disposable administrator credentials, and builds/starts the
two-service stack. It applies the additive migration, creates a hashed
database-backed CI Admin, and runs both the write-enabled management suite and
the public read-only Trainer suite. Failure diagnostics include Compose
service logs. CI removes only its disposable test volume; it never uses the
developer's local database.

## Local validation status (5 December 2026)

The updated PHP application linted successfully in PHP 8.3, the Compose model
validated, shell syntax checks passed, and the `agrostock:dev` image built.
In an isolated Compose project, the forward-only migration ran twice and
remained idempotent. The Admin HTTP suite passed product add/edit/delete,
search/filter, supplier and category CRUD, stock-in/out, no-overdraw,
low-stock, expiry, movement history and CSV checks. The Trainer suite passed
read-only page visibility, HTTP 403 write denial on all mutation routes, and
report access. Product and ledger counts survived database and app restarts.

I also applied the migration twice to the existing persistent Compose volume.
It retained all 9 products and 22 movement records and populated SKUs for
existing products. The new app then authenticated a database-backed Admin,
returned HTTP 200 on inventory, movements, categories, suppliers and reports,
and reported `{"status":"ok","database":"connected"}`. The existing volume was
not removed or recreated.

The latest published workflow is the successful `AgroStock CI` run for commit
`0099756`: [run 47454405385](https://github.com/NIYOMWUNGERI123/CAT/actions/runs/47454405385).
The role-based management changes described above are local and require a new
push before GitHub Actions can validate that revision.

## Kubernetes status

The prior implementation's Minikube deployment and original HTTP suite were
verified before these management changes. This revision has not been deployed
or tested in Kubernetes. Apply the updated app, run
`php /var/www/html/app/migrate.php` against its existing PVC, then verify the
Admin/Trainer workflows before using the updated Kubernetes lab.

The public Trainer account is restricted to `APP_ENV=development`; backend
guards return HTTP 403 for Trainer mutation requests. Compose publishes the web
service only on host loopback and keeps MariaDB private. Default database
passwords are development-only, not production credentials.
