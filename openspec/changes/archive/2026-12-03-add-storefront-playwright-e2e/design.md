## Context

See `proposal.md` — Why for motivation.

Phase 1 (`merchant-dashboard-e2e`) established the standalone Playwright harness under `tests/e2e/` (`playwright.config.ts`, `setup/auth.setup.ts`, `helpers/env.ts`, `helpers/dashboard.ts`, `helpers/wp-api.ts`, `helpers/fixtures.ts`) and reserved `tests/e2e/storefront/`.

The Kirki eCommerce storefront differs from the merchant dashboard in three architectural ways:
1. **Compiled assets instead of Vite HMR:** `app/Hooks/Actions/EnqueueSiteScripts.php` always enqueues compiled `assets/js/site.js` and `assets/css/site.css` built by `resources/site/` (`vite build` / `vite build --watch`). It never connects to `npm run dev:app`.
2. **Public and customer browser sessions:** Storefront routes in `routes/site.php` serve anonymous guests (Shop, Single Product, Cart, Guest Checkout, Order Tracking) and logged-in customers (Account Dashboard, Orders, Order Details, Addresses, Wishlist, Account Manage, gated by `SiteAuthMiddleware`).
3. **Dynamic page URLs and checkout prerequisites:** Shop, Cart, Checkout, and Account URLs come from plugin settings (`advance.pages.*`), discoverable via `GET /pages`. Checkout requires at least one enabled payment method and a shipping method matching the destination country/state, plus `guest_checkout` enabled for guest orders.

## Goals / Non-Goals

**Goals:**
- Run storefront E2E specs in a dedicated `storefront` Playwright project on desktop Chromium (`1440x900`), serially (`workers: 1`), against live WordPress and MariaDB.
- Build `resources/site/` automatically before storefront runs (with `E2E_SKIP_SITE_BUILD=1` to skip) and skip starting `npm run dev:app` when running storefront-only commands.
- Keep guest, customer, and admin browser sessions strictly isolated while seeding and cleaning up all test records non-destructively via out-of-band admin REST calls.
- Provision ephemeral non-admin WordPress `subscriber` users linked to Kirki eCommerce `Customer` records for Account and logged-in Checkout specs, deleting both records in teardown.
- Cover built-in storefront routes end to end: Smoke, Shop/Variants/Mini-cart, Cart/Coupons, Guest Checkout/Order Tracking with admin REST verification, and Customer Account self-service.

**Non-Goals:**
- Currency Switcher shortcode (`[kirki_ecommerce_currency_switcher]`) testing.
- Mobile/tablet viewport projects or visual screenshot diffs.
- GitHub Actions CI E2E workflow setup (tracked as a separate follow-up change).
- Online payment gateways requiring third-party credentials (Stripe, PayPal, bKash, etc.).
- Cross-surface merchant React UI checks inside storefront specs (order verification uses `adminApi` instead of opening `#/orders/:id`).

## Decisions

### 1. Playwright project and storefront asset build orchestration
- Add a `storefront` project in `tests/e2e/playwright.config.ts` (`testMatch: /storefront\/.*\.spec\.ts/`, `dependencies: ['setup']`, desktop Chromium `1440x900`, explicit empty `storageState` so specs start unauthenticated).
- Keep `setup` and `merchant-dashboard` unchanged so `npm run test:e2e:merchant` behaves identically.
- Add `tests/e2e/scripts/run-storefront.mjs` (invoked by `test:storefront` and `test:storefront:headed` in `tests/e2e/package.json`, exposed in root `package.json` as `test:e2e:storefront` and `test:e2e:storefront:headed`):
  - Unless `E2E_SKIP_SITE_BUILD=1`, verifies `resources/site/node_modules` exists (failing fast with `npm ci --prefix resources/site` guidance if missing) and runs `npm run build --prefix resources/site`.
  - Sets `E2E_SKIP_WEBSERVER=1` in the spawned Playwright process so storefront-only runs do not start `npm run dev:app`.
  - Passes through any extra CLI arguments (such as `--headed` or a specific spec path) to `playwright test --project=setup --project=storefront`.
- For full-suite `npm run test:e2e` (which runs both `merchant-dashboard` and `storefront`), also ensure storefront assets are built before Playwright starts while keeping `webServer` enabled for `merchant-dashboard`.
- **Rationale:** Decoupling `dev:app` makes storefront-only runs faster and prevents stale `assets/js/site.js` bugs on fresh checkouts.

