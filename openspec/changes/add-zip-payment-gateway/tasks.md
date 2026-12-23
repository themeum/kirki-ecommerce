PHP test commands use the Docker runner: `bash kirki-ecommerce-test unit --filter=Zip`. The plugin code
must stay compatible with PHP 7.4. Each group ends with `bash kirki-ecommerce-test unit --filter=Zip` and
`npm run typecheck && npm test` from `resources/app/` (run `npm ci` there first in a new worktree). Build
the provider in tests as `AmazonpayTest::make_provider()` does, because `new Zip()` needs WordPress path
functions that the Unit suite does not load. A driver is tested with fake HTTP and no database. The
provider is tested with a fake `ZipGateway` (design Decision 2), so the core tests name no Zip field.

Scope note: design "Corrections during implementation" 1 to 3 replace the country setting and the region
table (the account type and the order currency decide). The US driver (group 3) is built from the Zip
docs and is not verified against a Zip US account (Correction 13).

## 1. Plugin skeleton and settings

- [x] 1.1 Create `payments/kirki-ecommerce-zip/kirki-ecommerce-zip.php` (`Order: 230`, text domain `kirki-ecommerce-zip`, `Requires Plugins: kirki-ecommerce`, `Requires Kirki eCommerce: 1.0.1`) with `kirki_ecommerce_zip_register_payment_provider()`, `composer.json` (PSR-4, no `require`) and `CHANGELOG.md` (`## 1.0.0`, `- First release.`); verify `composer dump-autoload` in the folder loads `Kirki\Ecommerce\Payments\Zip`
- [x] 1.2 Add `src/ZipConstant.php` (hosts, paths, header names, currencies, states, outcomes, `STORED_PAYMENT_FIELDS`, field limits, check delays, queue names, `TIMEOUT_SECONDS`, `DEFAULT_EXCEPTION_CODE`), `ZipRejectedException`, `ZipUnknownResultException`; verify the classes load in the test file
- [x] 1.3 Add the contract and value types: `src/ZipGateway.php`, `ZipStart`, `ZipSignal`, `ZipPayment`, `ZipRefundResult` (design Decision 5, reduced by Correction 8)
- [x] 1.4 Add `assets/logo.svg` from the user (`Name=zip.svg`) after checking it has no script, event attribute or external reference; verify `icon_url()` returns a URL in a plugin install
- [x] 1.5 Add `src/Zip.php` with id `zip`, the two admin fields, `supported_currencies()`, `sanitize_settings()`, `validate_settings()`, `has_webhook()` false, and `get_gateway()` through a protected `make_gateway()`; create `tests/Unit/Payment/ZipTest.php` and test: id and online flag, the 12 currencies and the absence of BHD, KWD, OMR and JPY, the key keeps special characters, partial saves work, a missing `sandbox` means sandbox
- [x] 1.6 Start `docs/zip.md` in the structure of `docs/mercado-pago.md` with 1. Quick start and 2. Settings (where to find the key, the sandbox switch); verify every setting in the code has a row
- [x] 1.7 Verify: run `bash kirki-ecommerce-test unit --filter=Zip`, then `npm run typecheck && npm test` from `resources/app/`

## 2. Merchant API client and driver

- [x] 2.1 Add `src/ZipMerchantClient.php` on `Http`: `create_checkout`, `get_checkout`, `create_charge`, `create_refund`, Bearer key, `Zip-Version`, own `User-Agent`, `Idempotency-Key` on charge and refund, the sandbox and live hosts, and the error mapping of Correction 6
- [x] 2.2 Create `tests/Unit/Payment/ZipMerchantClientTest.php` and test: each call's method, URL (sandbox and live host), headers and body; success at 200 and 201; Rejected at 400/401/403/404 with the `error.message` and the first `details` message; Unknown at 408/409/429/non-JSON/connection error; the plain-text 500 on a checkout create is a refusal that names the currency (Correction 3), and a 5xx on a charge or refund is Unknown
- [x] 2.3 Test that no exception message or log entry holds the API key, the `Authorization` header, or a full URL
- [x] 2.4 Add `src/ZipMerchantPayload.php` and `src/ZipMerchantGateway.php`: `start()`, `read_return()`, `lookup()` with the state map, `complete()` with the charge, `refund()`; test: payload with and without shipping and billing, the billing → shipping → customer fallback, the cuts (name 100), digits-only phone, two-letter billing country only, one item for the total, the return URL with the attempt, the `https://` check of `uri`, every checkout state, an attempt mismatch, the charge body and key, a `captured`, an `approved` and an `authorised` charge
- [x] 2.5 Verify: run `bash kirki-ecommerce-test unit --filter=Zip`, then `npm run typecheck && npm test` from `resources/app/`

