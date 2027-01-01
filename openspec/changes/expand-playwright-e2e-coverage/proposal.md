## Why

Kirki eCommerce currently has 13 Playwright E2E specs covering store onboarding, top-level route smoke checks, basic CRUD on 5 merchant entities, and core storefront buying flows. Large parts of the application—including order status transitions and refunds, variable product authoring, taxonomies, inventory, bulk edit, 10 store settings tabs, shortcodes (Mini-Cart and Currency Switcher), shop filters, and out-of-stock guards—have no functional E2E verification, and Playwright does not collect JavaScript code coverage or track confirmed pre-existing bugs as strict SQA regression tests.

## What Changes

- **SQA requirement-first testing standard & known-bug regression suite:**
  - Establish an explicit SQA testing policy across all E2E specs: tests assert expected product behavior and never add workarounds to mask application bugs.
  - Add a dedicated `tests/e2e/known-bugs.spec.ts` spec covering the 3 confirmed pre-existing bugs discovered in Phases 1–2 (`product.ts` delete-redirect 404, `coupon-code-field.tsx` missing input `id`, and `checkout.ts` shipping country/state `PUT /cart` race), annotated with Playwright `test.fail()` so each test runs strictly, proves the bug reproduces, keeps unrelated PRs green, and flags an unexpected pass once fixed.
- **Playwright V8 JavaScript code coverage reporting:**
  - Add V8 JavaScript coverage collection (`page.coverage.startJSCoverage()` / `stopJSCoverage()`) integrated with `monocart-coverage-reports` to map browser execution back to original TypeScript/TSX sources in `resources/app/` (via Vite dev inline sourcemaps) and `resources/site/ts/` (via E2E-only sourcemaps when `E2E_COVERAGE=1`).
  - Expose `npm run test:e2e:coverage` (opt-in locally via `E2E_COVERAGE=1`) and enable `E2E_COVERAGE=1` in GitHub Actions CI to upload an informational `playwright-coverage-report` HTML artifact with 7-day retention (no hard fail threshold).
- **Expanded E2E functional coverage organized into 3 ordered milestones (Desktop Chromium `1440x900`, serial `workers: 1`, hybrid verification):**
  - **Milestone A — Coverage harness, known bugs, Orders lifecycle, and Catalog/Stock:**
    - V8 JS coverage harness and `known-bugs.spec.ts`.
    - Orders lifecycle: edit order, status/payment/fulfillment updates, order notes, refunds, and live reflection on Customer Account.
    - Catalog & Stock: variable product UI authoring, Taxonomies CRUD (Categories, Tags, Collections, Brands), Inventory stock adjustments (including live zero-stock Add-to-Cart block on Storefront), and Bulk Edit (`/variants/bulk`).
  - **Milestone B — Store Configuration & Multi-Currency:**
    - Shipping Zones & Rates CRUD with live Checkout rate verification.
    - Tax Settings (enable, regional/state/EU rates) with live Checkout tax calculation verification.
    - Payments & Checkout Settings (offline payment CRUD/toggle, guest checkout rule verified on Storefront) with snapshot/restore cleanup.
    - Multi-Currency settings CRUD and exchange rates verified on Storefront via an ephemeral `[kirki_ecommerce_currency_switcher]` page.
  - **Milestone C — Storefront Depth & Remaining Admin Modules:**
    - Storefront Shop sidebar filters (category, brand, price) & pagination, ephemeral `[kirki_ecommerce_mini_cart]` drawer interactions, and out-of-stock guards.
    - Customer Groups CRUD and customer assignment, Home dashboard KPIs & Analytics reports reflecting seeded orders, Essentials variation library (Color and List), Products settings defaults, Email notification templates, Advanced page mapping, and Legal policy persistence.
- **Deferred roadmap (Phase 5+, explicitly out of scope for this change):**
  - Mobile Chromium viewport (`390x844`), cross-browser matrix (Firefox, WebKit), online third-party payment gateway sandboxes, and application bug fixes (handled in separate changes).

## Capabilities

### New Capabilities
- `playwright-e2e-coverage`: V8 JavaScript code coverage collection and HTML reporting in Playwright (`E2E_COVERAGE=1` / `npm run test:e2e:coverage`), E2E-only storefront sourcemaps, SQA requirement-first testing policy, and dedicated `known-bugs.spec.ts` tracking with Playwright `test.fail()`.

### Modified Capabilities
- `merchant-dashboard-e2e`: Add functional E2E requirements for Orders lifecycle and refunds, variable product UI, Taxonomies (Categories, Tags, Collections, Brands), Inventory, Bulk Edit, Customer Groups, Home/Analytics KPIs, and all remaining Settings tabs (Shipping, Tax, Payments, Checkout, Multi-Currency, Essentials, Products, Email, Advanced, Legal) under the hybrid verification model.
- `storefront-e2e`: Add functional E2E requirements for Shop filters and pagination, `[kirki_ecommerce_mini_cart]` drawer, `[kirki_ecommerce_currency_switcher]` shortcode, out-of-stock purchase guards, live checkout verification of shipping/tax/guest-checkout configuration, and live Customer Account reflection of merchant order status and refunds.
- `playwright-e2e-ci`: Enable `E2E_COVERAGE=1` during CI `e2e-tests` execution and upload the informational `playwright-coverage-report` artifact (7-day retention, non-gating) while running all expanded specs serially on every PR and push.

## Impact

- **Test harness (`tests/e2e/`):** New devDependency `monocart-coverage-reports`, coverage fixture and global teardown reporter, extended `WpApiClient` helpers (for taxonomies, shipping zones, tax regions, currencies, customer groups, inventory, and ephemeral WP pages), `known-bugs.spec.ts`, and ~15–18 new merchant and storefront specs.
- **Storefront build wrapper (`tests/e2e/scripts/run-storefront.mjs`):** Passes `--sourcemap` to Vite build only when `E2E_COVERAGE=1` and removes generated `.map` files after the run so production builds and `bin/make-package.sh` stay untouched.
- **Application code (`resources/app/`, `resources/views/site/`):** Test-only change; only minimal non-invasive `aria-label` or `data-testid` attributes may be added where a control has no unique accessible name. No business-logic edits or bug fixes are included in this change.
- **CI workflow (`.github/workflows/tests.yml`):** Adds `E2E_COVERAGE: '1'` and an `actions/upload-artifact@v4` step for `playwright-coverage-report` inside `e2e-tests`. Expected CI Playwright runtime grows from ~1.2 minutes to ~4–5 minutes (~7–8 minutes total job time, well within the 25-minute timeout).
- **Documentation (`docs/e2e-testing.md`):** Adds the E2E Functional Coverage Matrix, V8 coverage usage instructions, SQA known-bug policy, and Phase 5+ roadmap.
