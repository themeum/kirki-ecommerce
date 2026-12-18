## Why

PayHere is the main online payment gateway in Sri Lanka (cards, HelaPay, mobile wallets). Kirki
eCommerce has no gateway for it, so a Sri Lankan store cannot take payments through its PayHere
account.

## What Changes

- Add a new gateway plugin, `payments/kirki-ecommerce-payhere`, on the PayHere **Checkout API**
  (hosted payment page). The store sends a signed HTML form to PayHere, and the shopper pays on the
  PayHere page. Card and wallet data never touch the store. This is pattern C of the `payment-gateway`
  skill (signed form post, as PayFast and Redsys): `pay()` returns an `HTML` action with one form.
- Sign the form with the PayHere `hash` (`MD5` of merchant id, order id, amount, currency and the
  `MD5` of the merchant secret). Build it on the server only.
- Settle an order from the PayHere **payment notification** (`notify_url`). Verify its `md5sig`
  with `hash_equals`, then check merchant id, attempt id, amount and currency before the order is
  paid, once, under the order lock. The browser return carries no payment state, so it never changes
  an order.
- Use the attempt id as the PayHere `order_id` (`<order id>-<random hex>`), so a second try cannot
  match the first and the notification finds the order.
- Refund through the PayHere **Refund API** (OAuth with an App ID and App Secret), in full or in part
  (`amount`), as the other gateways do. PayHere can refund **card payments only**, so a wallet payment
  is refused with a clear message. PayHere sends no refund notification, so the refund stays pending
  and a refund check job reads the **Retrieval API** until the payment is `REFUNDED`.
- Work around the PayHere `Referer` rule without a core change: the checkout page is served with
  `Referrer-Policy: no-referrer`, so the payment form carries a small constant script that sets the
  referrer policy to `origin` before the form is posted.
- Add unit tests with fake HTTP, a concurrency case, `docs/payhere.md`, API collection entries, a row
  in `docs/payments.md`, and updates to the `payment-gateway` skill.

Out of scope: the on-site popup (`payhere.js`), Hold on Card (Authorize and Capture), recurring
payments and subscriptions, saved cards (Charging API and Preapproval), line items on the PayHere
page, the `payment_method` shortcut, chargeback handling beyond a critical log, and a check job for a
lost payment notification (PayHere documents no retry rule, see design).

## Capabilities

### New Capabilities

- `payhere-payment-gateway`: PayHere settings, starting a payment with a signed form, the customer
  return, the payment notification and its settlement, failure handling, and refunds.

### Modified Capabilities

None. The gateway follows the existing `payment-processing-integrity`, `gateway-currency-support`,
`payment-webhook-authentication` and `payment-providers` requirements.

## Impact

- **New code:** `payments/kirki-ecommerce-payhere/` (plugin file, `composer.json`, `CHANGELOG.md`,
  `assets/logo.svg`, `src/`).
- **Core code:** no change. The gateway uses the existing `PaymentProvider` contract, the
  `kirki_ecommerce_payment_providers` filter, the `payment/webhook/{provider_id}` routes, the `HTML`
  payment action, `Order::set_transaction_id()` and the queue.
- **Stored data:** only the add-on's own settings option (`payhere`) and the order payment metadata that
  every gateway writes. No table, column or core option changes. No token is stored.
- **Minimum core version:** `Requires Kirki eCommerce: 1.0.1`, as the other new gateways.
- **Tests:** new `tests/Unit/Payment/PayhereTest.php`, `PayhereClientTest.php` and
  `PayhereSignatureTest.php`, and a new case in `tests/Integration/ConcurrencySafetyTest.php`.
- **Docs:** new `docs/payhere.md`, a new row in `docs/payments.md`, and new
  `docs/ecommerce/online-payments/` collection entries.
- **Skill:** `.claude/skills/payment-gateway/` gets what this gateway teaches (see design).
- **External systems:** PayHere (`www.payhere.lk`, `sandbox.payhere.lk`). The live docs (updated 4 Sep
  2026) were read in a browser. No call has been made yet. The tasks include sandbox checks for every
  point the docs leave open. Live refunds also need the server IP allow-listed by PayHere.
- **Dependencies:** no new Composer or npm package. PayHere has no maintained official PHP SDK.
- **Input needed:** the official PayHere logo as `assets/logo.svg` (not given yet; the task stays open
  until the user gives it), and PayHere **sandbox** credentials (Merchant ID, Merchant Secret, and an
  App ID and App Secret) for the manual checks. Never put them in a file in the repo. The `Referer`
  check needs a real browser run by the user.
