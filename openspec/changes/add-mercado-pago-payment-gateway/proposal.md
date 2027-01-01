## Why

Mercado Pago is the main online payment method in Latin America (Argentina, Brazil, Chile,
Colombia, Mexico, Peru and Uruguay). Kirki eCommerce has no gateway for these markets, so a store
there cannot take local cards, Pix, boleto, or Mercado Pago wallet payments.

## What Changes

- Add a new gateway plugin, `payments/kirki-ecommerce-mercado-pago`, on Mercado Pago **Checkout Pro**: the
  store creates a payment preference, and the shopper pays on the Mercado Pago hosted page. Card
  data never touches the store.
- Start a payment with no core change: `pay()` returns a `REDIRECT` action to the preference's
  checkout URL (pattern A of the `payment-gateway` skill, as SSLCommerz).
- Add a thin API client on the framework `Http` with Bearer access-token auth and idempotency keys.
  The official PHP SDK is not used, because it has its own transport and is not prefixed in a
  gateway zip.
- Mark an order paid only after the Payments API (`GET /v1/payments/{id}`) reports an `approved`
  payment whose external reference, attempt, amount and currency match the order. The browser
  return, the webhook, and a scheduled check use this one path, under the order lock.
- Accept Mercado Pago webhooks. Verify the `x-signature` HMAC when the merchant sets the secret,
  and use every webhook only as a hint to run the same payment or refund check.
- Declare the accepted currency from the merchant account's country (one currency per account),
  and send amounts at each currency's own scale (CLP and COP with no decimals where the API
  requires it).
- Send admin refunds (full and partial) to the Refunds API with a deterministic idempotency key.
  Keep each refund pending and complete it from a scheduled refund check.
- Add unit tests with fake HTTP, a concurrency case, `docs/mercado-pago.md`, API collection
  entries, a row in `docs/payments.md`, and updates to the `payment-gateway` skill.

Out of scope: Checkout Bricks and Checkout API (card form in the store), saved cards, Mercado Pago
subscriptions, installment settings beyond the hosted page defaults, authorize-now-capture-later,
the Mercado Pago wallet button on the cart page, chargeback handling beyond a log entry, and
marketplace (split payment) features.

## Capabilities

### New Capabilities

- `mercado-pago-payment-gateway`: Mercado Pago settings, starting a payment with a preference, the
  customer return, payment confirmation and settlement, failure and cancel handling, webhook
  verification, scheduled payment checks, refunds and refund checks.

### Modified Capabilities

None. The gateway follows the existing `payment-processing-integrity`, `gateway-currency-support`,
`payment-webhook-authentication` and `payment-providers` requirements.

## Impact

- **New code:** `payments/kirki-ecommerce-mercado-pago/` (plugin file, `composer.json`, `CHANGELOG.md`,
  `assets/logo.svg`, `src/`).
- **Core code:** no change. The gateway uses the existing `PaymentProvider` contract, the
  `kirki_ecommerce_payment_providers` filter, the `payment/webhook/{provider_id}` routes, the
  `REDIRECT` payment action, the framework queue, and `OrderManager::update_refund`.
- **Minimum core version:** `Requires Kirki eCommerce: 1.0.1`, the same as bKash, SSLCommerz and
  Amazon Pay.
- **Tests:** new `tests/Unit/Payment/MercadopagoTest.php` and `MercadopagoClientTest.php`, and a new
  case in `tests/Integration/ConcurrencySafetyTest.php`.
- **Docs:** new `docs/mercado-pago.md`, a new row in `docs/payments.md`, and new
  `docs/ecommerce/online-payments/` collection entries.
- **Skill:** `.claude/skills/payment-gateway/` gets what this gateway teaches (HMAC webhook with a
  manifest string, dotted query keys that PHP renames, account-bound currency).
- **External systems:** Mercado Pago API (`api.mercadopago.com`). No sandbox call has been made
  yet; the tasks include sandbox checks for every point the docs leave open.
- **Dependencies:** no new Composer or npm package.
- **Input needed:** test credentials (a test seller account) for the manual checks, and the
  official Mercado Pago logo SVG from the user.
