PHP test commands use the Docker runner: `bash kirki-ecommerce-test unit --filter=BraintreeTest`.
The plugin code must stay compatible with PHP 7.4. Each group ends with
`bash kirki-ecommerce-test unit --filter=Braintree` and `npm run typecheck && npm test` from
`resources/app/` (run `npm ci` there first in a new worktree).

## 1. Plugin skeleton and settings

- [x] 1.1 Create `payments/kirki-braintree/kirki-braintree.php` (design Decision 1: `Order: 140`, text domain `kirki-ecommerce-braintree`, `Requires Plugins: kirki-ecommerce`, `Requires Kirki eCommerce: 1.0.1`, description "Braintree payment gateway for Kirki eCommerce.") with `kirki_braintree_register_payment_provider()`, `composer.json` (PSR-4, no `require`) and `CHANGELOG.md` (`## 1.0.0`, `- First release.`); verify `composer dump-autoload` in the folder loads `Kirki\Ecommerce\Payments\Braintree`
- [x] 1.2 Add `src/BraintreeConstant.php`: hosts, `API_VERSION`, script base URL, pinned `braintree-web` 3.x version and the SRI hash of each component file, return arguments, methods, GraphQL documents, transaction status groups (captured, pending, failed, bank debit settled), refund statuses, risk decisions, rejected error classes, the local method table (Decision 9.6), the ACH mandate template, webhook kinds, field limits, `TIMEOUT_SECONDS = 30`, `DEFAULT_EXCEPTION_CODE = 0`, outcomes, `STORED_PAYMENT_FIELDS`, currency cache times, instant, delayed and refund check delays, queue names; verify the class loads in the test file (Correction: the GraphQL documents are in `src/BraintreeQuery.php`, not in the constants class; see design "Corrections during implementation".)
- [x] 1.3 Put the user's Braintree logo in `assets/logo.svg` after checking it has no script, event attribute or external reference (design Decision 19). Leave this task open until the user gives the file (Done by request of the user: the official Braintree mark, see design "Corrections during implementation".)
- [x] 1.4 Add `src/Braintree.php` with id `braintree`, admin fields (design Decision 3, with setup facts in each `description`, including the webhook URL for local methods and ACH), `sanitize_settings()`, `validate_settings()` and `get_client()` that throws on an empty credential; create `tests/Unit/Payment/BraintreeTest.php` (provider built as in `AmazonpayTest::make_provider()`) and test: id and online flag, missing `sandbox` = sandbox host, partial saves work, private key kept as typed (`TRIM`), Google merchant ID sanitized
- [x] 1.5 Start `docs/braintree.md` in the structure of `docs/amazon-pay.md` (table of contents, numbered sections) with 1. Quick start and 2. Settings: where each value is in the Braintree Control Panel, how to turn each method on (PayPal link, Venmo, Apple Pay domain and file, Google Pay and the Google merchant ID, ACH, local methods), and the webhook URL setup; verify every setting in the code has a row
- [x] 1.6 Verify: run `bash kirki-ecommerce-test unit --filter=Braintree`, then `npm run typecheck && npm test` from `resources/app/`

## 2. API client

- [x] 2.1 Add `BraintreeRejectedException` (with `error_class()` and `legacy_code()`), `BraintreeUnknownResultException`, and `src/BraintreeClient.php` on `Http` with `send()` and the named methods of design Decision 2
- [x] 2.2 Create `tests/Unit/Payment/BraintreeClientTest.php` and test: sandbox and live URLs, basic auth, `Braintree-Version`, JSON body with `query` and `variables`, timeout; success with `data`; each rejected error class; `INTERNAL`, `SERVICE_AVAILABILITY`, unknown class, HTTP 401/429/500, non-JSON body and connection error are unknown; partial `data` + `errors` is not success; each named method sends its document and variables
- [x] 2.3 Test that no exception message or log entry holds the private key, the `Authorization` header, a nonce or bank details
- [x] 2.4 Verify: run `bash kirki-ecommerce-test unit --filter=Braintree`, then `npm run typecheck && npm test` from `resources/app/`

## 3. Merchant accounts and currencies

