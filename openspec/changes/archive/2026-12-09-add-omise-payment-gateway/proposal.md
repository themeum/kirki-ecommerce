## Why

Merchants in Thailand, Japan, Singapore, and Malaysia need a card gateway that settles in their
local currency. Kirki eCommerce has no gateway for these markets. Omise (Opn Payments) fills this
gap with 3-D Secure card payments and a full refund API.

## What Changes

- Add a new gateway plugin, `payments/kirki-ecommerce-omise`. The shopper enters card details in the
  Omise.js form, which sends the card data to Omise and gives the store only a single-use token. The
  store creates the charge on the server with the Omise Charges API.
- Add a thin Omise API client on the framework `Http`, with the `Omise-Version` header pinned. The
  gateway does not use the `omise-php` library.
- Redirect the shopper to `authorize_uri` when 3-D Secure is required, and bring the shopper back
  through `return_uri`.
- Mark an order paid only after `GET /charges/{id}` reports a successful, captured charge, and the
  charge amount, currency, and attempt token match the order. The card submission, the customer
  return, the Omise webhook, and one delayed check all use this one path, under the order lock.
- Accept the Omise webhook with no dashboard setup: send `webhook_endpoints` with each charge.
- Confirm every result with a server query, so a forged webhook cannot pay or fail an order.
- Send admin refunds to Omise, keep each accepted refund pending, and complete it from a scheduled
  refund check.
- Add unit tests with fake HTTP, `docs/omise.md`, and API collection entries.

Out of scope: redirect and QR payment methods (PromptPay, internet banking, wallets, installments),
Payment Links+, saved cards, recurring charges, authorize-then-capture, provider fee tracking, and
a manual "check payment" action in the admin.

## Capabilities

### New Capabilities

- `omise-payment-gateway`: Omise settings, starting a payment with Omise.js, charge creation, 3-D
  Secure return, webhook, payment confirmation, failure handling, one delayed payment check, and refunds.

### Modified Capabilities

None. The gateway follows the existing `payment-processing-integrity` requirements.

## Impact

- **New code:** `payments/kirki-ecommerce-omise/` (plugin file, `composer.json`, `assets/logo.svg`,
  `CHANGELOG.md`, `src/`).
- **Core code:** no change. The gateway uses the existing `PaymentProvider` contract, the
  `kirki_ecommerce_payment_providers` filter, the `POST`/`GET /payment/webhook/{provider_id}` route,
  the framework queue, and `OrderManager::update_refund`.
- **Tests:** new `tests/Unit/Payment/OmiseTest.php`, and a new case in
  `tests/Integration/ConcurrencySafetyTest.php`.
- **Docs:** new `docs/omise.md`, and new `docs/ecommerce/online-payments/` collection entries.
- **External systems:** Omise API (`api.omise.co`) and Omise.js. No sandbox call has been made yet,
  so the tasks include sandbox checks for every point that the docs do not answer.
- **Dependencies:** no new Composer or npm package.
- **Backward compatibility:** a new add-on only. No released surface changes.
- **Input needed:** the user must supply the Omise logo SVG. The gateway build stops without
  `assets/logo.svg`.