### 2. Out-of-band `adminApi` context for session isolation
- `WpApiClient` currently extracts `rest_url_base` and `rest_nonce` from the test's own `page` (which assumes `page` has admin cookies and navigates to `wp-admin/admin.php?page=kirki-ecommerce`).
- For storefront specs, introduce an `adminApi` fixture backed by a dedicated Playwright `BrowserContext` created with `storageState: e2eEnv.adminAuthFile`.
- `adminApi` reads `window.kirki_ecommerce.rest_url_base` and `window.kirki_ecommerce.rest_nonce` by opening a front-end page (such as `/`) in the background admin context. Because `EnqueueSiteScripts` runs on every WordPress front-end page and embeds `Assets::get_kirki_ecommerce_configs()`, this yields a valid admin `wp_rest` nonce without ever touching `wp-admin` or requiring `npm run dev:app`.
- All `adminApi` mutations register LIFO cleanup callbacks and run in fixture teardown before closing the background admin context.
- **Alternative considered:** Reusing `wpApi` on the test `page`. Rejected because admin cookies would contaminate guest cart/checkout sessions and prevent testing `SiteAuthMiddleware` redirects.

### 3. Dynamic storefront URL discovery and readiness helper (`StorefrontHelper`)
- Add `tests/e2e/helpers/storefront.ts` providing `StorefrontHelper`:
  - Resolves Shop, Cart, Checkout, and Account URLs from `GET /pages` via `adminApi` (falling back cleanly or failing fast with an actionable message if required Kirki eCommerce pages are missing/unpublished).
  - Provides navigation helpers (`gotoShop`, `gotoProduct(slug)`, `gotoCart`, `gotoCheckout`, `gotoAccount(subpath?)`, `gotoOrderTracking(uuid)`).
  - Waits for storefront readiness: `window.Alpine` defined and `window.kirki_ecommerce` present, ensuring `assets/js/site.js` loaded cleanly.
  - Guards `console.error` and `pageerror` on the storefront page (ignoring only the known headed-Chromium `/favicon.ico` 404, matching `DashboardHelper`).

### 4. Ephemeral non-admin customer provisioning (`customerSession`)
- Add `tests/e2e/helpers/customer.ts` (and expose via `tests/e2e/helpers/storefront-fixtures.ts`):
  - Uses `adminApi` to call WordPress core REST `POST /wp-json/wp/v2/users` (same `X-WP-Nonce` header on `site_url + '/wp-json/wp/v2/users'`) creating a unique `subscriber` user (`username`, `email`, known `password`, `roles: ['subscriber']`).
  - Calls `POST /kirki/ecommerce/v1/customers` with that same email, first name, and last name. Per `customer-wordpress-user-linking`, Kirki eCommerce attaches the existing WordPress user automatically without creating a duplicate user.
  - Opens a fresh `BrowserContext` (no admin cookies), authenticates via `wp-login.php` using the hardened `waitUntil: 'load'` + `toHaveValue` pattern from `setup/auth.setup.ts`, and yields `{ page, context, userId, customerId, email, password, storefront }`.
  - In teardown (always executed even on failure): closes the customer context, deletes the Kirki eCommerce customer via `DELETE /customers/:id`, and force-deletes the WordPress user via `DELETE /wp-json/wp/v2/users/:id?force=true&reassign=1`.
- **Alternative considered:** Using `./wpcli user create` / `user delete`. WordPress core REST `/wp/v2/users` works purely over HTTP with the existing admin nonce, requires no Docker shell wrapper, and behaves identically locally and in future CI environments.

### 5. Deterministic checkout seeding (offline payment, shipping, guest checkout)
- Extend `WpApiClient` with:
  - `createOfflinePayment` (`POST /offline-payments`, registering `DELETE /offline-payments/:id`) so checkout specs always have an isolated, enabled offline payment method without modifying store payment gateways.
  - `createCoupon` (`POST /coupons`, registering `DELETE /coupons/:id`) for Cart and Checkout coupon specs.
  - `listOrders` / `getOrder` (`GET /orders`, `GET /orders/:id`) to verify orders created through storefront checkout and register `DELETE /orders/:id` in LIFO cleanup.
  - `createProduct` supporting both simple products and variable products (with options/variants) for Shop variant-selection testing.
- For guest checkout: snapshot `checkout` settings via `adminApi.snapshotSettings('checkout', toCheckoutSettingsPayload)`, enable guest checkout if disabled, and restore the snapshot in teardown.
- For shipping destination: read store country from `GET /settings/general` and first valid state from `GET /countries` so the store's configured shipping zone produces selectable shipping methods at checkout.