- [x] 3.1 Implement `supported_currencies()` and the merchant account choice (design Decision 4) with `Cache` (12 h, failure 5 min, key by environment and a hash of the public key)
- [x] 3.2 Test: active accounts in two currencies, a suspended account is ignored, the default account wins for its currency, empty credentials give `[]` with no call, a failed lookup gives `[]` and is cached 5 minutes, a cached list makes no call
- [x] 3.3 Add 3. Requirements and limits to `docs/braintree.md` (one merchant account per currency, zero-decimal currencies, unsupported KWD/BHD, which method needs which country, currency and approval) and the Braintree row to the currency table in `docs/payments.md` section 6
- [x] 3.4 Verify: run `bash kirki-ecommerce-test unit --filter=Braintree`, then `npm run typecheck && npm test` from `resources/app/`

## 4. Starting a payment

- [x] 4.1 Add `src/BraintreeTransactionBuilder.php`: amount at currency scale with `Money::from_minor(...)->getAmount()`; customer details and billing address with billing → shipping → customer fallback and Braintree limits (255, postal code 9, alpha-2 country); 3D Secure customer data (ASCII names cut to 50, phone digits only, at most 25); PayPal shipping address override; local method customer data; ACH account holder data; `riskData`
- [x] 4.2 Implement `Braintree::pay()` (design Decision 6): checks and logged errors, attempt id, `set_payment_metadata`, client token, and the `HTML` action with `client.min.js` (SRI), `assets/checkout.js`, `assets/checkout.css`, the dialog markup without a `<form>`, and the inline `kirkiBraintreeCheckout(<config>)` call with the full config; add WordPress stubs to `tests/Support/StubsWordPressFunctions.php` only for new functions (`plugins_url`, `remove_accents` if used) (Correction: the markup is an empty root element; `assets/checkout.js` builds the dialog from the config with `textContent`. `BraintreeCheckout` builds the config and the markup.)
- [x] 4.3 Test: USD (`"10.50"`) and JPY (`"1000"`) amounts, attempt id format and metadata, merchant account for the currency, client token call with that account, SRI attributes, component URLs and hashes in the config, local method table filtered to the order currency, ACH mandate text with the store name, Google merchant ID and environment in the config, config escaped (a name with `</script>` and quotes), no `<form>` in the markup, no private key in the output, disabled gateway, missing credential, no account for the currency, rejected and unknown client token call (each logged)
- [x] 4.4 Verify: run `bash kirki-ecommerce-test unit --filter=Braintree`, then `npm run typecheck && npm test` from `resources/app/`

## 5. Checkout script: dialog, availability, cards

- [x] 5.1 Add `assets/checkout.css` and the dialog part of `assets/checkout.js` (design Decisions 7 and 8): dialog with labels, focus and a loading state; `client.create`; component scripts loaded in parallel with `integrity` only for the methods the configuration allows; method visibility per the Decision 7 table; "no method" message; errors shown in the dialog; the form built and submitted once in JS; Cancel to the failed page; `kecom-braintree-` class prefix only
- [x] 5.2 Add the card flow (Decision 9.1): Hosted Fields, data collector, 3D Secure only when `threeDSecureEnabled`
- [x] 5.3 Verify: lint the script with the repo's ESLint config if it covers `payments/` (otherwise `node --check assets/checkout.js`), run `bash kirki-ecommerce-test unit --filter=Braintree`, then `npm run typecheck && npm test` from `resources/app/`

## 6. Checkout script: wallets

- [x] 6.1 Add PayPal and Pay Later (Decision 9.2): `loadPayPalSDK` with `intent: 'capture'`, both buttons with `isEligible()`, shipping address override, `tokenizePayment`
- [x] 6.2 Add Venmo (Decision 9.3): USD only, `isBrowserSupported({allowNewBrowserTab: false})`, single use, desktop QR
- [x] 6.3 Add Apple Pay (Decision 9.4): availability checks, session begun in the click handler, merchant validation, `completePayment` after the nonce
- [x] 6.4 Add Google Pay (Decision 9.5): `pay.js`, environment from Sandbox Mode, Google merchant ID, `isReadyToPay`, 3D Secure for cards that are not network tokens when 3D Secure is on
- [x] 6.5 Verify: lint or `node --check assets/checkout.js`, run `bash kirki-ecommerce-test unit --filter=Braintree`, then `npm run typecheck && npm test` from `resources/app/`

## 7. Charge, confirmation and settlement

