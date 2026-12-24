PHP test commands use the Docker runner: `bash kirki-ecommerce-test unit --filter=Xendit`.
The plugin code must stay compatible with PHP 7.4. Each group ends with
`bash kirki-ecommerce-test unit --filter=Xendit` and `npm run typecheck && npm test` from
`resources/app/` (run `npm ci` there first in a new worktree). Build the provider in tests as
`AmazonpayTest::make_provider()` does, because `new Xendit()` needs WordPress path functions that the
Unit suite does not load. Copy structure from `payments/kirki-ecommerce-revolut` and its tests; the API
facts are in design.md "Context". No check job (design Decision 10).

## 1. Plugin skeleton and settings

- [x] 1.1 Create `payments/kirki-ecommerce-xendit/kirki-ecommerce-xendit.php` (design Decision 1: name "Kirki eCommerce Xendit", `Order: 190`, text domain `kirki-ecommerce-xendit`, `Requires Plugins: kirki-ecommerce`, `Requires Kirki eCommerce: 1.0.1`) with `kirki_ecommerce_xendit_register_payment_provider()` on native `add_action`/`add_filter`, `composer.json` (PSR-4, no `require`) and `CHANGELOG.md` (`## 1.0.0`, `- First release.`); verify `composer dump-autoload` in the folder loads `Kirki\Ecommerce\Payments\Xendit`
- [x] 1.2 Add `src/XenditConstant.php`: `VERSION`, host, paths, `REFUND_API_VERSION = '2024-11-11'`, return argument and reference patterns, webhook events, session and refund statuses, country-to-currency map, field limits, `EXPIRES_AFTER_SECONDS = 86400`, `TIMEOUT_SECONDS`, `DEFAULT_EXCEPTION_CODE`, outcomes, `STORED_PAYMENT_FIELDS`; verify the class loads in the test file
- [x] 1.3 Add `assets/logo.svg` (design Decision 12, "Corrections during implementation": the official mark supplied by the user) after checking it has no script, event attribute or external reference, and that it reads at 20×20
- [x] 1.4 Add `src/Xendit.php` with id `xendit`, the `secret_key` and `country` fields, `supported_currencies()`, `sanitize_settings()`, `validate_settings()` and `get_client()` that throws on an empty key (design Decision 2); create `tests/Unit/Payment/XenditTest.php` and test: id and online flag, one currency per country, `[]` with no country, the key keeps special characters, a country outside the list is refused, partial saves work
- [x] 1.5 Start `docs/xendit.md` in the structure of `docs/revolut.md` with 1. Quick start and 2. Settings (where the key is, test-mode key, the dashboard webhook steps); verify every setting in the code has a row
- [x] 1.6 Verify: run `bash kirki-ecommerce-test unit --filter=Xendit`, then `npm run typecheck && npm test` from `resources/app/`

## 2. API client

- [x] 2.1 Add `XenditRejectedException`, `XenditUnknownResultException`, and `src/XenditClient.php` with `create_session`, `get_session`, `create_refund`, `get_refund` on `Http` (design Decision 3)
- [x] 2.2 Create `tests/Unit/Payment/XenditClientTest.php` and test: each call's method, path and body; Basic `Authorization` and `User-Agent` on every call; `api-version` only on the refund calls; success at 200 and 201; Rejected at 400/401/403/404/409/422 with `message`, or `error_code` when no message; the 401/403 hint; Unknown at 408/429/5xx/non-JSON/connection error
- [x] 2.3 Test that no exception message or log entry holds the secret key, the `Authorization` header, or a full URL
- [x] 2.4 Verify: run `bash kirki-ecommerce-test unit --filter=Xendit`, then `npm run typecheck && npm test` from `resources/app/`

## 3. Starting a payment

