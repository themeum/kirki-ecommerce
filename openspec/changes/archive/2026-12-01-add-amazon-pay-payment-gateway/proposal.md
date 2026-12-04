## Why

Many shoppers in the US, the UK, the EU, and Japan already have an Amazon account with a saved
card and address. Kirki eCommerce has no gateway that lets them pay with it. Amazon Pay fills this
gap, and it is the first gateway built with the `payment-gateway` skill, so it also tests that skill.

## What Changes

- Add a new gateway plugin, `payments/kirki-amazon-pay`, on the Amazon Pay API v2 (Checkout v2).
- Start a payment with no core change: `pay()` returns an `HTML` action. The action loads the
  regional Amazon Pay script and calls `amazon.Pay.initCheckout` with a server-signed Checkout
  Session payload (`ProcessOrder`, `PayOnly`, `AuthorizeWithCapture`). The shopper pays on the
  Amazon Pay hosted page and returns to the store.
- Add a thin API client on the framework `Http`, with Amazon Pay request signing
  (`AMZN-PAY-RSASSA-PSS-V2`). The signer is a small RFC 8017 RSASSA-PSS encoder on PHP OpenSSL raw
  RSA. The change adds no Composer package, so no copy of phpseclib can conflict with other plugins.
  The official SDK is not used, because it has its own curl transport.
- Mark an order paid only after Complete Checkout Session and Get Charge confirm a captured charge,
  and the amount, the currency, the order reference, and a private attempt token match the order.
  The browser return and a scheduled check use this one path, under the order lock.
- Accept the private key pasted into a normal settings field. The browser removes its line breaks,
  and the plugin rebuilds a valid PEM key and checks it when the settings are saved.
- Declare the accepted currencies from the merchant's region: USD for the US, JPY for Japan, and the
  12 Amazon Pay multi-currency codes for the UK and the EU. Send amounts at each currency's own
  scale (JPY with no decimals).
- Send admin refunds to Amazon Pay with a deterministic idempotency key, keep each refund pending,
  and complete it from a scheduled refund check.
- Accept Amazon Pay instant payment notifications (IPN). Verify their AWS SNS signature, and use
  them only as a hint to run the same charge or refund check.
- Add unit tests with fake HTTP, `docs/amazon-pay.md`, API collection entries, and updates to the
  `payment-gateway` skill.

Out of scope: the Amazon Pay express button on the cart and product pages, Sign in with Amazon,
`PayAndShip` (Amazon address and payment protection claims), authorize-now-capture-later,
recurring payments, chargeback handling beyond a log entry, and a merchant action to run a check.

## Capabilities

### New Capabilities

- `amazon-pay-payment-gateway`: Amazon Pay settings and key handling, request signing, starting a
  payment, the customer return, payment confirmation and settlement, failure and cancel handling,
  scheduled payment checks, refunds and refund checks, and IPN handling.

### Modified Capabilities

None. The gateway follows the existing `payment-processing-integrity`, `gateway-currency-support`,
and `payment-providers` requirements.

## Impact

- **New code:** `payments/kirki-amazon-pay/` (plugin file, `composer.json`, `CHANGELOG.md`,
  `assets/logo.svg`, `src/`).
- **Core code:** no change. The gateway uses the existing `PaymentProvider` contract, the
  `kirki_ecommerce_payment_providers` filter, the `payment/webhook/{provider_id}` routes, the
  `HTML` payment action and the storefront script runner, the framework queue, and
  `OrderManager::update_refund`.
- **Minimum core version:** `Requires Kirki eCommerce: 1.0.1`, the same as bKash and SSLCommerz.
- **Tests:** new `tests/Unit/Payment/AmazonpayTest.php` and `AmazonpaySignerTest.php`, and a new case in
  `tests/Integration/ConcurrencySafetyTest.php`.
- **Docs:** new `docs/amazon-pay.md`, a new row in `docs/payments.md`, and new
  `docs/ecommerce/online-payments/` collection entries.
- **Skill:** `.claude/skills/payment-gateway/` gets the new patterns (request signing, JS hosted
  checkout, SNS notifications, PEM keys in a single-line field).
- **External systems:** Amazon Pay API v2 and Amazon Pay `checkout.js`. No sandbox call has been
  made yet. The docs are silent or inconsistent on some points (the return query parameter, a
  standalone `initCheckout` call after an API response, the simulation header name, JPY decimals),
  so the tasks include sandbox checks.
- **Dependencies:** no new Composer or npm package.
- **Input needed:** sandbox credentials for the manual checks, and the official Amazon Pay logo SVG
  (an official file is being searched for; if none is found, the user supplies it).