- [x] 7.1 Implement the routing of design Decision 10 and the charge path of Decision 11 for `card`, `paypal`, `venmo`, `apple_pay`, `google_pay` and `local`: argument and method check, order lookup and `hash_equals` attempt check, settled/cancelled/failed/changed-total guards, check job #0 before the charge, `chargeCreditCard` or `chargePaymentMethod` with the charge `apiRequestKey`, 303 for every outcome, every `Throwable` caught; other POSTs return `true`; other GETs return `null` (Correction: a changed order total holds the order and goes to the failed page, because no money moved.)
- [x] 7.2 Implement `confirm_transaction()` (Decision 12), the locked settlement with the PayPal fee (Decision 13) and failure (Decision 14)
- [x] 7.3 Test the charge path: valid post charges once with the stored amount and account; the mutation per method; unknown method makes no call; foreign, malformed and stale attempts make no call and go home; paid order makes no call (success page); failed and cancelled orders make no call (failed page); changed total holds the order with no call; the same `apiRequestKey` for the same attempt; no `threeDSecureAuthentication.required` is sent; an internal error still redirects
- [x] 7.4 Test confirmation: each captured status pays; `AUTHORIZED` is unknown; `PROCESSOR_DECLINED`, `GATEWAY_REJECTED`, `FAILED` fail with the message stored; validation error with an empty search leaves the order unpaid (failed page); validation error with a captured transaction in the search pays; unknown charge with an empty search goes to the success page with a critical log; wrong `orderId`; amount and currency mismatch hold; `REVIEW` pays and holds; PayPal fee in the order currency is set, in another currency only stored; cancelled order is logged, not paid; second transaction on a paid order is logged; metadata merges and holds no nonce, device data, BIN or account number; `set_transaction_id` gets the global id and replaces an `lpm:` id
- [x] 7.5 Add a case to `tests/Integration/ConcurrencySafetyTest.php`: two confirmations of one Braintree transaction settle it once, and the real constructor gives id `braintree` and an online provider
- [x] 7.6 Add 4. Payment flow to `docs/braintree.md` (the dialog, each method, the charge, decline, hold and unknown cases); verify the section matches the tests
- [x] 7.7 Verify: run `bash kirki-ecommerce-test unit --filter=Braintree`, the new integration case, then `npm run typecheck && npm test` from `resources/app/`

## 8. Local payment methods

- [x] 8.1 Add the local method flow to `assets/checkout.js` (Decision 9.6): method list from the config filtered by billing (else shipping) country, `localPayment.create` with the merchant account, `startPayment` with customer data and the fallback URL, `onPaymentStart` posts `{attempt, payment_id}` with `fetch` and calls `start()` only on success (Also: the fallback button uses a new "Return to the store" string, and the server offers no local method when the order has no customer first and last name, because `startPayment` requires them.)
- [x] 8.2 Implement the local-start POST and the fallback GET (Decision 10): attempt and payment id checks, provisional `lpm:<paymentId>` transaction id, payment id in the metadata, delayed check #0; the fallback runs one payment check and redirects to the success page
- [x] 8.3 Test: local start for a valid attempt stores the id and schedules the delayed check; a foreign attempt, a paid order and a malformed payment id are refused (400) with no change; the fallback return with a captured transaction pays, with none goes to the success page unpaid, with a bad attempt goes home; the `local` charge uses the delayed check delays
- [x] 8.4 Add the local method part of 4. Payment flow to `docs/braintree.md` (countries and currencies, the webhook requirement, the 3-hour auto-refund)
- [x] 8.5 Verify: lint or `node --check assets/checkout.js`, run `bash kirki-ecommerce-test unit --filter=Braintree`, then `npm run typecheck && npm test` from `resources/app/`

## 9. ACH Direct Debit

- [x] 9.1 Add the ACH form to `assets/checkout.js` (Decision 9.7): account fields, ownership and type, holder name prefilled, the mandate text above the button, `usBankAccount.tokenize({bankDetails, mandateText})`
- [x] 9.2 Implement the `ach` charge (Decision 11 step 6): `vaultUsBankAccount` with `NETWORK_CHECK`, the mandate and the vault `apiRequestKey`; `chargeUsBankAccount` only for a verified account; `SETTLEMENT_PENDING` gives `OUTCOME_PENDING`; delayed check delays (Correction: `vaultUsBankAccount` has no `apiRequestKey` in the schema, so the vault call sends none; the charge keeps the attempt key.)
- [x] 9.3 Test: verified account vaults then charges with `STANDARD`, `WEB` and the mandate time; an unverified account makes no charge, leaves the order unpaid and goes to the failed page; `SETTLEMENT_PENDING` keeps the order unpaid and goes to the success page; a later `SETTLED` pays; `SETTLEMENT_DECLINED` on an unpaid order fails it and on a paid order holds it with a critical log; a bank debit is detected from the transaction, not from the posted method
- [x] 9.4 Add the ACH part of 4. Payment flow to `docs/braintree.md` (mandate, network check only, about 5 business days, returns after settlement)
- [x] 9.5 Verify: lint or `node --check assets/checkout.js`, run `bash kirki-ecommerce-test unit --filter=Braintree`, then `npm run typecheck && npm test` from `resources/app/`

