## Context

See `proposal.md` for motivation and scope.

Kirki eCommerce is a WordPress plugin with two separate frontend packages:
- `resources/app/`: React 19 SPA mounted into `#wpbody-content #kirki-ecommerce-root` at `wp-admin/admin.php?page=kirki-ecommerce`, using `createHashRouter` (`#/...`), TanStack Query v5, Axios with `X-WP-Nonce` from `window.kirki_ecommerce.rest_nonce`, and Radix UI + `@emotion/react`.
- `resources/site/`: Alpine.js storefront assets for Shop, Cart, Checkout, and Account pages.

Local development runs through Docker Compose (`bin/dev-up`), which writes `WP_URL`, `NGINX_HTTP_PORT`, `VITE_PORT`, `WP_ADMIN_USER`, and `WP_ADMIN_PASSWORD` into the repository root `.env`. In `kirki-ecommerce.php`, `KIRKI_ECOMMERCE_MODE` is `'development'`, so WordPress enqueues the merchant dashboard from `KECOM_VITE_DEV_SERVER` (`http://localhost:${VITE_PORT}`). `bin/make-package.sh` builds release archives from an explicit allowlist and runs `npm ci` inside `resources/app/` and `resources/site/`.

## Goals / Non-Goals

**Goals:**
- Provide a real-browser Playwright E2E harness under `tests/e2e/` that tests the Kirki eCommerce merchant dashboard inside live WordPress (`wp-admin`) with real PHP REST calls and MariaDB persistence.
- Keep test execution non-destructive so developers can safely run E2E tests against their daily `bin/dev-up` Docker environment.
- Structure Playwright projects and helpers so a future `storefront` project (`tests/e2e/storefront/`) and cross-surface tests plug directly into the same `tests/e2e/playwright.config.ts`.
- Keep `playwright.config.ts` CI-ready (`process.env.CI` toggles retries, reporters, and `forbidOnly`) so a follow-up CI change needs no harness rewrite.

