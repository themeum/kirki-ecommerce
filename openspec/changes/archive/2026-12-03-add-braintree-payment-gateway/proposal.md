## Why

Braintree (a PayPal service) is a common gateway in the US, the UK, the EU, Australia and other
markets. One Braintree account can accept cards, PayPal, Venmo, Apple Pay, Google Pay, local bank
methods and US bank debit. Kirki eCommerce has no Braintree gateway, so a merchant with a Braintree
account cannot take any of these payments in the store. A Braintree add-on fills this gap with the
bKash, SSLCommerz and Amazon Pay standard (`payment-gateway` skill), and lets each shopper use every
method that the merchant's account and the shopper's browser allow.

## What Changes

- Add a new gateway plugin, `payments/kirki-braintree`, on the Braintree GraphQL API.
- After "Place order", show one payment dialog built with the Braintree JavaScript SDK
  (`braintree-web` 3.x). The dialog shows each live Braintree method that the merchant's account
  has turned on and that works in the shopper's browser, country and currency:
  - cards in Braintree Hosted Fields, with 3D Secure when the account has it;
  - PayPal and PayPal Pay Later;
  - Venmo (US);
  - Apple Pay and Google Pay;
  - local payment methods: iDEAL, Bancontact, BLIK, EPS, Przelewy24, MyBank and GrabPay;
  - ACH Direct Debit (US bank accounts, USD) with the Braintree mandate text and an instant network
    check of the account.
  Card and bank data never touch the store. The Drop-in UI is not used, because Braintree deprecated
  it (unsupported from late 2027). Visibility is automatic; there is no per-method switch.
- Start a payment with no core change: `pay()` returns an `HTML` action with the dialog, the
  Braintree client script and the add-on's checkout script and stylesheet. The checkout script loads
  only the Braintree components that the shopper can use, with pinned versions and SRI hashes.
- Charge on the server: the dialog posts the one-time payment method nonce to the gateway's webhook
  URL. The store charges the order amount with capture, with an idempotency key that allows one
  charge per payment attempt, and redirects the shopper with a 303.
- Mark an order paid only after Braintree reports a captured transaction whose amount, currency
  and order reference match the order. A local bank payment stays unpaid until the shopper
  completes it at the bank and the store charges it; an ACH payment stays unpaid until Braintree
  reports the money settled. The charge answer, signed webhooks and scheduled checks use this one
  path, under the order lock.
- Verify Braintree webhooks (`bt_signature`, `bt_payload`) and use them for local payment methods
  (`local_payment_completed`, `_funded`, `_reversed`, `_expired`) and ACH settlement
  (`transaction_settled`, `transaction_settlement_declined`). A webhook is only a hint: the store
  reads the transaction again from the API.
- Declare the accepted currencies from the merchant accounts on the Braintree account (cached),
  and choose the merchant account by the order currency. Send amounts at each currency's own scale.
- Send admin refunds to Braintree: a full refund reverses the transaction (void before settlement,
  refund after); a partial refund needs a settled transaction. Use a deterministic idempotency key,
  keep each refund pending, and complete it from a scheduled refund check or a settlement webhook.
- Record the PayPal transaction fee as the payment provider fee when Braintree reports it.
- Add unit tests with fake HTTP, `docs/braintree.md`, API collection entries, a currency row in
  `docs/payments.md`, and updates to the `payment-gateway` skill.

Out of scope: SEPA Direct Debit (Braintree pilot merchants only), Fastlane (an email-first checkout
that does not fit after "Place order"), the discontinued Click to Pay, Samsung Pay, Visa Checkout
and Masterpass, local methods without documented client parameters (MB WAY, BANCOMAT Pay,
Multibanco, OXXO, Swish, Trustly, Pay Upon Invoice) until a sandbox check confirms them, ACH
micro-transfer verification, saved payment methods for shoppers, subscriptions,
authorize-now-capture-later, Level 2/3 data, dynamic descriptors, a per-method on/off setting, a
second attempt on the same order after a server-side decline, and dispute handling.

## Capabilities

### New Capabilities

- `braintree-payment-gateway`: Braintree settings, merchant account and currency lookup, method
  availability, the payment dialog for every supported method, the server charge, payment
  confirmation and settlement (instant and delayed), failure handling, signed webhooks, scheduled
  payment checks, refunds and refund checks.

### Modified Capabilities

None. The gateway follows the existing `payment-processing-integrity`, `gateway-currency-support`
and `payment-providers` requirements, and applies the rule of `payment-webhook-authentication`
(no unverified webhook changes an order) to its own webhooks.

## Impact

- **New code:** `payments/kirki-braintree/` (plugin file, `composer.json`, `CHANGELOG.md`,
  `assets/logo.svg`, `assets/checkout.js`, `assets/checkout.css`, `src/`).
- **Core code:** no change. The gateway uses the existing `PaymentProvider` contract, the
  `kirki_ecommerce_payment_providers` filter, the `payment/webhook/{provider_id}` routes, the
  `HTML` payment action and the storefront script runner, the framework queue and cache, and
  `OrderManager::update_refund` and `set_payment_provider_fee`.
- **Minimum core version:** `Requires Kirki eCommerce: 1.0.1`, the same as the other new gateways.
- **Front-end output:** new CSS classes with the `kecom-braintree-` prefix and one new JS global
  (`kirkiBraintreeCheckout`). Both are new, so no released surface changes.
- **Tests:** new `tests/Unit/Payment/BraintreeTest.php`, `BraintreeClientTest.php` and
  `BraintreeWebhookTest.php`, and a new case in `tests/Integration/ConcurrencySafetyTest.php`.
- **Docs:** new `docs/braintree.md`, a new row in `docs/payments.md`, and new
  `docs/ecommerce/online-payments/` collection entries.
- **Skill:** `.claude/skills/payment-gateway/` gets the new patterns (one dialog with many methods,
  lazy component loading, the form-in-markup trap, GraphQL errors with HTTP 200, `apiRequestKey`
  idempotency, delayed settlement with webhooks).
- **External systems:** Braintree GraphQL API, `js.braintreegateway.com` scripts, the PayPal
  JavaScript SDK (loaded by the Braintree PayPal component), Google `pay.js`, and Apple Pay in
  Safari. No sandbox call has been made yet. The docs are silent on several points (which nonce
  types `chargePaymentMethod` accepts, the idempotency key format, 3D Secure for Google Pay cards,
  local method refunds, whether ACH needs a Braintree customer), so the tasks include sandbox checks.
- **Merchant setup outside the store:** a webhook URL in the Braintree Control Panel (needed for
  local methods and ACH), a linked PayPal business account (PayPal, Pay Later, local methods), the
  Apple Pay domain registration and Braintree's domain association file on the web server, a Google
  merchant ID for live Google Pay, and Venmo and ACH approval by Braintree.
- **Dependencies:** no new Composer or npm package. The official `braintree/braintree_php` SDK is
  not used: it uses the XML API, and it is not prefixed, so a copy in another plugin (for example
  the WooCommerce Braintree plugin) can load first.
- **Input needed:** sandbox credentials (with PayPal linked, and Venmo, ACH, Apple Pay and Google
  Pay turned on where the sandbox allows it) for the manual checks, and the Braintree logo SVG for
  `assets/logo.svg`.
