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
- [7. Writing a new E2E spec](#7-writing-a-new-e2e-spec)
- [8. GitHub Actions CI](#8-github-actions-ci)
- [9. Scope and current limitations](#9-scope-and-current-limitations)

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
+-- package.json                  Standalone Playwright dependencies and scripts
+-- tsconfig.json                 TypeScript configuration for E2E helpers and specs
+-- playwright.config.ts          Chromium desktop config, projects, and Vite webServer
+-- .auth/                        Gitignored WordPress admin storageState (admin.json)
+-- scripts/
|   +-- run-storefront.mjs        Builds resources/site/ and launches storefront/all runs
+-- helpers/
|   +-- env.ts                    Loads root .env with process.env overrides
|   +-- dashboard.ts              Merchant hash-route navigation, readiness, error guard
|   +-- wp-api.ts                 Authenticated REST client, LIFO cleanup, WP user helpers
|   +-- wp-cli.ts                 ./wpcli option snapshot/restore for opt-in onboarding runs
|   +-- fixtures.ts               Merchant fixtures (dashboard, wpApi, uniqueId)
|   +-- storefront.ts             Dynamic URL discovery (GET /settings/advance), Alpine ready
|   +-- storefront-data.ts        Storefront product, coupon, destination, and checkout seeders
|   +-- customer.ts               Ephemeral WP subscriber + Customer provisioning and login
|   +-- storefront-fixtures.ts    Storefront fixtures (adminApi, storefront, customerSession)
+-- setup/
|   +-- auth.setup.ts             WP reachability preflight + wp-login.php admin storageState
+-- merchant/
|   +-- smoke.spec.ts             Top-level merchant routes smoke check
|   +-- onboarding.spec.ts        Redirect guard + fresh/opt-in wizard
|   +-- products.spec.ts          Product create, edit, reload, list, delete
|   +-- customers.spec.ts         Customer create, edit, reload, list, delete
|   +-- coupons.spec.ts           Coupon create, edit, reload, list, delete
|   +-- orders.spec.ts            Manual order creation and detail reload verification
|   +-- settings.spec.ts          General settings save, reload, and restore
+-- storefront/
    +-- smoke.spec.ts             Shop, empty Cart, Checkout, Account guest redirect guard
    +-- shop.spec.ts              Shop search/sort, variable product selection, Add to Cart
    +-- cart.spec.ts              Quantity updates, reload persistence, coupons, empty cart
    +-- checkout-guest.spec.ts    Guest checkout + offline payment + Order Tracking + API check
    +-- account.spec.ts           Customer checkout, Orders, Addresses, Wishlist, Profile/Password
```

`bin/make-package.sh` copies only an explicit allowlist of plugin files, so
`tests/e2e/` never enters the plugin release archive.

---

## 3. Commands and environment variables

### Root npm scripts

| Command | Purpose |
|---|---|
| `npm run test:e2e` | Build storefront assets and run all Playwright projects (`setup`, `merchant-onboarding`, `merchant-dashboard`, `storefront`) |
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
```

### Environment variables

Shell environment variables override values from the repository root `.env`.

| Variable | Fallback | Default | Purpose |
|---|---|---|---|
| `E2E_WP_URL` | `WP_URL` | `http://localhost:20100` | Target WordPress base URL |
| `E2E_WP_ADMIN_USER` | `WP_ADMIN_USER` | `admin` | WordPress admin username |
| `E2E_WP_ADMIN_PASSWORD` | `WP_ADMIN_PASSWORD` | `demo` | WordPress admin password |
| `E2E_VITE_PORT` | `VITE_PORT` | `5173` | Vite dev server port for `resources/app/` |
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
  `createOfflinePayment`, `createWpUser`, `snapshotSettings`, and
  `registerCleanup` run in reverse order inside fixture teardown, even when a
  test fails or times out.
- **Settings restore:** `snapshotSettings(key, toPayload)` reads the current
  settings section before a test mutates it and writes the exact previous values
  back via `PUT /settings` during teardown.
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
  payment methods, verifies persisted orders, and runs LIFO cleanups before
  closing the admin context.
- **Dynamic URL discovery:** `StorefrontHelper` reads `GET /settings/advance` to
  discover the active Shop, Cart, Checkout, and Account URLs instead of
  hardcoding page slugs.
- **Ephemeral customer context (`customerSession`):** Creates a temporary
  WordPress `subscriber` user via `/wp/v2/users`, creates a matching Kirki
  eCommerce `Customer` via `POST /customers` (auto-linked by email), signs in at
  `wp-login.php` in an isolated browser context, and deletes both the Customer
  and the WordPress user (`force=true&reassign=1`) during teardown.

---

## 7. Writing a new E2E spec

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
- Both `dashboard` and `storefront` collect `console.error` and uncaught
  `pageerror` events and assert both lists are empty at the end of every passing
  test. (Only WordPress core TinyMCE's `Permissions policy violation: unload`
  warning in admin and headed Chromium's `404` for `/favicon.ico` are ignored.)

---

## 8. GitHub Actions CI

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
4. Runs `npm run test:e2e`, which builds `resources/site/`, starts
   `npm run dev:app` via Playwright `webServer`, and executes projects in
   dependency order:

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
- **`playwright-failure-artifacts`** (uploaded on failure, 7-day retention):
  screenshots/traces from `tests/e2e/test-results/` plus `wordpress-debug.log`
  when present.
- **Teardown:** `docker compose down -v` always runs at the end of the job.

---

## 9. Scope and current limitations

- **Desktop Chromium only:** Both `merchant-dashboard` and `storefront` target
  Chromium at `1440x900`. Firefox, WebKit, and mobile viewports are not enabled
  yet.
- **Development mode merchant bundle in CI:** CI runs with
  `KIRKI_ECOMMERCE_MODE = 'development'` and Playwright's Vite dev server
  (`npm run dev:app`) so no bootstrap PHP changes are needed.
- **Offline payments only:** Storefront checkout specs use seeded offline
  payment methods (`/offline-payments`). Third-party online payment gateways
  requiring external sandbox credentials are out of scope.
- **Shortcodes excluded:** Shortcode-only widgets such as the Currency Switcher
  (`[kirki_ecommerce_currency_switcher]`) are not covered yet.
- **Additional merchant areas:** Taxonomies, Bulk Edit, Analytics charts,
  Payment gateway installs, and WooCommerce migration remain candidates for
  follow-up merchant specs.
