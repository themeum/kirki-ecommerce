PHP test commands use the Docker runner: `bash kirki-ecommerce-test unit --filter=AmazonpayTest`.
The plugin code must stay compatible with PHP 7.4. Each group ends with
`bash kirki-ecommerce-test unit --filter=Amazonpay` and `npm run typecheck && npm test` from
`resources/app/`.

## 1. Plugin skeleton and settings

- [x] 1.1 Create `payments/kirki-amazon-pay/kirki-amazon-pay.php` (design Decision 1: `Order: 130`, text domain `kirki-ecommerce-amazon-pay`, `Requires Plugins: kirki-ecommerce`, `Requires Kirki eCommerce: 1.0.1`, description "Amazon Pay payment gateway for Kirki eCommerce.") with `kirki_amazon_pay_register_payment_provider()`, `composer.json` (PSR-4, no `require`) and `CHANGELOG.md` (`## 1.0.0`); verify `composer dump-autoload` in the folder loads `Kirki\Ecommerce\Payments\Amazonpay`
- [x] 1.2 Add `src/AmazonpayConstant.php`: hosts, regions, ledger currencies, script URLs, languages, API paths, algorithm, return arguments, session and charge states, reason codes, multi-currency list, field limits, timeout, outcomes, `STORED_PAYMENT_FIELDS`, payment and refund check delays, `DEFAULT_EXCEPTION_CODE`; verify the class loads in the test file
- [x] 1.3 Copy the official acceptance mark (design Decision 15) to `assets/logo.svg` after checking it has no script, event attribute or external reference; verify `icon_url()` returns a URL in a plugin install
- [x] 1.4 Add `src/Amazonpay.php` with id `amazon-pay`, admin fields, `supported_currencies()` by region, `sanitize_settings()` and `validate_settings()` (design Decisions 3 and 4), and `get_client()` that throws on an empty credential; create `tests/Unit/Payment/AmazonpayTest.php` and test: id and online flag, currencies for each region, missing `sandbox` = sandbox, prefix and Sandbox Mode mismatch is rejected, partial saves work (The id and online flag of the real constructor are tested in `ConcurrencySafetyTest`, because `new Amazonpay()` needs WordPress path functions that the Unit suite does not load.)
- [x] 1.5 Start `docs/amazon-pay.md` in the structure of `docs/sslcommerz.md` (table of contents, numbered sections) with 1. Quick start and 2. Settings, including where each value is in Seller Central and the allowed JavaScript origins rule; verify every setting in the code has a row
- [x] 1.6 Verify: run `bash kirki-ecommerce-test unit --filter=Amazonpay`, then `npm run typecheck && npm test` from `resources/app/`

## 2. Signing and private key

- [x] 2.1 Add `src/AmazonpaySigner.php`: `normalize_key()`, canonical request, string to sign, EMSA-PSS-ENCODE with MGF1 SHA-256 and a 32-byte salt, raw RSA with `openssl_private_encrypt` and `OPENSSL_NO_PADDING`, the `authorization` header, and the payload signature for the button (design Decision 2)
- [x] 2.2 Create `tests/Unit/Payment/AmazonpaySignerTest.php` with a key generated in the test: the canonical request matches the docs example layout (sorted headers, empty query line, body hash, empty-body hash), PSS signatures verify with raw RSA plus EMSA-PSS-VERIFY, verify with `openssl dgst -sigopt rsa_padding_mode:pss -sigopt rsa_pss_saltlen:32` when the binary exists (skipped otherwise), and two signatures of one message differ (random salt)
- [x] 2.3 Test key handling: PKCS#8 and PKCS#1 keys with and without line breaks, extra spaces, a key with Windows line ends, text that is not a key, an EC key; invalid input gives a `ValidationException` on `private_key` and keeps the saved key
- [x] 2.4 Verify: run `bash kirki-ecommerce-test unit --filter=Amazonpay`, then `npm run typecheck && npm test` from `resources/app/`

## 3. API client

- [x] 3.1 Add `AmazonpayRejectedException` (with `reason_code()`) and `AmazonpayUnknownResultException`, and `src/AmazonpayClient.php` with `get_checkout_session`, `complete_checkout_session`, `get_charge`, `create_refund`, `get_refund` on `Http`, signed, with the env path rule for prefixed keys (design Decision 5)
- [x] 3.2 Test: each call's method, URL and signed headers per region and environment, the idempotency key only on `create_refund`, success at 200 and 201, Rejected at 400/403/404/409/422 with `reasonCode`, Unknown at 408/429/5xx/non-JSON/connection error
- [x] 3.3 Test that no exception message or log entry holds the private key, the signature, the `authorization` header, or a full URL
- [x] 3.4 Verify: run `bash kirki-ecommerce-test unit --filter=Amazonpay`, then `npm run typecheck && npm test` from `resources/app/`

