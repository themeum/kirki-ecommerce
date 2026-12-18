## Context

See `proposal.md` — Why for motivation.

Kirki eCommerce already ships:
- Existing GitHub Actions test jobs in `.github/workflows/tests.yml` (`unit-tests`, `wporg-standards`, `frontend-typecheck`, `integration-tests`, `storefront-tests`) running on pushes and non-draft pull requests to `main` and `dev`.
- A complete local Docker WordPress stack in `docker-compose.yml` (`mariadb`, `php` built from `docker/php/Dockerfile`, `nginx` on port `20100`, `wordpress-init` running `docker/scripts/install-wordpress.sh`).
- Standalone Playwright E2E suites under `tests/e2e/` (`merchant-dashboard` and `storefront`) with CI-aware reporter (`github` + `html`), `forbidOnly`, `retries: 2`, and `reuseExistingServer: false` already wired in `tests/e2e/playwright.config.ts`.

Two constraints govern CI execution:
1. `kirki-ecommerce.php` defines `KIRKI_ECOMMERCE_MODE` as `'development'` unconditionally, so WordPress loads the merchant React SPA from `KECOM_VITE_DEV_SERVER` (`http://localhost:5173`), which Playwright's `webServer` (`npm run dev:app`) starts automatically.
2. On a fresh CI WordPress install (`wordpress-init`), Kirki eCommerce activates with `is_onboarded = false`. If feature specs run alphabetically before `merchant/onboarding.spec.ts`, the onboarding gate redirects merchant routes to `#/onboarding` and storefront pages/shipping zones are not yet configured by the onboarding flow.

## Goals / Non-Goals

**Goals:**
- Run both `merchant-dashboard` and `storefront` Playwright E2E suites automatically in `.github/workflows/tests.yml` on pushes and non-draft pull requests to `main` and `dev`.
- Guarantee fresh-store onboarding runs before remaining merchant and storefront specs via an explicit Playwright project dependency graph (`setup -> merchant-onboarding -> merchant-dashboard`, and in CI `storefront` also depends on `merchant-onboarding`).
- Preserve fast local `npm run test:e2e:storefront` execution without requiring `dev:app`.
- Minimize CI runtime by caching Composer packages, npm packages, Playwright Chromium binaries (`~/.cache/ms-playwright`), and Docker PHP image layers (`type=gha`).
- Upload actionable debugging artifacts (`playwright-report/`, `test-results/`, and `wordpress-debug.log`) and always clean up Docker containers and volumes.

**Non-Goals:**
- Production bundle mode (`KIRKI_ECOMMERCE_MODE = 'production'`) or edits to `kirki-ecommerce.php` / `docker/wp-config.php`.
- Cross-browser matrix (Firefox/WebKit) or mobile viewport jobs in CI.
- Path-based job skipping or separate workflow files outside `.github/workflows/tests.yml`.
- Sharding Playwright across multiple parallel runners (serial `workers: 1` remains required to avoid shared-DB settings races).

## Decisions

### 1. Playwright project dependency chain (`merchant-onboarding`)
- Split `tests/e2e/merchant/onboarding.spec.ts` into its own project in `tests/e2e/playwright.config.ts`:
  - `setup`: `testMatch: /setup\/.*\.setup\.ts/`
  - `merchant-onboarding`: `testMatch: /merchant\/onboarding\.spec\.ts/`, `dependencies: ['setup']`, desktop Chromium `1440x900`, `storageState: e2eEnv.adminAuthFile`
  - `merchant-dashboard`: `testMatch: /merchant\/.*\.spec\.ts/`, `testIgnore: /merchant\/onboarding\.spec\.ts/`, `dependencies: ['merchant-onboarding']`, desktop Chromium `1440x900`, `storageState: e2eEnv.adminAuthFile`
  - `storefront`: `testMatch: /storefront\/.*\.spec\.ts/`, `dependencies: isCI ? ['setup', 'merchant-onboarding'] : ['setup']`, desktop Chromium `1440x900`, empty `storageState`
- Update `test:merchant` and `test:headed` in `tests/e2e/package.json` to target `--project=setup --project=merchant-onboarding --project=merchant-dashboard` so merchant runs always execute onboarding first on fresh stores and run the fast redirect guard (~1s) on already-onboarded stores.
- **Rationale:** Fixes the fresh-database ordering bug in both CI and local fresh Docker stacks while keeping local `test:e2e:storefront` decoupled from `dev:app`.

