## 1. Milestone A — V8 JS Coverage Harness & Helper Foundations

- [x] 1.1 Install `monocart-coverage-reports` as a devDependency in `tests/e2e/package.json` and add `tests/e2e/coverage-report/` and `assets/js/site.js.map` to `.gitignore`
- [x] 1.2 Implement V8 JavaScript coverage collection helper (`tests/e2e/helpers/coverage.ts`) wired into `tests/e2e/helpers/fixtures.ts`, `tests/e2e/helpers/storefront-fixtures.ts`, and `tests/e2e/helpers/customer.ts` when `E2E_COVERAGE=1`, plus Playwright global teardown reporter writing `tests/e2e/coverage-report/` mapped to `resources/app/` and `resources/site/ts/`
- [x] 1.3 Update `tests/e2e/scripts/run-storefront.mjs` to pass `--sourcemap` to the `resources/site/` Vite build only when `E2E_COVERAGE=1` and unlink generated `.map` files in a `finally` block (including signal cleanup), and add `npm run test:e2e:coverage` in root `package.json` and `tests/e2e/package.json`
- [x] 1.4 Extend `tests/e2e/helpers/wp-api.ts` with ephemeral WordPress page helpers (`createWpPage` / `deleteWpPage` via `/wp/v2/pages`) and non-destructive CRUD/snapshot helpers needed across Milestones A–C (taxonomies, inventory, shipping zones, tax regions, currencies, customer groups)
- [x] 1.5 Verify Milestone A harness: run `npm run typecheck --prefix tests/e2e`, `npm run test:e2e:coverage` on existing specs to confirm `tests/e2e/coverage-report/` maps both `resources/app/` and `resources/site/ts/` and leaves no `.map` file in `assets/`, and run `npm run typecheck && npm test` in `resources/app/`

## 2. Milestone A — SQA Known-Bug Regression Suite

- [x] 2.1 Add `tests/e2e/merchant/known-bugs.spec.ts` using Playwright `test.fail()` with strict SQA assertions for (a) product delete-redirect transient 404 (`resources/app/features/products/services/product.ts`) and (b) clicking the Coupon Code label focusing the input (`resources/app/features/coupons/components/fields/coupon-code-field.tsx`)
- [x] 2.2 Add `tests/e2e/storefront/known-bugs.spec.ts` using Playwright `test.fail()` with strict SQA assertions for the rapid shipping country-then-state `PUT /cart` race overwriting `availableShippingMethods` (`resources/site/ts/components/checkout.ts`)
- [x] 2.3 Verify known-bug specs: run `npm run typecheck --prefix tests/e2e`, run both `known-bugs.spec.ts` files via Playwright confirming expected-fail execution (no workarounds), and run `npm run typecheck && npm test` in `resources/app/`

## 3. Milestone A — Orders Lifecycle, Variable Products, Taxonomies, Inventory & Bulk Edit

- [x] 3.1 Add `tests/e2e/merchant/orders-lifecycle.spec.ts` covering editing an order, updating order/payment/fulfillment statuses, adding order notes, issuing a refund, verifying persistence across reload, and verifying updated status and refund on the customer's Account Order Details page *(Note: merchant UI refund actions are intentionally absent per `order-actions.ts:57-60`; REST refund crash on Order Details Zod validation is tracked with `test.fail()` in `merchant/known-bugs.spec.ts`)*
- [x] 3.2 Add `tests/e2e/merchant/products-variable.spec.ts` covering creating a variable product with options and variants in the merchant UI, editing variant price/SKU, verifying reload persistence, and cleaning up non-destructively
- [x] 3.3 Add `tests/e2e/merchant/taxonomies.spec.ts` covering create, edit, reload persistence, and non-destructive delete across Categories, Tags, Collections, and Brands
- [x] 3.4 Add `tests/e2e/merchant/inventory-bulk-edit.spec.ts` covering `/inventory` stock adjustments (including verifying zero stock with backorders off blocks Add to Cart on Storefront) and `/variants/bulk` variant edits with reload and REST verification
- [x] 3.5 Verify Milestone A specs: run `npm run typecheck --prefix tests/e2e`, execute all Milestone A Playwright specs against the live Docker stack (documenting any newly discovered real bugs with `test.fail()` and root cause), and run `npm run typecheck && npm test` in `resources/app/`

## 4. Milestone B — Store Configuration & Multi-Currency

