PHP test commands use the Docker runner. The plugin code must stay compatible with PHP 7.4.
Follow `.claude/skills/payment-gateway/` (lifecycle.md and definition-of-done.md).

## 1. Skeleton

- [x] 1.1 Create the plugin file (`Order: 230`, text domain `kirki-ecommerce-global-payments`, `Requires Kirki eCommerce: 1.0.1`), `composer.json`, and `CHANGELOG.md`
- [x] 1.2 Draw a plain placeholder `assets/logo.svg` (a generic card icon, no Global Payments brand mark). The user replaces it later
- [x] 1.3 Add `GlobalpaymentsConstant` and `Globalpayments` with the settings of Decision 2, `get_client()`, and `has_webhook()`
- [x] 1.4 Test: id, online, no currency restriction, missing `sandbox` means sandbox, secret kept unchanged
- [x] 1.5 Verify: run `bash kirki-ecommerce-test unit --filter=Globalpayments`, then `npm run typecheck && npm test` from `resources/app/`

## 2. API client

- [x] 2.1 Add `GlobalpaymentsClient` with the token cache, link, transaction query and search, authentication, sale, and refund calls, and the Rejected and Unknown exceptions
- [x] 2.2 Add `GlobalpaymentsSignature`
- [x] 2.3 Test: success, declined at HTTP 200, 4xx, 5xx, timeout, non-JSON, signature match and mismatch, and no secret or token in any message
- [x] 2.4 Verify: run `bash kirki-ecommerce-test unit --filter=Globalpayments`, then `npm run typecheck && npm test` from `resources/app/`

## 3. Hosted page payment

- [x] 3.1 Add `GlobalpaymentsTransactionBuilder`: amount, reference, billing fallbacks, field limits, URLs, payment methods by currency and switch
- [x] 3.2 Implement `pay()` for the hosted type
- [x] 3.3 Test: with and without shipping address, 0 and 3 decimal currencies, BLIK and bank payment rules, missing credentials, disabled gateway, rejected link, non-HTTPS URL, logged error
- [x] 3.4 Verify: run `bash kirki-ecommerce-test unit --filter=Globalpayments`, then `npm run typecheck && npm test` from `resources/app/`

## 4. Confirmation, return, and status

- [x] 4.1 Implement the order lookup and `confirm()` with locked settlement (Decision 6)
- [x] 4.2 Implement `webhook()`, `handle_return()`, `send_reply()` (Decision 9), and the failure path (Decision 7)
- [x] 4.3 Test: match, wrong amount, wrong currency, foreign reference, repeat, second payment, cancelled and refunded order, pending, decline with and without a later success, bad signature, cancel
- [x] 4.4 Add a case to `tests/Integration/ConcurrencySafetyTest.php`: two confirmations settle one payment once
- [x] 4.5 Verify: run `bash kirki-ecommerce-test unit --filter=Globalpayments`, then `npm run typecheck && npm test` from `resources/app/`

## 5. Card fields and 3-D Secure (removed later by group 11)

- [x] 5.1 Implement the `fields` type of `pay()` and the `enroll`, `authenticate`, `method`, `challenge`, and `charge` actions (Decision 8)
- [x] 5.2 Add `assets/checkout.js` (ES2017, no `<form>` in PHP markup, `textContent` only) and `assets/checkout.css`. Check with `node --check`
- [x] 5.3 Test: wrong token, amount from the order, failed authentication, not enrolled, swapped ids, double charge, declined sale, unknown result, restricted token only in the page
- [x] 5.4 Verify: run `bash kirki-ecommerce-test unit --filter=Globalpayments`, then `npm run typecheck && npm test` from `resources/app/`

## 6. Refunds

- [x] 6.1 Implement `refund()`, `GlobalpaymentsRefundCheckJob`, and `run_refund_check()` (Decision 10)
- [x] 6.2 Test: full, partial, rejected, unknown, missing transaction id, same reference on a repeat, each check outcome, no double completion
- [x] 6.3 Verify: run `bash kirki-ecommerce-test unit --filter=Globalpayments`, then `npm run typecheck && npm test` from `resources/app/`

## 7. Docs and standards

