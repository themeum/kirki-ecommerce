## Why

Merchants in the Middle East and North Africa need a gateway that takes local cards and
payment methods (Saudi Arabia, UAE, Egypt, Oman, Jordan, Kuwait, Qatar, Iraq, Morocco).
Kirki eCommerce has no gateway for most of this region. PayTabs covers it through one hosted
payment page.

## What Changes

- Add a new gateway plugin, `payments/kirki-ecommerce-paytabs`, that uses the PayTabs PT2
  Hosted Payment Page. The customer pays on the PayTabs page and returns to the store.
- Add a thin PayTabs API client on the framework `Http`.
- Mark an order paid only after the PayTabs Query API confirms an authorised sale, and the
  cart ID, amount, and currency match the order.
- Confirm payments from the customer return and from the PayTabs webhook (per-request
  callback and dashboard IPN). PayTabs has a webhook, so there is **no scheduled check job**.
- Reject a webhook whose `Signature` header does not match.
- Send admin refunds to PayTabs, keep each accepted refund pending, and complete it from the
  refund webhook.
- Add unit tests with fake HTTP, `docs/paytabs.md`, and API collection entries.

Out of scope: the framed or managed form, own card form, saved cards and tokens, recurring
charges, authorize-then-capture, invoices, PayLinks, and scheduled payment or refund checks.

## Capabilities

### New Capabilities

- `paytabs-payment-gateway`: PayTabs settings, starting a payment, the customer return, the
  webhook, payment confirmation, hold and failure handling, and refunds.

### Modified Capabilities

None. The gateway follows the existing `payment-processing-integrity` and
`payment-webhook-authentication` requirements.

## Impact

- **New code:** `payments/kirki-ecommerce-paytabs/`.
- **Core code:** no change.
- **Tests:** new `tests/Unit/Payment/PaytabsTest.php` and `PaytabsClientTest.php`, and a new
  case in `tests/Integration/ConcurrencySafetyTest.php`.
- **Docs:** new `docs/paytabs.md` and new `docs/ecommerce/online-payments/` entries.
- **External systems:** PayTabs PT2 API. No live call has been observed yet, so the tasks
  include sandbox checks.
- **Dependencies:** no new Composer or npm package.
- **Backward compatibility:** a new add-on only. No released surface changes.
- **Input needed:** the user must supply the PayTabs logo SVG. The gateway build stops
  without `assets/logo.svg`.
