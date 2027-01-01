# merchant-dashboard-e2e Specification

## Purpose

Provides an automated end-to-end browser verification harness and test suite for the Kirki eCommerce merchant dashboard running inside WordPress admin against live PHP REST endpoints and MariaDB, while keeping the suite structure extensible for future storefront tests.

## Requirements

### Requirement: Standalone shared E2E package layout
The repository SHALL host the end-to-end test runner in a standalone package under `tests/e2e/`, separate from `resources/app/` and `resources/site/`, with merchant dashboard tests organized under `tests/e2e/merchant/` and root `package.json` scripts exposing common run commands.

#### Scenario: Running merchant dashboard E2E tests from repository root
- **WHEN** a developer runs the root E2E script for the merchant dashboard
- **THEN** the test runner executes only the `merchant-dashboard` project (and its auth setup dependency) using the standalone `tests/e2e/` configuration

#### Scenario: Release packaging excludes E2E artifacts
- **WHEN** a plugin release package is built via `bin/make-package.sh`
- **THEN** `tests/e2e/`, Playwright artifacts, and E2E dependencies are not bundled into the plugin release archive and do not run during `resources/app/` or `resources/site/` production builds

### Requirement: Live WordPress configuration and server readiness
The E2E harness SHALL resolve target site URL, admin credentials, and dev-server port from environment variables with fallback to the repository root `.env` file, verify WordPress reachability before running specs, and ensure the merchant dashboard dev server is available when WordPress loads scripts in development mode.

#### Scenario: WordPress Docker stack is unreachable
- **WHEN** the E2E suite starts while `WP_URL` does not respond to HTTP requests
- **THEN** the harness fails fast before executing feature specs with an error message naming `WP_URL` and instructing the developer to run `bin/dev-up`

#### Scenario: Vite dev server is not running yet
- **WHEN** the E2E suite starts locally while `WP_URL` is reachable and the configured `VITE_PORT` is not yet listening
- **THEN** the harness starts the `resources/app/` dev server automatically and waits until it serves assets before running browser specs

#### Scenario: Vite dev server is already running
- **WHEN** the E2E suite starts locally while the configured `VITE_PORT` is already listening
- **THEN** the harness reuses the existing dev server instead of failing on a port conflict

### Requirement: Reusable WordPress admin authentication
The E2E harness SHALL authenticate once per test run through WordPress admin login (`wp-login.php`) using configured admin credentials and reuse the resulting browser authentication state across merchant dashboard specs.

#### Scenario: Admin session succeeds and persists
- **WHEN** the auth setup project runs against a reachable WordPress site with valid admin credentials
- **THEN** it logs in via `wp-login.php`, confirms access to `wp-admin/admin.php?page=kirki-ecommerce`, and writes reusable authentication state to a gitignored path under `tests/e2e/.auth/`

#### Scenario: Authenticated REST helper uses valid WordPress nonce
- **WHEN** a test creates, updates, or deletes fixtures via the authenticated REST helper
- **THEN** requests include valid WordPress session cookies and the `X-WP-Nonce` header so Kirki eCommerce REST endpoints authorize the calls

### Requirement: Non-destructive test data isolation
The E2E suite SHALL execute non-destructively against the target WordPress database so existing local developer data is preserved.

#### Scenario: CRUD test cleans up created records
- **WHEN** a Products, Orders, Customers, or Coupons E2E test finishes (whether passing or failing)
- **THEN** every record created by that test carries a unique run identifier and is removed via authenticated REST cleanup without deleting pre-existing store records

#### Scenario: Settings test restores original values
- **WHEN** a Settings E2E test mutates store settings and completes (whether passing or failing)
- **THEN** the harness restores the snapshotted pre-test settings payload via the Settings REST endpoint

### Requirement: Merchant dashboard readiness and runtime error guard
Every merchant dashboard E2E test SHALL verify that the React root finishes initializing and SHALL fail if any browser console error or uncaught page exception occurs during the flow.