## 4. Starting a payment

- [x] 4.1 Add `src/AmazonpayTransactionBuilder.php`: the checkout payload (design Decision 6), amounts at currency scale with `Money::from_minor(...)->getAmount()`, `merchantStoreName` cut to 50 characters, return and cancel URLs (design Decision 7)
- [x] 4.2 Implement `Amazonpay::pay()`: checks and logged errors, attempt token, `set_payment_metadata`, signed payload, and the `HTML` action with the regional script and `amazon.Pay.initCheckout`
- [x] 4.3 Test: USD, EUR (EU region), JPY (`1000`, no decimals), payload JSON in the page is the exact signed string, `sandbox` only for an unprefixed key, language from the locale and the region default, URLs on pretty and plain permalinks, the markup is escaped (a store name with `</script>` and quotes), no private key in the output, disabled gateway, missing credential, unsupported currency
- [x] 4.4 Add 4. Payment flow to `docs/amazon-pay.md` (shopper steps, the hosted page, what the store checks); verify the section matches the tests
- [x] 4.5 Verify: run `bash kirki-ecommerce-test unit --filter=Amazonpay`, then `npm run typecheck && npm test` from `resources/app/`

## 5. Return, confirmation and settlement

- [x] 5.1 Implement `handle_return()` and the POST return path in `webhook()`, order lookup and attempt check (design Decisions 7 and 8); each path ends in a 303 and catches every `Throwable`
- [x] 5.2 Implement `confirm()` (design Decision 9), the locked settlement (Decision 10) and failure (Decision 11)
- [x] 5.3 Test the return: success, a session for another order, a wrong attempt token (no Complete call), a missing or malformed session id (no HTTP call), a reload of a paid order, the cancel URL (no change, failed page), unknown result goes to the success page
- [x] 5.4 Test confirmation: `Open` then Complete then `Captured`; `Completed` session; session amount mismatch (no Complete, hold); Complete `AmountMismatch`; `CheckoutSessionCanceled` with `Declined` (failed) and with `BuyerCanceled` (no change); `HardDeclined`; `InvalidCheckoutSessionStatus`; charge `Authorized` (unknown); charge `Declined`; captured amount mismatch (hold); `StopShipmentAtypicalAuth` (paid and on hold); cancelled order (logged, not paid); second charge on a paid order (logged); metadata merges and does not replace; `set_transaction_id` gets the charge id
- [x] 5.5 Add a case to `tests/Integration/ConcurrencySafetyTest.php`: two confirmations of one Amazon Pay payment settle it once
- [x] 5.6 Add the failure, cancel and hold cases to 4. Payment flow, and 3. Requirements and limits (regions, currencies, PayOnly, allowed domains) to `docs/amazon-pay.md`
- [x] 5.7 Verify: run `bash kirki-ecommerce-test unit --filter=Amazonpay`, the new integration case, then `npm run typecheck && npm test` from `resources/app/`

## 6. Payment check job

- [x] 6.1 Add `src/AmazonpayPaymentCheckJob.php` and `Amazonpay::run_payment_check()` (design Decision 12), scheduled from every unknown outcome
- [x] 6.2 Test: a settled order makes no call, a late capture settles, a failed session fails, a stale attempt stops, all five delays, the last check logs, a queue error only logs
- [x] 6.3 Verify: run `bash kirki-ecommerce-test unit --filter=Amazonpay`, then `npm run typecheck && npm test` from `resources/app/`

## 7. Refunds

- [x] 7.1 Implement `Amazonpay::refund()` with the deterministic idempotency key (design Decision 13)
- [x] 7.2 Add `src/AmazonpayRefundCheckJob.php` and `run_refund_check()` using `Order::update_refund`
- [x] 7.3 Test the refund: `RefundInitiated` stores the id and stays pending, `Refunded` completes, `Declined` throws, partial amount in JPY and USD, each rejected reason code, unknown result throws the "try again" message, the same key and body on a repeat, a different key for a second partial refund, missing charge id (Correction: `Refunded` in the create answer keeps the refund pending until the first refund check, see design "Corrections during implementation".)
- [x] 7.4 Test the refund check: `Refunded`, `Declined`, `RefundInitiated`, unknown result, missing row, row that is not pending, the last check
- [x] 7.5 Add 5. Refunds to `docs/amazon-pay.md` (async, the 10-refund limit, the repeat rule)
- [x] 7.6 Verify: run `bash kirki-ecommerce-test unit --filter=Amazonpay`, then `npm run typecheck && npm test` from `resources/app/`

