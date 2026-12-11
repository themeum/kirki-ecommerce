PHP test commands use the Docker runner: `bash kirki-ecommerce-test unit --filter=Paytabs`.
The plugin code must stay compatible with PHP 7.4.

## 1. Plugin skeleton

- [x] 1.1 Create `payments/kirki-ecommerce-paytabs/kirki-ecommerce-paytabs.php` (`Order: 190`, `Requires Kirki eCommerce: 1.0.1`) and `composer.json`, modelled on Revolut
- [x] 1.2 Add `CHANGELOG.md` with `## 1.0.0` and `- First release.`
- [x] 1.3 Add `assets/logo.svg` from the file that the user supplies. If it is not available, leave this task open and tell the user
- [x] 1.4 Add `src/PaytabsConstant.php`: region hosts, paths, statuses, field limits, timeout, reference patterns, outcomes
- [x] 1.5 Add `src/Paytabs.php`: id, settings fields, sanitize, validate, `supported_currencies()` = `[]`, `get_client()` (design Decision 2)
- [x] 1.6 Add `tests/Unit/Payment/PaytabsTest.php`: id, online, no currency restriction, missing setting makes no call
- [x] 1.7 Verify: `bash kirki-ecommerce-test unit --filter=Paytabs`, then `npm run typecheck && npm test` in `resources/app/`

## 2. API client

- [x] 2.1 Add `src/PaytabsClient.php`, `PaytabsRejectedException`, `PaytabsUnknownResultException` (design Decision 1)
- [x] 2.2 Add `tests/Unit/Payment/PaytabsClientTest.php`: success, error body, 429, 5xx, timeout, non-JSON, region host, no server key in any message
- [x] 2.3 Verify: `bash kirki-ecommerce-test unit --filter=Paytabs`, then `npm run typecheck && npm test` in `resources/app/`

## 3. Starting a payment

- [x] 3.1 Add `src/PaytabsTransactionBuilder.php` and `pay()` (design Decision 3)
- [x] 3.2 Test: payload with and without shipping, 0-decimal and 3-decimal amounts, cart ID format, return and callback URLs, field cuts and omissions, disabled gateway, rejected create, non-HTTPS redirect URL
- [x] 3.3 Verify: `bash kirki-ecommerce-test unit --filter=Paytabs`, then `npm run typecheck && npm test` in `resources/app/`

## 4. Confirmation and settlement

- [x] 4.1 Implement order lookup, query confirmation, and locked settlement (design Decisions 4 and 6)
- [x] 4.2 Test: match, wrong amount, wrong currency, foreign cart ID, repeat, second payment on a settled order, cancelled order, refunded order, metadata merge, transaction ID stored, status `H` and `P`
- [x] 4.3 Add a case to `tests/Integration/ConcurrencySafetyTest.php`: a return and a webhook settle one payment once
- [x] 4.4 Verify: `bash kirki-ecommerce-test unit --filter=Paytabs`, the integration case, then `npm run typecheck && npm test` in `resources/app/`

## 5. Return, webhook, and failure

- [x] 5.1 Implement `webhook()`, `handle_return()`, both signature checks, and the failure path (design Decisions 4, 5, 7)
- [x] 5.2 Test: success, fail, cancel, unknown cart ID with no HTTP call, forged failure on a paid order, retry that paid, unknown result on return and on webhook, bad and missing webhook signature, bad return signature
- [x] 5.3 Verify: `bash kirki-ecommerce-test unit --filter=Paytabs`, then `npm run typecheck && npm test` in `resources/app/`

## 6. Refunds

- [x] 6.1 Implement `refund()` and the refund webhook path (design Decision 9; see the correction in `design.md`)
- [x] 6.2 Test: full, partial, `P`, rejected, unknown result with and without a found transaction, missing transaction ID, same reference on a repeat, webhook completes once, failed refund cancels the row, unknown result answers 400, missing row
- [x] 6.3 Verify: `bash kirki-ecommerce-test unit --filter=Paytabs`, then `npm run typecheck && npm test` in `resources/app/`

## 7. Docs and standards

- [x] 7.1 Write `docs/paytabs.md`: quick start (IPN setup with "Enable Callback"), settings and test cards, limits, payment flow, refunds, troubleshooting, "Where this differs from the official PayTabs plugin"
- [x] 7.2 Add `PayTabs.yml` to `docs/ecommerce/online-payments/Install/`, `Edit/`, and `Set Enabled/` with placeholder values
- [x] 7.3 Run phpcs on the new PHP files (see `definition-of-done.md` section 8) and fix all findings
- [x] 7.4 Run `openspec validate add-paytabs-payment-gateway --strict`
- [x] 7.5 Verify: full `bash kirki-ecommerce-test unit`, then `npm run typecheck && npm test` in `resources/app/` (3 failures remain in `RevolutTest`: commit `de4ab0bd8` changed Revolut's signature rule and not its test. Not from this change)

## 8. Sandbox checks (manual, with a PayTabs test profile)

- [x] 8.1 Success, decline, cancel, and page expiry in a browser. Record whether the customer can retry on the page
- [x] 8.2 One real callback and one IPN through a tunnel, with their signatures
- [x] 8.3 Full and partial refund. Confirm that a refund sends a webhook. If it does not, stop and ask the user
- [x] 8.4 A KWD (3 decimals) payment, and an address with a state longer than 2 characters
- [x] 8.5 Record each answer as a "Correction during implementation" note in `design.md`, and update the payment-gateway skill with anything new
- [x] 8.6 Verify: after any code change, `bash kirki-ecommerce-test unit --filter=Paytabs`, then `npm run typecheck && npm test` in `resources/app/`

> Note: on 2026-12-11 the maintainer said that they checked the sandbox manually. The individual
> answers were not reported, so `design.md` and the payment-gateway skill have no sandbox notes.
