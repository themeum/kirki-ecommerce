## Why

Kirki eCommerce already has automated Playwright end-to-end coverage for the merchant dashboard (`tests/e2e/merchant/`), but the shopper-facing storefront (`resources/views/site/` and `resources/site/`) currently has only Vitest component unit tests and no real-browser verification against live WordPress pages, PHP REST endpoints, and MariaDB. Adding storefront Playwright E2E coverage closes the full buyer-to-merchant loop so regressions in shopping, cart, coupons, checkout, order tracking, and customer account self-service are caught before release.

## What Changes

- Add a `storefront` Playwright project in `tests/e2e/playwright.config.ts` running serially on desktop Chromium (`1440x900`) alongside `merchant-dashboard`, backed by root and package scripts (`test:e2e:storefront`, `test:e2e:storefront:headed`).
- Add a storefront asset build step before storefront test runs so compiled `assets/js/site.js` and `assets/css/site.css` from `resources/site/` are always fresh (with `E2E_SKIP_SITE_BUILD=1` to skip), while skipping the merchant Vite dev server (`dev:app`) during storefront-only runs.
- Add storefront E2E helpers and fixtures under `tests/e2e/helpers/` for:
  - Out-of-band admin REST seeding and LIFO cleanup (`adminApi`) using `.auth/admin.json` so shopper browser contexts stay strictly isolated from WordPress admin cookies.
  - Dynamic storefront URL discovery (`GET /pages`) so tests do not hardcode Shop, Cart, Checkout, or Account slugs.
  - Storefront page readiness (Alpine.js initialized) and zero `console.error` / `pageerror` enforcement.
  - Ephemeral non-admin WordPress `subscriber` customer provisioning via `/wp/v2/users` + Kirki eCommerce `POST /customers` with guaranteed teardown deletion.
- Add end-to-end storefront specs under `tests/e2e/storefront/`:
  - `smoke.spec.ts`: Built-in storefront pages (Shop, empty Cart, Checkout, Account guest redirect guard) render cleanly with zero runtime errors.
  - `shop.spec.ts`: Shop search/filter/sort, single product detail, variable product variant selection, add to cart, and mini-cart verification.
  - `cart.spec.ts`: Add to cart, quantity increment/decrement and reload persistence, coupon apply/remove, and item removal to empty cart state.
  - `checkout-guest.spec.ts`: Guest checkout using seeded product, shipping method, and seeded offline payment method, verifying Order Success, Order Tracking (`/kirki-ecommerce-order/{uuid}`), and persisted order data via `adminApi`.
  - `account.spec.ts`: Logged-in customer checkout/order history and order detail view, Addresses CRUD, Wishlist add/remove, Profile update, and Password change.
- Update `docs/e2e-testing.md` with storefront setup, run commands, asset build behavior, and customer fixture conventions.
- Exclude the Currency Switcher shortcode (`[kirki_ecommerce_currency_switcher]`), mobile viewports, and GitHub Actions CI workflow from this change.

## Capabilities

### New Capabilities
- `storefront-e2e`: End-to-end Playwright test harness, storefront helpers, ephemeral customer provisioning, and browser specs covering Shop, Single Product, Cart, Coupons, Guest Checkout, Order Tracking, and Customer Account self-service against live WordPress and MariaDB.

### Modified Capabilities
<!-- None: existing merchant-dashboard-e2e requirements remain unchanged. -->

## Impact

- **Test infrastructure:** `tests/e2e/playwright.config.ts`, `tests/e2e/package.json`, `tests/e2e/helpers/`, `tests/e2e/storefront/`, and root `package.json` scripts.
- **Storefront build artifacts:** `npm run test:e2e:storefront` triggers `npm run build --prefix resources/site` to produce gitignored `assets/js/site.js` and `assets/css/site.css` unless `E2E_SKIP_SITE_BUILD=1` is set.
- **Runtime / PHP / Frontend source:** No production PHP or storefront feature changes planned unless an unselectable control requires a minimal accessible attribute (`aria-label` or `data-testid`).
- **Release packaging:** Unaffected (`tests/e2e/` remains excluded from `bin/make-package.sh`).
- **Documentation:** `docs/e2e-testing.md` updated to document storefront E2E commands and conventions.