- [x] 3.1 Add `src/XenditTransactionBuilder.php`: decimal amount at currency scale, description, customer with fallbacks, the E.164 phone rule and cuts, reference, return URLs, `expires_at` (design Decisions 4, 5 and 6)
- [x] 3.2 Implement `Xendit::pay()` per design Decision 6: checks and logged errors, attempt reference, `payment_link_url` check, `set_payment_metadata`, `REDIRECT`
- [x] 3.3 Test: PHP `10.50`, VND `1500` and IDR amounts; customer fallback billing → shipping → customer; field cuts; phone only in E.164; reference format and a new value each time; return URLs on pretty and plain permalinks; `expires_at` 24 h ahead; rejected create; missing `payment_session_id` or non-HTTPS URL; missing key or country (no call); wrong currency for the country (no call); disabled gateway; each error logged; no secret in the metadata
- [x] 3.4 Add 3. Requirements and limits (countries and currencies, public HTTPS site, 24-hour expiry) and the start of 4. Payment flow to `docs/xendit.md`; verify the sections match the tests
- [x] 3.5 Verify: run `bash kirki-ecommerce-test unit --filter=Xendit`, then `npm run typecheck && npm test` from `resources/app/`

## 4. Confirmation and settlement

- [x] 4.1 Implement `find_order_for_reference()` with `hash_equals` (design Decision 5) and `confirm()` with the status table and the id and reference checks (Decision 9)
- [x] 4.2 Implement the locked settlement, the metadata merge, and the locked `fail_order()` for `EXPIRED` (design Decision 9)
- [x] 4.3 Test: completed and matching (paid, transaction id = payment id); wrong amount (held once, critical log); wrong currency; no amount reported (stored values stand in); another session id; reference of another attempt; a repeat (already paid); a different transaction id on a paid order (critical log); cancelled store order (critical log, not paid); refunded order; metadata merges and does not replace; `ACTIVE` (no change); `EXPIRED` (payment failed); `EXPIRED` on a paid order (stays paid); `COMPLETED` without `payment_id` (held once, critical log, success page); `CANCELED` (not confirmed)
- [x] 4.4 Add cases to `tests/Integration/ConcurrencySafetyTest.php`: two confirmations of one session settle it once, and a refund stays pending until its webhook completes it (test the real constructor here)
- [x] 4.5 Verify: run `bash kirki-ecommerce-test unit --filter=Xendit`, the new integration cases, then `npm run typecheck && npm test` from `resources/app/`

## 5. Return and webhook

- [x] 5.1 Implement `handle_return()` (design Decision 7); every path ends in a 303 and catches every `Throwable`
- [x] 5.2 Implement `webhook()` (design Decision 8)
- [x] 5.3 Test the return: completed (success page), `ACTIVE` with the success argument (success page) and the cancel argument (failed page, no change), `EXPIRED` (failed page), unknown reference (no call, home), unknown result (success page, critical log), held payment (success page), any exception (home)
- [x] 5.4 Test the webhook: `payment_session.completed` settles; `payment_session.expired` fails the payment; an unknown event returns true with no call; a body that is not JSON returns true; an unknown reference returns true with no call; a payload session id that differs from the stored one returns true with no call; a refund-shaped reference on a session event returns true with no call; unknown result returns false; a wrong `x-callback-token` changes nothing in the result
- [x] 5.5 Finish 4. Payment flow (return is only a hint, expiry and the failed email, held payments, the lost-webhook limit) and add 6. Webhooks (dashboard steps, events, retry rule) to `docs/xendit.md`
- [x] 5.6 Verify: run `bash kirki-ecommerce-test unit --filter=Xendit`, then `npm run typecheck && npm test` from `resources/app/`

## 6. Check job

- [x] 6.1 No check job: the webhook covers paid, expired and refund states (design Decision 10). Nothing to build; confirm no `*CheckJob` class exists in the add-on

## 7. Refunds