## 3. US gateway driver (built from the docs; sandbox checks wait for a US account)

- [x] 3.1 Add `src/ZipUsSigner.php`, `ZipUsClient.php`, `ZipUsPayload.php`, `ZipUsGateway.php` (design Decision 7 and Corrections 13 to 16), with `polls()` and `read_notification()` added to the contract, the account type setting, the cancel address, and the callback path of design Decision 13
- [x] 3.2 Create `tests/Unit/Payment/ZipUsGatewayTest.php` and test: signature vectors made with the `openssl` command, the docs example (`aalphabbetaccharlie`), a return in both readings of the docs, a dotted name, a tampered value, the client (signed body, redirect not followed, status query, sync refund), the payload, the callback and its ignored operations, each status, and the provider paths (account type, cancel, lookup by attempt, callback answers)
- [x] 3.3 Verify: run `bash kirki-ecommerce-test unit --filter=Zip`, then `npm run typecheck && npm test` from `resources/app/`

## 4. Starting a payment

- [x] 4.1 Implement `Zip::pay()` per design Decision 9: checks, attempt, `start()`, `https://` check, `set_payment_metadata`, check #0, `REDIRECT`; logged errors
- [x] 4.2 Test with a fake gateway: redirect result, attempt format and a new value each time, return URL on pretty and plain permalinks, metadata holds no secret, missing key, disabled provider, unsupported currency, rejected start, each error logged, a queue error does not stop `pay()`
- [x] 4.3 Add 3. Requirements and limits (currencies, the 2-decimal rule, HTTPS, an account that is enabled per currency) and the start of 4. Payment flow to `docs/zip.md`; verify the sections match the tests
- [x] 4.4 Verify: run `bash kirki-ecommerce-test unit --filter=Zip`, then `npm run typecheck && npm test` from `resources/app/`

## 5. Confirmation and settlement

- [x] 5.1 Implement `find_order_for_attempt()` with `hash_equals` (design Decision 8), `process()` (Decision 11) and the locked `apply_settlement()`
- [x] 5.2 Test: match (paid, transaction id stored), wrong amount (held once, critical log, `complete()` not called), wrong currency, attempt of another order, stale attempt, a repeat (already paid), a second transaction id on a paid order (critical log), cancelled order (critical log, not paid), refunded order, metadata merges and does not replace, `PENDING` (no change), an `authorised` charge (no change, log)
- [x] 5.3 Add a case to `tests/Integration/ConcurrencySafetyTest.php`: two confirmations of one Zip payment settle it once (test the real constructor here)
- [x] 5.4 Verify: run `bash kirki-ecommerce-test unit --filter=Zip`, the new integration case, then `npm run typecheck && npm test` from `resources/app/`

## 6. Return, notification endpoint and failure

- [x] 6.1 Implement `handle_return()` (design Decision 10), ending in a 303 and catching every `Throwable`, and `webhook()` that answers `true` and changes nothing
- [x] 6.2 Implement the failure path (design Decision 12) with the locked `fail_order()` for `EXPIRED`
- [x] 6.3 Test the return: approved (success page), pending (success page), declined (failed page, no change), expired (order failed once), unknown attempt (no call, home), forged failure on a paid order, unknown result (success page, critical log), held payment (success page); and that `webhook()` changes nothing
- [x] 6.4 Finish 4. Payment flow (return pages, declines, held payments) in `docs/zip.md`
- [x] 6.5 Verify: run `bash kirki-ecommerce-test unit --filter=Zip`, then `npm run typecheck && npm test` from `resources/app/`