## 10. Webhooks

- [x] 10.1 Add `src/BraintreeWebhookVerifier.php` (design Decision 15): payload character check, `publicKey|hexHmac` pairs, HMAC-SHA1 keyed with `sha1(private_key, true)`, the trailing-newline variant, `hash_equals`, base64 and `simplexml_load_string` with `LIBXML_NONET`
- [x] 10.2 Implement the webhook path in `webhook()` for each kind in the Decision 15 table
- [x] 10.3 Create `tests/Unit/Payment/BraintreeWebhookTest.php` with payloads signed in the test: valid signature with and without the trailing newline, a pair for another public key, a changed payload, characters outside the allowed set, broken base64, XML with an external entity (not expanded), a missing SimpleXML function; `check` acknowledged; `local_payment_completed` charges the nonce once and pays; the same webhook twice charges once; a completed webhook for an unknown payment id returns `false`; `local_payment_funded`, `transaction_settled` and `transaction_settlement_declined` run the check; `local_payment_reversed` and `local_payment_expired` fail an unpaid order with no captured transaction; an unknown API result returns `false`; an unknown kind returns `true` (Correction: the verifier cases are in `BraintreeWebhookVerifierTest.php`, the handling cases in `BraintreeTest.php`; a completed webhook for an unknown payment id returns `true`, because settlement replaces the provisional id; a payload with a DOCTYPE is refused.)
- [x] 10.4 Add 5. Webhooks to `docs/braintree.md` (Control Panel setup, kinds, sandbox and live separately)
- [x] 10.5 Verify: run `bash kirki-ecommerce-test unit --filter=Braintree`, then `npm run typecheck && npm test` from `resources/app/`

## 11. Payment check job

- [x] 11.1 Add `src/BraintreePaymentCheckJob.php` and `Braintree::run_payment_check()` (design Decision 16) with the instant and delayed delays
- [x] 11.2 Test: a settled or failed order makes no call; a late captured transaction settles; a pending bank debit schedules the next check; no transaction schedules the next check and does not fail; a stale attempt stops; all instant and delayed delays; the last check logs a warning; a queue error only logs and the charge still runs
- [x] 11.3 Verify: run `bash kirki-ecommerce-test unit --filter=Braintree`, then `npm run typecheck && npm test` from `resources/app/`

## 12. Refunds

- [x] 12.1 Implement `Braintree::refund()` (design Decision 17): reverse for a full first refund, refund for a partial one, deterministic `apiRequestKey` with the UTC-hour window, refund `orderId`, unknown-result lookup in the transaction's refunds, refusal of an `lpm:` id
- [x] 12.2 Add `src/BraintreeRefundCheckJob.php` and `run_refund_check()` using `Order::update_refund`
- [x] 12.3 Test the refund: full refund calls reverse (void answer and refund answer both stay pending with the id stored); partial refund in USD and JPY; partial refund of an unsettled transaction throws the "settle first" message; rejected throws the Braintree message; unknown with a matching refund in the lookup is accepted; unknown with none throws the "check the Control Panel" message; the same key on a repeat in the same hour; a different key for a second partial refund; missing or provisional transaction id makes no call
- [x] 12.4 Test the refund check: refund `SETTLING` and `SETTLED` complete; payment `VOIDED` completes; refund failure status cancels with a warning; `SUBMITTED_FOR_SETTLEMENT` checks again; unknown result checks again; missing row; row that is not pending; the last check
- [x] 12.5 Add 6. Refunds to `docs/braintree.md` (void before settlement, partial only after settlement, ACH only after settlement, the PayPal and Venmo 180-day limit, the repeat rule and the hour window)
- [x] 12.6 Verify: run `bash kirki-ecommerce-test unit --filter=Braintree`, then `npm run typecheck && npm test` from `resources/app/`

## 13. Docs, API examples, standards, skill, packaging

