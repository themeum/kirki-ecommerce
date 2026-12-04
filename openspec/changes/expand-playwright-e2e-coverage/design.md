## Context

See `proposal.md` for motivation and scope. Kirki eCommerce already runs 13 Playwright specs in `tests/e2e/` serially (`workers: 1`) on Desktop Chromium (`1440x900`) across 4 projects (`setup -> merchant-onboarding -> merchant-dashboard / storefront`), backed by `WpApiClient` LIFO cleanup, `snapshotSettings()`, and GitHub Actions CI (`e2e-tests` in `.github/workflows/tests.yml`).

This change expands E2E coverage across 6 functional domains in 3 ordered milestones, introduces V8 JavaScript code coverage reporting mapped to `resources/app/` and `resources/site/ts/`, enforces a requirement-first SQA testing discipline, and adds strict `test.fail()` tracking for confirmed unfixed defects.

## Goals / Non-Goals

**Goals:**
- Collect Chromium V8 JavaScript coverage when `E2E_COVERAGE=1` is set and produce an HTML report mapped to original TypeScript/TSX sources in `resources/app/` and `resources/site/ts/` without leaking sourcemaps into production builds.
- Enforce a requirement-first SQA testing standard across all new and known-bug specs, isolating confirmed unfixed defects with Playwright `test.fail()` rather than masking bugs with workarounds.
- Cover all 6 functional domains (Orders lifecycle & refunds, Catalog/Stock/Taxonomies/Bulk Edit, Core Commerce & remaining Settings, Multi-Currency & shortcodes, Storefront depth, and Customer Groups/Home/Analytics) across 3 incremental milestones while keeping serial execution (`workers: 1`) and non-destructive teardown intact.
- Upload an informational `playwright-coverage-report` artifact in CI without adding a brittle percentage fail gate.

**Non-Goals:**
- Fixing application bugs inside this change (app bugs discovered during testing are reported separately and tracked via `test.fail()`).
- Mobile viewports (`390x844`), Firefox/WebKit cross-browser runs, or third-party online payment gateways requiring external sandbox credentials (deferred to Phase 5+).
- PHP Xdebug/PCOV coverage collection inside Docker during Playwright runs (PHPUnit handles backend coverage separately).
- Parallel Playwright workers or multi-stack CI sharding (serial execution preserves shared WordPress option integrity).

## Decisions

### 1. V8 JavaScript coverage architecture (`monocart-coverage-reports` + E2E-only sourcemaps)

```text
Chromium V8 JS Coverage (page.coverage.startJSCoverage / stopJSCoverage)
  |
  +--> resources/app/ (served by Vite dev server -> inline sourcemaps built in)
  +--> resources/site/ (assets/js/site.js -> built with --sourcemap ONLY when E2E_COVERAGE=1)
  |
  v
monocart-coverage-reports (globalTeardown / fixture collector)
  |
  +--> Filters to project sources (resources/app/**, resources/site/ts/**; excludes node_modules & WP core)
  +--> Writes gitignored HTML + console summary to tests/e2e/coverage-report/
  +--> run-storefront.mjs removes assets/js/site.js.map in finally block
```

- **Why `monocart-coverage-reports` over raw `v8-to-istanbul`:** `monocart-coverage-reports` natively consumes Playwright's raw V8 coverage entries, automatically fetches/parses both Vite dev inline sourcemaps and external `.js.map` files, deduplicates multi-page chunks across fixtures (including isolated `customerSession` pages), and produces a self-contained HTML report with zero changes to `resources/app/` or `resources/site/` production source.
- **Why opt-in locally (`E2E_COVERAGE=1` / `npm run test:e2e:coverage`) and enabled in CI:** V8 coverage adds noticeable browser IPC and teardown overhead. Opt-in keeps day-to-day local iteration fast while every CI run produces a browsable coverage trend artifact (`playwright-coverage-report`, 7-day retention, non-gating).
- **Why E2E-only sourcemaps for `resources/site/`:** `resources/site/vite.config.ts` intentionally omits sourcemaps in normal production builds. Passing `--sourcemap` from `tests/e2e/scripts/run-storefront.mjs` only when `E2E_COVERAGE=1` and unlinking `assets/js/site.js.map` in a `finally` block ensures accurate TypeScript line mapping during coverage runs while keeping `assets/` and `bin/make-package.sh` archives clean.

### 2. SQA requirement-first testing policy and `known-bugs.spec.ts`

