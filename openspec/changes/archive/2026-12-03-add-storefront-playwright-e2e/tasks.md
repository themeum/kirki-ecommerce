## 1. Storefront Project & Asset Build Orchestration

- [x] 1.1 Update `tests/e2e/helpers/env.ts` to read `E2E_SKIP_SITE_BUILD` (`skipSiteBuild`) alongside existing env settings
- [x] 1.2 Add `storefront` Playwright project in `tests/e2e/playwright.config.ts` (`testMatch: /storefront\/.*\.spec\.ts/`, `dependencies: ['setup']`, desktop Chromium `1440x900`, clean unauthenticated `storageState`) — also updated `setup/auth.setup.ts` to skip `waitForDashboardReady` when `E2E_SKIP_WEBSERVER=1`
- [x] 1.3 Add `tests/e2e/scripts/run-storefront.mjs` that verifies `resources/site/node_modules` (failing fast with `npm ci --prefix resources/site`), builds `resources/site/` unless `E2E_SKIP_SITE_BUILD=1`, sets `E2E_SKIP_WEBSERVER=1` when invoked for storefront-only runs, and forwards args to Playwright
- [x] 1.4 Add `test:storefront` and `test:storefront:headed` scripts in `tests/e2e/package.json` and root shortcuts (`test:e2e:storefront`, `test:e2e:storefront:headed`) in `package.json`, and ensure full `test:e2e` builds storefront assets before launching Playwright
- [x] 1.5 Verify by running `npm run typecheck --prefix tests/e2e`, `npm run typecheck --prefix resources/site`, `npm test --prefix resources/site`, and `npm run typecheck && npm test` from `resources/app/`

## 2. Out-of-Band Admin API, Storefront Helpers & Customer Provisioning

- [x] 2.1 Extend `tests/e2e/helpers/wp-api.ts` to support initialization from a standalone admin `BrowserContext` (reading `window.kirki_ecommerce` from a front-end page without requiring `dev:app`), and add LIFO-cleaned helpers for `createCoupon`, `createOfflinePayment`, `deleteOfflinePayment`, `getPages` (`getStorefrontPages` via `GET /settings/advance`), `listOrders`, `getOrder`, `createWpUser` (`/wp/v2/users`), and `deleteWpUser` (`?force=true&reassign=1`)
- [x] 2.2 Create `tests/e2e/helpers/storefront.ts` implementing `StorefrontHelper` with dynamic URL discovery via `GET /settings/advance`, navigation helpers (`gotoShop`, `gotoProduct`, `gotoCart`, `gotoCheckout`, `gotoAccount`, `gotoOrderTracking`), Alpine.js readiness waits, and `console.error` / `pageerror` assertions (ignoring `/favicon.ico` 404s)
- [x] 2.3 Create `tests/e2e/helpers/customer.ts` implementing ephemeral non-admin `subscriber` user provisioning (WP REST `/wp/v2/users` + Kirki eCommerce `POST /customers` auto-link + isolated `BrowserContext` login via `wp-login.php` + guaranteed teardown deletion of customer and WP user)
- [x] 2.4 Create `tests/e2e/helpers/storefront-fixtures.ts` exposing `adminApi`, `storefront`, `customerSession`, and `uniqueId` fixtures for storefront specs
- [x] 2.5 Verify by running `npm run typecheck --prefix tests/e2e` and `npm run typecheck && npm test` from `resources/app/`

## 3. Storefront Smoke, Shop & Cart Specs

- [x] 3.1 Replace `tests/e2e/storefront/.gitkeep` and implement `tests/e2e/storefront/smoke.spec.ts` covering built-in storefront pages (Shop, empty Cart, Checkout with guest checkout snapshot, Account guest redirect guard) with zero runtime errors
- [x] 3.2 Implement `tests/e2e/storefront/shop.spec.ts` covering seeded simple and variable products, Shop search/filter/sort, Single Product detail, variant option selection, Add to Cart, and mini-cart verification
- [x] 3.3 Implement `tests/e2e/storefront/cart.spec.ts` covering Add to Cart, quantity increment/decrement and persistence across reload, seeded coupon apply/remove (on Checkout, where Kirki eCommerce renders the coupon form), and removing the last item to the empty cart state
- [x] 3.4 Verify by running `npm run test:e2e:storefront -- storefront/smoke.spec.ts storefront/shop.spec.ts storefront/cart.spec.ts`, `npm run typecheck --prefix tests/e2e`, and `npm run typecheck && npm test` from `resources/app/`

## 4. Guest Checkout & Customer Account Specs

- [x] 4.1 Implement `tests/e2e/storefront/checkout-guest.spec.ts` covering seeded product + seeded offline payment method + `checkout` settings snapshot/restore, valid country/state shipping address and shipping method selection, Place Order, Order Success, Order Tracking (`/kirki-ecommerce-order/{uuid}`), `adminApi` order verification, and complete LIFO cleanup
- [x] 4.2 Implement `tests/e2e/storefront/account.spec.ts` covering ephemeral `customerSession` login, logged-in checkout + Account Dashboard/Orders/Order Details verification, Addresses CRUD with reload persistence, Wishlist add/reload/remove, Profile update with reload persistence, and Password change while preserving the active session
- [x] 4.3 Add minimal `aria-label` or `data-testid` attributes in `resources/views/site/` only if any storefront control lacks a unique accessible locator (none needed — all storefront controls had unique accessible locators)
- [x] 4.4 Verify by running `npm run test:e2e:storefront -- storefront/checkout-guest.spec.ts storefront/account.spec.ts`, `npm run typecheck --prefix tests/e2e`, `npm test --prefix resources/site`, and `npm run typecheck && npm test` from `resources/app/`

## 5. Documentation & End-to-End Verification

- [x] 5.1 Update `docs/e2e-testing.md` with storefront E2E setup, `test:e2e:storefront` / `test:e2e:storefront:headed` commands, `E2E_SKIP_SITE_BUILD=1` behavior, session isolation (`adminApi` vs guest vs `customerSession`), and spec coverage table
- [x] 5.2 Run full storefront suite (`npm run test:e2e:storefront` and `npm run test:e2e:storefront:headed`) plus existing merchant suite (`npm run test:e2e:merchant`) to confirm zero regressions across both suites
- [x] 5.3 Verify final health with `npm run typecheck --prefix tests/e2e`, `npm run typecheck --prefix resources/site`, `npm test --prefix resources/site`, and `npm run typecheck && npm test` from `resources/app/`
