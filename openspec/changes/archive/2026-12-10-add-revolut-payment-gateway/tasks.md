PHP test commands use the Docker runner: `bash kirki-ecommerce-test unit --filter=Revolut`.
The plugin code must stay compatible with PHP 7.4. Each group ends with
`bash kirki-ecommerce-test unit --filter=Revolut` and `npm run typecheck && npm test` from
`resources/app/` (run `npm ci` there first in a new worktree). Build the provider in tests as
`AmazonpayTest::make_provider()` does, because `new Revolut()` needs WordPress path functions that
the Unit suite does not load. Copy structure from `payments/kirki-ecommerce-mercado-pago` and its
tests; the API facts are in design.md "Context" (OpenAPI file `merchant-2026-10-06`).

## 1. Plugin skeleton and settings

- [x] 1.1 Create `payments/kirki-ecommerce-revolut/kirki-ecommerce-revolut.php` (design Decision 1: name "Kirki eCommerce Revolut", `Order: 180`, text domain `kirki-ecommerce-revolut`, `Requires Plugins: kirki-ecommerce`, `Requires Kirki eCommerce: 1.0.1`) with `kirki_ecommerce_revolut_register_payment_provider()` on native `add_action`/`add_filter`, `composer.json` (PSR-4, no `require`) and `CHANGELOG.md` (`## 1.0.0`, `- First release.`); verify `composer dump-autoload` in the folder loads `Kirki\Ecommerce\Payments\Revolut`
- [x] 1.2 Add `src/RevolutConstant.php`: `VERSION`, live and sandbox hosts, paths, `API_VERSION = '2026-10-06'`, headers, rejected statuses, return argument, reference patterns, webhook events, order and payment states, the 27 currencies, field limits, `EXPIRE_PENDING_AFTER = 'PT12H'`, `TIMEOUT_SECONDS`, `DEFAULT_EXCEPTION_CODE`, outcomes, `STORED_PAYMENT_FIELDS`, queue names; verify the class loads in the test file
- [x] 1.3 Add `assets/logo.svg` from the user (design Decision 15) after checking it has no script, event attribute or external reference, and that it reads at 20×20. Leave this task open until the user supplies it
- [x] 1.4 Add `src/Revolut.php` with id `revolut`, the `secret_key` and `sandbox` fields, `supported_currencies()`, `sanitize_settings()`, `validate_settings()` and `get_client()` that throws on an empty key (design Decision 2); create `tests/Unit/Payment/RevolutTest.php` and test: id and online flag, the currency list, a missing `sandbox` means the sandbox host, the key keeps special characters, partial saves work
- [x] 1.5 Start `docs/revolut.md` in the structure of `docs/mercado-pago.md` with 1. Quick start and 2. Settings (where the key is, "create the key without request signing", sandbox account at `sandbox-business.revolut.com`, test cards); verify every setting in the code has a row
- [x] 1.6 Verify: run `bash kirki-ecommerce-test unit --filter=Revolut`, then `npm run typecheck && npm test` from `resources/app/`

## 2. API client

- [x] 2.1 Add `RevolutRejectedException`, `RevolutUnknownResultException`, and `src/RevolutClient.php` with `create_order`, `get_order`, `create_refund`, `list_webhooks`, `create_webhook`, `delete_webhook` on `Http` (design Decision 3)
- [x] 2.2 Create `tests/Unit/Payment/RevolutClientTest.php` and test: each call's method, host per mode, path, body; `Authorization`, `Revolut-Api-Version` and `User-Agent` on every call; `Idempotency-Key` only on `create_refund`; success at 200, 201 and 204 (delete); Rejected at 400/401/403/404/409/422 with `message`, or `code` when no message; the 401/403 hint; Unknown at 408/429/5xx/non-JSON/connection error
- [x] 2.3 Test that no exception message or log entry holds the secret key, the `Authorization` header, or a full URL
- [x] 2.4 Verify: run `bash kirki-ecommerce-test unit --filter=Revolut`, then `npm run typecheck && npm test` from `resources/app/`

## 3. Settings save and webhook registration

- [x] 3.1 Implement `Revolut::save_settings()` (design Decision 10): drop incoming `webhook_*` keys, fingerprint, keep stored fields when it is unchanged, otherwise list, delete same-URL webhooks, create, store `webhook_id`, `webhook_secret`, `webhook_fingerprint`; throw and save nothing on a rejected or unknown result
- [x] 3.2 Test: first save registers and stores the secret; a save with the same key, mode and URL makes no call; a new key, a mode change, and a new webhook URL each register again; a same-URL webhook is deleted first and another URL is kept; incoming webhook values are ignored; the enable/disable save keeps the webhook; a 401 and a 422 (10-webhook limit) throw and save nothing; no key saves with no webhook call
- [x] 3.3 Verify: run `bash kirki-ecommerce-test unit --filter=Revolut`, then `npm run typecheck && npm test` from `resources/app/`

## 4. Starting a payment

