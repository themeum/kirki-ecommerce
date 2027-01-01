PHP test commands use the Docker runner: `bash kirki-ecommerce-test unit --filter=Splitit`.
The plugin code must stay compatible with PHP 7.4. Each group ends with
`bash kirki-ecommerce-test unit --filter=Splitit` and `npm run typecheck && npm test` from
`resources/app/` (run `npm ci` there first in a new worktree). Build the provider in tests as
`AmazonpayTest::make_provider()` does, because `new Splitit()` needs WordPress path functions that
the Unit suite does not load. Every API fact in code must match `design.md` ("Where the facts come
from"); do not add a field that the design does not list.

## 1. Plugin skeleton and settings

- [x] 1.1 Create `payments/kirki-ecommerce-splitit/kirki-ecommerce-splitit.php` (design Decision 1: `Order: 230`, text domain `kirki-ecommerce-splitit`, `Requires Plugins: kirki-ecommerce`, `Requires Kirki eCommerce: 1.0.1`) with `kirki_ecommerce_splitit_register_payment_provider()`, `composer.json` (PSR-4, no `require`) and `CHANGELOG.md` (`## 1.0.0`, `- First release.`); verify `composer dump-autoload` in the folder loads `Kirki\Ecommerce\Payments\Splitit`
- [x] 1.2 Add `src/SplititConstant.php`: API and token hosts for sandbox and live, paths, scope `api.v4`, plan and authorization statuses, return argument and values, field limits, `TIMEOUT_SECONDS`, `DEFAULT_EXCEPTION_CODE`, outcomes, `STORED_PAYMENT_FIELDS`, the `splitit-plan:` prefix, link validity; verify the class loads in the test file
- [x] 1.3 Add `assets/logo.svg` from the user (design Decision 13) after checking it has no script, event attribute or external reference. If the user has not supplied it, leave this task open and say so; verify `icon_url()` returns a URL in a plugin install
- [x] 1.4 Add `src/Splitit.php` with id `splitit`, the four admin fields, `sanitize_settings()`, `validate_settings()`, `supported_currencies()` returning `[]`, and `get_client()` that throws on an empty client ID, secret or API key; create `tests/Unit/Payment/SplititTest.php` and test: id and online flag, no currency restriction, a missing `sandbox` value means the sandbox hosts, the secret and key keep special characters, partial saves work
- [x] 1.5 Start `docs/splitit.md` in the structure of `docs/sslcommerz.md` (table of contents, numbered sections) with 1. Quick start and 2. Settings (where each value is in the Splitit Merchant Hub, sandbox test data); verify every setting in the code has a row
- [x] 1.6 Verify: run `bash kirki-ecommerce-test unit --filter=Splitit`, then `npm run typecheck && npm test` from `resources/app/`

## 2. API client

- [x] 2.1 Add `SplititRejectedException`, `SplititUnknownResultException` and `src/SplititClient.php` with `get_token`, `create_payment_link`, `get_plan`, `create_refund` on `Http` (design Decision 3), the token cache keyed by environment and client ID under `Cache::lock()`, and the `User-Agent` and touch-point headers
- [x] 2.2 Create `tests/Unit/Payment/SplititClientTest.php` and test: each call's method, URL, Bearer and `X-Splitit-Api-Key` headers and body; the token form body; one token for two calls; a 401 drops the token and retries once; the idempotency header only on create and refund; Rejected at 4xx with the error message; Unknown at 5xx, non-JSON, timeout and connection error
- [x] 2.3 Test that no exception message or log entry holds the client secret, the API key, the token, or an `Authorization` header
- [x] 2.4 Verify: run `bash kirki-ecommerce-test unit --filter=Splitit`, then `npm run typecheck && npm test` from `resources/app/`

## 3. Starting a payment

- [x] 3.1 Add `src/SplititTransactionBuilder.php`: amount string at the currency's scale, `AutoCapture: true`, `MerchantOrderReference`, `ShopperDetails` with billing → shipping → customer fallbacks and cuts, `RedirectUrls`; no `CheckoutUrlValidity`; no optional field that the design does not list
- [x] 3.2 Implement `Splitit::pay()` per design Decision 6: checks and logged errors, attempt reference, idempotency value, `https://` check, `set_transaction_id('splitit-plan:…')`, `set_payment_metadata`, `REDIRECT`
- [x] 3.3 Test: USD `10.50`, JPY and KWD scale, payload with and without a shipping address, shopper fallback, field cuts, attempt format and a new value each time, return URLs on pretty and plain permalinks, rejected create, a checkout URL that is not HTTPS, missing credentials (no call), disabled gateway, each error logged, and an unknown create result
- [x] 3.4 Add 3. Requirements and limits and the start of 4. Payment flow to `docs/splitit.md`; verify the sections match the tests
- [x] 3.5 Verify: run `bash kirki-ecommerce-test unit --filter=Splitit`, then `npm run typecheck && npm test` from `resources/app/`

## 4. Confirmation and settlement

- [x] 4.1 Implement order lookup from the return's attempt (with `hash_equals`) and from the plan number (`find_by_transaction_id('splitit-plan:…')`), and `confirm()` with the locked settlement of design Decision 8 (outcomes, hold on a mismatch, cancelled order, repeat, metadata merge, transaction id replaced by the plan number)
- [x] 4.2 Test: match, wrong amount, wrong currency, foreign attempt, repeat, second plan on a paid order, cancelled order, refunded order, `Initializing` plan stays unpaid, metadata merge, `set_transaction_id` called with the plan number
- [x] 4.3 Add a case to `tests/Integration/ConcurrencySafetyTest.php`: two confirmations settle one payment once
- [x] 4.4 Verify: run `bash kirki-ecommerce-test unit --filter=Splitit`, then `npm run typecheck && npm test` from `resources/app/`

## 5. Return, webhook, failure

- [x] 5.1 Implement `handle_return()`, `webhook()` and the failure path of design Decisions 7, 9 and 10: always a 303 on a return, every `Throwable` logged, unknown result to the success page with a `critical` log, ignored events return `true`, an API read that fails returns `false`
- [x] 5.2 Test: success, failure, cancel, unknown attempt (no HTTP call), forged failure on a paid order, failure return with an authorized plan, unknown result goes to the success page, a plan-created webhook, an unknown plan, an ignored event (`PlanCreatedFailed`), a forged body that claims a paid state, a failing API read answers 400, and a body with no signature headers still settles through the API read
- [x] 5.3 Finish 4. Payment flow and add 6. Troubleshooting (webhook URLs in the Merchant Hub, lost webhook, held order) to `docs/splitit.md`
- [x] 5.4 Verify: run `bash kirki-ecommerce-test unit --filter=Splitit`, then `npm run typecheck && npm test` from `resources/app/`

## 6. Check job

- [x] 6.1 No check job (design Decision 11): confirm that `design.md` states the reason, and that no `SplititPaymentCheckJob` file exists; verify with `git status` and a read of the design

## 7. Refunds

- [x] 7.1 Implement `Splitit::refund()` per design Decision 12: refuse an empty or `splitit-plan:` transaction id, deterministic `ReferenceId` and idempotency value, read the plan's `Refunds[]` after an unknown result, keep the row pending and store `refund_id`
- [x] 7.2 Implement the refund-completed webhook path: find the pending row by `refund_id` (fallback `ReferenceId`), read the plan, finish once under `Cache::lock()`, no call for a done or missing row, `false` when the API gives no clear answer
- [x] 7.3 Test: full, partial, rejected, unknown, missing transaction id, `splitit-plan:` transaction id, same reference on a repeat, refund webhook outcomes (completed, failed, still open, unknown result answers 400, missing or complete row makes no call), webhook before `refund()` returns
- [x] 7.4 Add 5. Refunds to `docs/splitit.md` (asynchronous, needs the refund webhook, pending until it arrives); verify against the tests
- [x] 7.5 Verify: run `bash kirki-ecommerce-test unit --filter=Splitit`, then `npm run typecheck && npm test` from `resources/app/`

## 8. Docs, API examples, standards

- [x] 8.1 Finish `docs/splitit.md`: the last section "Where this differs from the official Splitit plugin" (design Decision 14), honest about every gap; verify the table of contents matches the headings
- [x] 8.2 Add Bruno files `docs/ecommerce/online-payments/Install/Splitit.yml`, `Edit/Splitit.yml`, `Set Enabled/Splitit.yml`, copied from the bKash files, placeholder sandbox values only; verify no real credential is in them
- [x] 8.3 Update the `payment-gateway` skill files (v4 return URLs get no arguments, the next `Order` number, reading the vendor's own WordPress.org plugin when the docs site blocks automation, the Splitit reference); verify by a read
- [x] 8.4 Run phpcs on `payments/kirki-ecommerce-splitit` with the temporary config copy described in `definition-of-done.md` group 8; verify the report lists every file and has no finding, then delete the copy
- [x] 8.5 Run `openspec validate add-splitit-payment-gateway --strict`; verify it passes
- [x] 8.6 Verify: run the full `bash kirki-ecommerce-test unit`, then `npm run typecheck && npm test` from `resources/app/`

## 9. Sandbox checks (manual, with the user's sandbox credentials)

Keep the credentials in a file outside the repo and delete it when done. Record each answer as a
"Correction during implementation" note in `design.md`.

- [ ] 9.1 Call the token endpoint and `payment-link/generate` with `curl` using the same headers as the client, then through the add-on in the container; verify both give the same result (if only the container fails, compare headers first)
- [x] 9.2 Open question 1: call with OAuth only, and with OAuth plus the API key; verify which works, and fix the `api_key` setting before release
- [ ] 9.3 Open questions 2 and 3: pay with a test card, a declined card and an abandoned page; verify the `Status` and `Authorization.Status` values, and the arguments and method of each return; update Decision 8 if the values differ
- [ ] 9.4 Open question 4: check whether the shopper can retry after a decline, and what happens at `CheckoutUrlValidity`; verify the failure rule of Decision 9
- [ ] 9.5 Open question 5: send the minimum request, then add `MerchantDetails`, `Metadata`, a phone, and a long value; verify which are needed and the limits
- [x] 9.6 Open question 7: pay in a 0-decimal, a 3-decimal and a not-enabled currency; verify the amount format and the error message
- [ ] 9.7 Open questions 6 and 8: set the two webhook URLs through a tunnel (`KECOM_WEBHOOK_BASE_URL` in dev mode), receive one real webhook of each kind, answer 400 once; verify the body shapes, that Splitit retries (docs: hourly for 24 hours), the signature headers and the key response format of the sandbox webhook host, and how the URL was set
- [x] 9.8 Open questions 9 and 10: make a full and two partial refunds, repeat one refund with the same reference; verify the idempotency header name, deduplication, the refund `Status` values, and the completed webhook
- [ ] 9.9 Update the `payment-gateway` skill with anything new (SKILL.md "Keep this skill current")

## Workflow follow-up

- Release only when the user asks: `npm run build:payments`, check that it lists only Splitit, then
  `npm run publish:payments`.
- Archive with `/opsx:archive` after the sandbox checks pass.