- [x] 4.1 Add `tests/e2e/merchant/settings-shipping.spec.ts` covering Shipping Zone and rate (flat/free/local pickup) CRUD in `#/settings/shipping`, verifying live shipping rate availability and totals on Storefront Checkout, and cleaning up zones/rates in teardown
- [x] 4.2 Add `tests/e2e/merchant/settings-tax.spec.ts` covering enabling taxes and configuring regional/state tax rates in `#/settings/tax`, verifying calculated tax totals on Storefront Checkout, and restoring snapshotted tax settings in teardown
- [x] 4.3 Add `tests/e2e/merchant/settings-payments-checkout.spec.ts` covering offline payment method CRUD/toggle in `#/settings/payments` and Checkout rule persistence (including guest checkout toggle verified live on Storefront Checkout) in `#/settings/checkout` with snapshot/restore cleanup
- [x] 4.4 Add `tests/e2e/merchant/settings-multi-currency.spec.ts` covering adding a currency and exchange rate in `#/settings/currency`, mounting `[kirki_ecommerce_currency_switcher]` on an ephemeral WordPress page, verifying storefront currency switching and converted prices, and cleaning up the page and currency settings in teardown *(Note: actual shortcode tag is `[kecom_currency_switcher]`; full end-to-end flow passes and is annotated with `test.fail()` for two confirmed React console errors in `add-currency-dialog.tsx` (`<h6>` inside `<h2>`) and `available-currency-list.tsx` (missing `key` prop))*
- [x] 4.5 Verify Milestone B specs: run `npm run typecheck --prefix tests/e2e`, execute all Milestone B Playwright specs against the live Docker stack, verify all store settings restore cleanly afterward, and run `npm run typecheck && npm test` in `resources/app/`

## 5. Milestone C — Storefront Depth (Filters, Pagination, Mini-Cart & Stock Guards)

- [x] 5.1 Add `tests/e2e/storefront/shop-filters.spec.ts` covering Shop sidebar category, brand, and price range filters plus pagination navigation against seeded products with LIFO cleanup *(Note: default `shop.php` does not include `sidebar.php`; sorting & 12-per-page pagination pass, while `category_ids[]`/`brand_ids[]` filtering is tracked with `test.fail()` for the confirmed bug in `ShopPageFilterRequest.php:54-58` where filter sanitizers are commented out)*
- [x] 5.2 Add `tests/e2e/storefront/mini-cart.spec.ts` mounting `[kirki_ecommerce_mini_cart]` on an ephemeral WordPress page and verifying drawer open/close, badge count sync, quantity update, item removal, and navigation to Checkout with ephemeral page cleanup *(Note: actual shortcode tag is `[kecom_mini_cart]` rendering a live count link rather than a drawer; logged-in customer flow passes, while guest count on regular WP pages is tracked with `test.fail()` for the confirmed bug in `CartService.php:492`)*
- [x] 5.3 Add `tests/e2e/storefront/stock-guards.spec.ts` verifying out-of-stock product UI state, Add-to-Cart prevention, and stock quantity limits on Storefront Single Product and Cart pages
- [x] 5.4 Verify Storefront Depth specs: run `npm run typecheck --prefix tests/e2e`, `npm run typecheck --prefix resources/site && npm test --prefix resources/site`, execute `npm run test:e2e:storefront`, and run `npm run typecheck && npm test` in `resources/app/`

## 6. Milestone C — Remaining Merchant Admin Modules

- [x] 6.1 ~~Add `tests/e2e/merchant/customer-groups.spec.ts`~~ *(Removed per user request: Customer Groups is commented out in `resources/app/features/customers/routes.tsx:20` and `customers.tsx:47-79` with no backend CRUD API; `/customers/groups` also removed from `tests/e2e/merchant/smoke.spec.ts`)*
- [x] 6.2 Add `tests/e2e/merchant/analytics-home.spec.ts` seeding a completed order and verifying Home (`#/`) KPI cards and Analytics (`#/analytics`) report views render live metrics without console or page errors
- [x] 6.3 Add `tests/e2e/merchant/settings-remaining.spec.ts` covering Essentials variation library (Color and List variations), Products settings defaults, Email notification template editing, Advanced settings, and Legal policy persistence, all with strict snapshot/restore and LIFO cleanup
- [x] 6.4 Verify Remaining Merchant specs: run `npm run typecheck --prefix tests/e2e`, execute all Milestone C merchant specs against the live Docker stack, and run `npm run typecheck && npm test` in `resources/app/`

## 7. Milestone C — CI Integration, Documentation & Full-Suite Verification

- [x] 7.1 Update `.github/workflows/tests.yml` `e2e-tests` job to set `E2E_COVERAGE: '1'` during `Run Playwright E2E tests` and add an `if: always()` `actions/upload-artifact@v4` step uploading `tests/e2e/coverage-report/` as `playwright-coverage-report` (7-day retention, `if-no-files-found: ignore`, non-gating)
- [x] 7.2 Update `docs/e2e-testing.md` with the complete E2E Functional Coverage Matrix (covering Phases 1–4), `npm run test:e2e:coverage` usage, the SQA requirement-first & `known-bugs.spec.ts` (`test.fail()`) policy, and the Phase 5+ deferred roadmap (Mobile viewport, Firefox/WebKit, online payment gateways)
- [x] 7.3 Run full verification: `npm run typecheck --prefix tests/e2e`, `npm run test:e2e:coverage` (full suite passing with HTML report and coverage report generated and zero leftover `.map` files in `assets/`), `npm run typecheck --prefix resources/site && npm test --prefix resources/site`, `npm run typecheck && npm test` in `resources/app/`, and validate `.github/workflows/tests.yml` YAML
