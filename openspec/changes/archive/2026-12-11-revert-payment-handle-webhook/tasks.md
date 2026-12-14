## 1. Core

- [x] 1.1 In `app/Payment/PaymentProvider.php`, delete `handle_webhook()` and `overrides_webhook()`, and restore the `webhook()` docblock and body from `HEAD~1`. Keep `has_webhook()` and the other deprecations
- [x] 1.2 Restore `app/Payment/Providers/PayPal.php` and `app/Payment/WebhookController.php` from `HEAD~1`
- [x] 1.3 Run `npm run typecheck && npm test` in `resources/app/`

## 2. Gateway plugins

- [x] 2.1 Restore from `HEAD~1` every `payments/` plugin that the commit changed, except Afterpay, Clearpay, bKash, eWAY and SSLCommerz (16 plugins)
- [x] 2.2 In Afterpay, Clearpay, eWAY and SSLCommerz, delete the forwarding `webhook()` and rename `handle_webhook()` to `webhook()`. Keep `has_webhook()`
- [x] 2.3 In the `CHANGELOG.md` of the 5 plugins, remove the `handle_webhook()` line. Keep the versions: Afterpay 1.0.1, Clearpay 1.0.1, bKash 1.0.2, eWAY 1.0.2, SSLCommerz 1.0.2
- [x] 2.4 Check that `git diff HEAD~1 --stat -- payments/` lists only these 5 plugins
- [x] 2.5 Run `npm run typecheck && npm test` in `resources/app/`

## 3. Tests

- [x] 3.1 Delete `tests/Unit/Payment/WebhookHandlerTest.php` and the `_deprecated_function` stub in `tests/Support/StubsWordPressFunctions.php`
- [x] 3.2 Change `handle_webhook()` to `webhook()` in `PayPalWebhookTest`, `BkashTest`, `BraintreeTest`, `AfterpayTest`, `ClearpayTest`, `SslcommerzTest` and `tests/Integration/EscapedOutputTest.php`. Delete the "old method name" test in `SslcommerzTest`
- [x] 3.3 Run the PHP unit tests for `tests/Unit/Payment`, `kirki-ecommerce-test integration` for `EscapedOutputTest`, and phpcs on the changed PHP files
- [x] 3.4 Run `npm run typecheck && npm test` in `resources/app/`

## 4. Docs and specs

- [x] 4.1 Delete the "Handling a webhook" subsection in section 7 of `docs/payments.md`
- [x] 4.2 In `.claude/skills/payment-gateway/` (`architecture.md`, `lifecycle.md`, `definition-of-done.md`), go back to `webhook()`. Keep the `has_webhook()` text
- [x] 4.3 Delete `openspec/specs/payment-webhook-handler/`
- [x] 4.4 Check that `git grep handle_webhook` finds matches only under `openspec/changes/`
- [x] 4.5 Run `npm run typecheck && npm test` in `resources/app/`
