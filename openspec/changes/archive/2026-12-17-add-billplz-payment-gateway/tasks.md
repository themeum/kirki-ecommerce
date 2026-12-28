PHP test commands use the Docker runner: `bash kirki-ecommerce-test unit --filter=Billplz`.
The plugin code must stay compatible with PHP 7.4. Each group ends with
`bash kirki-ecommerce-test unit --filter=Billplz` and `npm run typecheck && npm test` from
`resources/app/` (run `npm ci` there first in a new worktree). Build the provider in tests as
`AmazonpayTest::make_provider()` does, because `new Billplz()` needs WordPress path functions that
the Unit suite does not load. Copy structure from `payments/kirki-ecommerce-mercado-pago` and
`payments/kirki-ecommerce-revolut` and their tests; the API facts are in design.md "Context".

## 1. Plugin skeleton and settings

- [x] 1.1 Create `payments/kirki-ecommerce-billplz/kirki-ecommerce-billplz.php` (design Decision 1: name "Kirki eCommerce Billplz", `Order: 190`, text domain, `Requires Plugins: kirki-ecommerce`, `Requires Kirki eCommerce: 1.0.1`) with `kirki_ecommerce_billplz_register_payment_provider()` on native `add_action`/`add_filter`, `composer.json` (PSR-4, no `require`) and `CHANGELOG.md` (`## 1.0.0`, `- First release.`); verify `composer dump-autoload` in the folder loads `Kirki\Ecommerce\Payments\Billplz`
- [x] 1.2 Add `src/BillplzConstant.php`: `VERSION`, live and sandbox hosts, paths, return handling, bill states, `CURRENCY = 'MYR'`, field limits, `TIMEOUT_SECONDS`, `DEFAULT_EXCEPTION_CODE`, outcomes, `STORED_PAYMENT_FIELDS`, the `billplz:` prefix; verify the class loads in the test file
- [x] 1.3 Add `assets/logo.svg` (design Decision 14) after checking it has no script, event attribute or external reference and reads at 20×20. Temporary: the official Billplz "BZ" mark from `main.billplz.com/assets/favicon/favicon.svg`; the user replaces it with their own
- [x] 1.4 Add `src/Billplz.php` with id `billplz`, the `secret_key`, `collection_id` and `sandbox` fields, `has_webhook()` false, `supported_currencies()` = `['MYR']`, `sanitize_settings()`, `validate_settings()` and `get_client()` that throws on an empty key (design Decision 2); create `tests/Unit/Payment/BillplzTest.php` and test: id and online flag, the currency list, a missing `sandbox` means the sandbox host, the key keeps special characters, partial saves work
- [x] 1.5 Start `docs/billplz.md` in the structure of `docs/mercado-pago.md` with 1. Quick start and 2. Settings (where the key and the collection are, sandbox account, FPX test banks); verify every setting in the code has a row
- [x] 1.6 Verify: run `bash kirki-ecommerce-test unit --filter=Billplz`, then `npm run typecheck && npm test` from `resources/app/`

## 2. API client

- [x] 2.1 Add `BillplzRejectedException`, `BillplzUnknownResultException` and `src/BillplzClient.php` with `create_bill` and `get_bill` on `Http::as_form()` (design Decision 3)
- [x] 2.2 Create `tests/Unit/Payment/BillplzClientTest.php` and test: each call's method, host per mode, path, body; Basic `Authorization` and `User-Agent` on every call; success at 200; Rejected at 401/404/422 with a string or a list message; Unknown at 408/429/5xx/non-JSON/connection error; an invalid bill id makes no call
- [x] 2.3 Test that no exception message or log entry holds the secret key or the `Authorization` header
- [x] 2.4 Verify: run `bash kirki-ecommerce-test unit --filter=Billplz`, then `npm run typecheck && npm test` from `resources/app/`

## 3. Starting a payment

- [x] 3.1 Add `src/BillplzTransactionBuilder.php`: amount in sen, name/email with fallbacks, description and reference cuts, both URLs (design Decision 6)
- [x] 3.2 Implement `Billplz::pay()` per design Decisions 5 and 6: checks and logged errors, `create_bill`, `https://` check on `url`, `set_transaction_id('billplz:<id>')`, `set_payment_metadata`, `REDIRECT`
- [x] 3.3 Test: `1050` for RM 10.50; field fallbacks billing → shipping → customer and cuts; both URLs equal `webhook_url()` on pretty and plain permalinks; collection id in the payload; rejected create; missing `id`; `url` that is not HTTPS; missing key or collection (no call); disabled gateway; non-MYR order (no call); each error logged; stored transaction id and metadata
- [x] 3.4 Add 3. Requirements and limits (MYR, public HTTPS site, v3 API) and the start of 4. Payment flow to `docs/billplz.md`; verify they match the tests
- [x] 3.5 Verify: run `bash kirki-ecommerce-test unit --filter=Billplz`, then `npm run typecheck && npm test` from `resources/app/`

## 4. Confirmation and settlement