- **Policy:** Every E2E test is authored from an SQA perspective against expected user behavior and product requirements, never tailored to accommodate broken app behavior. If an assertion fails because Kirki eCommerce behaves incorrectly, the author must NOT loosen assertions or add timing/navigation workarounds that hide the defect.
- **Confirmed defect handling:** Confirmed unfixed defects live in `tests/e2e/known-bugs.spec.ts` (split into merchant and storefront describe blocks or dedicated project/path matching so `merchant-dashboard` / `storefront` fixtures apply cleanly) and are marked with `test.fail(true, '<concise bug reference>')`.
  - **Initial 3 known bugs tracked in Milestone A:**
    1. Deleting a product from the Edit Product page triggers a transient `404` on `GET /products/:id` before navigation completes (`resources/app/features/products/services/product.ts`).
    2. Clicking the Coupon Code `<FieldLabel htmlFor="coupon-code">` does not focus the input because `<Input>` lacks `id="coupon-code"` (`resources/app/features/coupons/components/fields/coupon-code-field.tsx`).
    3. Rapidly selecting shipping country then shipping state on Checkout can race two `PUT /cart` requests and overwrite `availableShippingMethods` with stale empty-state methods (`resources/site/ts/components/checkout.ts`).
  - **Alternative considered:** Leaving known-bug specs un-annotated (fails CI immediately on every PR) or skipping them with `test.skip()` (never executes, silently rots). `test.fail()` is strictly better: Playwright runs the full test, verifies the bug still reproduces, keeps unrelated PRs green, and fails with an unexpected-pass alert the moment a fix lands.
  - **Project placement:** Place merchant known-bug tests in `tests/e2e/merchant/known-bugs.spec.ts` and storefront known-bug tests in `tests/e2e/storefront/known-bugs.spec.ts` so each inherits its exact authentication state (`admin.json` vs clean guest context) without adding extra Playwright projects.

### 3. Hybrid cross-surface verification model

- **Revenue-critical flows verify end-to-end across Merchant and Storefront:**
  - Merchant order edits, status changes, and refunds -> verified on the customer's Account Order Details view.
  - Merchant Inventory stock set to `0` (backorders off) -> verified on Storefront Single Product page (out-of-stock UI, blocked Add to Cart).
  - Merchant Shipping Zone & Rate CRUD -> verified live on Storefront Checkout shipping method selector and order total.
  - Merchant Tax enable & regional rate -> verified live on Storefront Checkout tax line item and total.
  - Merchant Checkout guest-checkout toggle -> verified live on Storefront Checkout guest access guard.
  - Merchant Multi-Currency & exchange rate -> verified live on Storefront via `[kirki_ecommerce_currency_switcher]`.
- **Admin-only modules verify UI persistence across reload + REST state:**
  - Taxonomies (Categories, Tags, Collections, Brands), Bulk Edit, Customer Groups, Home/Analytics KPIs, Essentials variation library (Color and List), Products settings, Email notification templates, Advanced settings, and Legal policies.
- **Why hybrid over full cross-surface for everything:** Full cross-surface verification on pure admin modules (such as Email templates or Legal pages) adds high setup complexity and flakiness for minimal incremental signal, while revenue-critical settings genuinely require proving the Merchant-to-Storefront contract works end to end.

### 4. Ephemeral WordPress pages for shortcode E2E tests

- Kirki eCommerce registers `[kirki_ecommerce_mini_cart]` and `[kirki_ecommerce_currency_switcher]`, which are not automatically placed on default WordPress pages.
- `WpApiClient` already exposes `requestWpV2()` with authenticated admin cookies and `X-WP-Nonce`. Adding `createWpPage({ title, content, status: 'publish' })` and LIFO `deleteWpPage(id)` (`DELETE /wp/v2/pages/:id?force=true`) lets shortcode tests mount either shortcode on a real published WordPress page, verify live theme + Alpine.js rendering, and delete the page cleanly in teardown with zero permanent database pollution.

### 5. Three-milestone breakdown in a single OpenSpec change

All 6 domains live under one OpenSpec change (`expand-playwright-e2e-coverage`) organized into 3 ordered milestones in `tasks.md`:
- **Milestone A:** V8 JS coverage harness + `known-bugs.spec.ts` (merchant + storefront) + Orders lifecycle & refunds + Variable product UI + Taxonomies + Inventory + Bulk Edit.
- **Milestone B:** Shipping zones/rates, Tax rules, Payments & Checkout settings, and Multi-Currency + Currency Switcher shortcode.
- **Milestone C:** Storefront Shop filters & pagination, Mini-Cart shortcode drawer, Out-of-stock guards, Customer Groups, Home & Analytics KPIs, Essentials/Products/Email/Advanced/Legal settings, CI workflow coverage upload, and `docs/e2e-testing.md` coverage matrix + Phase 5+ roadmap.

Each milestone ends with full verification (`npm run typecheck --prefix tests/e2e`, targeted Playwright runs, and `npm run typecheck && npm test` in `resources/app/` and `resources/site/` whenever touched).

### 6. Non-destructive settings and data hygiene