## 7. Payment check job

- [x] 7.1 Add `src/ZipPaymentCheckJob.php` and `Zip::run_payment_check()` (design Decision 14; reason in the code comment: the gateway has no webhook)
- [x] 7.2 Test: a settled order makes no call, a late approval is charged and settles, an expired checkout fails the order, a stale attempt stops with no call (design Correction 9), all five delays, the last check logs a warning
- [x] 7.3 Verify: run `bash kirki-ecommerce-test unit --filter=Zip`, then `npm run typecheck && npm test` from `resources/app/`

## 8. Refunds

- [x] 8.1 Implement `Zip::refund()` per design Decision 15: the deterministic reference, the UTC-hour key, the row `refund_id`, no completion inside the call
- [x] 8.2 Add `src/ZipRefundCheckJob.php` and `run_refund_check()` that completes a pending row once, under `Cache::lock()`, through `Order::update_refund`
- [x] 8.3 Test: full, partial, rejected, unknown, missing transaction id, a transaction id that is not a Zip id, the same reference for a repeat and a new one in the next hour, the job completes a pending row once, a row that is not pending is left alone, a repeat job does nothing
- [x] 8.4 Add 5. Refunds to `docs/zip.md`
- [x] 8.5 Verify: run `bash kirki-ecommerce-test unit --filter=Zip`, then `npm run typecheck && npm test` from `resources/app/`

## 9. Docs, API examples, skill and standards

- [x] 9.1 Finish `docs/zip.md`: 6. Troubleshooting and the last section "Where this differs from the official Zip plugins" (no widget, no delayed capture, no 3-decimal currencies, no US gateway, only AUD proven)
- [x] 9.2 Add Bruno files `docs/ecommerce/online-payments/Install/Zip.yml`, `Edit/Zip.yml`, `Set Enabled/Zip.yml`, copied from the bKash files, with placeholder values only
- [x] 9.3 Add a Zip row to the `docs/payments.md` section 6 table (the declared currencies)
- [x] 9.4 Update `.claude/skills/payment-gateway/`: `architecture.md` section 3 (a currency-routed API, gateway contract seam, API-declared currency list, rounding trap) and the Order list (highest is now 230); tell the user which files changed and why
- [x] 9.5 phpcs: run `phpcs` with a temporary copy of `phpcs-wporg.xml.dist` without the `payments/*` exclude, as `definition-of-done.md` section 8 says; fix all findings (`ExceptionNotEscaped` takes a justified `phpcs:ignore`); delete the copy
- [x] 9.6 Verify: `openspec validate add-zip-payment-gateway --strict`, then the full `bash kirki-ecommerce-test unit`, then `npm run typecheck && npm test` from `resources/app/`

## 10. Sandbox checks (manual, with the user's sandbox credentials)

- [ ] 10.1 AUD: success, decline, abandon and expiry in a browser (needs a person to approve the sandbox checkout); record the return arguments, how Zip appends them to `redirect_uri`, and the `approved` and `completed` states
- [ ] 10.2 AUD: the charge answer, the charge lookup, a `completed` checkout and a repeat charge with the same key (design check 9.4), full and partial refund (check 9.7)
- [ ] 10.3 Other currencies of the Merchant API: blocked until the account is set up for them (design Correction 3)
- [ ] 10.3a Zip US, with a US sandbox account: the authorize redirect (a 302 with a `Location`), the return signature and which reading of the docs matches, the callback (method, body, retry rule, expected answer), the status answer and its case, `capture` and whether `/confirm` is needed, a sync refund answer, and the order limits (design Correction 13)
- [ ] 10.4 Record every answer as a "Correction during implementation" note in `design.md`
- [ ] 10.5 Update the `payment-gateway` skill with anything new (SKILL.md "Keep this skill current")

## Workflow follow-up

- Release only when the user asks: `npm run build:payments`, check that it lists only the new gateway, then `npm run publish:payments` (`docs/payment-gateways.md`).
