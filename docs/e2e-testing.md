# End-to-End Testing with Playwright

Browser end-to-end tests for Kirki eCommerce run with Playwright against a live
WordPress Docker instance (`bin/dev-up`), exercising real `wp-admin` cookies,
PHP REST endpoints, and MariaDB persistence. The suite lives in a standalone
package under `tests/e2e/` so it stays out of `resources/app/` and
`resources/site/` production builds and can cover both the merchant dashboard
now and storefront pages later.

- [1. Quick start](#1-quick-start)
- [2. Directory layout](#2-directory-layout)
- [3. Commands and environment variables](#3-commands-and-environment-variables)
- [4. Data isolation and cleanup](#4-data-isolation-and-cleanup)
- [5. Onboarding spec behavior](#5-onboarding-spec-behavior)
- [6. Writing a new merchant spec](#6-writing-a-new-merchant-spec)
- [7. Extending to storefront pages](#7-extending-to-storefront-pages)
- [8. Scope and current limitations](#8-scope-and-current-limitations)

---

## 1. Quick start

1. Start your local Docker WordPress stack if it is not running yet:

```bash
./bin/dev-up
```

2. Install the Playwright package and Chromium browser once:

```bash
npm install --prefix tests/e2e
npm run install:browsers --prefix tests/e2e
```

3. Run the merchant dashboard E2E suite from the repository root:

```bash
npm run test:e2e:merchant
```

Playwright reads `WP_URL`, `WP_ADMIN_USER`, `WP_ADMIN_PASSWORD`, and `VITE_PORT`
from the repository root `.env` file automatically. If the Vite dev server for
`resources/app/` is not already running, Playwright starts `npm run dev:app`
and stops it when the run finishes. If Vite is already running, Playwright
reuses it.

---

## 2. Directory layout

```text
tests/e2e/
+-- package.json              Standalone Playwright dependencies and scripts
+-- tsconfig.json             TypeScript configuration for E2E helpers and specs
+-- playwright.config.ts      Chromium desktop config, projects, and Vite webServer
+-- .auth/                    Gitignored WordPress admin storageState (admin.json)
+-- helpers/
|   +-- env.ts                Loads root .env with process.env overrides
|   +-- dashboard.ts          Hash-route navigation, root readiness, error assertions
|   +-- wp-api.ts             Authenticated REST client, LIFO cleanup, settings snapshot
|   +-- wp-cli.ts             ./wpcli option snapshot/restore for opt-in onboarding runs
|   +-- fixtures.ts           Playwright test.extend (dashboard, wpApi, uniqueId)
+-- setup/
|   +-- auth.setup.ts         WP reachability preflight + wp-login.php storageState
+-- merchant/
|   +-- smoke.spec.ts         Top-level merchant routes smoke check
|   +-- onboarding.spec.ts    Redirect guard + fresh/opt-in wizard
|   +-- products.spec.ts      Product create, edit, reload, list, delete
|   +-- customers.spec.ts     Customer create, edit, reload, list, delete
|   +-- coupons.spec.ts       Coupon create, edit, reload, list, delete
|   +-- orders.spec.ts        Manual order creation and detail reload verification
|   +-- settings.spec.ts      General settings save, reload, and restore
+-- storefront/               Reserved for future Shop, Cart, Checkout, Account specs
```

`bin/make-package.sh` copies only an explicit allowlist of plugin files, so
`tests/e2e/` never enters the plugin release archive.

---

## 3. Commands and environment variables

### Root npm scripts

| Command | Purpose |
|---|---|
| `npm run test:e2e` | Run all Playwright projects in `tests/e2e/` |
| `npm run test:e2e:merchant` | Run `setup` and `merchant-dashboard` projects |
| `npm run test:e2e:ui` | Open Playwright UI Mode for interactive debugging |
| `npm run test:e2e:headed` | Run merchant dashboard tests in a visible Chromium window |
| `npm run test:e2e:report` | Open the last generated HTML report |
| `npm run typecheck --prefix tests/e2e` | Typecheck E2E helpers and specs |

Run a single spec file with:

```bash
npm run test:merchant --prefix tests/e2e -- merchant/products.spec.ts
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
| `E2E_SKIP_WEBSERVER` | — | unset | Set to `1` to skip Playwright's Vite `webServer` (for example when testing against a built production bundle) |

---

## 4. Data isolation and cleanup

Tests run non-destructively against your live local Docker database and never
wipe existing developer data.

- **Unique run identifiers:** Use the `uniqueId` fixture in titles, emails, and
  coupon codes so test records never collide with pre-existing records.
- **Automatic LIFO cleanup:** `wpApi.createProduct(...)`,
  `wpApi.createCustomer(...)`, `wpApi.snapshotSettings(...)`, and
  `wpApi.registerCleanup(...)` run in reverse order inside fixture teardown,
  even when a test fails or times out.
- **Settings restore:** `wpApi.snapshotSettings(key, toPayload)` reads the
  current settings section before a test mutates it and writes the exact
  previous values back via `PUT /settings` during teardown.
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

## 6. Writing a new merchant spec

Import `test` and `expect` from `../helpers/fixtures`:

```ts
import { expect, test } from '../helpers/fixtures';

test('example merchant flow', async ({ page, dashboard, wpApi, uniqueId }) => {
  await dashboard.goto('/products');
  // Interact using accessible locators first (getByRole, getByLabel, getByText)
});
```

Guidelines:

- Prefer accessible locators (`getByRole`, `getByLabel`, `getByText`). Add
  `data-testid` or `aria-label` in `resources/app/` only when a control has no
  unique accessible name.
- Register cleanup immediately after a UI action creates a record so teardown
  deletes it even if a later assertion fails.
- `dashboard` collects `console.error` and uncaught `pageerror` events and
  asserts both lists are empty at the end of every passing test. (Only
  WordPress core TinyMCE's `Permissions policy violation: unload` warning and
  headed Chromium's `404` for `/favicon.ico` are ignored.)

---

## 7. Extending to storefront pages

`tests/e2e/storefront/` is reserved for Shop, Cart, Checkout, and Account tests.
To add storefront coverage later, add a `storefront` project entry in
`tests/e2e/playwright.config.ts` pointing at `storefront/*.spec.ts` (without
admin `storageState` for guest checkout flows, or with customer auth setup for
account flows). Shared `wpApi` helpers can seed products and coupons before
visiting storefront URLs.

---

## 8. Scope and current limitations

- **Merchant dashboard only:** Storefront pages (Shop, Cart, Checkout, Account)
  are not covered in this initial suite.
- **Desktop Chromium only:** The `merchant-dashboard` project targets Chromium
  at `1440x900`. Firefox, WebKit, and mobile viewports are not enabled yet.
- **Local-first CI posture:** `playwright.config.ts` includes CI-aware retries,
  `forbidOnly`, and GitHub reporting, but `.github/workflows/tests.yml` does
  not yet run Playwright in CI.
- **Core features first:** All top-level routes have smoke coverage; deep CRUD
  flows currently cover Onboarding, Products, Customers, Coupons, Orders, and
  General Settings. Taxonomies, Bulk Edit, Analytics charts, Payment gateway
  installs, and WooCommerce migration remain candidates for follow-up specs.
