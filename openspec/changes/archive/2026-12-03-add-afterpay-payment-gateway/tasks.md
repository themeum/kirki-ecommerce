PHP test commands use the Docker runner: `bash kirki-ecommerce-test unit --filter=AfterpayTest`.
The plugin code must stay compatible with PHP 7.4. Each group ends with
`bash kirki-ecommerce-test unit --filter=Afterpay` and `npm run typecheck && npm test` from
`resources/app/`.

## 1. Plugin skeleton and settings

- [x] 1.1 Create `payments/kirki-afterpay/kirki-afterpay.php` (design Decision 1: `Order: 140`, text domain `kirki-ecommerce-afterpay`, `Requires Plugins: kirki-ecommerce`, `Requires Kirki eCommerce: 1.0.1`) with `kirki_afterpay_register_payment_provider()`, `composer.json` (PSR-4, no `require`) and `CHANGELOG.md` (`## 1.0.0`, `- First release.`); verify `composer dump-autoload` in the folder loads `Kirki\Ecommerce\Payments\Afterpay`
- [x] 1.2 Add `src/AfterpayConstant.php`: hosts, API paths, regions (currency and brand), return argument, payment statuses, error codes, field limits, timeouts, capture window, cache times, outcomes, `STORED_PAYMENT_FIELDS`, payment and refund check delays and queues, `DEFAULT_EXCEPTION_CODE`; verify the class loads in the test file
- [x] 1.3 Add `assets/logo.svg` (Afterpay) and `assets/clearpay.svg` (Clearpay) from the official files that the user gives; check that each has no script, event attribute or external reference. If the user gives no file, leave this task open and say so. Status: both files exist as vector traces of the user's reference screenshots (no script or external reference). They are not official files: replace them before release
- [x] 1.4 Add `src/Afterpay.php` with id `afterpay`, admin fields, `sanitize_settings()`, base `validate_settings()` rules, `supported_currencies()` by region, the brand title and icon (design Decision 3), and `get_client()` that throws on an empty credential; create `tests/Unit/Payment/AfterpayTest.php` (provider built as in `AmazonpayTest::make_provider()`) and test: id and online flag, currency for each region, no region = all four currencies, an unknown region counts as no region, missing `sandbox` = sandbox host, title "Clearpay" for GB and "Afterpay" otherwise, partial saves work
- [x] 1.5 Start `docs/afterpay.md` in the structure of `docs/amazon-pay.md` with 1. Quick start and 2. Settings (where credentials come from, sandbox vs live, region and brand); verify every setting in the code has a row
- [x] 1.6 Verify: run `bash kirki-ecommerce-test unit --filter=Afterpay`, then `npm run typecheck && npm test` from `resources/app/`

## 2. API client

- [x] 2.1 Add `AfterpayRejectedException` (with `error_code()` and `http_status()`), `AfterpayUnknownResultException`, and `src/AfterpayClient.php` with `get_configuration`, `create_checkout`, `capture_payment`, `get_payment_by_token`, `get_payment`, `create_refund` on `Http` (design Decision 5)
- [x] 2.2 Create `tests/Unit/Payment/AfterpayClientTest.php` and test: each call's method, host per environment, path, Basic auth header, `user-agent` format, timeouts; success at 200 and 201; Rejected at 400/401/402/404/410/412/422 with `errorCode`; Unknown at 408/409/429/5xx, empty body, non-JSON body, connection error and timeout; a 2xx body with missing fields
- [x] 2.3 Test that no exception message or log entry holds the Secret Key, the `authorization` header, or a full URL with credentials
- [x] 2.4 Verify: run `bash kirki-ecommerce-test unit --filter=Afterpay`, then `npm run typecheck && npm test` from `resources/app/`

## 3. Credential check and amount limits