## 8. Notifications

- [x] 8.1 Add `src/AmazonpayNotificationVerifier.php` (design Decision 14): certificate URL rule, cached certificate fetch with `Http` and `Cache`, SNS string to sign, SignatureVersion 1 and 2
- [x] 8.2 Implement the notification path in `webhook()`: REFUND, CHARGE, CHARGE_PERMISSION, CHARGEBACK, SubscriptionConfirmation (Correction: CHARGE and CHARGE_PERMISSION are acknowledged with no action, see design "Corrections during implementation".)
- [x] 8.3 Test with a test CA-free self-signed certificate served by the fake `Http`: valid v1 and v2 signatures, a changed message, a certificate URL on another host, `http`, a non-`.pem` path, a cached certificate (one fetch), a REFUND that completes a pending refund, a CHARGE for an unknown order (acknowledged, no change), an ignored type returns true, an unknown result returns false
- [x] 8.4 Add the IPN setup (Seller Central, sandbox and live separately) and 6. Troubleshooting to `docs/amazon-pay.md`
- [x] 8.5 Verify: run `bash kirki-ecommerce-test unit --filter=Amazonpay`, then `npm run typecheck && npm test` from `resources/app/`

## 9. Docs, API examples, standards, skill

- [x] 9.1 Finish `docs/amazon-pay.md` with 7. "Where this differs from the official Amazon Pay plugin" (no express button, no Sign in with Amazon, no PayAndShip and no payment protection claims, no deferred capture, no subscriptions, no chargeback handling, lost return leaves an unpaid order, button needed if `initCheckout` needs a gesture)
- [x] 9.2 Add `Amazon Pay.yml` to `docs/ecommerce/online-payments/Install/`, `Edit/` and `Set Enabled/`, modelled on the SSLCommerz files, with placeholder sandbox values
- [x] 9.3 Add an Amazon Pay row to the currency table in `docs/payments.md` section 6 (USD for US, JPY for JP, the 12 codes for UK and EU)
- [x] 9.4 Update `.claude/skills/payment-gateway/` (architecture: signed JS hosted checkout, request signing with own PSS, SNS notifications, gap 5 workaround for PEM keys; research: signing and key questions; lifecycle: attempt token in private metadata when the session id is unknown before return)
- [x] 9.5 Run phpcs on the new PHP files with a temporary copy of `phpcs-wporg.xml.dist` without the `payments/*` exclude; fix all findings and delete the copy (phpcs needs `php -d auto_prepend_file=bootstrap/abspath.php` in the container, or it exits silently; 5 `ExceptionNotEscaped` findings got the project's justified `phpcs:ignore`.)
- [x] 9.6 Run `openspec validate add-amazon-pay-payment-gateway --strict`
- [x] 9.7 Verify: run the full `bash kirki-ecommerce-test unit`, then `npm run typecheck && npm test` from `resources/app/`

## 10. Sandbox and go-live checks (manual, with Amazon Pay sandbox credentials)

- [ ] 10.1 In a sandbox store, run a USD payment end to end; confirm that `initCheckout` starts without a click after "Place order", the return query parameter name, and the signature is accepted. Record each difference as a "Correction during implementation" note in `design.md`
- [ ] 10.2 Run the test cards for buyer cancel (`…3064`) and decline (`…3434`), and a `BuyerCanceled` simulation; confirm where each one returns
- [ ] 10.3 Receive one real IPN through a tunnel (`KECOM_WEBHOOK_BASE_URL` in dev mode) and confirm the SNS verification
- [ ] 10.4 Run a full and a partial refund and confirm the refund check completes them
- [ ] 10.5 If an EU/UK sandbox exists, run a non-ledger currency; if a JP sandbox exists, run a JPY payment
- [ ] 10.6 Verify: after any code change from 10.1 to 10.5, run `bash kirki-ecommerce-test unit --filter=Amazonpay`, then `npm run typecheck && npm test` from `resources/app/`

## Workflow follow-up

- Archive the change after the sandbox checks pass and the user approves.
- Release: bump nothing (first release `1.0.0`), run `npm run build:payments`, publish when the user asks.