### 2. Docker Compose bootstrap and PHP image layer caching
- Use a fixed Compose project name (`COMPOSE_PROJECT_NAME: kirki-e2e`) in the `e2e-tests` job so Docker Compose's expected `php` image tag (`kirki-e2e-php:latest`) matches the tag loaded by `docker/build-push-action@v6`.
- Set up Buildx (`docker/setup-buildx-action@v3`) and build `docker/php/Dockerfile` with `cache-from: type=gha`, `cache-to: type=gha,mode=max`, `load: true`, `tags: kirki-e2e-php:latest`.
- Install Composer dependencies (`composer install --prefer-dist --no-progress`) BEFORE starting Docker so `/var/www/html/wp-content/plugins/kirki-ecommerce/vendor/autoload.php` exists when `wordpress-init` activates Kirki eCommerce.
- Start only required services (`docker compose up -d --no-build mariadb php nginx`, skipping `phpmyadmin`), then execute `docker compose run --rm wordpress-init` synchronously so WordPress download, install, plugin activation, and permalink flush complete before tests start.
- Probe `http://localhost:20100/wp-login.php` with `curl --fail --silent --show-error --retry 20 --retry-delay 2 --retry-all-errors` so Nginx + PHP-FPM readiness is confirmed before Playwright runs.
- Always tear down with `if: always()` running `docker compose down -v`.

### 3. Node, npm, and Playwright browser caching
- Use `actions/setup-node@v4` with Node 20 and run `npm ci` in `resources/app`, `resources/site`, and `tests/e2e`.
- Cache `~/.cache/ms-playwright` with `actions/cache@v4` keyed on `${{ runner.os }}-playwright-${{ hashFiles('tests/e2e/package-lock.json') }}`.
- Always run `npx --prefix tests/e2e playwright install-deps chromium` (OS shared libraries live outside `~/.cache/ms-playwright` and are required even on cache hit) and run `npx --prefix tests/e2e playwright install chromium` when the cache misses.

### 4. Playwright execution and diagnostic artifacts
- Run `npm run test:e2e` from repository root with explicit environment variables (`WP_URL: http://localhost:20100`, `WP_ADMIN_USER: admin`, `WP_ADMIN_PASSWORD: demo`, `VITE_PORT: 5173`).
- `npm run test:e2e` runs `node scripts/run-storefront.mjs --all`, which builds `resources/site/` into `assets/js/site.js` + `assets/css/site.css` and invokes `playwright test` (starting `npm run dev:app` via Playwright `webServer` and running `setup -> merchant-onboarding -> merchant-dashboard -> storefront`).
- Upload artifacts using `actions/upload-artifact@v4` with `retention-days: 7` and `if-no-files-found: ignore`:
  - `playwright-report` (`if: always()`): `tests/e2e/playwright-report/`
  - `playwright-failure-artifacts` (`if: failure()`): `tests/e2e/test-results/` and `wordpress-debug.log`
- Set `timeout-minutes: 25` on the `e2e-tests` job.

## Risks / Trade-offs

- **CI cold-cache runtime:** The first run builds `docker/php/Dockerfile` and downloads Playwright Chromium (~3-4 minutes setup + ~2-3 minutes E2E). Subsequent runs reuse the Buildx GHA cache and Playwright browser cache.
- **WordPress download during `wordpress-init`:** `install-wordpress.sh` downloads WordPress core from `wordpress.org` into the `wordpress_data` Docker volume. A transient `wordpress.org` outage could fail the init step, though it mirrors `integration-tests` downloading WP tests via Subversion.
- **Playwright retries on `merchant-onboarding`:** Because `CI=true` enables `retries: 2`, if `onboarding.spec.ts` partially completes onboarding and retries, the spec already checks `window.kirki_ecommerce.is_onboarded` at the start so a retry after completion passes cleanly via the onboarded guard path.
- **Local verification boundary:** GitHub Actions YAML cannot be executed natively inside the local sandbox without pushing to GitHub, so local verification validates YAML syntax, confirms the updated Playwright project graph (`setup -> merchant-onboarding -> merchant-dashboard` and `storefront`) locally against Docker, and checks all typecheck/unit suites.