- [x] 4.1 Add `src/RevolutTransactionBuilder.php`: amount in minor units, description, customer with fallbacks and the E.164 phone rule, reference, `redirect_url`, `expire_pending_after`, line items with the sum rule and the single-line fallback, and shipping only when complete (design Decisions 6 and 8)
- [x] 4.2 Implement `Revolut::pay()` per design Decision 6: checks and logged errors, attempt reference (Decision 5), `checkout_url` check, `set_payment_metadata`, `REDIRECT`
- [x] 4.3 Test: GBP `1050`, JPY `1500`; lines that add up (product lines + shipping line, `physical`/`service` types) and lines that do not (one total line); shipping sent when complete and left out when a field is missing; phone sent only in E.164; customer fallback billing → shipping → customer; field cuts; reference format and a new value each time; `redirect_url` on pretty and plain permalinks; rejected create; missing `id` or non-HTTPS `checkout_url`; missing key (no call); disabled gateway; unsupported currency (no call); each error logged
- [x] 4.4 Add 3. Requirements and limits (currencies, public HTTPS site, 12-hour expiry) and the start of 4. Payment flow to `docs/revolut.md`; verify the sections match the tests
- [x] 4.5 Verify: run `bash kirki-ecommerce-test unit --filter=Revolut`, then `npm run typecheck && npm test` from `resources/app/`

## 5. Confirmation and settlement

- [x] 5.1 Implement `find_order_for_reference()` with `hash_equals` (design Decision 5) and `confirm()` with the state table and the id, type and reference checks (Decision 9)
- [x] 5.2 Implement the locked settlement, the metadata merge, the fee, and the locked `fail_order()` for `failed`/`cancelled` (design Decisions 9 and 11)
- [x] 5.3 Test: completed and matching (paid, transaction id = Revolut order id, fee from fees in the order currency only); wrong amount (held once, critical log); wrong currency; another Revolut order id; `type: refund`; reference of another attempt; a repeat (already paid); a different transaction id on a paid order (critical log); cancelled store order (critical log, not paid); refunded order; metadata merges and does not replace; `pending`/`processing`/`authorised` (no change); `failed` and `cancelled` (payment failed); `failed` on a paid order (stays paid); no completed payment entry (paid, no fee)
- [x] 5.4 Add cases to `tests/Integration/ConcurrencySafetyTest.php`: two confirmations of one Revolut order settle it once, and a refund stays pending until its webhook completes it (test the real constructor here)
- [x] 5.5 Verify: run `bash kirki-ecommerce-test unit --filter=Revolut`, the new integration cases, then `npm run typecheck && npm test` from `resources/app/`

## 6. Return and webhook

- [x] 6.1 Implement `handle_return()` (design Decision 7); every path ends in a 303 and catches every `Throwable`
- [x] 6.2 Implement `webhook()` with the signature check (design Decision 12)
- [x] 6.3 Test the return: completed (success page), processing (success page, no change), failed (failed page), unknown reference (no call, home), unknown result (success page, critical log), held payment (success page), any exception (home)
- [x] 6.4 Test the webhook: a valid signature from a vector built as in design Decision 12; two comma-separated signatures where the second matches; a wrong signature logs a warning and the API still decides; no stored secret means no check; `ORDER_COMPLETED` settles; `ORDER_FAILED` fails the payment; `ORDER_PAYMENT_DECLINED` returns true with no call; a refund-order reference returns true with no call; a payload `order_id` that differs from the stored one returns true with no call; a body that is not JSON returns true; unknown result returns false
- [x] 6.5 Finish 4. Payment flow (success-only return, retry on the page, expiry and the failed email, held payments) and add 6. Webhooks to `docs/revolut.md`
- [x] 6.6 Verify: run `bash kirki-ecommerce-test unit --filter=Revolut`, then `npm run typecheck && npm test` from `resources/app/`

## 7. Payment check job

- [x] 7.1 Removed by user decision: no payment check job (design Decision 13)

## 8. Refunds

- [x] 8.1 Implement `Revolut::refund()` with the body, reference and deterministic idempotency key (design Decision 14)
- [x] 8.2 Complete a pending refund from the refund-order webhook (`confirm_refund()`) using `Order::update_refund`; no refund check job
- [x] 8.3 Test the refund: full and partial in GBP and JPY; 201 `processing` stores the refund order id and stays pending; 200 with a declined payment throws with `decline_reason`; 400 declined card refund, 409 and 422 throw with the Revolut message; unknown result throws the "same hour" message; the same key on a repeat in the same hour; a new key in the next hour and for a second partial refund; a missing or non-UUID transaction id (no call)
- [x] 8.4 Test the refund webhook: `completed` completes; `failed`/`cancelled` or a declined payment cancels with a warning; `processing` changes nothing; unknown result answers false; rejected read logs and answers true; missing, settled or foreign rows and a non-UUID order id make no call
- [x] 8.5 Add 5. Refunds to `docs/revolut.md` (asynchronous, up to 2 days; several partial refunds; the same-hour repeat rule)
- [x] 8.6 Verify: run `bash kirki-ecommerce-test unit --filter=Revolut`, then `npm run typecheck && npm test` from `resources/app/`

