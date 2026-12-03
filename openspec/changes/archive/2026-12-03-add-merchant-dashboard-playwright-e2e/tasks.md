## 1. Standalone Playwright Package & Repository Wiring

- [x] 1.1 Create `tests/e2e/package.json` (`@playwright/test`, `typescript`, `@types/node`) with scripts for `test`, `test:merchant`, `test:ui`, `test:headed`, `report`, `typecheck`, and `install:browsers`, plus `tests/e2e/tsconfig.json` and `tests/e2e/storefront/.gitkeep`.
- [x] 1.2 Add root `package.json` shortcut scripts (`test:e2e`, `test:e2e:merchant`, `test:e2e:ui`, `test:e2e:headed`, `test:e2e:report`) delegating to `--prefix tests/e2e`.
- [x] 1.3 Update `.gitignore` to ignore `tests/e2e/.auth/`, `tests/e2e/test-results/`, `tests/e2e/playwright-report/`, and `tests/e2e/blob-report/`.
- [x] 1.4 Install `tests/e2e/` npm dependencies and Chromium browser binary (`npm install --prefix tests/e2e` and `npx --prefix tests/e2e playwright install chromium`).
- [x] 1.5 Verify: run `npm run typecheck --prefix tests/e2e` and `npm run typecheck && npm test` in `resources/app/`.

## 2. Configuration, Auth Setup & Shared Helpers

- [x] 2.1 Implement `tests/e2e/helpers/env.ts` to read `WP_URL`, `WP_ADMIN_USER`, `WP_ADMIN_PASSWORD`, `VITE_PORT`, `E2E_RUN_ONBOARDING`, and `E2E_SKIP_WEBSERVER` from process env with fallback to repository root `.env`.
- [x] 2.2 Create `tests/e2e/playwright.config.ts` with Chromium desktop (`1440x900`), `workers: 1`, `fullyParallel: false`, `setup` + `merchant-dashboard` projects (structured for future `storefront` project), `screenshot: 'only-on-failure'`, `trace: 'on-first-retry'`, HTML reporter, CI-aware settings (`forbidOnly`, `retries`), and Vite `webServer` (`npm run dev:app`, `reuseExistingServer: !process.env.CI`).
- [x] 2.3 Implement `tests/e2e/setup/auth.setup.ts` to verify `WP_URL` reachability (failing fast with a `bin/dev-up` error when unreachable), log in through `wp-login.php`, confirm `wp-admin/admin.php?page=kirki-ecommerce` loads `#kirki-ecommerce-root.kirki-ecommerce-root--ready`, and save `tests/e2e/.auth/admin.json`.
- [x] 2.4 Implement `tests/e2e/helpers/dashboard.ts` (`openDashboardRoute`, `waitForDashboardReady`, and strict `console.error` / `pageerror` collector), `tests/e2e/helpers/wp-api.ts` (authenticated REST CRUD helpers using browser-extracted `window.kirki_ecommerce.rest_nonce`, automatic entity cleanup registry, and settings snapshot/restore), `tests/e2e/helpers/wp-cli.ts` (`./wpcli` option snapshot/restore wrapper for `E2E_RUN_ONBOARDING=1`), and `tests/e2e/helpers/fixtures.ts` (`test.extend` exposing `dashboard`, `wpApi`, `uniqueId`).
- [x] 2.5 Verify: run `npm run typecheck --prefix tests/e2e` and `npm run typecheck && npm test` in `resources/app/`.

## 3. Route Smoke & Onboarding Specs

- [x] 3.1 Implement `tests/e2e/merchant/smoke.spec.ts` visiting all top-level merchant dashboard routes (`#/`, `#/products`, `#/variants/bulk`, `#/inventory`, `#/coupons`, `#/orders`, `#/analytics`, `#/collections`, `#/tags`, `#/categories`, `#/brands`, `#/customers`, `#/customers/groups`, and core `#/settings/*` pages) and asserting root readiness, rendered page content, no fallback to not-found, and zero console/page errors.
- [x] 3.2 Implement `tests/e2e/merchant/onboarding.spec.ts` covering the `#/onboarding` -> `#/` redirect guard on already-onboarded stores and executing the full onboarding wizard automatically when `is_onboarded` is `false` or when `E2E_RUN_ONBOARDING=1` is set (snapshotting and restoring affected options via `wp-cli.ts` in `finally`).
- [x] 3.3 Add minimal `data-testid` or `aria-label` attributes in `resources/app/` only if needed by smoke or onboarding selectors. (None needed; existing accessible roles, labels, and `data-not-found="true"` sufficed.)
- [x] 3.4 Verify: run `npm run typecheck --prefix tests/e2e` and `npm run typecheck && npm test` in `resources/app/`, and run smoke + onboarding specs against the running Docker WordPress stack if available.

## 4. Core Merchant CRUD & Workflow Specs

- [x] 4.1 Implement `tests/e2e/merchant/products.spec.ts` covering creating a uniquely named product in the UI, editing it, verifying persistence across page reload, and deleting it (with REST cleanup fallback).
- [x] 4.2 Implement `tests/e2e/merchant/customers.spec.ts` covering creating a uniquely named customer with a unique email in the UI, editing details, verifying persistence across reload, and deleting it (with REST cleanup fallback).
- [x] 4.3 Implement `tests/e2e/merchant/coupons.spec.ts` covering creating a uniquely coded coupon in the UI, editing it, verifying it in the coupons list after reload, and deleting it (with REST cleanup fallback).
- [x] 4.4 Implement `tests/e2e/merchant/orders.spec.ts` covering seeding a test product (and customer as needed) via `wpApi`, creating a manual order in the UI, verifying the persisted order detail view after reload, and deleting the order and seeded fixtures in teardown.
- [x] 4.5 Implement `tests/e2e/merchant/settings.spec.ts` covering snapshotting `GET /settings/general`, editing a General setting in the UI, saving via the unsaved-changes action, verifying persistence after reload, and restoring the original settings snapshot via `PUT /settings` in teardown.
- [x] 4.6 Add minimal `data-testid` or `aria-label` attributes in `resources/app/` only where accessible locators are ambiguous in the tested flows. (None needed; accessible roles, labels, and placeholders resolved every control cleanly.)
- [x] 4.7 Verify: run `npm run typecheck --prefix tests/e2e`, `npm run typecheck && npm run lint && npm test` in `resources/app/`, and run the full `npm run test:e2e:merchant` suite against the running Docker WordPress stack.

## 5. Documentation & Final Validation

- [x] 5.1 Write `docs/e2e-testing.md` following the repository doc structure (table of contents, numbered sections, quick start first, environment variables, data isolation rules, onboarding opt-in, adding new merchant/storefront specs, and limitations/future scope).
- [x] 5.2 Verify `.gitignore` keeps generated Playwright reports and `.auth/` untracked, and confirm `bin/make-package.sh` allowlist does not include `tests/e2e/`.
- [x] 5.3 Final verification: run `npm run typecheck --prefix tests/e2e`, `npm run typecheck && npm test` in `resources/app/`, and `npm run test:e2e:merchant` against the live Docker WordPress stack.
