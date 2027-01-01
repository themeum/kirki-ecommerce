## ADDED Requirements

### Requirement: Informational V8 coverage collection in CI
The `e2e-tests` job in `.github/workflows/tests.yml` SHALL enable `E2E_COVERAGE=1` during Playwright execution so every CI run generates a V8 JavaScript coverage report without failing the build on a coverage percentage threshold.

#### Scenario: CI runs Playwright with V8 coverage enabled and non-gating reporting
- **WHEN** the `e2e-tests` job runs `npm run test:e2e` on a push or non-draft pull request
- **THEN** `E2E_COVERAGE=1` is set in the job environment so V8 coverage is collected across all merchant and storefront specs
- **AND** the job does not fail based on a minimum coverage percentage threshold

## MODIFIED Requirements

### Requirement: Diagnostic artifact uploads and container teardown
The `e2e-tests` job SHALL upload Playwright reports, informational V8 coverage reports, and failure diagnostics with bounded retention and always clean up Docker containers and volumes.

#### Scenario: HTML report and coverage report upload on every run and failure artifacts upload on failure
- **WHEN** the `e2e-tests` job finishes
- **THEN** `tests/e2e/playwright-report/` is uploaded as `playwright-report` with 7-day retention on every run
- **AND** `tests/e2e/coverage-report/` (when generated) is uploaded as `playwright-coverage-report` with 7-day retention on every run
- **AND** when the test step fails, `tests/e2e/test-results/` and `wordpress-debug.log` (when present) are uploaded with 7-day retention

#### Scenario: Docker containers and volumes are always removed
- **WHEN** the `e2e-tests` job finishes (whether passing or failing)
- **THEN** `docker compose down -v` executes in an `if: always()` teardown step
