# CI and release workflow

The `main` branch represents the integration baseline. Feature changes are
developed on short-lived branches and merged back after review; pull requests
and pushes to `main` trigger `.github/workflows/ci.yml`.

The workflow lints every PHP file, validates the Compose model, builds and
starts the two-service stack, then exercises the health endpoint, sign-in,
stock creation and reorder alert, invalid quantity handling, and CSRF rejection.
Failure diagnostics include Compose service logs. The test job tears down its
own database volume after completion; production data is never part of CI.

The current exercise repository is prepared locally. Push the `main` branch to
the student's public GitHub repository after creating that repository and
confirm the Actions run is green before submission.