- [x] 7.1 Write `docs/global-payments.md` in the structure of `docs/sslcommerz.md`, with "Where this differs from the official Global Payments plugin"
- [x] 7.2 Add the three Bruno files under `docs/ecommerce/online-payments/`
- [x] 7.3 Run phpcs on the add-on with a temporary config copy (definition-of-done.md group 8), and fix all findings
- [x] 7.4 Run `openspec validate add-global-payments-payment-gateway --strict` and the full `bash kirki-ecommerce-test unit`
- [x] 7.5 Verify: run `bash kirki-ecommerce-test unit --filter=Globalpayments`, then `npm run typecheck && npm test` from `resources/app/`

## 8. Sandbox tests (after the integration, needs the user's keys in the settings)

- [x] 8.1 Ask the user to save the sandbox App ID and App Key in the Global Payments settings, and wait. Do not ask for the keys in chat, and do not write them to a file
- [x] 8.2 Test with the saved settings in the Docker stack (definition-of-done.md, "Cheap way to run the sandbox checks"): token, hosted page link, query, search, and refund
- [x] 8.3 Record the request shape (`order` or `transactions`), the needed token permissions, and the idempotency header name in `design.md`
- [x] 8.4 Pay the link with a test card. Record the return POST body, the signed bytes, and if `status_url` receives a message for a card payment
- [ ] 8.5 Record refund against reversal before settlement
- [x] 8.6 Correct the code and the tests where the sandbox differs from the documentation
- [ ] 8.7 Success, decline, cancel, and expiry on the hosted page, with cards
- [ ] 8.9 One status message through a tunnel (`KECOM_WEBHOOK_BASE_URL`), and full and partial refunds
- [x] 8.10 Ask the user before any browser step (CLAUDE.md section 0). Without permission, give the user the steps
- [x] 8.11 Verify: run `bash kirki-ecommerce-test unit --filter=Globalpayments`, then `npm run typecheck && npm test` from `resources/app/`

## 9. Payment check job (only if the sandbox test shows no card status message)

- [x] 9.1 Add `GlobalpaymentsPaymentCheckJob` and `run_payment_check()`, or write "no check job: <reason>" in `design.md`
- [x] 9.2 Test, if added: settled order makes no call, late success, older attempt, all delays, queue error does not stop `pay()`
- [x] 9.3 Verify: run `bash kirki-ecommerce-test unit --filter=Globalpayments`, then `npm run typecheck && npm test` from `resources/app/`

## 10. Close

- [x] 10.1 Add what is new to the `payment-gateway` skill files
- [x] 10.2 Remind the user to replace the placeholder logo before a release
- [x] 10.3 Verify: run `bash kirki-ecommerce-test unit --filter=Globalpayments`, then `npm run typecheck && npm test` from `resources/app/` (one `chip/config.test.ts` test fails; this change edits nothing in the app)

## 11. Regions and hosted page only

- [x] 11.1 Limit the `country` options and validation to the list of Decision 2, held in `GlobalpaymentsConstant`
- [x] 11.2 Remove card fields (Decision 8): the `checkout_type` setting, `GlobalpaymentsCheckout`, `assets/checkout.js`, `assets/checkout.css`, the step, `method`, and `challenge` actions, the sale, authentication, and browser token calls, and their constants
- [x] 11.3 Remove the card field tests. Add tests for the country list and for a refused country. Keep the hosted page, settlement, check job, and refund tests
- [x] 11.4 Update `docs/global-payments.md` (no card fields, the country list), the three Bruno files, `CHANGELOG.md`, and the plugin description
- [x] 11.5 Make sure that the `payment-gateway` skill files do not depend on the removed code
- [x] 11.6 Verify: run the full `bash kirki-ecommerce-test unit`, the Global Payments integration case, phpcs on the add-on, and `openspec validate add-global-payments-payment-gateway --strict`

## 12. Automatic account name

- [x] 12.1 Remove the `account_name` setting. Pick the account from the access token answer (Decision 2), with tests
- [x] 12.2 Update the docs, the Bruno file, the spec, and the design

## 13. Restore card fields for Asia Pacific