- [x] 7.1 Implement `Xendit::refund()` with the body, reference and `py-` check (design Decision 11)
- [x] 7.2 Complete a pending refund from the refund webhook (`confirm_refund()`) using `Order::update_refund`; no refund check job
- [x] 7.3 Test the refund: full and partial in PHP and VND; `PENDING` and `SUCCEEDED` store the refund id and stay pending; `FAILED` throws; 400 and 409 throw with the Xendit message; unknown result throws the "same hour" message; the same reference on a repeat in the same hour; a new reference in the next hour and for a second partial refund; a missing or non-`py-` transaction id (no call)
- [x] 7.4 Test the refund webhook: `SUCCEEDED` completes; `FAILED` cancels with a warning; `PENDING` changes nothing; unknown result answers false; rejected read logs and answers true; missing, settled or foreign rows make no call; a second webhook does not complete twice
- [x] 7.5 Add 5. Refunds to `docs/xendit.md` (asynchronous, channel limits on partial refunds, the same-hour repeat rule)
- [x] 7.6 Verify: run `bash kirki-ecommerce-test unit --filter=Xendit`, then `npm run typecheck && npm test` from `resources/app/`

## 8. Docs, API examples, standards, skill

- [x] 8.1 Finish `docs/xendit.md` with 7. Troubleshooting (wrong key mode, currency not matching the country, local site refused, webhook not set in the dashboard, expired order) and 8. "Where this differs from the official Xendit plugin" (no embedded components, no payment method filter, no saved cards or subscriptions, no manual capture, no USD, no check job so a lost webhook is not recovered, abandoned orders fail after 24 hours, no token check)
- [x] 8.2 Add `Xendit.yml` to `docs/ecommerce/online-payments/Install/`, `Edit/` and `Set Enabled/`, modelled on the bKash files, with placeholder values only
- [x] 8.3 Add a Xendit row to the currency table in `docs/payments.md` section 6
- [x] 8.4 Update `.claude/skills/payment-gateway/`: research (a vendor may keep a legacy product next to its new one: check the vendor's migration page and that the API pages still exist; docs sites that serve `.md` text), architecture (a hosted session whose own `EXPIRED` state fails the order, as Revolut)
- [x] 8.5 Run phpcs on `payments/kirki-ecommerce-xendit` with a temporary copy of `phpcs-wporg.xml.dist` without the `payments/*` exclude, in the php container with `php -d auto_prepend_file=bootstrap/abspath.php`; check the report lists every file, fix all findings (`ExceptionNotEscaped` takes the justified `phpcs:ignore`), delete the copy
- [x] 8.6 Run `openspec validate add-xendit-payment-gateway --strict`
- [x] 8.7 Verify: run the full `bash kirki-ecommerce-test unit`, then `npm run typecheck && npm test` from `resources/app/`

## 9. Sandbox checks (manual, with a Xendit test-mode secret key)

- [ ] 9.1 Confirm the Basic auth form (key as username, empty password) with `curl` against `GET /sessions/<id>`, then through the add-on; check the `User-Agent` first if only the container fails
- [ ] 9.2 Create a session for PHP `10.50` and IDR `10000`; confirm the amount unit, whether `customer` and `items` are needed, the maximum `expires_at`, whether the response and `GET /sessions/{id}` echo `amount`, `currency` and `reference_id`, and the `payment_id` after a test payment. Record each difference as a "Correction during implementation" note in `design.md`
- [ ] 9.3 Add the webhook URL in the dashboard through a tunnel (`KECOM_WEBHOOK_BASE_URL` in dev mode); confirm `payment_session.completed` and `payment_session.expired` arrive (and in test mode), whether the expired event needs its own switch, and the `x-callback-token` header
- [ ] 9.4 Confirm the country-to-currency map: one wrong and one odd currency per country, and whether USD works
- [ ] 9.5 Full and partial refund: the create answer, its id field, the `refund.succeeded` and `refund.failed` webhooks, and the channel limits; test-mode channel limits are docs silent
- [ ] 9.6 Pay, then fail a payment on the page and pay again, and let a session expire; confirm the order is never failed by a single failed attempt
- [ ] 9.7 Verify: after any code change from 9.1 to 9.6, run `bash kirki-ecommerce-test unit --filter=Xendit`, then `npm run typecheck && npm test` from `resources/app/`

## Workflow follow-up

- Archive the change after the sandbox checks pass and the user approves.
- Release: first release `1.0.0`, `npm run build:payments` (check it lists only the new gateway), publish when the user asks.