### 6. Spec suite structure (`tests/e2e/storefront/`)
- `smoke.spec.ts`: Verifies Shop, empty Cart, Checkout (guest enabled or expected redirect), and Account guest redirect to login URL with zero console/page errors.
- `shop.spec.ts`: Seeds a simple product and a variable product -> verifies Shop search/filter/sort -> opens variable product page -> selects variant options and verifies price/availability update -> adds to cart and verifies mini-cart contents.
- `cart.spec.ts`: Seeds a product and a fixed/percentage coupon -> adds product to cart -> verifies Cart page -> increments/decrements quantity and confirms persistence across reload -> applies coupon and verifies discount line -> removes coupon -> removes item and confirms empty cart state.
- `checkout-guest.spec.ts`: Seeds a product, coupon (optional), and enabled offline payment method -> ensures guest checkout enabled (restored in cleanup) -> adds product as guest -> fills contact, shipping address, shipping method, and seeded offline payment -> places order -> verifies Order Success page -> opens Order Tracking URL (`/kirki-ecommerce-order/{uuid}`) -> verifies persisted order and line items via `adminApi` -> cleans up order and all seeded fixtures.
- `account.spec.ts`: Uses `customerSession` -> places an order as the logged-in customer (with seeded product + offline payment) -> verifies order on Account Dashboard and Orders list -> opens Order Details -> creates, edits, persists across reload, and deletes an address in Addresses -> adds/verifies/removes a seeded product in Wishlist -> updates profile fields (persists across reload) and changes password in Account Manage while confirming session remains active.

## Risks / Trade-offs

- **Missing `resources/site/node_modules` in a fresh checkout:** The pre-run build helper checks for `resources/site/node_modules` and fails fast with a clear `npm ci --prefix resources/site` error instead of an obscure Vite crash.
- **WordPress REST base URL format (pretty permalinks vs `?rest_route=`):** `window.kirki_ecommerce.rest_url_base` already reflects the site's permalink style (for example, `http://localhost:20106/wp-json/kirki/ecommerce/v1`). Deriving the WP core REST base by replacing `/kirki/ecommerce/v1` with `/wp/v2` guarantees compatibility with both pretty permalinks and query-string REST routes.
- **Missing storefront pages or shipping zones on custom dev databases:** `StorefrontHelper` checks required page URLs from `GET /pages` up front and reports an actionable message (`POST /pages/fix` or onboarding) if pages are missing. Checkout tests assert at least one shipping method renders for the store country and explain the prerequisite if missing.
- **Checkout rate limiter:** Running serially (`workers: 1`) with only two real checkout submissions across the entire storefront suite stays well below Kirki eCommerce's checkout rate limits.
- **Settings serializer mismatch (lesson from Phase 1):** Just as `GET /settings/general` returned `null` for unset fields rejected by `PUT /settings`, `checkout` settings restore will use an explicit `toCheckoutSettingsPayload` serializer tested against the live endpoint during implementation.
- **Pre-existing storefront accessibility gaps:** If an interactive Alpine.js control lacks an accessible name, implementation will add only minimal `aria-label` or `data-testid` attributes in `resources/views/site/` and verify `resources/site/` tests remain green.

## Corrections during implementation

1. **Dynamic page URL discovery uses `GET /settings/advance` instead of `GET /pages`:** `GET /pages` returns raw WordPress page records (`id`, `title`, `slug`, `status`) without mapping which page corresponds to Shop, Cart, Checkout, or Account. `GET /settings/advance` expands `data.pages` via `SettingResource::get_advanced_settings()` into `{ id, key, name, title, slug, url, status }` for every `PageKeys` entry (`shop`, `cart`, `checkout`, `account`), so `StorefrontHelper` reads `GET /settings/advance` directly.
2. **Auth setup skips React mount check when `E2E_SKIP_WEBSERVER=1`:** `setup/auth.setup.ts` runs as a dependency of `storefront` when `dev:app` is skipped. Because `app/Menu/Root.php` injects `window.kirki_ecommerce` inline before the Vite script loads, `auth.setup.ts` still verifies admin access to `wp-admin/admin.php?page=kirki-ecommerce` and checks `window.kirki_ecommerce.rest_nonce`, but only awaits `waitForDashboardReady(page)` when `!e2eEnv.skipWebServer`.
3. **Coupon form renders on Checkout, and Account Details UI edits first/last name + password:** `resources/views/site/cart.php` has no coupon input; Kirki eCommerce renders `resources/views/site/checkout/parts/coupon-form.php` on the Checkout page (backed by `/cart/coupon`), so `cart.spec.ts` proceeds to Checkout to verify coupon apply/remove before returning to Cart to empty the cart. Likewise, `resources/views/site/account/parts/account-form.php` exposes `first_name`, `last_name`, read-only `email`, and the Reset Password modal (`PUT /account/password-change`).
4. **Checkout shipping-method calculation race (flagged pre-existing issue):** In `resources/site/ts/components/checkout.ts`, `onShippingCountryChange` and `onShippingStateChange` both invoke `updateCart()` (`PUT /cart`) without cancelling or sequencing in-flight requests, so rapid country-then-state changes can let the earlier empty-state response overwrite `availableShippingMethods`. `fillCheckoutShippingDetails` in `tests/e2e/helpers/storefront-data.ts` awaits each `PUT /cart` response sequentially so E2E runs stay deterministic while flagging the race separately.