- [x] 4.1 Implement `find_order_for_bill()` (both transaction-id forms, `hash_equals` on the stored bill id) and `confirm()` with the state table and the collection check (design Decisions 5 and 8)
- [x] 4.2 Implement the locked settlement with the metadata merge and `set_transaction_id(<bill id>)` (design Decision 9)
- [x] 4.3 Test: paid and matching (paid, transaction id = bill id, metadata merged not replaced); wrong amount (held once, critical log); wrong paid amount; another collection; another bill id; a repeat (already paid); cancelled store order (critical log, not paid); refunded order; `due` and `deleted` (no change); unknown result; rejected query; lookup by `billplz:<id>` and by the plain id; unknown id makes no call
- [x] 4.4 Add a case to `tests/Integration/ConcurrencySafetyTest.php`: two confirmations of one bill settle it once (test the real constructor here)
- [x] 4.5 Verify: run `bash kirki-ecommerce-test unit --filter=Billplz`, the new integration case, then `npm run typecheck && npm test` from `resources/app/`

## 5. Return and callback

- [x] 5.1 Implement `handle_return()` (design Decision 7); every path ends in a 303 and catches every `Throwable`
- [x] 5.2 Implement `webhook()` (design Decision 10); no failing of the order from any path (Decision 12)
- [x] 5.3 Test the return: paid (success page), due (failed page, order unchanged), forged `paid=true` on a due bill (failed page, unpaid), unknown bill id (no call, home), unknown result (success page, critical log), held payment (success page), any exception (home)
- [x] 5.4 Test the callback: paid settles; `due` returns true and changes nothing; unknown id returns true with no call and a warning; missing `id` returns true; unknown result returns false; a callback for an older bill logs a warning
- [x] 5.5 Finish 4. Payment flow (retry on the page, no failed state, lost-callback limit, older bill) and add 5. Callback to `docs/billplz.md`
- [x] 5.6 Verify: run `bash kirki-ecommerce-test unit --filter=Billplz`, then `npm run typecheck && npm test` from `resources/app/`

## 6. Check job

- [x] 6.1 No payment check job: a callback covers the paid state (design Decision 11). Verify `design.md` states this; nothing to build

## 7. Refunds

- [x] 7.1 Implement `Billplz::refund()` that always throws the dashboard message (design Decision 13)
- [x] 7.2 Test: the refund throws with the message, with and without a transaction id, and calls no API
- [x] 7.3 Add 6. Refunds to `docs/billplz.md` (no refund through the store)
- [x] 7.4 Verify: run `bash kirki-ecommerce-test unit --filter=Billplz`, then `npm run typecheck && npm test` from `resources/app/`

## 8. Docs, API examples, standards, skill

- [x] 8.1 Finish `docs/billplz.md` with 7. Troubleshooting (401, wrong mode for the key, wrong collection, local site refused, order unpaid after a payment) and last 8. "Where this differs from the official Billplz plugin" (no X Signature check, no refund, no bank choice on the store page, no bill delivery, no failed state for abandoned orders, older-bill limit)
- [x] 8.2 Add `Billplz.yml` to `docs/ecommerce/online-payments/Install/`, `Edit/` and `Set Enabled/`, modelled on the bKash files, with placeholder values only
- [x] 8.3 Add a Billplz row to the currency table in `docs/payments.md` section 6
- [x] 8.4 Update `.claude/skills/payment-gateway/` with what this gateway teaches (lookup by the gateway's id saved before the redirect with a prefix that settlement removes; a gateway that sets callback and redirect per bill, so `has_webhook()` is false; a hosted bill that stays payable, so no failure path; docs that disagree and the verbatim-read trick with `curl` plus a text dump); say in the reply which files changed
- [x] 8.5 Run phpcs on `payments/kirki-ecommerce-billplz` with a temporary copy of `phpcs-wporg.xml.dist` without the `payments/*` exclude, in the php container with `php -d auto_prepend_file=bootstrap/abspath.php`; check the report lists every file, fix all findings (`ExceptionNotEscaped` takes the justified `phpcs:ignore`), delete the copy
- [x] 8.6 Run `openspec validate add-billplz-payment-gateway --strict`
- [x] 8.7 Verify: run the full `bash kirki-ecommerce-test unit`, then `npm run typecheck && npm test` from `resources/app/`

## 9. Sandbox checks (manual, with the user's sandbox secret key and collection id)

- [x] 9.1 Call `POST /api/v3/bills` with `curl`, then through the add-on; answer open questions 1, 2 and 4 (bill `url` scheme, minimum amount, `&` after an existing `?`, mobile formats; the add-on then sends no mobile). Record each answer as a "Correction during implementation" note in `design.md`
- [x] 9.2 Pay and fail a bill with the Billplz simulator by script (no browser); confirm the redirect fields, that the order is paid once, that a failed try then a good one ends paid, and open questions 3, 5 and 6 (the callback by a real tunnel is task 9.5)
- [x] 9.3 Confirm that an admin refund throws the dashboard message and leaves no refund row
- [x] 9.4 Verify: after any code change from 9.1 to 9.3, run `bash kirki-ecommerce-test unit --filter=Billplz`, then `npm run typecheck && npm test` from `resources/app/`
- [x] 9.5 Real callback through a tunnel (`KECOM_WEBHOOK_BASE_URL` in dev mode): confirm that Billplz posts `id`, `paid`, `state`, `amount`, `paid_amount` to the store, that the store answers 200, and whether Billplz sends a callback for a failed payment. Needs a public URL, so the user runs it

## Workflow follow-up

- Archive the change after the sandbox checks pass and the user approves.
- Release: first release `1.0.0`, `npm run build:payments` (check it lists only the new gateway), publish when the user asks.