#### Scenario: Hash route loads cleanly
- **WHEN** a test navigates to a merchant dashboard hash route (`wp-admin/admin.php?page=kirki-ecommerce#/<route>`)
- **THEN** the harness waits for `#kirki-ecommerce-root.kirki-ecommerce-root--ready` to become visible and fails the test if any `console.error` or `pageerror` event fires

### Requirement: Merchant dashboard route smoke coverage
The E2E suite SHALL include a smoke spec covering all top-level merchant dashboard routes (`#/`, `#/products`, `#/variants/bulk`, `#/inventory`, `#/coupons`, `#/orders`, `#/analytics`, `#/collections`, `#/tags`, `#/categories`, `#/brands`, `#/customers`, `#/customers/groups`, and `#/settings/general` plus core settings sections).

#### Scenario: All merchant routes render without runtime errors
- **WHEN** the smoke spec visits each top-level merchant dashboard route on an onboarded store
- **THEN** every route mounts its primary UI content with zero console errors, zero uncaught page errors, and no unintended redirect to the not-found page

### Requirement: Onboarding guard and conditional wizard coverage
The E2E suite SHALL cover the Onboarding feature safely without disrupting already-onboarded developer stores by default.

#### Scenario: Already-onboarded store enforces redirect guard
- **WHEN** the Onboarding spec runs against a store where `window.kirki_ecommerce.is_onboarded` is `true` and `E2E_RUN_ONBOARDING` is not set to `1`
- **THEN** navigating to `#/onboarding` redirects to `#/` (Home) and does not modify store options

#### Scenario: Fresh store or explicit opt-in runs full onboarding wizard
- **WHEN** the Onboarding spec runs against a fresh store (`is_onboarded` is `false`) OR when `E2E_RUN_ONBOARDING=1` is set
- **THEN** the spec completes the onboarding wizard end to end and lands on the merchant dashboard, and when triggered via `E2E_RUN_ONBOARDING=1`, snapshots and restores affected WordPress options via `./wpcli` in cleanup

### Requirement: Core merchant CRUD and workflow coverage
The E2E suite SHALL verify end-to-end user flows across the five core operational areas of the merchant dashboard on desktop Chromium (`1440x900`).

#### Scenario: Products lifecycle
- **WHEN** the Products spec creates a uniquely named product in the dashboard UI, edits it, reloads the page, and deletes it
- **THEN** each change persists through the real PHP REST backend and MariaDB, and no test product remains after cleanup

#### Scenario: Customers lifecycle
- **WHEN** the Customers spec creates a uniquely named customer with a unique email, edits customer details, reloads, and deletes the customer
- **THEN** the persisted customer reflects all updates and is removed on cleanup

#### Scenario: Coupons lifecycle
- **WHEN** the Coupons spec creates a uniquely coded coupon, edits it, verifies it appears in the coupons list after reload, and deletes it
- **THEN** the persisted coupon reflects all updates and is removed on cleanup

#### Scenario: Orders workflow
- **WHEN** the Orders spec seeds a test product (and customer as needed), creates a manual order in the dashboard UI, verifies the order detail view after reload, and removes the order and seeded fixtures in cleanup
- **THEN** the order and its line items persist accurately through the backend and all test records are deleted afterward

#### Scenario: Settings persistence
- **WHEN** the Settings spec updates a writable General setting in the UI, saves via the unsaved-changes action, reloads the page, and restores the original settings in cleanup
- **THEN** the updated value persists across reload and the original store setting is restored cleanly afterward

### Requirement: Serial execution and diagnostic artifacts
The merchant dashboard project SHALL run serially on desktop Chromium (`1440x900`) and capture diagnostic artifacts on failures while remaining CI-configurable.

#### Scenario: Failure produces actionable debugging artifacts
- **WHEN** a merchant dashboard E2E test fails
- **THEN** the runner captures a failure screenshot, records a Playwright trace on retry, and outputs an HTML report under a gitignored directory inside `tests/e2e/`

#### Scenario: Locator accessibility discipline
- **WHEN** E2E tests interact with dashboard controls
- **THEN** tests use accessible locators (`getByRole`, `getByLabel`, `getByText`) by default, and any added `data-testid` or `aria-label` in `resources/app/` is limited to controls without a unique accessible name