- [x] 3.1 Implement the credential check in `validate_settings()` (design Decision 4) and `amount_limits()` with `Cache` (Decision 7)
- [x] 3.2 Test the save: valid credentials, 401 (error on `secret_key`, saved values unchanged), currency differs from region (error on `region`), timeout (saves and logs), no call when credentials did not change, no call when a credential is empty
- [x] 3.3 Test the limits: cached for 24 h, a failure cached for 5 min, no `minimumAmount`, total below, at, and above each limit
- [x] 3.4 Verify: run `bash kirki-ecommerce-test unit --filter=Afterpay`, then `npm run typecheck && npm test` from `resources/app/`

## 4. Starting a payment

- [x] 4.1 Add `src/AfterpayTransactionBuilder.php` (design Decision 8 step 2): amount at 2 decimals, consumer fallbacks, Contact objects only when complete, items (max 100, unit price), shipping amount, return URLs (Decision 9), field cuts
- [x] 4.2 Implement `Afterpay::pay()` (design Decision 8): checks and logged errors, Create Checkout, `https` check, `set_payment_metadata`, `REDIRECT` action
- [x] 4.3 Test: AUD, NZD, CAD and GBP payloads; with and without shipping; incomplete billing address (object left out); more than 100 items; long names cut; URLs on pretty and plain permalinks; disabled gateway; missing credential; wrong currency; total outside limits; rejected create (`invalid_object`, `unsupported_payment_type`, `unsupported_currency`) logged; unknown create; non-`https` URL; empty token
- [x] 4.4 Add 3. Requirements and limits (regions, currencies, amount limits, scheme rules and restricted goods) and 4. Payment flow to `docs/afterpay.md`; verify the sections match the tests
- [x] 4.5 Verify: run `bash kirki-ecommerce-test unit --filter=Afterpay`, then `npm run typecheck && npm test` from `resources/app/`

## 5. Return, confirmation, settlement and failure

- [x] 5.1 Implement `handle_return()` and the POST path in `webhook()`, order lookup and token check (design Decisions 9 and 10); each return ends in a 303 and catches every `Throwable`
- [x] 5.2 Implement `confirm()` (Decision 11), the locked settlement (Decision 12) and failure (Decision 13)
- [x] 5.3 Test the return: confirm success, cancel (no call, no change, failed page), `status=SUCCESS` on the cancel URL changes nothing, unknown order (home, no call), order of another provider, wrong or missing token (no call), reload of a paid order, unknown result goes to the success page, a POST without the return argument returns true
- [x] 5.4 Test confirmation: `APPROVED`; `DECLINED` (failed); 402 with a captured payment (paid); 402 with 404 (failed); 412 (no change); unknown then Payment `APPROVED`; unknown then 404 (unknown, check scheduled); amount mismatch (hold, success page); currency mismatch; token mismatch in the Payment; cancelled order (logged, not paid); second payment on a paid order (logged); metadata merges and does not replace; `set_transaction_id` gets the Afterpay order ID
- [x] 5.5 Add a case to `tests/Integration/ConcurrencySafetyTest.php`: two confirmations of one Afterpay payment settle it once; also test the real constructor (id, online flag)
- [x] 5.6 Add the failure, cancel and hold cases to 4. Payment flow in `docs/afterpay.md`
- [x] 5.7 Verify: run `bash kirki-ecommerce-test unit --filter=Afterpay`, the new integration case, then `npm run typecheck && npm test` from `resources/app/`

## 6. Payment check job

- [x] 6.1 Add `src/AfterpayPaymentCheckJob.php` and `Afterpay::run_payment_check()` (design Decision 14), scheduled only from an unknown outcome
- [x] 6.2 Test: a settled order makes no call, late `APPROVED` settles, `DECLINED` fails, 404 inside the window captures again, 404 after 180 minutes stops with no change, stale token stops, all five delays, the last check logs, a queue error only logs
- [x] 6.3 Verify: run `bash kirki-ecommerce-test unit --filter=Afterpay`, then `npm run typecheck && npm test` from `resources/app/`

## 7. Refunds

