# End-to-End Testing with Playwright

Browser end-to-end tests for Kirki eCommerce run with Playwright against a live
WordPress Docker instance (`bin/dev-up`), exercising real WordPress sessions,
PHP REST endpoints, and MariaDB persistence. The suite lives in a standalone
package under `tests/e2e/` so it stays out of `resources/app/` and
`resources/site/` production builds and covers both the merchant dashboard and
the shopper-facing storefront.

- [1. Quick start](#1-quick-start)
- [2. Directory layout](#2-directory-layout)
- [3. Commands and environment variables](#3-commands-and-environment-variables)
- [4. Data isolation and cleanup](#4-data-isolation-and-cleanup)
- [5. Onboarding spec behavior](#5-onboarding-spec-behavior)
- [6. Storefront architecture and sessions](#6-storefront-architecture-and-sessions)
- [7. V8 JavaScript coverage reporting](#7-v8-javascript-coverage-reporting)
- [8. SQA requirement-first policy and known bugs](#8-sqa-requirement-first-policy-and-known-bugs)
- [9. Functional coverage matrix (Phases 1-4)](#9-functional-coverage-matrix-phases-1-4)
- [10. Writing a new E2E spec](#10-writing-a-new-e2e-spec)
- [11. GitHub Actions CI](#11-github-actions-ci)
- [12. Scope and Phase 5+ roadmap](#12-scope-and-phase-5-roadmap)

---

## 1. Quick start

1. Start your local Docker WordPress stack if it is not running yet:

```bash
./bin/dev-up
```

2. Install the Playwright package, Chromium browser, and storefront build dependencies once:

```bash
npm install --prefix tests/e2e
npm run install:browsers --prefix tests/e2e
npm ci --prefix resources/site
```

3. Run either suite (or both) from the repository root:

```bash
npm run test:e2e:merchant
npm run test:e2e:storefront
npm run test:e2e
npm run test:e2e:coverage
```

Playwright reads `WP_URL`, `WP_ADMIN_USER`, `WP_ADMIN_PASSWORD`, and `VITE_PORT`
from the repository root `.env` file automatically.

- **Merchant dashboard runs (`test:e2e:merchant`):** If the Vite dev server for
  `resources/app/` is not already running, Playwright starts `npm run dev:app`
  and stops it when the run finishes. If Vite is already running, Playwright
  reuses it.
- **Storefront runs (`test:e2e:storefront`):** Builds `resources/site/` into
  `assets/js/site.js` and `assets/css/site.css` before launching Playwright
  (unless `E2E_SKIP_SITE_BUILD=1` is set) and sets `E2E_SKIP_WEBSERVER=1` so the
  merchant Vite dev server does not need to start.

---

## 2. Directory layout

```text
tests/e2e/
+-- package.json                        Standalone Playwright dependencies and scripts
+-- tsconfig.json                       TypeScript configuration for E2E helpers and specs
+-- playwright.config.ts                Chromium desktop config, projects, and Vite webServer
+-- global-setup.ts                     Prepares V8 coverage temp storage when E2E_COVERAGE=1
+-- global-teardown.ts                  Generates Monocart HTML/console coverage report
+-- .auth/                              Gitignored WordPress admin storageState (admin.json)
+-- coverage-report/                    Gitignored V8 JS coverage output (E2E_COVERAGE=1)
+-- scripts/
|   +-- run-storefront.mjs              Builds resources/site/ (with optional E2E sourcemaps)
+-- helpers/
|   +-- env.ts                          Loads root .env with process.env overrides
|   +-- coverage.ts                     Chromium V8 JS coverage collector & Monocart config
|   +-- dashboard.ts                    Merchant hash-route navigation, readiness, error guard
|   +-- wp-api.ts                       Authenticated REST client, LIFO cleanup, WP page/user APIs
|   +-- wp-cli.ts                       ./wpcli option snapshot/restore for onboarding & Home
|   +-- fixtures.ts                     Merchant fixtures (dashboard, wpApi, uniqueId, coverage)
|   +-- storefront.ts                   Dynamic URL discovery (GET /settings/advance), Alpine ready
|   +-- storefront-data.ts              Product, coupon, destination, manual order, checkout seeders
|   +-- customer.ts                     Ephemeral WP subscriber + Customer provisioning and login
|   +-- storefront-fixtures.ts          Storefront fixtures (adminApi, storefront, customerSession)
+-- setup/
|   +-- auth.setup.ts                   WP reachability preflight + wp-login.php admin storageState
+-- merchant/
|   +-- smoke.spec.ts                   Top-level merchant routes smoke check
|   +-- onboarding.spec.ts              Redirect guard + fresh/opt-in wizard
|   +-- known-bugs.spec.ts              Strict test.fail() regressions for confirmed admin defects
|   +-- products.spec.ts                Simple product create, edit, reload, list, delete
|   +-- products-variable.spec.ts       Variable product UI authoring, options, variant price edit
|   +-- taxonomies.spec.ts              Categories, Tags, Collections, and Brands CRUD
|   +-- inventory-bulk-edit.spec.ts     /inventory stock edits + storefront guard + /variants/bulk
|   +-- customers.spec.ts               Customer create, edit, reload, list, delete
|   +-- coupons.spec.ts                 Coupon create, edit, reload, list, delete
|   +-- orders.spec.ts                  Manual order creation and detail reload verification
|   +-- orders-lifecycle.spec.ts        Order edit, notes, timeline, status pipeline, Account sync
|   +-- analytics-home.spec.ts          Home KPI cards (/dashboard/overview) & Analytics metrics
|   +-- settings.spec.ts                General settings save, reload, and restore
|   +-- settings-shipping.spec.ts       Shipping zone/rate CRUD + live Storefront Checkout total
|   +-- settings-tax.spec.ts            Tax enable + region/rate CRUD + live Storefront Checkout tax
|   +-- settings-payments-checkout.spec.ts Offline payment CRUD + guest checkout storefront guard
|   +-- settings-multi-currency.spec.ts Multi-Currency CRUD + [kecom_currency_switcher] shortcode
|   +-- settings-remaining.spec.ts      Essentials, Products, Email, Advanced, and Legal settings
+-- storefront/
    +-- smoke.spec.ts                   Shop, empty Cart, Checkout, Account guest redirect guard
    +-- known-bugs.spec.ts              Strict test.fail() regressions for confirmed storefront bugs
    +-- shop.spec.ts                    Shop search/sort, variable product selection, Add to Cart
    +-- shop-filters.spec.ts            Shop sort, 12-per-page pagination, category/brand filters
    +-- cart.spec.ts                    Quantity updates, reload persistence, coupons, empty cart
    +-- mini-cart.spec.ts               [kecom_mini_cart] shortcode on ephemeral WordPress page
    +-- stock-guards.spec.ts            Out-of-stock guard and stock limit clamping on PDP & Cart
    +-- checkout-guest.spec.ts          Guest checkout + offline payment + Order Tracking + API check
    +-- account.spec.ts                 Customer checkout, Orders, Addresses, Wishlist, Profile
```

`bin/make-package.sh` copies only an explicit allowlist of plugin files, so
`tests/e2e/` never enters the plugin release archive.

---

## 3. Commands and environment variables

### Root npm scripts

| Command | Purpose |
|---|---|
| `npm run test:e2e` | Build storefront assets and run all Playwright projects (`setup`, `merchant-onboarding`, `merchant-dashboard`, `storefront`) |
| `npm run test:e2e:coverage` | Run the full E2E suite with `E2E_COVERAGE=1` and generate `tests/e2e/coverage-report/` |
| `npm run test:e2e:headed` | Build storefront assets and run all Playwright projects (merchant and storefront) in a visible Chromium window |
| `npm run test:e2e:merchant` | Run `setup`, `merchant-onboarding`, and `merchant-dashboard` projects |
| `npm run test:e2e:merchant:headed` | Run merchant dashboard tests in a visible Chromium window |
| `npm run test:e2e:storefront` | Build `resources/site/` and run `setup` and `storefront` projects (skips `dev:app`) |
| `npm run test:e2e:storefront:headed` | Run storefront tests in a visible Chromium window |
| `npm run test:e2e:ui` | Open Playwright UI Mode for interactive debugging |
| `npm run test:e2e:report` | Open the last generated HTML report |
| `npm run typecheck --prefix tests/e2e` | Typecheck E2E helpers and specs |

Run a single spec file with:

```bash
npm run test:merchant --prefix tests/e2e -- merchant/products.spec.ts
npm run test:e2e:storefront -- storefront/checkout-guest.spec.ts
npm run test:e2e:coverage -- merchant/smoke.spec.ts storefront/smoke.spec.ts
```

### Environment variables

Shell environment variables override values from the repository root `.env`.

| Variable | Fallback | Default | Purpose |
|---|---|---|---|
| `E2E_WP_URL` | `WP_URL` | `http://localhost:20100` | Target WordPress base URL |
| `E2E_WP_ADMIN_USER` | `WP_ADMIN_USER` | `admin` | WordPress admin username |
| `E2E_WP_ADMIN_PASSWORD` | `WP_ADMIN_PASSWORD` | `demo` | WordPress admin password |
| `E2E_VITE_PORT` | `VITE_PORT` | `5173` | Vite dev server port for `resources/app/` |
| `E2E_COVERAGE` | — | unset | Set to `1` to collect Chromium V8 JS coverage into `tests/e2e/coverage-report/` |
| `E2E_RUN_ONBOARDING` | — | unset | Set to `1` to snapshot options via `./wpcli` and run the full onboarding wizard on an already-onboarded store |
| `E2E_SKIP_WEBSERVER` | — | unset | Set to `1` to skip Playwright's merchant Vite `webServer` (`dev:app`) |
| `E2E_SKIP_SITE_BUILD` | — | unset | Set to `1` to skip running `npm run build --prefix resources/site` before storefront runs |

---

## 4. Data isolation and cleanup

Tests run non-destructively against your live local Docker database and never
wipe existing developer data.

- **Unique run identifiers:** Use the `uniqueId` fixture in titles, emails,
  usernames, and coupon codes so test records never collide with pre-existing
  records.
- **Automatic LIFO cleanup:** `createProduct`, `createCustomer`, `createCoupon`,
  `createOfflinePayment`, `createCategory`, `createTag`, `createCollection`,
  `createBrand`, `createAttribute`, `createShippingProfile`, `createTaxProfile`,
  `createCurrency`, `createOrder`, `createWpPage`, `createWpUser`,
  `snapshotSettings`, and `registerCleanup` run in reverse order inside fixture
  teardown, even when a test fails or times out.
- **Settings restore:** `snapshotSettings(key, toPayload)` reads the current
  settings section before a test mutates it and writes the exact previous values
  back via `PUT /settings` during teardown.
- **Ephemeral WordPress pages:** Shortcode tests (`[kecom_mini_cart]`,
  `[kecom_currency_switcher]`) publish a temporary page via `/wp/v2/pages` and
  hard-delete it (`?force=true`) in teardown.
- **Serial execution:** `playwright.config.ts` sets `workers: 1` and
  `fullyParallel: false` so settings mutations cannot race against other specs
  and local Docker PHP-FPM stays responsive.

---

## 5. Onboarding spec behavior

`tests/e2e/merchant/onboarding.spec.ts` checks
`window.kirki_ecommerce.is_onboarded` at runtime:

- **Already onboarded (default):** Navigates to `#/onboarding` and asserts that
  Kirki eCommerce redirects back to `#/` without changing any WordPress options.
- **Fresh store (`is_onboarded === false`):** Completes the onboarding wizard
  end to end and lands on `#/`.
- **Explicit opt-in (`E2E_RUN_ONBOARDING=1`):** Snapshots the onboarding and
  affected store options via `./wpcli`, deletes
  `kirki_ecommerce_onboarding_completed_at`, runs the full wizard, and restores
  every snapshotted option in `finally`.

---

## 6. Storefront architecture and sessions

The `storefront` project keeps shopper sessions strictly separate from WordPress
admin authentication:

- **Anonymous guest context (`page` + `storefront`):** The `storefront` project
  configures an empty `storageState` (`{ cookies: [], origins: [] }`), so Shop,
  Cart, Guest Checkout, and Account redirect guard specs run as true anonymous
  visitors.
- **Out-of-band admin REST (`adminApi`):** Opens a dedicated background
  `BrowserContext` with `.auth/admin.json`, reads `window.kirki_ecommerce` from
  a front-end page (no `dev:app` required), seeds products/coupons/offline
  payment methods/ephemeral pages, verifies persisted orders, and runs LIFO
  cleanups before closing the admin context.
- **Dynamic URL discovery:** `StorefrontHelper` reads `GET /settings/advance` to
  discover the active Shop, Cart, Checkout, and Account URLs instead of
  hardcoding page slugs.
- **Ephemeral customer context (`customerSession`):** Creates a temporary
  WordPress `subscriber` user via `/wp/v2/users`, creates a matching Kirki
  eCommerce `Customer` via `POST /customers` (auto-linked by email), signs in at
  `wp-login.php` in an isolated browser context, and deletes both the Customer
  and the WordPress user (`force=true&reassign=1`) during teardown.

---

## 7. V8 JavaScript coverage reporting

When `E2E_COVERAGE=1` (or `npm run test:e2e:coverage`) is used, Playwright
collects Chromium V8 JavaScript coverage across merchant, storefront, and
`customerSession` pages and writes a browsable HTML report plus a console
summary using `monocart-coverage-reports`.

```text
Chromium page.coverage (startJSCoverage / stopJSCoverage)
  |
  +--> resources/app/ (Vite dev server -> inline sourcemaps)
  +--> resources/site/ts/ (assets/js/site.js -> --sourcemap ONLY during E2E_COVERAGE=1)
  |
  v
tests/e2e/global-teardown.ts (monocart-coverage-reports)
  |
  +--> Filters out node_modules, WordPress core, and generated assets
  +--> Writes HTML + summary to tests/e2e/coverage-report/ (gitignored)
  +--> run-storefront.mjs deletes assets/js/site.js.map in finally & signal handlers
```

- **Local runs:** Coverage is opt-in so regular `npm run test:e2e` stays fast.
  Run `npm run test:e2e:coverage` and open `tests/e2e/coverage-report/index.html`
  to inspect line, branch, and function coverage across `resources/app/` and
  `resources/site/ts/`.
- **Clean production assets:** `tests/e2e/scripts/run-storefront.mjs` passes
  `--sourcemap` to the storefront Vite build only when coverage is enabled, then
  removes `assets/js/site.js.map` and strips any trailing `sourceMappingURL`
  comment in a `finally` block (including `SIGINT`/`SIGTERM`).
- **CI runs:** `.github/workflows/tests.yml` sets `E2E_COVERAGE: '1'` and
  uploads `tests/e2e/coverage-report/` as the informational
  `playwright-coverage-report` artifact (7-day retention, non-gating).

---

## 8. SQA requirement-first policy and known bugs

All E2E specs follow a requirement-first SQA standard:

- **Assert expected product behavior:** Never weaken assertions or add
  navigation/timing workarounds to mask a real Kirki eCommerce defect.
- **Confirmed bugs use `test.fail()`:** When a test fails because of a confirmed
  unfixed defect in Kirki eCommerce, isolate the failing check with
  `test.fail(true, '<root cause & file path>')`. Playwright executes the full
  test on every run, verifies the defect still reproduces, keeps unrelated PRs
  green, and alerts immediately with an unexpected-pass failure once a fix
  lands.

### Currently tracked confirmed defects (`test.fail()`)

| Spec | Defect summary | Confirmed source location |
|---|---|---|
| `merchant/known-bugs.spec.ts` | Deleting a product from Edit Product refetches `GET /products/:id` and logs a transient `404` | `resources/app/features/products/services/product.ts` (`useDeleteProductMutation`) |
| `merchant/known-bugs.spec.ts` | Clicking Coupon Code `<FieldLabel htmlFor="coupon-code">` does not focus the `<Input>` (missing `id="coupon-code"`) | `resources/app/features/coupons/components/fields/coupon-code-field.tsx` |
| `merchant/known-bugs.spec.ts` | After `POST /orders/:id/refunds`, opening Merchant Order Details (`#/orders/:id`) fails Zod response validation and renders `"Something went wrong"` | `resources/app/features/orders/` + `GET /orders/:id` refund response |
| `storefront/known-bugs.spec.ts` | Rapid shipping country-then-state selection races two `PUT /cart` requests and overwrites `availableShippingMethods` | `resources/site/ts/components/checkout.ts` |
| `merchant/settings-multi-currency.spec.ts` | Full multi-currency + `[kecom_currency_switcher]` flow works end to end, but Add Currency modal emits two React console errors (`<h6>` inside `<h2>` and missing list `key` prop) | `resources/app/features/settings/multi-currency/pages/add-currency-dialog/add-currency-dialog.tsx` & `available-currency-list.tsx` |
| `storefront/shop-filters.spec.ts` | Shop `category_ids[]` and `brand_ids[]` query filters are silently dropped because filter sanitizers are commented out | `app/Http/Requests/Site/ShopPageFilterRequest.php:54-58` |
| `storefront/mini-cart.spec.ts` | `[kecom_mini_cart]` always shows `0` for anonymous guests on regular WordPress pages because `request()->cookie(...)` is empty outside plugin-routed requests | `app/Services/CartService.php:492` (`get_cookie_cart_token`) |

---

## 9. Functional coverage matrix (Phases 1-4)

| Phase | Domain | Spec file(s) | Coverage scope |
|---|---|---|---|
| Phase 1 | Merchant smoke & onboarding | `merchant/smoke.spec.ts`, `merchant/onboarding.spec.ts` | All 23 top-level admin routes, onboarding redirect guard, fresh/opt-in wizard |
| Phase 1 | Core merchant CRUD | `merchant/products.spec.ts`, `merchant/customers.spec.ts`, `merchant/coupons.spec.ts`, `merchant/orders.spec.ts`, `merchant/settings.spec.ts` | Simple product, customer, coupon, manual order, and general settings persistence |
| Phase 1 | Core storefront journeys | `storefront/smoke.spec.ts`, `storefront/shop.spec.ts`, `storefront/cart.spec.ts`, `storefront/checkout-guest.spec.ts`, `storefront/account.spec.ts` | Shop search/sort/variants, cart updates/coupons, guest checkout + tracking, logged-in account (Orders, Addresses, Wishlist, Profile) |
| Phase 2 (Milestone A) | SQA known-bug regressions | `merchant/known-bugs.spec.ts`, `storefront/known-bugs.spec.ts` | Strict `test.fail()` regressions for confirmed unfixed defects |
| Phase 2 (Milestone A) | Orders lifecycle & cross-surface sync | `merchant/orders-lifecycle.spec.ts` | Order edit, Notes card, timeline comment, Paid/Processing/Shipped/Delivered transitions, reload + Customer Account Order Details reflection |
| Phase 2 (Milestone A) | Catalog, taxonomies, inventory & bulk edit | `merchant/products-variable.spec.ts`, `merchant/taxonomies.spec.ts`, `merchant/inventory-bulk-edit.spec.ts` | Variable product options & variant pricing, Categories/Tags/Collections/Brands CRUD, `/inventory` stock guard synced to Storefront, `/variants/bulk` edits |
| Phase 3 (Milestone B) | Store configuration & Multi-Currency | `merchant/settings-shipping.spec.ts`, `merchant/settings-tax.spec.ts`, `merchant/settings-payments-checkout.spec.ts`, `merchant/settings-multi-currency.spec.ts` | Shipping zones/rates -> Checkout total, Tax enable/rates -> Checkout tax, Offline payments & Guest Checkout guard -> Storefront, Multi-Currency -> `[kecom_currency_switcher]` |
| Phase 4 (Milestone C) | Storefront depth | `storefront/shop-filters.spec.ts`, `storefront/mini-cart.spec.ts`, `storefront/stock-guards.spec.ts` | Shop price sort & 12-per-page pagination, category/brand filters (`test.fail`), `[kecom_mini_cart]` live badge sync, out-of-stock & stock limit guards |
| Phase 4 (Milestone C) | Remaining admin modules | `merchant/analytics-home.spec.ts`, `merchant/settings-remaining.spec.ts` | Home KPI sections (`/dashboard/overview`, `/analytics/metrics/kpis`), Analytics live metrics, Essentials/Products/Email/Advanced/Legal settings |

---

## 10. Writing a new E2E spec

### Merchant dashboard spec

Import `test` and `expect` from `../helpers/fixtures`:

```ts
import { expect, test } from '../helpers/fixtures';

test('example merchant flow', async ({ page, dashboard, wpApi, uniqueId }) => {
  await dashboard.goto('/products');
});
```

### Storefront spec

Import `test` and `expect` from `../helpers/storefront-fixtures`:

```ts
import { expect, test } from '../helpers/storefront-fixtures';

test('example storefront flow', async ({ page, adminApi, storefront, uniqueId }) => {
  await storefront.gotoShop();
});
```

Guidelines:

- Prefer accessible locators (`getByRole`, `getByLabel`, `getByPlaceholder`,
  `getByText`). Add `data-testid` or `aria-label` in `resources/app/` or
  `resources/views/site/` only when a control has no unique accessible name.
- Register cleanup immediately after a UI action creates a record so teardown
  deletes it even if a later assertion fails.
- Snapshot any mutated settings section with `wpApi.snapshotSettings(key)`
  before changing values.
- Both `dashboard` and `storefront` collect `console.error` and uncaught
  `pageerror` events and assert both lists are empty at the end of every passing
  test. (Only WordPress core TinyMCE's `Permissions policy violation: unload`
  warning in admin and headed Chromium's `404` for `/favicon.ico` are ignored.)

---

## 11. GitHub Actions CI

`.github/workflows/tests.yml` defines an `e2e-tests` job that runs on pushes and
non-draft pull requests targeting `main` and `dev` (`timeout-minutes: 25`).

### Execution flow

1. Installs PHP 7.4 Composer dependencies (`vendor/`) and Node 20 npm packages
   (`resources/app/`, `resources/site/`, `tests/e2e/`).
2. Restores `~/.cache/ms-playwright` keyed on `tests/e2e/package-lock.json`,
   always installs Chromium Linux shared libraries (`playwright install-deps chromium`),
   and installs Chromium when the cache misses.
3. Builds `docker/php/Dockerfile` with Docker Buildx GitHub Actions cache
   (`COMPOSE_PROJECT_NAME=kirki-ecommerce-e2e`, tag `kirki-ecommerce-e2e-php:latest`), starts
   `mariadb`, `php`, and `nginx` (skipping `phpmyadmin`), runs `wordpress-init`
   synchronously to install WordPress and activate Kirki eCommerce, and waits
   for `http://localhost:20100/wp-login.php`.
4. Runs `npm run test:e2e` with `E2E_COVERAGE: '1'`, which builds
   `resources/site/` with temporary E2E sourcemaps, starts `npm run dev:app`
   via Playwright `webServer`, executes projects in dependency order, removes
   `assets/js/site.js.map`, and writes `tests/e2e/coverage-report/`:

```text
setup --> merchant-onboarding --> merchant-dashboard
                              --> storefront (depends on merchant-onboarding in CI)
```

Because `merchant-onboarding` runs ahead of feature specs, a fresh CI database
completes the onboarding wizard first so store pages and shipping zones exist
for every remaining merchant and storefront spec. Local `npm run test:e2e:storefront`
depends only on `setup`, so storefront-only runs continue to skip `dev:app`.

### Artifacts and teardown

- **`playwright-report`** (uploaded on every run, 7-day retention): HTML report
  from `tests/e2e/playwright-report/`.
- **`playwright-coverage-report`** (uploaded on every run, 7-day retention,
  non-gating): Monocart V8 JavaScript coverage report from
  `tests/e2e/coverage-report/`.
- **`playwright-failure-artifacts`** (uploaded on failure, 7-day retention):
  screenshots/traces from `tests/e2e/test-results/` plus `wordpress-debug.log`
  when present.
- **Teardown:** `docker compose down -v` always runs at the end of the job.

---

## 12. Scope and Phase 5+ roadmap

Current constraints and deferred Phase 5+ work:

- **Desktop Chromium only (Phase 5+ -> Mobile & Cross-browser):** Both
  `merchant-dashboard` and `storefront` target Chromium at `1440x900`. Mobile
  Chromium (`390x844`), Firefox, and WebKit projects are planned for Phase 5+.
- **Offline payments only (Phase 5+ -> Online gateways):** Storefront checkout
  specs use seeded offline payment methods (`/offline-payments`). Third-party
  online payment gateways requiring external sandbox credentials (Stripe,
  PayPal, SSLCommerz) are deferred to Phase 5+.
- **Development mode merchant bundle in CI:** CI runs with
  `KIRKI_ECOMMERCE_MODE = 'development'` and Playwright's Vite dev server
  (`npm run dev:app`) so no bootstrap PHP changes are needed.
- **WooCommerce migration & Add-on installers:** Migration flows and remote
  payment gateway installation remain candidates for future E2E coverage once
  fixture environments support them.