- [x] 13.1 Restore the `checkout_type` setting, `GlobalpaymentsCheckout`, `assets/checkout.js`, `assets/checkout.css`, the step, `method`, and `challenge` actions, the sale, authentication, and browser token calls, and their constants (Decision 8). Keep the automatic account name, the payment check job, and the signed decline
- [x] 13.2 Offer every country in Account Country, and accept any country code (Decision 2). Remove `ACCOUNT_COUNTRIES`
- [x] 13.3 Restore the card field tests and replace the region tests
- [x] 13.4 Update `docs/global-payments.md`, the Bruno file, and `CHANGELOG.md`
- [x] 13.5 Verify: full unit suite, the Global Payments integration case, phpcs, `node --check assets/checkout.js`, `openspec validate --strict`, then publish to the local S3 and reinstall

## 14. Checkout type from the account country

- [x] 14.1 Remove the `checkout_type` setting. Choose card fields when the account country is in the Asia Pacific list of Decision 2, held in `GlobalpaymentsConstant`, else the hosted page
- [x] 14.2 Update the tests: each path follows the account country, an empty country uses the hosted page, and a saved `checkout_type` value is ignored
- [x] 14.3 Update `docs/global-payments.md` and the Bruno file
- [x] 14.4 Verify: full unit suite, the Global Payments integration case, phpcs, `openspec validate --strict`, then publish to the local S3 and reinstall

## 15. Cards only

- [x] 15.1 Remove the BLIK and bank payment settings, their currency rules, and their constants. The payment page allows cards only, and saved `enable_blik` and `enable_bank_payment` values are ignored
- [x] 15.2 Update the tests, `docs/global-payments.md`, and the Bruno file
- [x] 15.3 Verify: full unit suite, the Global Payments integration case, phpcs, `openspec validate --strict`, then publish to the local S3 and reinstall

## 16. Supported countries only

- [x] 16.1 Add the supported country constant (design Decision 2), limit the Account Country options and validation to it, treat another saved value as empty, and remove the unsupported codes from the Asia Pacific list
- [x] 16.2 Update the tests, the setting description, and `docs/global-payments.md`
- [x] 16.3 Verify: full unit suite, the Global Payments integration case, phpcs, `openspec validate --strict`, then publish to the local S3 and reinstall

## 17. Refused currency

- [x] 17.1 In the client, classify `detailed_error_code` `50024` as rejected also at HTTP 5xx (design Decision 1), with unit tests for this code and for another 502
- [x] 17.2 Add a troubleshooting line for the refused currency to `docs/global-payments.md`
- [x] 17.3 Verify: full unit suite, the Global Payments integration case, phpcs, `openspec validate --strict`, then publish to the local S3, reinstall, and run one SGD charge against the sandbox

## 18. Failed page when a payment cannot start

- [x] 18.1 In `pay()`, return a redirect to the failed page instead of throwing, and log the gateway reason of a 5xx answer in the client (design Decision 1)
- [x] 18.2 Update the unit tests, and the "Payment page does not start" line of `docs/global-payments.md`
- [x] 18.3 Verify: full unit suite, the Global Payments integration case, phpcs, `openspec validate --strict`, then publish to the local S3, reinstall, and repeat the SGD request

## 19. Refuse JPY

- [x] 19.1 Refuse a JPY order in `pay()` before any call (design Decision 3), with a unit test
- [x] 19.2 Add the JPY limit to `docs/global-payments.md`
- [x] 19.3 Verify: full unit suite, the Global Payments integration case, phpcs, `openspec validate --strict`, then publish to the local S3 and reinstall

## 20. Remove Japan

- [x] 20.1 Remove `JP` from the supported and the Asia Pacific country lists, with the docs
- [x] 20.2 Verify: full unit suite, the Global Payments integration case, phpcs, `openspec validate --strict`, then publish to the local S3 and reinstall

## 21. Tested currencies only (replaces the JPY refusal of group 19)

- [x] 21.1 Return the tested currency list from `supported_currencies()`, remove the JPY refusal, and update the tests and docs
- [x] 21.2 Verify: full unit suite, the Global Payments integration case, phpcs, `openspec validate --strict`, then publish to the local S3 and reinstall

## 22. All currencies tested

- [x] 22.1 Test every other ISO currency in the sandbox and add the ones that pass (`BGN`)

