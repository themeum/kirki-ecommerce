## Why

Revolut Business is a common merchant account in the UK and the EEA. Kirki eCommerce has no gateway
for it, so a store with a Revolut merchant account cannot take cards, Apple Pay, Google Pay or
Revolut Pay through that account.

## What Changes

- Add a new gateway plugin, `payments/kirki-ecommerce-revolut`, on the Revolut **Merchant API** with
  the **Hosted Checkout Page**: the store creates a Revolut order, and the shopper pays on the page
  at the order's `checkout_url`. Card data never touches the store.
- Start a payment with no core change: `pay()` returns a `REDIRECT` action to `checkout_url`
  (pattern A of the `payment-gateway` skill, as SSLCommerz and Mercado Pago).
- Add a thin API client on the framework `Http`: Bearer secret key, a pinned `Revolut-Api-Version`
  header, our own `User-Agent`, and an `Idempotency-Key` on refunds. No SDK: Revolut has no
  maintained PHP SDK for the Merchant API.
- Mark an order paid only after `GET /api/orders/{id}` reports a `completed` Revolut order whose id,
  reference, amount and currency match the order. The browser return, the webhook and a scheduled
  check use this one path, under the order lock.
- Register the webhook by API when the merchant saves the settings (Revolut has no dashboard field
  for it), store its signing secret, verify the `Revolut-Signature` HMAC, and use every webhook only
  as a hint to run the same order check.
- Send product lines and a shipping line when they add up to the order total; otherwise send one
  line for the order total. Send the shipping address and contact when the order has them.
- Send admin refunds (full and partial) to the refund API with a deterministic idempotency key. Keep
  each refund pending and complete it from a scheduled refund check (Revolut refunds can take up to
  2 days).
- Add unit tests with fake HTTP, a concurrency case, `docs/revolut.md`, API collection entries, a
  row in `docs/payments.md`, and updates to the `payment-gateway` skill.

Out of scope: the embedded card field and Revolut Pay button (Revolut Checkout widget), API keys
with Ed25519 request signing, manual capture and pre-authorisation, saved cards, subscriptions,
payouts, disputes beyond a log entry, Fast checkout (address validation), and `settlement_currency`.

## Capabilities

### New Capabilities

- `revolut-payment-gateway`: Revolut settings and webhook registration, starting a payment with a
  Revolut order, the customer return, order confirmation and settlement, failure handling, webhook
  verification, scheduled payment checks, refunds and refund checks.

### Modified Capabilities

None. The gateway follows the existing `payment-processing-integrity`, `gateway-currency-support`,
`payment-webhook-authentication` and `payment-providers` requirements.

## Impact

- **New code:** `payments/kirki-ecommerce-revolut/` (plugin file, `composer.json`, `CHANGELOG.md`,
  `assets/logo.svg`, `src/`).
- **Core code:** no change. The gateway uses the existing `PaymentProvider` contract, the
  `kirki_ecommerce_payment_providers` filter, the `payment/webhook/{provider_id}` routes, the
  `REDIRECT` payment action, the framework queue, and `OrderManager::update_refund`.
- **Stored data:** only the add-on's own settings option (`revolut`) and the order payment metadata
  that every gateway writes. No table, column or core option changes.
- **Minimum core version:** `Requires Kirki eCommerce: 1.0.1`, the same as bKash, SSLCommerz,
  Amazon Pay and Mercado Pago.
- **Tests:** new `tests/Unit/Payment/RevolutTest.php` and `RevolutClientTest.php`, and new cases in
  `tests/Integration/ConcurrencySafetyTest.php`.
- **Docs:** new `docs/revolut.md`, a new row in `docs/payments.md`, and new
  `docs/ecommerce/online-payments/` collection entries.
- **Skill:** `.claude/skills/payment-gateway/` gets what this gateway teaches (webhook registered by
  API with a stored signing secret, an order-level final state at the gateway, the Revolut docs site
  that refuses automated reads and the official OpenAPI files that replace it).
- **External systems:** Revolut Merchant API (`merchant.revolut.com`, `sandbox-merchant.revolut.com`).
  No sandbox call has been made yet; the tasks include sandbox checks for every point the docs leave
  open.
- **Dependencies:** no new Composer or npm package.
- **Input needed:** a Revolut Business sandbox account and its secret API key (without request
  signing) for the manual checks, and the official Revolut logo SVG from the user.
