# CI and release workflow

The `main` branch represents the integration baseline. Feature changes are
developed on short-lived branches and merged back after review; pull requests
and pushes to `main` trigger `.github/workflows/ci.yml`.

The workflow lints every PHP file, validates the Compose model, builds and
starts the two-service stack, then exercises the health endpoint, sign-in,
stock creation and reorder alert, invalid quantity handling, and CSRF rejection.
Failure diagnostics include Compose service logs. The test job tears down its
own database volume after completion; production data is never part of CI.

## Validation status (4 December 2026)

The local PHP 8.3 container linted every PHP source successfully. The
`agrostock:dev` image built, the Compose stack reached healthy status, the
readiness endpoint returned `{"status":"ok","database":"connected"}`, and all
11 HTTP smoke-test checks passed. The additive SQL migration was also applied
twice to a simulated legacy schema; its existing quantity was preserved and
the migration remained idempotent. Shell syntax, YAML parsing and Kubernetes
ConfigMap/schema parity checks passed.

Minikube v1.39.0 is installed. A local Docker-driver start reached the
`kicbase` download, but the 507.61 MiB image transfer made negligible progress;
no profile or Kubernetes API server was created. Therefore no Kubernetes
Deployment, Service, PVC, scale operation or Kubernetes HTTP test is claimed.
The Compose stack was stopped to conserve memory; its named database volume
was retained.

The exercise remote is `https://github.com/NIYOMWUNGERI123/CAT`. Its initial
web upload contains six root-level setup files only; the application and
deployment directories are still local. I fetched and merged that remote
commit into local `main`. A push was rejected because no valid GitHub
credential is configured. The remote currently has no workflow runs, so there
is no hosted Actions result to report. Complete GitHub CLI or SSH
authentication privately, then review and approve publication before pushing.
Never paste an access token into chat.
