PHP test commands use the Docker runner: `bash kirki-ecommerce-test unit --filter=OmiseTest`.
The plugin code must stay compatible with PHP 7.4.

## 1. Plugin skeleton

- [x] 1.1 Create `payments/kirki-ecommerce-omise/kirki-ecommerce-omise.php` (next free `Order`, text domain `kirki-ecommerce-omise`, `Requires Plugins: kirki-ecommerce`, registration function) and `composer.json` with the `Kirki\Ecommerce\Payments\` PSR-4 autoload, modelled on `kirki-ecommerce-amazon-pay`
- [x] 1.2 Add `CHANGELOG.md` with `## 1.0.0` and `- First release.`
- [x] 1.3 Add `src/OmiseConstant.php`: API host, Omise.js URL, API version, paths, statuses, return argument values, `TIMEOUT_SECONDS`, `DEFAULT_EXCEPTION_CODE`, outcomes, the single `PAYMENT_CHECK_DELAY_SECONDS` (3600), and the refund check delays (the file now has a 5-step payment delay list that must go)
- [x] 1.4 Add `src/Omise.php`: id `omise`, admin fields (`public_key`, `secret_key`), `sanitize_settings` (`Sanitizer::TRIM`), `validate_settings` (key prefixes, test/live match), `get_client()` that checks the keys, and `supported_currencies()` from `GET /account` with the cache from design Decision 3
- [x] 1.5 Add `assets/logo.svg` from the file that the user supplies. If the file is not available, leave this task open and tell the user. Do not draw or copy a substitute
- [x] 1.6 Create `tests/Unit/Payment/OmiseTest.php` (build the provider as in `AmazonpayTest::make_provider()`). Test: id `omise`, online, mixed test/live keys rejected, account currencies, cached failure gives `[]`
- [x] 1.7 Verify: run `bash kirki-ecommerce-test unit --filter=OmiseTest`, then `npm run typecheck && npm test` from `resources/app/`

## 2. API client

- [x] 2.1 Add `src/OmiseClient.php` with `get_account`, `create_charge`, `get_charge`, `create_refund`, `get_refund`, and `list_refunds`, on the framework `Http`, with Basic auth, the `Omise-Version` header, and the timeout
- [x] 2.2 Add `OmiseRejectedException` and `OmiseUnknownResultException` and the outcome mapping from design Decision 1. Test: success, `object: error` at 400 and 401, a charge with `failure_code`, 5xx, 429, timeout, non-JSON body
- [x] 2.3 Test that the secret key and a card token do not appear in any exception message or log entry
- [x] 2.4 Verify: run `bash kirki-ecommerce-test unit --filter=OmiseTest`, then `npm run typecheck && npm test` from `resources/app/`

## 3. Starting a payment

- [x] 3.1 Add `src/OmiseTransactionBuilder.php` from design Decision 11
- [x] 3.2 Implement `Omise::pay()` and the Omise.js markup from design Decision 4: attempt token, stored metadata, escaping, form POST, close handler
- [x] 3.3 Test: attempt token format, stored metadata, escaped markup (a quote and `</script>` in the site name or UUID do not break it), zero-decimal and two-decimal amounts, missing keys, disabled gateway, unsupported currency, logged error
- [x] 3.4 Verify: run `bash kirki-ecommerce-test unit --filter=OmiseTest`, then `npm run typecheck && npm test` from `resources/app/`

## 4. Confirmation and settlement

- [x] 4.1 Implement `handle_card_submission()` from design Decision 5, with the order lookup and the `hash_equals` check before any call
- [x] 4.2 Implement `confirm()` and the locked `apply_settlement()` from design Decision 7
- [x] 4.3 Test submission: valid, wrong attempt (no HTTP call), unknown UUID, bad token pattern, order of another provider, rejected charge, unknown result, 3-D Secure redirect, immediate success, a repeat with a stored charge ID
- [x] 4.4 Test settlement: match, wrong amount, wrong currency, charge ID or attempt from another order, repeat, second charge on a settled order, cancelled order, refunded order, metadata merge, `set_transaction_id` called
- [x] 4.5 Add a case to `tests/Integration/ConcurrencySafetyTest.php`: a return and a webhook settle one payment once
- [x] 4.6 Verify: run `bash kirki-ecommerce-test unit --filter=OmiseTest`, the new integration case, then `npm run typecheck && npm test` from `resources/app/`

## 5. Return, webhook, and failure

