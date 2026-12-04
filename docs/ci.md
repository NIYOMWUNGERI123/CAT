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

I verified the Compose model, shell syntax, Kubernetes YAML parsing and that
the database schema embedded in the Kubernetes ConfigMap matches
`database/schema.sql`. I also initialized the schema in an isolated MariaDB
11.4 container and confirmed the three sample rows and category/name unique
constraint. These checks do not replace the PHP lint or HTTP integration suite.

The local Docker engine is available, but the app image build could not fetch
the PHP base-image layer because Docker Desktop could not resolve
`registry-1.docker.io`. PHP is not installed on the host. Kubernetes client
1.36.1 is installed, but no current context/API server is configured. The
GitHub repository currently lists zero workflows because `.github/workflows`
has not yet been published; therefore there is no remote Actions result to
report. Recheck this section after source publication and a successful run.

The exercise remote is `https://github.com/NIYOMWUNGERI123/CAT`. Its initial
web upload contains root-level setup files only; the application and deployment
directories must still be published. The initial remote commit and local
history have unrelated roots. Fetch and merge that initial upload with the
`ours` strategy, then push from an authenticated terminal to preserve the
existing project tree and branch/merge history. Confirm the full tree is
published and the Actions run is green before submission.
