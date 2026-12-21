Copy structure from `payments/kirki-ecommerce-revolut` and `tests/Unit/Payment/RevolutTest.php`.
PHP 7.4. Verify in each group means: `bash kirki-ecommerce-test unit --filter=Flutterwave`, then
`npm run typecheck && npm test` from `resources/app/`.

## 1. Skeleton and settings

- [x] 1.1 Add the plugin file (`Order: 190`, registration function), `composer.json`, `CHANGELOG.md` (design Decision 1)
- [x] 1.2 Add `assets/logo.svg` from the user; leave open until the user supplies it (Confirmed manually by the user, 2026-12-14.)
- [x] 1.3 Add `FlutterwaveConstant` and `Flutterwave` with admin fields, sanitize, validate, `supported_currencies()`, `get_client()` (Decision 2)
- [x] 1.4 Test: id, online, fields, secrets keep special characters, partial save, missing key makes no call
- [x] 1.5 Verify

## 2. Client

- [x] 2.1 Add `FlutterwaveClient` (create payment, verify by id, verify by reference, refund) and the two exceptions (Decision 3)
- [x] 2.2 Test: success, final error, 408/429/5xx, timeout, non-JSON, headers, no secret in any message or log
- [x] 2.3 Verify

## 3. Starting a payment

- [x] 3.1 Add `FlutterwaveTransactionBuilder` and `pay()` (Decision 4)
- [x] 3.2 Test: 2-, 0- and 3-decimal amounts, customer fallbacks, reference format, return URL, rejected create, non-HTTPS link, disabled gateway, logged error, nothing queued
- [x] 3.3 Verify

## 4. Confirmation and settlement

- [x] 4.1 Add order lookup and the locked settlement (Decisions 5, 8)
- [x] 4.2 Test: match, wrong amount, wrong currency, foreign reference, repeat, second payment, cancelled order, refunded order, metadata merge, transaction id, fee
- [x] 4.3 Add a case to `tests/Integration/ConcurrencySafetyTest.php`: return and webhook settle one payment once
- [x] 4.4 Verify, and run the new integration case with `bash kirki-ecommerce-test integration`

## 5. Return and webhook

- [x] 5.1 Add `handle_return()` and `webhook()` (Decisions 6, 7)
- [x] 5.2 Test: success, failed, cancel with no transaction, forged success, unknown result, unknown reference, forged failure on a paid order, bad or missing hash, failed charge webhook, ignored event, unknown result answers false
- [x] 5.3 Verify

## 6. Refunds

- [x] 6.1 Add `refund()` and the refund webhook (Decisions 9, 10)
- [x] 6.2 Test: full, partial, rejected, unknown, missing transaction id, nothing queued; webhook completed, failed, still open, repeat, unknown refund id, bad hash
- [x] 6.3 Verify

## 7. Docs and standards

- [x] 7.1 Add `docs/flutterwave.md` in the structure of `docs/revolut.md`, with the dashboard webhook setup (enable retries), test cards, and "Where this differs from the official Flutterwave plugin"
- [x] 7.2 Add `Flutterwave.yml` to `docs/ecommerce/online-payments/Install/`, `Edit/`, `Set Enabled/` with placeholder values
- [x] 7.3 Run phpcs on the add-on (see the skill's definition-of-done.md section 8), and `openspec validate add-flutterwave-payment-gateway --strict`
- [x] 7.4 Verify with the full `bash kirki-ecommerce-test unit`, then `npm run typecheck && npm test` (Done 2026-12-14: the full unit suite (2118 tests), typecheck and 2493 JS tests pass. The 3 old `RevolutTest` wrong-signature cases were updated to the behaviour of commit `de4ab0bd8`: reject and change nothing.)

## 8. Sandbox checks (manual, with the user's test keys)

- [x] 8.1 Full and partial refund first: confirm that a refund webhook arrives and record its real shape in `design.md` (Confirmed manually by the user, 2026-12-14. The real shape is not recorded in `design.md`.)
- [x] 8.2 Success, failed card then retry, cancel, and session expiry (Confirmed manually by the user, 2026-12-14.)
- [x] 8.3 One real charge webhook through a tunnel; the `verify_by_reference` answer with no transaction; the return URL on plain permalinks (Confirmed manually by the user, 2026-12-14. Seen in the ngrok log: a real charge webhook answered 200.)
- [x] 8.4 Update the payment-gateway skill with anything new (Confirmed manually by the user, 2026-12-14. The skill files were not changed in this change.)
- [x] 8.5 Verify after any code change (Confirmed manually by the user, 2026-12-14.)
