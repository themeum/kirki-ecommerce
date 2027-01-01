## ADDED Requirements

### Requirement: Storefront shop filters, pagination, and out-of-stock guard coverage
The storefront E2E suite SHALL verify Shop sidebar filtering (by category, brand, and price range), pagination navigation, and out-of-stock purchase guards driven by real merchant inventory state.

#### Scenario: Shop filters and pagination narrow and page through seeded products
- **WHEN** the Shop filters spec seeds tagged/categorized products at distinct prices and applies category, brand, price range filters, and pagination controls on the Shop page
- **THEN** only matching products render for each filter state and pagination transitions between result pages without runtime errors

#### Scenario: Out-of-stock product blocks storefront purchase
- **WHEN** a seeded product's inventory stock is set to zero (with backorders disallowed) and a shopper opens its Single Product page
- **THEN** the storefront displays an out-of-stock state and prevents adding the item to the cart

### Requirement: Storefront shortcodes coverage via ephemeral WordPress pages
The storefront E2E suite SHALL verify the `[kirki_ecommerce_mini_cart]` and `[kirki_ecommerce_currency_switcher]` shortcodes on temporary WordPress pages created via WordPress REST API and deleted in teardown.

#### Scenario: Mini-Cart shortcode drawer manages cart items end to end
- **WHEN** a shopper visits an ephemeral page embedding `[kirki_ecommerce_mini_cart]` after adding a seeded product, opens the mini-cart drawer, updates item quantity, removes an item, or navigates to Checkout
- **THEN** the mini-cart badge count, line items, and totals stay synchronized with live cart state and the temporary page is deleted on teardown

#### Scenario: Currency Switcher shortcode updates displayed storefront prices
- **WHEN** a second currency with a known exchange rate is configured via Multi-Currency settings and a shopper selects that currency in `[kirki_ecommerce_currency_switcher]` on an ephemeral page
- **THEN** displayed storefront prices update to reflect the selected currency and exchange rate, and both the temporary page and currency settings are restored on teardown

### Requirement: Cross-surface storefront verification of merchant configuration
The storefront E2E suite SHALL verify live storefront checkout behavior driven by merchant Shipping zone rates, Tax rules, and Guest Checkout settings.

#### Scenario: Checkout applies live merchant shipping rates, tax rules, and guest checkout policy
- **WHEN** merchant configuration sets a shipping zone rate, enables a regional tax rate, or toggles guest checkout
- **THEN** Storefront Checkout reflects the configured shipping option and calculated tax amount in order totals
- **AND** disabling guest checkout prevents unauthenticated guest checkout submission until restored in teardown