- [x] 5.1 Implement `webhook()`, `handle_return()`, and `handle_webhook_event()` from design Decisions 6 and 8. Every path ends in a 303 or a bool, and every `Throwable` is caught and logged on the browser paths
- [x] 5.2 Test the return: success, failed, expired, pending (success page and a scheduled check), no charge ID with no HTTP call, unknown order
- [x] 5.3 Test the webhook: `charge.complete` success, a charge that is not successful, a charge of another order, a repeat, an unhandled event returns true, an unknown query result returns false
- [x] 5.4 Verify: run `bash kirki-ecommerce-test unit --filter=OmiseTest`, then `npm run typecheck && npm test` from `resources/app/`

## 6. One delayed payment check

- [x] 6.1 Change `src/OmisePaymentCheckJob.php` and `Omise::run_payment_check()` to design Decision 9: one check after 3600 seconds, no `check` counter, no further scheduling. Update the callers in `Omise.php` (card submission, return, check) to schedule it once
- [x] 6.2 Update the tests: a settled order makes no call, a late success, a different charge ID logs and stops, the delay is 3600 seconds, a still-pending or unreadable charge logs a warning and schedules nothing more, and a queue error that does not stop the payment. Remove the tests for the five delays
- [x] 6.3 Update `docs/omise.md` section 4 (step 4) and section 6: say that one check runs 1 hour after the charge, and that the webhook is the main signal
- [x] 6.4 Verify: run `bash kirki-ecommerce-test unit --filter=OmiseTest`, then `npm run typecheck && npm test` from `resources/app/`

## 7. Refunds

- [x] 7.1 Implement `Omise::refund()` from design Decision 10
- [x] 7.2 Add `src/OmiseRefundCheckJob.php` and `Omise::run_refund_check()`
- [x] 7.3 Test the refund: full, partial, rejected, unknown with a matching refund found, unknown with none found, a missing transaction ID, and the refund ID stored on the row with the row left pending
- [x] 7.4 Test the check: `closed` completes the row once, another status stays pending, a row that is not pending, a missing row, and the last check
- [x] 7.5 Verify: run `bash kirki-ecommerce-test unit --filter=OmiseTest`, then `npm run typecheck && npm test` from `resources/app/`

## 8. Docs, API examples, standards

- [x] 8.1 Write `docs/omise.md` in the structure of `docs/sslcommerz.md`: table of contents, quick start, settings (with test cards and 3-D Secure setup), requirements and limits, payment flow, refunds, troubleshooting, and "Where this differs from the official Omise plugin". State the card-only scope, the per-charge webhook, the unknown charge result, and the refund limits (15 partial refunds, 365 days)
- [x] 8.2 Add `Omise.yml` to `docs/ecommerce/online-payments/Install/`, `Edit/`, and `Set Enabled/`, modelled on the bKash files, with placeholder test values
- [x] 8.3 Check `docs/payments.md` section 6. Add a row only if the gateway declares currencies as a fixed list (it reads them from the account, so expect no change)
- [x] 8.4 Run phpcs on the new PHP files with the Docker command and a temporary copy of the config with no `payments/*` exclude, as in the skill. Fix all findings
- [x] 8.5 Run `openspec validate add-omise-payment-gateway --strict`
- [x] 8.6 Verify: run the full `bash kirki-ecommerce-test unit`, then `npm run typecheck && npm test` from `resources/app/` (Result: 1520 tests, 2 failures in the Afterpay and Clearpay "Webhook post without a return argument" tests. Both fail with no Omise code loaded, so they are not from this change. JS: typecheck and 2483 tests pass.)

## 9. Sandbox checks (manual, with the user's Omise test keys)

- [x] 9.1 In a private test store, run a success card, a 3-D Secure success, a failure card, and a closed form in a browser. Test card `4242 4242 4242 4242` works with any future expiry and CVC. 3-D Secure needs Omise support to enable it for the test account (Tested manually by the user.)
- [x] 9.2 Capture one real webhook through a tunnel (`KECOM_WEBHOOK_BASE_URL` in dev mode), and check the per-charge `webhook_endpoints` behaviour (Tested manually by the user.)
- [x] 9.3 Run a full and a partial refund, and record the refund statuses (Tested manually by the user.)
- [x] 9.4 Answer every open question in `design.md` (1 to 9). Record each answer as a "Correction during implementation" note, and change the code and `docs/omise.md` where it differs
- [x] 9.5 Update `.claude/skills/payment-gateway` with anything new
- [x] 9.6 Verify: after any code change from 9.1 to 9.5, run `bash kirki-ecommerce-test unit --filter=OmiseTest`, then `npm run typecheck && npm test` from `resources/app/`
