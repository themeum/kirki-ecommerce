## Why

Kirki eCommerce covers its React merchant dashboard (`resources/app/`) with Vitest unit and jsdom tests backed by MSW mocks, and covers its PHP REST API with PHPUnit tests. No automated suite exercises the real compiled merchant dashboard running inside WordPress (`wp-admin/admin.php?page=kirki-ecommerce`) against live PHP REST endpoints and MariaDB. Adding Playwright end-to-end testing closes that integration gap for the merchant dashboard now while establishing a shared E2E structure ready for storefront pages (Shop, Cart, Checkout, Account) in a follow-up change.

## What Changes

- Create a standalone Playwright package at `tests/e2e/` (`package.json`, `tsconfig.json`, `playwright.config.ts`) so E2E dependencies stay outside `resources/app/` and `resources/site/` build pipelines and can later host `tests/e2e/storefront/` alongside `tests/e2e/merchant/`.
- Add root `package.json` shortcut scripts (`test:e2e`, `test:e2e:merchant`, `test:e2e:ui`, `test:e2e:headed`, `test:e2e:report`) and `.gitignore` rules for Playwright output, reports, and auth state.
- Implement shared WordPress E2E infrastructure under `tests/e2e/`:
  - `.env` loader reading `WP_URL`, `WP_ADMIN_USER`, `WP_ADMIN_PASSWORD`, and `VITE_PORT` (with shell env override support).
  - Preflight check verifying Docker WordPress reachability at `WP_URL` and Playwright `webServer` management for the Vite dev server (`npm run dev:app`, reusing an already running server).
  - Authenticated admin setup project (`tests/e2e/setup/auth.setup.ts`) logging in via `wp-login.php` and saving reusable `storageState`.
  - Authenticated WordPress REST API helper (`tests/e2e/helpers/wp-api.ts`) for seeding prerequisites, deleting created test records, and snapshotting/restoring settings without wiping local dev data.
  - Merchant dashboard navigation helper (`tests/e2e/helpers/dashboard.ts`) for hash-routed navigation (`#/...`), root readiness (`kirki-ecommerce-root--ready`), and strict console/page error assertions.
  - Optional `./wpcli` helper (`tests/e2e/helpers/wp-cli.ts`) for safe onboarding option snapshot/restore when `E2E_RUN_ONBOARDING=1` is explicitly enabled.
- Add Chromium desktop (`1440x900`) Playwright suites under `tests/e2e/merchant/` running serially (`workers: 1`):
  - Route smoke suite covering all top-level merchant dashboard routes with zero console errors and zero uncaught page errors.
  - Onboarding suite verifying the redirect guard on already-onboarded stores and executing the full onboarding wizard automatically on fresh stores or when `E2E_RUN_ONBOARDING=1` is set.
  - Core CRUD and workflow E2E specs for Products, Orders, Customers, Coupons, and Settings, each using unique run-tagged records and non-destructive cleanup.
- Add minimal `data-testid` or `aria-label` attributes in `resources/app/` only where an interactive control lacks a unique accessible locator.
- Document Playwright setup, commands, environment variables, and conventions in `docs/e2e-testing.md`.

## Capabilities

### New Capabilities
- `merchant-dashboard-e2e`: End-to-end browser verification harness and test suite for the Kirki eCommerce merchant dashboard running inside WordPress admin via Playwright.

### Modified Capabilities

## Impact

- **New directory**: `tests/e2e/` (standalone npm package with `@playwright/test` and TypeScript config, excluded from `bin/make-package.sh` release bundles).
- **Modified root files**: `package.json` (new `test:e2e*` scripts), `.gitignore` (Playwright reports, test results, and `.auth/` storage state).
- **Minimal UI touches**: Optional `data-testid` or `aria-label` additions inside `resources/app/` only where accessible locators are ambiguous; no functional or public-API changes.
- **Documentation**: New `docs/e2e-testing.md` covering setup, execution, data isolation, and adding new specs.
- **CI**: Local-first in this change; `playwright.config.ts` includes CI-aware settings (`retries`, `trace`, `reporter`) so a future GitHub Actions E2E job can invoke it directly.
