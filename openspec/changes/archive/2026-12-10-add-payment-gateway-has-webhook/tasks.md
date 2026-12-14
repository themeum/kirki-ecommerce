## 1. Backend

- [x] 1.1 Add `public function has_webhook()` to `app/Payment/PaymentProvider.php`. It returns `true`. Add a docblock with `@since` and `@return bool`.
- [x] 1.2 Add `'has_webhook' => $this->has_webhook()` to `app/Resources/OnlinePayment/OnlinePaymentResource.php`.
- [x] 1.3 Override `has_webhook()` to return `false` in `Afterpay.php`, `Clearpay.php`, `Bkash.php`, `Eway.php` and `Sslcommerz.php` under `payments/kirki-ecommerce-*/src/`.
- [x] 1.4 Verify: run PHPCS on the changed PHP files, then `npm run typecheck && npm test` in `resources/app/`.

## 2. Admin UI

- [x] 2.1 Add `has_webhook: z.boolean().optional()` to `OnlinePaymentSchema` in `resources/app/features/settings/payment/schemas/catalog/payment.ts`, and add the field to the detail response case in `tests/schemas/catalog/payment.test.ts`.
- [x] 2.2 In `components/dialogs/online-payment-edit-dialog.tsx`, show the webhook URL alert only when `editedItem.has_webhook !== false`.
- [x] 2.3 Add a dialog test for `has_webhook` of `true`, `false` and absent.
- [x] 2.4 Verify: `npm run typecheck && npm test` in `resources/app/`, and lint the changed files.

## 3. Docs

- [x] 3.1 In `docs/payments.md`, tell gateway authors when to override `has_webhook()`.
- [x] 3.2 Verify: `npm run typecheck && npm test` in `resources/app/`.

## 4. Webhook handler in the core

- [x] 4.1 In `app/Payment/PaymentProvider.php`, add `handle_webhook()` and deprecate `webhook()` in 1.0.5, as design.md shows.
- [x] 4.2 In `app/Payment/WebhookController.php`, call `handle_webhook()` and update the docblock.
- [x] 4.3 In `app/Payment/Providers/PayPal.php`, rename `webhook()` to `handle_webhook()`, and add a deprecated `webhook()` that calls `_deprecated_function()` and forwards.
- [x] 4.4 Add PHP unit tests for a provider with only `webhook()`, one with only `handle_webhook()`, one with neither, and one whose `webhook()` calls its parent.
- [x] 4.5 Verify: PHPCS on the changed files, the PHP unit tests, then `npm run typecheck && npm test` in `resources/app/`. (Two unit tests failed before this change and still fail: the Afterpay and Clearpay "webhook post is acknowledged" tests.)

## 5. Gateway plugins

- [x] 5.1 In each of the 20 plugins under `payments/` that have `webhook()`, rename it to `handle_webhook()` and add a forwarding `webhook()` with a `@deprecated 1.0.5` tag and no `_deprecated_function()` call.
- [x] 5.2 In `tests/Unit/Payment/`, change the calls from `webhook()` to `handle_webhook()`. Add one test that a forwarding `webhook()` gives the same result.
- [x] 5.3 Verify: PHPCS on the changed files, the PHP unit and integration tests, then `npm run typecheck && npm test` in `resources/app/`. (Same two earlier unit failures as in 4.5.)

## 6. Handler docs

- [x] 6.1 In `docs/payments.md`, tell gateway authors to override `handle_webhook()`, not to call `parent::handle_webhook()`, and to keep a forwarding `webhook()` if the gateway must run on 1.0.4.
- [x] 6.2 Replace `webhook()` with `handle_webhook()` in `.claude/skills/payment-gateway/` and add the forwarding method to its instructions.
- [x] 6.3 Verify: `npm run typecheck && npm test` in `resources/app/`.