- [x] 7.1 Implement `Afterpay::refund()` with the deterministic `requestId` (design Decision 15)
- [x] 7.2 Add `src/AfterpayRefundCheckJob.php` and `run_refund_check()` using `Order::update_refund`
- [x] 7.3 Test the refund: full and partial (row stays pending, `refund_id` stored, check scheduled), `invalid_amount` and `precondition_failed` throw with Afterpay's message, unknown then refund found by `requestId` (accepted), unknown then not found (throws the "try again" message), 409, same `requestId` and body on a repeat in the same hour, a different `requestId` for a second partial refund, missing transaction id
- [x] 7.4 Test the refund check: refund found (completed), not found, unknown result, missing row, row not pending, the last check logs
- [x] 7.5 Add 5. Refunds to `docs/afterpay.md` (synchronous, up to the captured amount, the one-hour repeat rule, the 120-day scheme rule)
- [x] 7.6 Verify: run `bash kirki-ecommerce-test unit --filter=Afterpay`, then `npm run typecheck && npm test` from `resources/app/`

## 8. Docs, API examples, standards, skill

- [x] 8.1 Finish `docs/afterpay.md` with 6. Troubleshooting and 7. "Where this differs from the official Afterpay plugin" (no on-site messaging, no Express Checkout, no deferred capture, gateway not hidden by cart total, no Cash App Afterpay, no Cross Border Trade, no disputes, lost return leaves an unpaid order)
- [x] 8.2 Add `Afterpay.yml` to `docs/ecommerce/online-payments/Install/`, `Edit/` and `Set Enabled/`, copied from the bKash files, with placeholder sandbox values only
- [x] 8.3 Add an Afterpay row to the currency table in `docs/payments.md` section 6 (AUD, NZD, CAD, GBP by region)
- [x] 8.4 Update `.claude/skills/payment-gateway/` (architecture: region select that sets currency and brand, credential check on save; research: a capture that is idempotent on the checkout token; lifecycle: 402 after a capture can mean "already captured", read before failing)
- [x] 8.5 Run phpcs on the new PHP files with a temporary copy of `phpcs-wporg.xml.dist` without the `payments/*` exclude, inside the php container with the ABSPATH prepend; fix all findings and delete the copy
- [x] 8.6 Run `openspec validate add-afterpay-payment-gateway --strict`
- [x] 8.7 Verify: run the full `bash kirki-ecommerce-test unit`, then `npm run typecheck && npm test` from `resources/app/`

## 9. Sandbox checks (manual, with the user's Afterpay / Clearpay sandbox credentials)

- [ ] 9.1 In a sandbox store (AU or NZ), run a payment end to end with CVV `000`; confirm the return method and query names, the `User-Agent` is accepted, and the checkout token lifetime (`expires`). Record each difference as a "Correction during implementation" note in `design.md`
- [ ] 9.2 With a UK sandbox account, confirm the sandbox host (global host or `api.sandbox.clearpay.co.uk`) and the Clearpay brand on the hosted page
- [ ] 9.3 Run a decline (CVV `051`), a cancel, a discounted order (do items and shipping need to add up to the total?), and an order outside the limits
- [ ] 9.4 Confirm the Get Payment By Order ID path and its `refunds` list (with `requestId`), then run a full and a partial refund and confirm the refund check completes them
- [ ] 9.5 Save wrong credentials and a region that does not match the account; confirm the admin errors
- [ ] 9.6 Verify: after any code change from 9.1 to 9.5, run `bash kirki-ecommerce-test unit --filter=Afterpay`, then `npm run typecheck && npm test` from `resources/app/`

## Workflow follow-up

- Archive the change after the sandbox checks pass and the user approves.
- Afterpay certification (integration standards, customer experience, refunds) is done by the
  merchant with their Afterpay delivery manager, before live credentials are issued.
- Release: first release `1.0.0`, run `npm run build:payments`, publish when the user asks.
