## Why

Xendit is a common payment gateway in Indonesia, the Philippines, Vietnam, Thailand, Singapore and
Malaysia. Kirki eCommerce has no gateway for it, so a store with a Xendit account cannot take cards,
e-wallets, bank transfers or QR payments through it.

## What Changes

- Add a new gateway plugin, `payments/kirki-ecommerce-xendit`, on the Xendit **Payment Sessions API**
  with the hosted page (`mode: PAYMENT_LINK`): the store creates a session, and the shopper pays on
  the page at `payment_link_url`. Card data never touches the store. The older Invoice API is not
  used: Xendit calls it "legacy" and its API pages are gone from `docs.xendit.co`.
- Start a payment with no core change: `pay()` returns a `REDIRECT` action to `payment_link_url`
  (pattern A of the `payment-gateway` skill).
- Add a thin API client on the framework `Http`: HTTP Basic with the secret key, our own
  `User-Agent`. No SDK.
- Mark an order paid only after `GET /sessions/{id}` reports a `COMPLETED` session for the order's
  amount and currency. The browser return and the webhook both use this one path, under the order
  lock. A webhook is only a hint.
- Use the webhook, not a check job: Xendit sends `payment_session.completed` and
  `payment_session.expired`, and `refund.succeeded` and `refund.failed`, and retries up to six times.
  The merchant adds the store webhook URL in the Xendit dashboard (Xendit has no API for it).
- Send admin refunds (full and partial) to `POST /v3/refunds` and keep each one pending until the
  refund webhook completes it.
- Let the merchant choose the account country (Xendit requires it), which fixes the one currency of
  the gateway.

Non-goals: core changes, Xendit Invoice API, embedded components mode, saved cards and recurring
payments, product line items, manual capture, scheduled checks.

## Capabilities

### New Capabilities

- `xendit-payment-gateway`: take online payments through a Xendit account on the hosted payment page,
  confirm them from the Xendit API and webhook, and refund them from the store admin.

### Modified Capabilities

None. No core spec changes.

## Impact

- New folder `payments/kirki-ecommerce-xendit/` (plugin file, `src/` classes, `assets/logo.svg`,
  `composer.json`, `CHANGELOG.md`).
- New tests in `tests/Unit/Payment/` and one case in `tests/Integration/ConcurrencySafetyTest.php`.
- New `docs/xendit.md`, Bruno files in `docs/ecommerce/online-payments/`, a row in `docs/payments.md`.
- Small update of `.claude/skills/payment-gateway/` (a legacy product trap).
- No database change, no core change, no new released public surface.
