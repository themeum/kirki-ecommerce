## Why

Shoppers in Australia, New Zealand, Canada and the United Kingdom often pay in four instalments with
Afterpay (in the UK the same product is called Clearpay). Kirki eCommerce has no buy-now-pay-later
gateway for these markets. This change adds one gateway add-on that covers Afterpay (AU, NZ, CA) and
Clearpay (UK) through the Afterpay Online API v2.

## What Changes

- Add a new gateway plugin, `payments/kirki-afterpay`, on the Afterpay Online API v2 (global hosts
  `global-api.afterpay.com` and `global-api-sandbox.afterpay.com`).
- One plugin for both brands. A Region setting (Australia, New Zealand, Canada, United Kingdom)
  sets the accepted currency (AUD, NZD, CAD, GBP), the country code, and the brand name the shopper
  sees ("Afterpay", or "Clearpay" for the UK).
- Start a payment with no core change: `pay()` creates an Afterpay checkout and returns a `REDIRECT`
  action to the Afterpay (Clearpay) hosted page. The shopper approves the instalment plan there and
  comes back to the store.
- Use the Immediate Payment Flow. On the shopper's return the store calls Capture Full Payment. The
  order becomes paid only when Afterpay answers `APPROVED`, the checkout token equals the token stored
  on the order, and the amount and currency equal the order.
- Check the order total against the merchant's minimum and maximum amount (Get Configuration, cached)
  before a checkout starts.
- Validate the credentials when the settings are saved, with a Get Configuration call, and show a
  clear error for wrong credentials or a currency that does not match the Region.
- Send admin refunds (full and partial) to Afterpay with a deterministic `requestId`, so a repeat
  after an unclear answer cannot refund twice.
- Add a scheduled payment check for an unclear capture result. Afterpay has no webhooks, so the check
  job and the customer return are the only confirmation paths.
- Add unit tests with fake HTTP, an integration concurrency case, `docs/afterpay.md`, API collection
  entries, and updates to the `payment-gateway` skill.

Out of scope: Cash App Afterpay (United States, a separate API), Deferred Payment Flow
(authorize now, capture on shipment: core has no capture step), Express Checkout, on-site messaging
widgets on product and cart pages, hiding the gateway at checkout when the cart total is outside the
limits (needs a core hook), Cross Border Trade, disputes, and recurring payments.

## Capabilities

### New Capabilities

- `afterpay-payment-gateway`: Afterpay / Clearpay settings and credential check, region and currency
  rules, amount limits, starting a payment, the customer return, payment confirmation and settlement,
  failure and cancel handling, scheduled payment checks, and refunds.

### Modified Capabilities

None. The gateway follows the existing `payment-processing-integrity`, `gateway-currency-support`,
and `payment-providers` requirements.

## Impact

- **New code:** `payments/kirki-afterpay/` (plugin file, `composer.json`, `CHANGELOG.md`,
  `assets/logo.svg`, `src/`).
- **Core code:** no change. The gateway uses the existing `PaymentProvider` contract, the
  `kirki_ecommerce_payment_providers` filter, the `payment/webhook/{provider_id}` route (GET return),
  the `REDIRECT` payment action, the framework queue, and `OrderManager::update_refund`.
- **Released surfaces:** none changed. The add-on is new; no core hook, route, option or table
  changes.
- **Minimum core version:** `Requires Kirki eCommerce: 1.0.1`, the same as bKash, SSLCommerz and
  Amazon Pay.
- **Tests:** new `tests/Unit/Payment/AfterpayTest.php` and `AfterpayClientTest.php`, and a new case in
  `tests/Integration/ConcurrencySafetyTest.php`.
- **Docs:** new `docs/afterpay.md`, a new row in `docs/payments.md` section 6, and new
  `docs/ecommerce/online-payments/` collection entries.
- **Skill:** `.claude/skills/payment-gateway/` gets the new facts (a capture call that is idempotent
  on the checkout token, a region select that sets the brand name, credential check on save).
- **External systems:** Afterpay Online API v2. No sandbox call has been made. Sandbox credentials
  come only from an Afterpay / Clearpay account manager, and live credentials only after Afterpay
  certification. The docs are silent or inconsistent on some points (Clearpay sandbox host, `requestId`
  on Capture Full Payment, whether item prices must add up to the total, checkout token lifetime), so
  the tasks include sandbox checks.
- **Merchant eligibility:** Kirki eCommerce sells goods in orders. It has no donation or crowdfunding
  model. The Afterpay Group Global Merchant Scheme Rules restrict some goods (for example donations,
  gift cards, pre-orders, subscriptions, high-risk digital goods) and limit delivery times (14 days for
  online goods). Each merchant's eligibility is decided by Afterpay at onboarding; `docs/afterpay.md`
  states the rules and links to them.
- **Dependencies:** no new Composer or npm package.
- **Input needed:** sandbox credentials (from the user's Afterpay / Clearpay account manager) for the
  manual checks, and the official Afterpay and Clearpay logo SVG files.
