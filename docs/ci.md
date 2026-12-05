# CI and release workflow

The `main` branch represents the integration baseline. Feature changes are
developed on short-lived branches and merged back after review; pull requests
and pushes to `main` trigger `.github/workflows/ci.yml`.

The workflow lints every PHP file, validates the Compose model, checks shell
scripts, generates disposable administrator credentials, and builds/starts the
two-service stack. It runs both the write-enabled inventory suite and the
public read-only trainer-demo suite. Failure diagnostics include Compose
service logs. The test job tears down its own CI database volume; this never
affects a trainer's local database.

## Validation status (5 December 2026)

The local PHP 8.3 container linted every PHP source successfully. The
`agrostock:dev` image built, the Compose stack reached healthy status, the
readiness endpoint returned `{"status":"ok","database":"connected"}`, and all
11 administrator smoke checks passed against Compose and Minikube. For the
public demo changes, all 3 read-only checks passed in a fresh Compose project,
the generated-admin setup passed both HTTP suites, and the public demo
credentials were rejected in production mode. The additive SQL migration was
also applied twice to a simulated legacy schema; its existing quantity was
preserved and the migration remained idempotent. Shell syntax, YAML parsing
and Kubernetes ConfigMap/schema parity checks passed.

Minikube v1.37.0 is running with three ready web replicas, one ready MariaDB
replica and a bound 2Gi persistent claim. The readiness check and all 11
write-enabled HTTP smoke checks passed against its Service port-forward.

The public repository is `https://github.com/NIYOMWUNGERI123/CAT`; source,
Docker/Kubernetes files, documentation, tests and evidence are published.
GitHub Actions workflow `AgroStock CI` completed successfully for commit
`072e26b`. Each subsequent push to `main` triggers a fresh run; consult the
Actions tab for the current result.

The public trainer account is restricted to `APP_ENV=development`. Server-side
write protection returns HTTP 403 for attempted mutations, and production
Kubernetes configuration disables the demo account. Compose publishes the web
service only on host loopback and keeps MariaDB private. Default database
passwords are development-only, not production credentials.
