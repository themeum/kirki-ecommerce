# playwright-e2e-ci Specification

## Purpose

Automates execution of the Kirki eCommerce Playwright merchant dashboard and storefront end-to-end test suites inside GitHub Actions against a fresh Docker WordPress and MariaDB environment, with deterministic onboarding project ordering, caching, and diagnostic artifact uploads.

## Requirements

### Requirement: GitHub Actions Playwright E2E job and triggers
`.github/workflows/tests.yml` SHALL define an `e2e-tests` job on `ubuntu-latest` that runs on pushes and non-draft pull requests targeting `main` and `dev` with a bounded job timeout.

#### Scenario: Non-draft pull request triggers E2E CI job
- **WHEN** a non-draft pull request targeting `main` or `dev` is opened or updated, or commits are pushed to `main` or `dev`
- **THEN** the `e2e-tests` job executes in `.github/workflows/tests.yml` with a 25-minute timeout limit

#### Scenario: Draft pull request skips E2E CI job
- **WHEN** a pull request is in draft state
- **THEN** the `e2e-tests` job is skipped, matching the existing test jobs in `.github/workflows/tests.yml`

### Requirement: Deterministic onboarding project ordering on fresh stores
`tests/e2e/playwright.config.ts` SHALL isolate `merchant/onboarding.spec.ts` into a `merchant-onboarding` project that runs after `setup` and before `merchant-dashboard` (and before `storefront` in CI) so fresh databases complete store onboarding before remaining specs execute.

#### Scenario: Fresh CI database completes onboarding before feature specs
- **WHEN** the full E2E suite runs in CI (`CI=true`) against a freshly installed WordPress database where `is_onboarded` is `false`
- **THEN** Playwright executes `setup`, followed by `merchant-onboarding` (completing the onboarding wizard), before running `merchant-dashboard` and `storefront`

#### Scenario: Local storefront-only run stays decoupled from merchant dev server
- **WHEN** a developer runs `npm run test:e2e:storefront` locally (`CI` unset)
- **THEN** Playwright executes `setup` and `storefront` without pulling in `merchant-onboarding` or starting `npm run dev:app`

#### Scenario: Local merchant run orders onboarding before other merchant specs
- **WHEN** a developer runs `npm run test:e2e:merchant`
- **THEN** Playwright executes `setup`, `merchant-onboarding`, and `merchant-dashboard` in dependency order

### Requirement: Live Docker WordPress provisioning and caching in CI
The `e2e-tests` job SHALL install PHP Composer and Node dependencies, cache Playwright Chromium and Docker PHP image layers, start the Docker WordPress stack synchronously, and run `npm run test:e2e` using Playwright's Vite dev server for `resources/app/` and compiled assets for `resources/site/`.

#### Scenario: Docker stack boots cleanly before Playwright starts
- **WHEN** the `e2e-tests` job starts on `ubuntu-latest`
- **THEN** it installs Composer dependencies before container startup, builds/loads the cached PHP image, starts `mariadb`, `php`, and `nginx` (skipping `phpmyadmin`), runs `wordpress-init` synchronously until WordPress and Kirki eCommerce are active, and verifies `http://localhost:20100/wp-login.php` responds before running `npm run test:e2e`

#### Scenario: Playwright Chromium system dependencies are always available on cache hit
- **WHEN** `~/.cache/ms-playwright` is restored from GitHub Actions cache
- **THEN** the job still installs Chromium OS dependencies via `playwright install-deps chromium` so headless browser launch succeeds without missing shared libraries

### Requirement: Diagnostic artifact uploads and container teardown
The `e2e-tests` job SHALL upload Playwright reports and failure diagnostics with bounded retention and always clean up Docker containers and volumes.

#### Scenario: HTML report uploads on every run and failure artifacts upload on failure
- **WHEN** the `e2e-tests` job finishes
- **THEN** `tests/e2e/playwright-report/` is uploaded with 7-day retention on every run
- **AND** when the test step fails, `tests/e2e/test-results/` and `wordpress-debug.log` (when present) are uploaded with 7-day retention

#### Scenario: Docker containers and volumes are always removed
- **WHEN** the `e2e-tests` job finishes (whether passing or failing)
- **THEN** `docker compose down -v` executes in an `if: always()` teardown step