## 9. Docs, API examples, standards, skill

- [x] 9.1 Finish `docs/revolut.md` with 7. Troubleshooting (signed key, wrong mode for the key, local site refused, 10-webhook limit, currency not enabled on the account) and 8. "Where this differs from the official Revolut plugin" (no card field or Revolut Pay button in the page, no signed keys, no manual capture, no saved cards or subscriptions, no Fast checkout, abandoned orders fail after 12 hours, no refund webhooks, old webhooks stay on a previous account)
- [x] 9.2 Add `Revolut.yml` to `docs/ecommerce/online-payments/Install/`, `Edit/` and `Set Enabled/`, modelled on the bKash files, with placeholder values only
- [x] 9.3 Add a Revolut row to the currency table in `docs/payments.md` section 6
- [x] 9.4 Update `.claude/skills/payment-gateway/`: architecture (webhook registered by API with a fingerprint and stored signing secret; Revolut as the model for an order-level final state), research (a docs site that refuses automated reads: use the official OpenAPI repository and the gateway's own plugin, and mark each fact's source), lifecycle (a gateway whose own order reaches a final failed state may fail the order from any path, unlike per-payment retry gateways)
- [x] 9.5 Run phpcs on `payments/kirki-ecommerce-revolut` with a temporary copy of `phpcs-wporg.xml.dist` without the `payments/*` exclude, in the php container with `php -d auto_prepend_file=bootstrap/abspath.php`; check the report lists every file, fix all findings (`ExceptionNotEscaped` takes the justified `phpcs:ignore`), delete the copy
- [x] 9.6 Run `openspec validate add-revolut-payment-gateway --strict`
- [x] 9.7 Verify: run the full `bash kirki-ecommerce-test unit`, then `npm run typecheck && npm test` from `resources/app/`

## 9a. Manual webhook option (user request)

- [x] 9a.1 Add the optional `webhook_secret` field; skip the registration when it has a value, and check signatures with it; the registered signing secret is stored in the same field (design "Corrections during implementation", Decisions 2 and 10)
- [x] 9a.2 Test: the admin fields, the secret keeps special characters, a manual secret saves with no webhook call, a switch from automatic to manual drops the registered fields, clearing the field registers again, the manual secret checks the signature, and the registered secret that the form sends back stays automatic
- [x] 9a.3 Update `docs/revolut.md` (settings and webhook sections) and the `Edit/Revolut.yml` example
- [x] 9a.4 Verify: run `bash kirki-ecommerce-test unit --filter=Revolut`, then `npm run typecheck && npm test` from `resources/app/`

## 10. Sandbox checks (manual, with a Revolut Business sandbox account and an unsigned secret key)

- [x] 10.1 Save the key through a tunnel (`KECOM_WEBHOOK_BASE_URL` in dev mode); confirm the webhook is registered once and a second save makes no call. Record each difference as a "Correction during implementation" note in `design.md` (Done 2026-12-10: the webhook registers through the tunnel; a second save makes no call; a forced registration deletes the old webhook and creates one. Found and fixed the `list_webhooks()` shape bug, see design.)
- [x] 10.2 Pay a GBP order with a sandbox test card; confirm the query arguments Revolut adds to `redirect_url`, that `GET /api/orders/{id}` echoes `merchant_order_data.reference`, whether `fees[]` is present, and that the order is paid (Done 2026-12-10 with one USD Google Pay payment, not a GBP card: no extra query argument, reference echoed, no `fees` field, order paid.)
- [ ] 10.3 (Not run: needs a browser with a declined test card.) Decline a card, then pay with another card on the same page; confirm the order is paid and never failed
- [x] 10.4 Confirm one real webhook: the signature format, whether the header holds more than one value, and the answer Revolut expects (retry on 400) (Done 2026-12-10: real `v1=` signature verified, answered 200. The retry after a 400 is from the official docs; it was not triggered.)
- [x] 10.5 Run a full refund and two partial refunds; confirm the refund states and the refund-order webhooks (Done 2026-12-10: partial, second partial and full refund each completed by the refund-order webhook. A declined refund was not tested.)
- [x] 10.6 Confirm the currency list against the sandbox account (create an order in a currency of the list that the account may not enable), and the error for an unsupported one (Done 2026-12-10: BGN is rejected, CLP, COP, INR, KRW, PHP and RSD are accepted, unsupported currencies get a clear error. Result: the add-on declares no currency list, see design Corrections.)
- [x] 10.7 Verify: after any code change from 10.1 to 10.6, run `bash kirki-ecommerce-test unit --filter=Revolut`, then `npm run typecheck && npm test` from `resources/app/` (Done 2026-12-10: 176 Revolut unit tests, typecheck and 2490 JS tests pass.)

## Workflow follow-up

- Archive the change after the sandbox checks pass and the user approves.
- Release: first release `1.0.0`, `npm run build:payments` (check it lists only the new gateway), publish when the user asks.
