# storefront-e2e Specification

## Purpose

Provides an automated Playwright end-to-end verification harness and browser test suite for the Kirki eCommerce storefront (`resources/views/site/` and `resources/site/`) running against live WordPress pages, PHP REST endpoints, and MariaDB, covering guest buying flows and authenticated customer account self-service non-destructively.

## Requirements

### Requirement: Storefront Playwright project and asset readiness
The E2E harness SHALL provide a dedicated `storefront` Playwright project in `tests/e2e/playwright.config.ts` running serially on desktop Chromium (`1440x900`) and root scripts (`test:e2e:storefront`, `test:e2e:storefront:headed`) that build `resources/site/` before executing storefront specs unless explicitly skipped, without requiring the merchant Vite dev server (`dev:app`).

#### Scenario: Running storefront E2E tests builds compiled site assets and skips merchant dev server
- **WHEN** a developer runs `npm run test:e2e:storefront` without `E2E_SKIP_SITE_BUILD=1`
- **THEN** the runner builds `resources/site/` so `assets/js/site.js` and `assets/css/site.css` are up to date
- **AND** Playwright executes the `setup` and `storefront` projects without starting `npm run dev:app`

#### Scenario: Skipping storefront asset build during rapid iteration
- **WHEN** a developer runs `npm run test:e2e:storefront` with `E2E_SKIP_SITE_BUILD=1`
- **THEN** the runner skips rebuilding `resources/site/` and executes the `storefront` Playwright project immediately

#### Scenario: Missing storefront dependencies fails fast
- **WHEN** `npm run test:e2e:storefront` starts while `resources/site/node_modules` is missing and `E2E_SKIP_SITE_BUILD` is not `1`
- **THEN** the runner fails fast with an actionable message instructing the developer to run `npm ci --prefix resources/site`

### Requirement: Isolated shopper sessions and out-of-band admin REST seeding
Storefront specs SHALL run in clean unauthenticated guest contexts or isolated customer contexts while seeding and cleaning up backend records through a separate authenticated admin REST context (`adminApi`) backed by `.auth/admin.json`.

#### Scenario: Guest storefront test has no WordPress admin cookies
- **WHEN** a guest storefront spec opens Shop, Cart, or Checkout
- **THEN** the test `page` executes without WordPress login cookies while `adminApi` seeds and removes products, coupons, offline payment methods, and orders in a separate background admin context

#### Scenario: Admin REST nonce is obtained without merchant Vite dev server
- **WHEN** `adminApi` initializes during a storefront-only run
- **THEN** it obtains `rest_url_base` and `rest_nonce` from `window.kirki_ecommerce` without loading `npm run dev:app`

#### Scenario: Storefront cleanup restores store state non-destructively
- **WHEN** any storefront test finishes (whether passing or failing)
- **THEN** all test-created orders, products, coupons, offline payment methods, customers, and temporary WordPress users are deleted in LIFO order and any modified checkout settings are restored without removing pre-existing store data

### Requirement: Dynamic storefront page discovery and runtime error guard
Every storefront E2E test SHALL resolve configured storefront URLs dynamically from WordPress/Kirki eCommerce instead of hardcoding page slugs, wait for Alpine.js initialization, and fail if any browser console error or uncaught page exception occurs.

#### Scenario: Storefront helper discovers configured page URLs
- **WHEN** a storefront test navigates to Shop, Cart, Checkout, or Account
- **THEN** the harness resolves the live page URLs from the store's configured pages via `GET /pages`

#### Scenario: Storefront page loads cleanly with Alpine.js ready
- **WHEN** a storefront test loads any built-in Kirki eCommerce storefront page
- **THEN** the harness verifies `window.Alpine` and `window.kirki_ecommerce` are initialized and fails the test if any `console.error` or `pageerror` event fires (excluding `/favicon.ico` 404 requests)

### Requirement: Ephemeral non-admin customer provisioning
Customer-authenticated storefront specs SHALL provision a temporary WordPress `subscriber` user linked to a Kirki eCommerce `Customer` record, authenticate in an isolated customer browser context, and remove both records in teardown.