- Every spec that modifies store settings MUST call `wpApi.snapshotSettings(key)` (or the equivalent endpoint snapshot/restore helper) before mutating any field, so teardown restores original values even when a test fails mid-way.
- Every created entity (products, orders, customers, groups, taxonomies, shipping zones, tax regions, currencies, offline payment methods, ephemeral WP pages, and WP users) MUST include `uniqueId` and register a LIFO cleanup callback immediately on creation.
- Serial execution (`workers: 1`) remains unchanged in `tests/e2e/playwright.config.ts` and `.github/workflows/tests.yml`.

## Risks / Trade-offs

- **[V8 coverage overhead slows CI beyond budget]** -> Expected Playwright runtime with ~28–31 specs plus V8 coverage is ~5–7 minutes (~8–10 minutes total CI job), still well under the 25-minute `timeout-minutes` ceiling. If overhead exceeds expectations, coverage can be scoped strictly to `resources/app/` and `resources/site/ts/` URLs via entry filtering before processing.
- **[Settings tests mutating global store options could leak state on abrupt crash]** -> Every mutating spec snapshots settings via `wpApi.snapshotSettings()` before editing and restores in `finally` teardown. CI always starts from a fresh MariaDB volume.
- **[Tax / Multi-Currency / Shipping UI complexity may reveal real application bugs during SQA testing]** -> Per the agreed SQA standard, real bugs are documented with root cause, isolated with `test.fail(true, '<reason>')` (never worked around), and listed separately in the archive summary for follow-up bug-fix changes.
- **[Ephemeral WP page creation via `/wp/v2/pages` depends on permalink/REST availability]** -> WordPress REST API is already verified by `createWpUser()` in `tests/e2e/helpers/wp-api.ts`; `createWpPage` uses the same `requestWpV2` transport and `force=true` hard-delete cleanup.
- **[`assets/js/site.js.map` left behind on Ctrl+C during local `test:e2e:coverage`]** -> `run-storefront.mjs` unlinks `assets/js/site.js.map` in a `finally` block (and handles `SIGINT`/`SIGTERM`), and `.gitignore` / `bin/make-package.sh` ensure `.map` files are never tracked or released.

## Corrections during implementation

Four design premises differed from the live Kirki eCommerce codebase and were reconciled without weakening assertions or masking defects:

1. **Shortcode names and Mini-Cart UI:** The registered shortcodes are `[kecom_mini_cart]` and `[kecom_currency_switcher]` (not `[kirki_ecommerce_*]`). `[kecom_mini_cart]` renders a live count badge link (`<a class="kecom-mini-cart">`) rather than a slide-out drawer (`app/Shortcodes/*.php`, `app/Services/MiniCartService.php`).
2. **Merchant refund UI:** Refund buttons are intentionally omitted in `resources/app/features/orders/lib/order-actions.ts:57-60`. Issuing a refund via `POST /orders/:id/refunds` succeeds on the backend, then crashes Merchant Order Details (`#/orders/:id`) with Zod `"API response validation failed"`; this confirmed defect is tracked with `test.fail()` in `tests/e2e/merchant/known-bugs.spec.ts`.
3. **Customer Groups not yet shipped (removed from suite):** The `/customers/groups` route and UI card are commented out (`resources/app/features/customers/routes.tsx:20`, `resources/app/features/customers/pages/customers.tsx:47-79`), and no PHP backend CRUD endpoints exist yet. Customer Groups E2E coverage was removed from `tests/e2e/merchant/` (including `'/customers/groups'` from `smoke.spec.ts`).
4. **Default Shop sidebar omitted:** `resources/views/site/shop.php` does not include `site.shop.parts.sidebar`. `tests/e2e/storefront/shop-filters.spec.ts` verifies sorting, 12-per-page pagination, and `category_ids[]` / `brand_ids[]` URL filtering, uncovering the confirmed filter-stripping defect in `app/Http/Requests/Site/ShopPageFilterRequest.php:54-58`.

**Additional real defects discovered during SQA implementation (all tracked via `test.fail()`):**
- **Refund breaks Order Details:** `POST /orders/:id/refunds` causes `GET /orders/:id` to fail Zod validation on `#/orders/:id` (`tests/e2e/merchant/known-bugs.spec.ts`).
- **Multi-Currency React console errors:** `add-currency-dialog.tsx` nests `<h6>` inside `<DialogTitle>` (`<h2>`), and `available-currency-list.tsx` omits unique `key` props (`tests/e2e/merchant/settings-multi-currency.spec.ts`).
- **Shop category/brand/price filters silently dropped:** `app/Http/Requests/Site/ShopPageFilterRequest.php:54-58` comments out filter sanitizers (`tests/e2e/storefront/shop-filters.spec.ts`).
- **Guest `[kecom_mini_cart]` badge stuck at `0` on regular WP pages:** `app/Services/CartService.php:492` reads `request()->cookie(...)` instead of `Superglobals::cookie(...)` (`tests/e2e/storefront/mini-cart.spec.ts`).
