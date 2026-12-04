# CI and release workflow

The `main` branch represents the integration baseline. Feature changes are
developed on short-lived branches and merged back after review; pull requests
and pushes to `main` trigger `.github/workflows/ci.yml`.

The workflow lints every PHP file, validates the Compose model, builds and
starts the two-service stack, then exercises the health endpoint, sign-in,
stock creation and reorder alert, invalid quantity handling, and CSRF rejection.
Failure diagnostics include Compose service logs. The test job tears down its
own database volume after completion; production data is never part of CI.

The exercise remote is `https://github.com/NIYOMWUNGERI123/CAT`. Its initial
web upload contains root-level setup files only; the application and deployment
directories must still be published. The initial remote commit and local
history have unrelated roots. Fetch and merge that initial upload with the
`ours` strategy, then push from an authenticated terminal to preserve the
existing project tree and branch/merge history. Confirm the full tree is
published and the Actions run is green before submission.