#### Scenario: Temporary customer user is created, linked, and cleaned up
- **WHEN** a spec requests the `customerSession` fixture
- **THEN** the harness creates a unique WordPress `subscriber` user via WordPress REST `/wp/v2/users`, creates a matching Kirki eCommerce customer via `POST /customers` (linking both records), authenticates that user via `wp-login.php` in a clean browser context, and deletes both the Kirki eCommerce customer and the WordPress user (`force=true&reassign=1`) during teardown

### Requirement: Storefront route smoke and access guard coverage
The storefront E2E suite SHALL include a smoke spec verifying built-in storefront pages and unauthenticated access guards.

#### Scenario: Built-in storefront pages render cleanly
- **WHEN** the storefront smoke spec visits Shop, empty Cart, and Checkout (with guest checkout enabled)
- **THEN** each page renders its primary storefront UI with zero console errors and zero uncaught page errors

#### Scenario: Unauthenticated guest is redirected from Customer Account
- **WHEN** an unauthenticated guest navigates to the configured Account page URL
- **THEN** WordPress redirects the browser to the login URL instead of rendering customer account data

### Requirement: Shop browsing, variant selection, and mini-cart coverage
The storefront E2E suite SHALL verify product discovery on the Shop page, variable product option selection on the Single Product page, and adding products to the cart.

#### Scenario: Shop search and filtering locates seeded product
- **WHEN** the Shop spec seeds uniquely named products and searches or filters on the Shop page
- **THEN** the matching product card appears and links to its single product page

#### Scenario: Variable product option selection updates selection and adds to cart
- **WHEN** the Shop spec opens a seeded variable product, selects a valid variant option, and clicks Add to Cart
- **THEN** the UI reflects the selected variant's price/availability and the item appears in the cart/mini-cart

### Requirement: Cart mutations and coupon application coverage
The storefront E2E suite SHALL verify cart item quantity updates, reload persistence, coupon apply/remove, and item removal.

#### Scenario: Cart quantity updates and coupons persist accurately
- **WHEN** the Cart spec adds a seeded product, updates quantity, reloads the Cart page, applies a seeded coupon, removes the coupon, and removes the item
- **THEN** updated quantities and totals persist across reload, the coupon discount applies and clears cleanly, and removing the last item displays the empty cart state

### Requirement: Guest checkout, order tracking, and merchant persistence verification
The storefront E2E suite SHALL verify end-to-end guest checkout using a seeded offline payment method and confirm the resulting order in both the storefront and backend REST API.

#### Scenario: Guest completes checkout with offline payment and verifies order
- **WHEN** a guest shopper adds a seeded product to the cart, fills valid contact and shipping details matching the store's country and state, selects a shipping method and a seeded offline payment method, and submits Place Order
- **THEN** the browser lands on the Order Success confirmation showing the created order
- **AND** the Order Tracking page (`/kirki-ecommerce-order/{uuid}`) renders the order summary cleanly
- **AND** `adminApi` verifies the persisted order and line items via `GET /orders` before deleting the order and restoring checkout settings in cleanup

### Requirement: Authenticated customer account self-service coverage
The storefront E2E suite SHALL verify end-to-end logged-in customer flows across Orders, Addresses, Wishlist, and Account Details using an ephemeral customer session.

#### Scenario: Customer places an order and views it in Account Dashboard and Orders
- **WHEN** an authenticated test customer completes checkout and navigates to Account Dashboard and Account Orders
- **THEN** the order appears in the customer's order list and opens cleanly in the Order Details view (`/{account-slug}/orders/{uuid}`)

#### Scenario: Customer manages saved addresses
- **WHEN** an authenticated test customer creates a new address on `/{account-slug}/addresses`, edits it, reloads the page, and deletes it
- **THEN** every change persists across reload and the deleted address is removed

#### Scenario: Customer manages wishlist items
- **WHEN** an authenticated test customer adds a seeded product to the wishlist, opens `/{account-slug}/wishlist`, reloads, and removes the item
- **THEN** the product appears in the wishlist across reload and is removed cleanly afterward

#### Scenario: Customer updates profile and changes password
- **WHEN** an authenticated test customer updates profile details (first name, last name, phone, display name) on `/{account-slug}/manage`, reloads, and submits a valid password change
- **THEN** the updated profile fields persist across reload and the password change succeeds while keeping the customer authenticated