**Non-Goals:**
- Storefront pages (`Shop`, `Cart`, `Checkout`, `Account`) — explicitly deferred to a follow-up change.
- GitHub Actions workflow execution — deferred to a follow-up change (this repo's `.github/workflows/tests.yml` does not yet boot a live WordPress HTTP container).
- Cross-browser (Firefox/WebKit) or mobile viewports for the merchant dashboard.
- Visual pixel-diff screenshot regression testing.
- Exhaustive coverage of all 16 `resources/app/features/` directories in this first change (taxonomy CRUD, bulk-edit grid, analytics charts, payment gateway installs, and WooCommerce migration stay smoke-tested now and get dedicated E2E suites later).

## Decisions

### 1. Standalone E2E package at `tests/e2e/` instead of `resources/app/` or repo root
- **Decision:** Place `package.json`, `tsconfig.json`, `playwright.config.ts`, helpers, and specs under `tests/e2e/`, with convenience scripts in root `package.json` (`npm run test:e2e* --prefix tests/e2e`).
- **Rationale:**
  - Keeps `@playwright/test` out of `resources/app/package.json`, preventing unnecessary Playwright downloads during `bin/make-package.sh` and the `frontend-typecheck` GitHub Actions job.
  - Keeps root `package.json` dependency-free, matching the repo's existing pattern.
  - Sits naturally beside `tests/Unit/` and `tests/Integration/`, and cleanly hosts `tests/e2e/merchant/` now and `tests/e2e/storefront/` (plus cross-surface flows) later in one config and one browser cache.
  - Avoids polluting `resources/app/tsconfig.json`, `resources/app/vitest.config.ts`, `resources/app/eslint.config.js`, and `resources/app/knip.json` with Playwright files.
- **Alternatives considered:**
  - Inside `resources/app/`: forces duplicating Playwright inside `resources/site/` later or storing storefront tests inside the admin app directory, and slows non-E2E `npm ci` runs.
  - At repository root: adds `node_modules` and `package-lock.json` dependencies at repo root where none currently exist.

### 2. Live Docker WordPress + Vite `webServer` management
- **Decision:** Target `WP_URL` from root `.env` (overridable by process env vars `E2E_WP_URL` / `WP_URL`). Run a fast HTTP reachability check in global setup / `auth.setup.ts` that fails with a clear `bin/dev-up` instruction if WordPress is not reachable. Configure Playwright `webServer` to launch `npm run dev:app` against `http://localhost:${VITE_PORT}` with `reuseExistingServer: !process.env.CI` (skippable via `E2E_SKIP_WEBSERVER=1` for production-bundle runs).
- **Rationale:** Matches real merchant behavior including WordPress cookies, nonces, PHP REST validation, and database queries. Auto-starting Vite removes the most common local friction (`KIRKI_ECOMMERCE_MODE = 'development'` leaves a blank mount div if Vite is down), while refusing to auto-run Docker avoids surprising container mutations.
- **Alternatives considered:**
  - Standalone Vite harness with mocked APIs: duplicates what Vitest + jsdom + MSW in `resources/app/` already covers and misses real PHP/WordPress integration bugs.
  - Auto-running `bin/dev-up` from Playwright: slow, side-effectful, and fragile across Docker setups.

### 3. Single-login `storageState` + browser-extracted REST nonce
- **Decision:** Define a Playwright `setup` project (`tests/e2e/setup/auth.setup.ts`) that logs in at `${WP_URL}/wp-login.php` with `WP_ADMIN_USER` / `WP_ADMIN_PASSWORD`, opens `${WP_URL}/wp-admin/admin.php?page=kirki-ecommerce`, verifies `#kirki-ecommerce-root.kirki-ecommerce-root--ready`, and saves `storageState` to `tests/e2e/.auth/admin.json` (gitignored). The `merchant-dashboard` project declares `dependencies: ['setup']` and `use: { storageState: ... }`.
- **Rationale:** Avoids repeating `wp-login.php` on every spec. For REST API seeding and cleanup (`tests/e2e/helpers/wp-api.ts`), extracting `window.kirki_ecommerce.rest_nonce` and `window.kirki_ecommerce.rest_url_base` from the authenticated page (or passing them into a lightweight `WpApiClient` backed by `page.request`) reuses the exact WordPress cookie jar and REST nonce without custom PHP backdoors.
- **Alternatives considered:**
  - Application Passwords: require extra WordPress setup (and fail on plain HTTP without `WP_ENVIRONMENT_TYPE=local` overrides).
  - Custom test-only PHP auth bypass: introduces security risk and violates minimal-surface discipline.

### 4. Non-destructive data isolation and cleanup
- **Decision:** Every test generates a unique run prefix (for example `E2E-${Date.now()}-${shortId}`) for titles, SKUs, emails, and coupon codes. Each spec tracks created entity IDs (captured from REST responses or UI URLs) and deletes them in `afterEach`/`afterAll` via `DELETE /wp-json/kirki/ecommerce/v1/{products|orders|customers|coupons}/{id}`. Settings specs snapshot `GET /settings/general` before changing a field and restore the snapshot via `PUT /settings` in `finally`/`afterEach`.
- **Rationale:** Safe to run repeatedly against a developer's active Docker store without losing personal test fixtures or requiring a second Docker Compose stack.
- **Alternatives considered:**
  - Dedicated `docker-compose.e2e.yml`: doubles Docker RAM/disk overhead and port management.
  - Wiping the dev database via WP-CLI: unacceptable when running locally against daily dev data.

### 5. Safe Onboarding testing (`is_onboarded` guard + conditional full wizard)
- **Decision:** Inspect `window.kirki_ecommerce.is_onboarded` at runtime:
  - When `is_onboarded === true` and `E2E_RUN_ONBOARDING !== '1'`: verify `#/onboarding` redirects to `#/` (guard check) without modifying store options.
  - When `is_onboarded === false`: execute the full onboarding wizard so a fresh WordPress install becomes onboarded before remaining specs run (or as the dedicated onboarding spec).
  - When `E2E_RUN_ONBOARDING === '1'`: use `tests/e2e/helpers/wp-cli.ts` (`./wpcli option get/update/delete` or `wp eval`) to snapshot `kirki_ecommerce_onboarding_completed_at` and affected store settings options, unset onboarding, run the full wizard, and restore the exact snapshotted options in `finally`.
- **Rationale:** `Onboarding` (`resources/app/features/onboarding/pages/onboarding.tsx`) immediately redirects onboarded stores from `#/onboarding` to `#/`, and completing the wizard writes store settings. Conditional execution protects local developer settings by default while keeping the full wizard verifiable on fresh installs and on demand.

### 6. Standard Chromium desktop (`1440x900`), serial workers (`workers: 1`), and accessible locators
- **Decision:** Target Playwright's bundled Chromium at `1440x900` with `workers: 1` (`fullyParallel: false`). Capture `screenshot: 'only-on-failure'`, `trace: 'on-first-retry'`, and HTML report under `tests/e2e/playwright-report/`. Default to `getByRole`, `getByLabel`, and `getByText`; add `data-testid` or `aria-label` in `resources/app/` strictly when an interactive control has no unambiguous accessible name.
- **Rationale:**
  - Standard Chromium matches real merchant browsers and supports full Playwright auto-waiting, Radix UI portals, `@emotion/react` styles, and Trace Viewer.
  - Serial execution prevents global Settings/Onboarding mutations from racing against Products/Orders/Customers/Coupons and prevents overwhelming local Docker PHP-FPM.
  - Accessible locators keep tests resilient to CSS refactors and catch real accessibility regressions.

### 7. Architecture layout

```text
tests/e2e/
+-- package.json              (@playwright/test, typescript, @types/node)
+-- tsconfig.json
+-- playwright.config.ts      (projects: setup, merchant-dashboard; future: storefront)
+-- .auth/                    (gitignored admin.json storageState)
+-- helpers/
|   +-- env.ts                (root .env parser + typed config)
|   +-- wp-api.ts             (REST CRUD + cleanup tracker + settings snapshot/restore)
|   +-- wp-cli.ts             (./wpcli wrapper for E2E_RUN_ONBOARDING=1 option snapshot/restore)
|   +-- dashboard.ts          (openDashboardRoute, waitForReady, console/pageerror assertions)
|   +-- fixtures.ts           (Playwright test.extend with dashboard, wpApi, uniqueId)
+-- setup/
|   +-- auth.setup.ts         (WP preflight + wp-login.php -> .auth/admin.json)
+-- merchant/
|   +-- smoke.spec.ts         (all top-level routes)
|   +-- onboarding.spec.ts    (guard check + fresh/opt-in full wizard)
|   +-- products.spec.ts      (create, edit, reload, delete)
|   +-- customers.spec.ts     (create, edit, reload, delete)
|   +-- coupons.spec.ts       (create, edit, reload, delete)
|   +-- orders.spec.ts        (seed product/customer, create order, verify detail, cleanup)
|   +-- settings.spec.ts      (snapshot general settings, edit, save, reload, restore)
+-- storefront/               (.gitkeep / reserved for future Shop, Cart, Checkout, Account specs)
```

## Risks / Trade-offs

- **[Risk] Local WordPress store is not yet onboarded when a developer runs `npm run test:e2e:merchant` without running onboarding first** -> Mitigation: `auth.setup.ts` detects `is_onboarded` after login and logs clearly; when `onboarding.spec.ts` runs against an un-onboarded store, it completes onboarding cleanly, or tests check onboarding state explicitly with an actionable message.
- **[Risk] A test crashes mid-flight and leaves an `[E2E-...]` record in the developer's local database** -> Mitigation: Register created entity IDs immediately upon creation in fixture-scoped cleanup (`finally` / `test.extend` teardown), which Playwright runs even when assertions fail or time out.
- **[Risk] WordPress nonces expire during long local debugging sessions with reused `.auth/admin.json`** -> Mitigation: `auth.setup.ts` runs as a project dependency on every `playwright test` invocation, refreshing cookies, and `wp-api.ts` reads the fresh `window.kirki_ecommerce.rest_nonce` directly from the loaded admin page.
- **[Risk] `resources/app/` `data-testid` or `aria-label` additions could affect existing Vitest DOM tests or lint rules** -> Mitigation: Run `npm run typecheck && npm run lint && npm test` in `resources/app/` after any edit to `resources/app/`.
- **[Risk] Serial execution (`workers: 1`) increases total suite runtime as more specs are added later** -> Mitigation: Keep the initial suite lean (~7 spec files) and revisit splitting read-only/isolated specs into parallel workers once storefront specs are added.

## Corrections During Implementation

- **Dashboard readiness check with full-screen fixed layouts:** `OnboardingShell` renders as `position: fixed; inset: 0;`, which leaves `#kirki-ecommerce-root` with `0px` computed height even after `.kirki-ecommerce-root--ready` is applied. Playwright's `toBeVisible()` treats zero-height containers as hidden. `waitForDashboardReady` therefore asserts `#kirki-ecommerce-root.kirki-ecommerce-root--ready` is attached and has computed CSS `visibility: visible`, which works identically for both normal dashboard routes and full-screen onboarding.
- **Vite dev server readiness URL:** `resources/app/` does not serve an `index.html` at `/`, so `playwright.config.ts` probes `${viteUrl}/@vite/client` in `webServer.url` instead of `/`.
- **WordPress core TinyMCE and headed favicon console noise:** WordPress's built-in TinyMCE (`RichTextField` on product screens) triggers Chromium's `Permissions policy violation: unload is not allowed in this document.` console error, and headed Chromium requests `/favicon.ico` (which returns `404` when no WordPress Site Icon is configured). `DashboardHelper` ignores only those two exact WordPress-environment messages and appends the offending resource URL to all recorded console errors.
- **Settings snapshot normalization:** `GET /settings/general` returns `null` for unset affix fields (`order_number.suffix`, etc.) and may return a media object for `store_logo`, whereas `PUT /settings` validates affixes as strings and `store_logo` as an ID or `null`. `WpApiClient.snapshotSettings` accepts an optional serializer (`toPayload`) so restore payloads match the write contract.
- **Pre-existing bug observed (out of scope):** Deleting a product from the `EditProduct` page triggers `useDeleteProductMutation`'s `invalidateQueries({ queryKey: productKeys.details() })` before navigating to `/products`, causing a transient `404` on `GET /products/:id`. `products.spec.ts` verifies list visibility and deletes via REST + reload instead of masking 404 console errors; the pre-existing `EditProduct` refetch issue is flagged separately.
