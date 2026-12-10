## Why

The "Edit Payment Method" dialog shows a webhook URL for every online gateway. Some gateways
receive no webhook that the merchant must set up, so the URL misleads the merchant.

The provider method that handles a webhook is named `webhook()`, which does not say that it does
work. It becomes `handle_webhook()`, next to the existing `handle_return()`.

## What Changes

- A payment provider can say whether it has a webhook, with a new `has_webhook()` method. The
  default is `true`.
- Afterpay, Clearpay, bKash, eWAY and SSLCommerz return `false`.
- The online payment detail response gets a new boolean field, `has_webhook`.
- The "Edit Payment Method" dialog hides the webhook URL when `has_webhook` is `false`.
- All other gateways, including third-party gateways, show the URL as before.
- A new provider method, `handle_webhook()`, handles webhook requests. `webhook()` is deprecated
  in 1.0.5 and stays until 2.0.0.
- A released gateway that has only `webhook()` keeps working on the new core.
- An updated gateway keeps working on Kirki eCommerce 1.0.4.
- No breaking changes. `webhook_url` stays in the response, and the endpoint keeps working.

## Capabilities

### New Capabilities

- `payment-webhook-url-visibility`: when the payment method settings show the webhook URL.
- `payment-webhook-handler`: which provider method handles a webhook, for new and released gateways.

### Modified Capabilities

None.

## Impact

- Core PHP: `app/Payment/PaymentProvider.php`, `app/Payment/WebhookController.php`,
  `app/Payment/Providers/PayPal.php`,
  `app/Resources/OnlinePayment/OnlinePaymentResource.php`.
- Gateway plugins: all 20 plugins under `payments/` that have `webhook()`. bKash changes only for
  `has_webhook()`.
- PHP extension API: `has_webhook()` and `handle_webhook()` added, `webhook()` deprecated.
- Admin UI: `resources/app/features/settings/payment/` (response schema and edit dialog).
- REST API: one added response field.
- Tests: `tests/Unit/Payment/`.
- Docs: `docs/payments.md`, `.claude/skills/payment-gateway/`.
