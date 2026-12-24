## Why

Billplz is a common payment gateway in Malaysia (FPX online banking, cards and e-wallets). Kirki
eCommerce has no gateway for it, so a Malaysian store cannot take payments through its Billplz
account.

## What Changes

- Add a new gateway plugin, `payments/kirki-ecommerce-billplz`, on the Billplz **Bill API (v3)** with
  the **hosted bill page**: the store creates a bill, and the shopper pays on the page at the bill's
  `url`. Card and bank data never touch the store.
- Start a payment with no core change: `pay()` returns a `REDIRECT` action to the bill `url`
  (pattern A of the `payment-gateway` skill, as SSLCommerz, Mercado Pago and Revolut).
- Add a thin API client on the framework `Http`: HTTP Basic with the secret key, our own
  `User-Agent`, form body. No SDK: Billplz has no maintained PHP SDK that we can rely on.
- Mark an order paid only after `GET /api/v3/bills/{id}` reports a `paid` bill whose id, collection
  and amount match the order. The browser return (`redirect_url`) and the callback (`callback_url`)
  both use this one path, under the order lock. Both are hints only.
- Find the order from the bill id that Billplz returns on both URLs: the id is stored with the order
  before the shopper leaves the store.
- The shopper can pay again on the bill page after a failed try, so a failed return never fails the
  order. The callback settles it when a payment succeeds later.
- No refund through the store: Billplz has no refund API for bills. `refund()` throws a clear
  message that points the merchant to the Billplz dashboard.
- Add unit tests with fake HTTP, a concurrency case, `docs/billplz.md`, API collection entries, a
  row in `docs/payments.md`, and updates to the `payment-gateway` skill.

Out of scope: refunds by API, the X Signature check (the bill query is the proof, see design
Decision 9), Payment Orders (payouts), split rules, choosing the bank on the store page
(`auto_submit`), bill SMS/email delivery, recurring payments, saved cards, and creating
collections by API.

## Capabilities

### New Capabilities

- `billplz-payment-gateway`: Billplz settings, starting a payment with a bill, the customer return,
  bill confirmation and settlement, the callback, failure handling and the refund limit.

### Modified Capabilities

None. The gateway follows the existing `payment-processing-integrity`, `gateway-currency-support`,
`payment-webhook-authentication` and `payment-providers` requirements.

## Impact

- **New code:** `payments/kirki-ecommerce-billplz/` (plugin file, `composer.json`, `CHANGELOG.md`,
  `assets/logo.svg`, `src/`).
- **Core code:** no change. The gateway uses the existing `PaymentProvider` contract, the
  `kirki_ecommerce_payment_providers` filter, the `payment/webhook/{provider_id}` routes, the
  `REDIRECT` payment action, `Order::find_by_transaction_id()` and `Order::set_transaction_id()`.
- **Stored data:** only the add-on's own settings option (`billplz`) and the order payment metadata
  that every gateway writes. No table, column or core option changes.
- **Minimum core version:** `Requires Kirki eCommerce: 1.0.1`, as the other new gateways.
- **Tests:** new `tests/Unit/Payment/BillplzTest.php` and `BillplzClientTest.php`, and a new case in
  `tests/Integration/ConcurrencySafetyTest.php`.
- **Docs:** new `docs/billplz.md`, a new row in `docs/payments.md`, and new
  `docs/ecommerce/online-payments/` collection entries.
- **Skill:** `.claude/skills/payment-gateway/` gets what this gateway teaches (see design).
- **External systems:** Billplz API (`www.billplz.com`, `www.billplz-sandbox.com`). No call has been
  made yet; the tasks include sandbox checks for every point the docs leave open.
- **Dependencies:** no new Composer or npm package.
- **Input needed:** the official Billplz logo SVG (not given yet), and the sandbox secret key and
  collection id for the manual checks. Never put them in a file in the repo.