- [x] 13.1 Finish `docs/braintree.md` with 7. Troubleshooting (method not shown, Apple Pay domain, webhook not received, ACH check failed) and 8. "Where this differs from the official Braintree plugin" (no SEPA, Fastlane or discontinued methods; local methods limited to the 7 documented types; no saved payment methods or vault for shoppers; no subscriptions; no deferred capture; no Level 2/3 data or dynamic descriptors; no ACH micro-transfers; no per-method settings; no dispute handling; a server decline needs a new order; currencies from merchant accounts only; ACH orders stay unpaid for days)
- [x] 13.2 Add `Braintree.yml` to `docs/ecommerce/online-payments/Install/`, `Edit/` and `Set Enabled/`, modelled on the Amazon Pay files, with placeholder sandbox values
- [x] 13.3 Update `.claude/skills/payment-gateway/`: architecture (one dialog with many methods and lazy component loading as a pattern D variant, the "no `<form>` in HTML markup" trap, an add-on script file in `assets/`, GraphQL errors with HTTP 200, a provisional transaction id for an order lookup from a webhook), research (deprecated widget check, idempotency key in the body, per-method availability flags), lifecycle (schedule the check before a server charge; one idempotency key per attempt; delayed settlement and a return after a paid order); tell the user which files changed
- [x] 13.4 Run phpcs on the new PHP files with a temporary copy of `phpcs-wporg.xml.dist` without the `payments/*` exclude, inside the php container with `php -d auto_prepend_file=bootstrap/abspath.php`; check the report lists every file; fix all findings (`ExceptionNotEscaped` gets the justified `phpcs:ignore`); delete the copy (One `ExceptionNotEscaped` finding got the project's justified `phpcs:ignore`.)
- [x] 13.5 Run `npm run build:payments` and check that the Braintree zip holds `assets/checkout.js`, `assets/checkout.css`, `assets/logo.svg` and `vendor/autoload.php`, and that `meta.json` has id `braintree`; do not publish (Run with `npm run build:payments:full`, because the local S3 catalog was not running; not published.)
- [x] 13.6 Run `openspec validate add-braintree-payment-gateway --strict`
- [x] 13.7 Verify: run the full `bash kirki-ecommerce-test unit`, then `npm run typecheck && npm test` from `resources/app/`

## 14. Sandbox checks (manual, with Braintree sandbox credentials)

- [ ] 14.1 Run a USD card payment with `4111111111111111`; confirm the dialog opens after "Place order", the client token works without a Merchant ID, the `Braintree-Version` value and the `apiRequestKey` format are accepted, a repeat with the same nonce returns the same transaction, a second nonce with the same key is refused, and the `gatewayConfiguration` keys match Decision 7. Record each difference as a "Correction during implementation" note in `design.md`
- [ ] 14.2 With 3D Secure on, run the 3D Secure test cards (frictionless success `…2701`, challenge success `…2503`, challenge fail `…2370`, not available `…2990`); with it off, run one card; record the results in the doc
- [ ] 14.3 Run a processor decline (amount 2000.00) and a gateway rejection (5001.00); confirm the order state and page for each, and the real HTTP status of an auth error
- [ ] 14.4 Run PayPal and Pay Later; confirm `chargePaymentMethod` accepts the nonce (else switch to `chargePayPalAccount`), the intent is capture, and the fee is reported
- [ ] 14.5 Run Venmo (desktop QR and mobile), Apple Pay (Safari, registered sandbox domain) and Google Pay (TEST environment, a `PAN_ONLY` card with 3D Secure on); confirm the generic charge for each nonce type Also confirm whether Google Pay needs `transactionInfo.countryCode` for EEA merchants (the config does not send it).
- [ ] 14.6 Run iDEAL and one other local method through a tunnel (`KECOM_WEBHOOK_BASE_URL` in dev mode): complete in the pop-up; close the browser at the bank and let `local_payment_completed` charge it; let one expire; confirm the payment id echo, the amount handling and the webhook payload element names
- [ ] 14.7 Run ACH with the sandbox test accounts: a verified account, a failed network check, settlement through the `transaction_settled` webhook, and a settlement decline; confirm whether `vaultUsBankAccount` needs a Braintree customer, and record it
- [ ] 14.8 Run a full refund before settlement (void), settle with `sandboxSettleTransaction`, then a partial refund and a partial refund before settlement; refund one PayPal and one local payment; confirm the refund check completes them and record the exact "not settled" error
- [ ] 14.9 If the sandbox has a second merchant account in another currency (for example EUR or JPY), run one payment in it
- [ ] 14.10 Verify: after any code change from 14.1 to 14.9, run `bash kirki-ecommerce-test unit --filter=Braintree`, then `npm run typecheck && npm test` from `resources/app/`

## Workflow follow-up

- Archive the change after the sandbox checks pass and the user approves.
- Release: first release `1.0.0`; run `npm run build:payments`, publish when the user asks.
