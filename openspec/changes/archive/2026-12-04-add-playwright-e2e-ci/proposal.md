## Why

Kirki eCommerce now has full Playwright end-to-end suites for both the merchant dashboard (`tests/e2e/merchant/`) and the storefront (`tests/e2e/storefront/`), but `.github/workflows/tests.yml` does not execute them automatically. Without CI execution, UI and REST integration regressions can merge whenever a contributor does not run the E2E suites locally, and fresh-store runs are vulnerable to alphabetical test ordering running feature specs before `onboarding.spec.ts`.

## What Changes

- Add an `e2e-tests` job to `.github/workflows/tests.yml` triggered on pushes and non-draft pull requests to `main` and `dev` (matching existing test jobs), with a 25-minute job timeout.
- Provision a live WordPress + MariaDB + Nginx + PHP 7.4 FPM environment in CI using the existing `docker-compose.yml` (`mariadb`, `php`, `nginx`, and synchronous `wordpress-init`, skipping `phpmyadmin`), with Composer `vendor/` installed before activation and Docker Buildx GHA layer caching for the PHP image.
- Install Node 20 dependencies (`resources/app`, `resources/site`, `tests/e2e`) and Playwright Chromium (caching `~/.cache/ms-playwright` while always installing Linux system dependencies via `playwright install-deps chromium`).
- Split `tests/e2e/merchant/onboarding.spec.ts` into a dedicated `merchant-onboarding` Playwright project in `tests/e2e/playwright.config.ts` (`setup -> merchant-onboarding -> merchant-dashboard`, and in CI `storefront` also depends on `merchant-onboarding`) so fresh databases always complete store onboarding before remaining merchant and storefront specs run, while local `test:e2e:storefront` continues to skip `dev:app`.
- Keep `KIRKI_ECOMMERCE_MODE = 'development'` in CI so `npm run test:e2e` reuses Playwright's existing `npm run dev:app` `webServer` alongside the compiled `resources/site/` bundle with zero production PHP edits.
- Upload `tests/e2e/playwright-report/` (always, 7-day retention) and `tests/e2e/test-results/` plus `wordpress-debug.log` (on failure, 7-day retention) via `actions/upload-artifact@v4`, and always tear down Docker containers and volumes (`docker compose down -v`).
- Update `docs/e2e-testing.md` to document the GitHub Actions CI job, caching strategy, uploaded artifacts, and fresh-store onboarding project order.

## Capabilities

### New Capabilities
- `playwright-e2e-ci`: Automated GitHub Actions CI execution for Kirki eCommerce Playwright merchant dashboard and storefront E2E suites against a fresh Docker WordPress stack, including deterministic onboarding project ordering, dependency/browser/image caching, diagnostic artifact uploads, and container teardown.

### Modified Capabilities
<!-- None: existing merchant-dashboard-e2e and storefront-e2e requirements remain satisfied while onboarding runs deterministically ahead of other merchant specs. -->

## Impact

- **CI workflow:** `.github/workflows/tests.yml` (`e2e-tests` job).
- **Playwright configuration & scripts:** `tests/e2e/playwright.config.ts` and `tests/e2e/package.json` (`merchant-onboarding` project dependency chain).
- **Production code / release packaging:** Zero changes to PHP runtime, `resources/app/`, `resources/site/`, `docker-compose.yml`, or `bin/make-package.sh`.
- **Documentation:** `docs/e2e-testing.md` updated to replace the "not yet run in CI" limitation with CI pipeline documentation.
