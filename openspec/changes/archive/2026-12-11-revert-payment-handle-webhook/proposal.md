## Why

Commit `a6311911` added `handle_webhook()` and deprecated `webhook()`. We keep `webhook()` as the only webhook handler, so the new method, the forwarding code and the deprecation are not necessary. The commit is not on `origin/main` or `origin/dev`.

## What Changes

- Remove `PaymentProvider::handle_webhook()`. `webhook()` handles webhook requests again and is not deprecated.
- Move the gateway classes and PayPal back to `webhook()`.
- Put 16 gateway plugins back to the released code, version and changelog.
- Afterpay, Clearpay, bKash, eWAY and SSLCommerz keep their new patch version, because they hide the webhook URL. Their changelogs mention only that.
- Keep `has_webhook()`.
- Keep the deprecation of `validate_fields()` and `payment_fields()`.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `payment-webhook-handler`: all requirements are removed.

## Impact

- `app/Payment/` (`PaymentProvider`, `PayPal`, `WebhookController`).
- `payments/*`.
- Payment tests, `docs/payments.md`, the `payment-gateway` skill.
- No released surface changes. `webhook()` matches `origin/main` again.
