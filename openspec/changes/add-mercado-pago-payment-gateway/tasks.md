PHP test commands use the Docker runner: `bash kirki-ecommerce-test unit --filter=Mercadopago`.
The plugin code must stay compatible with PHP 7.4. Each group ends with
`bash kirki-ecommerce-test unit --filter=Mercadopago` and `npm run typecheck && npm test` from
`resources/app/` (run `npm ci` there first in a new worktree). Build the provider in tests as
`AmazonpayTest::make_provider()` does, because `new Mercadopago()` needs WordPress path functions
that the Unit suite does not load.

## 1. Plugin skeleton and settings

- [x] 1.1 Create `payments/kirki-ecommerce-mercado-pago/kirki-ecommerce-mercado-pago.php` (design Decision 1: `Order: 140`, text domain `kirki-ecommerce-mercado-pago`, `Requires Plugins: kirki-ecommerce`, `Requires Kirki eCommerce: 1.0.1`) with `kirki_mercado_pago_register_payment_provider()`, `composer.json` (PSR-4, no `require`) and `CHANGELOG.md` (`## 1.0.0`, `- First release.`); verify `composer dump-autoload` in the folder loads `Kirki\Ecommerce\Payments\Mercadopago`
- [x] 1.2 Add `src/MercadopagoConstant.php`: API host and paths, return argument and values, country → site → currency map, zero-decimal currencies, payment and refund statuses, field limits, preference and offline expiry, `TIMEOUT_SECONDS`, `DEFAULT_EXCEPTION_CODE`, outcomes, `STORED_PAYMENT_FIELDS`, payment and refund check delays, queue names; verify the class loads in the test file
- [x] 1.3 Add `assets/logo.svg` from the user (design Decision 15) after checking it has no script, event attribute or external reference. If the user has not supplied it, leave this task open and say so; verify `icon_url()` returns a URL in a plugin install
- [x] 1.4 Add `src/Mercadopago.php` with id `mercado-pago`, admin fields, `supported_currencies()` from the country, `sanitize_settings()` and `validate_settings()` (design Decision 2), and `get_client()` that throws on an empty token (Correction: `pay()` checks the country, see design "Corrections during implementation"); create `tests/Unit/Payment/MercadopagoTest.php` and test: id and online flag, the currency of each of the seven countries, no country = no restriction, an unknown country is rejected, the token keeps special characters, partial saves work
- [x] 1.5 Start `docs/mercado-pago.md` in the structure of `docs/sslcommerz.md` (table of contents, numbered sections) with 1. Quick start and 2. Settings (where each value is in "Your integrations", test seller token instead of a sandbox switch, test cards and cardholder names); verify every setting in the code has a row
- [x] 1.6 Verify: run `bash kirki-ecommerce-test unit --filter=Mercadopago`, then `npm run typecheck && npm test` from `resources/app/`

## 2. API client

- [x] 2.1 Add `MercadopagoRejectedException`, `MercadopagoUnknownResultException`, and `src/MercadopagoClient.php` with `create_preference`, `get_payment`, `search_payments`, `create_refund`, `get_refund` on `Http` (design Decision 3)
- [x] 2.2 Create `tests/Unit/Payment/MercadopagoClientTest.php` and test: each call's method, URL, Bearer header and body; `X-Idempotency-Key` only on `create_preference` and `create_refund`; success at 200 and 201; Rejected at 400/401/403/404/422 with `message` and `cause`; the 401 hint; Unknown at 408/429/5xx/non-JSON/connection error
- [x] 2.3 Test that no exception message or log entry holds the Access Token, the `Authorization` header, or a full URL
- [x] 2.4 Verify: run `bash kirki-ecommerce-test unit --filter=Mercadopago`, then `npm run typecheck && npm test` from `resources/app/`

## 3. Starting a payment

- [x] 3.1 Add `src/MercadopagoTransactionBuilder.php`: one item for the order total, amounts at the Mercado Pago scale with the COP fraction rule (design Decision 4), payer fallbacks and cuts, `external_reference`, return and notification URLs, `auto_return` only for an HTTPS success URL, and the expiry fields (design Decision 6)
- [x] 3.2 Implement `Mercadopago::pay()` per design Decision 6: checks and logged errors, attempt reference (Decision 5), idempotency key, `init_point` check, `site_id` check, `set_payment_metadata`, payment check #0, `REDIRECT`
- [x] 3.3 Test: BRL `150.00`, CLP `15000`, COP whole and COP with cents (no call, error), payload with and without a shipping address, payer fallback billing → shipping → customer, field cuts, attempt reference format and a new value each time, URLs on pretty and plain permalinks, no `auto_return` on an HTTP site, expiry dates, rejected preference, missing HTTPS `init_point`, `site_id` mismatch, missing token or country (no call), disabled gateway, unsupported currency, each error logged
- [x] 3.4 Add 3. Requirements and limits (countries, one currency, whole pesos for COP, HTTPS for returns) and the start of 4. Payment flow to `docs/mercado-pago.md`; verify the sections match the tests
- [x] 3.5 Verify: run `bash kirki-ecommerce-test unit --filter=Mercadopago`, then `npm run typecheck && npm test` from `resources/app/`

## 4. Confirmation and settlement

- [x] 4.1 Implement `find_order_for_reference()` with `hash_equals` (design Decision 5) and `confirm()` with the status table (Decision 9)
- [x] 4.2 Implement the locked settlement (`apply_settlement()` and `apply_settlement_to_locked_order()`, design Decision 9), the metadata merge, and the fee
- [x] 4.3 Test: approved and matching (paid, transaction id = payment id, fee from `collector` fees only), wrong amount (held once, critical log), wrong currency, reference of another order, stale reference, a repeat (already paid), a second payment id on a paid order (critical log), cancelled order (critical log, not paid), refunded order, metadata merges and does not replace, `pending` / `in_process` / `authorized` (no change), `charged_back` (no change, warning)
- [x] 4.4 Add a case to `tests/Integration/ConcurrencySafetyTest.php`: two confirmations of one Mercado Pago payment settle it once (test the real constructor here)
- [x] 4.5 Verify: run `bash kirki-ecommerce-test unit --filter=Mercadopago`, the new integration case, then `npm run typecheck && npm test` from `resources/app/`

## 5. Return, webhook, signature, failure

- [x] 5.1 Implement `handle_return()` and the POST return path in `webhook()` (design Decisions 7 and 8); each path ends in a 303 and catches every `Throwable`
- [x] 5.2 Implement the failure path (design Decision 11) with `search_payments` and the locked `fail_order()`
- [x] 5.3 Add `src/MercadopagoSignature.php` (design Decision 12) and implement the notification path in `webhook()` (design Decision 10)
- [x] 5.4 Test the return: approved (success page), pending (success page, no change), failure with a confirmed rejection (failed), failure with an approved payment in the search (paid), failure with an open payment (no change), failure without a payment id (no call, failed page), unknown reference (no call, home), payment of another order (home), forged failure on a paid order, unknown result (success page, critical log), held payment (success page)
- [x] 5.5 Test the webhook: `payment` with the query `data_id` and with only the body `data.id`, approved settles, rejected changes nothing, payment of another integration returns true, legacy `topic` IPN returns true with no call, `merchant_order` returns true, chargeback logs a warning, a non-numeric id makes no call, unknown result returns false
- [x] 5.6 Test the signature (in `MercadopagoClientTest.php`): a valid vector built from the documented manifest, an uppercase id is lowercased, a missing `x-request-id` leaves that part out, a changed `ts` or body id fails, a malformed header fails, no secret saved means no check, a failed check logs and the API still decides
- [x] 5.7 Finish 4. Payment flow (return pages, pending methods, held payments) and add the webhook setup to `docs/mercado-pago.md`
- [x] 5.8 Verify: run `bash kirki-ecommerce-test unit --filter=Mercadopago`, then `npm run typecheck && npm test` from `resources/app/`

## 6. Payment check job

- [x] 6.1 Add `src/MercadopagoPaymentCheckJob.php` and `Mercadopago::run_payment_check()` (design Decision 13)
- [x] 6.2 Test: a settled order makes no call, a late approval settles, a rejected-only search does not fail the order, a stale attempt stops (critical log when the older attempt was approved), all seven delays, the last check logs a warning, a queue error in `pay()` only logs
- [x] 6.3 Verify: run `bash kirki-ecommerce-test unit --filter=Mercadopago`, then `npm run typecheck && npm test` from `resources/app/`

## 7. Refunds

- [x] 7.1 Implement `Mercadopago::refund()` with the full / partial body and the deterministic idempotency key (design Decision 14)
- [x] 7.2 Add `src/MercadopagoRefundCheckJob.php` and `run_refund_check()` using `Order::update_refund`
- [x] 7.3 Test the refund: full (empty body), partial in BRL and CLP, `approved` and `in_process` store the id and stay pending, `rejected` throws, each rejected error code shows the Mercado Pago message, unknown result throws the "same hour" message, the same key on a repeat in the same hour, a new key in the next hour and for a second partial refund, missing transaction id (no call)
- [x] 7.4 Test the refund check: `approved` completes, `rejected` / `cancelled` cancels with a warning, `in_process` checks again, unknown result checks again, missing row, row that is not pending, the last check
- [x] 7.5 Add 5. Refunds to `docs/mercado-pago.md` (180-day limit, partial refunds not allowed for some methods, account balance, the same-hour repeat rule)
- [x] 7.6 Verify: run `bash kirki-ecommerce-test unit --filter=Mercadopago`, then `npm run typecheck && npm test` from `resources/app/`

## 8. Docs, API examples, standards, skill

- [x] 8.1 Finish `docs/mercado-pago.md` (Correction: sections follow `docs/amazon-pay.md`: 6. Webhooks, 7. Troubleshooting, 8. Where this differs) with Troubleshooting (wrong country, `collector_does_not_comply_with_current_regulation`, HTTP site, no webhooks in test mode) and "Where this differs from the official Mercado Pago plugin" (no Bricks or card form, no wallet button, no installment or method settings, split payments are held, no USD conversion, COP whole pesos only, no chargeback handling, no saved cards or subscriptions)
- [x] 8.2 Add `Mercado Pago.yml` to `docs/ecommerce/online-payments/Install/`, `Edit/` and `Set Enabled/`, modelled on the bKash files, with placeholder values only
- [x] 8.3 Add a Mercado Pago row to the currency table in `docs/payments.md` section 6 (one currency from the account country)
- [x] 8.4 Update `.claude/skills/payment-gateway/` (architecture: HMAC manifest webhook, PHP `data.id` → `data_id`, account-bound currency select, no sandbox host so no switch; research: "two products with one name" and "test mode sends no webhooks" traps; lifecycle: a rejected payment is not final while the shopper can retry; refund check first delay for gateways that answer at once)
- [x] 8.5 Run phpcs on `payments/kirki-ecommerce-mercado-pago` with a temporary copy of `phpcs-wporg.xml.dist` without the `payments/*` exclude, in the php container with `php -d auto_prepend_file=bootstrap/abspath.php`; check the report lists every file, fix all findings (`ExceptionNotEscaped` takes the justified `phpcs:ignore`), delete the copy
- [x] 8.6 Run `openspec validate add-mercado-pago-payment-gateway --strict`
- [x] 8.7 Verify: run the full `bash kirki-ecommerce-test unit`, then `npm run typecheck && npm test` from `resources/app/`

## 9. Sandbox checks (manual, with a Mercado Pago test seller and test buyer)

- [ ] 9.1 Pay a BRL (or the test country's) order with card `APRO`; confirm the return parameters, that the payment carries the preference's `external_reference`, and the order is paid. Record each difference as a "Correction during implementation" note in `design.md`
- [ ] 9.2 Pay with `CONT` (pending), `OTHE` (rejected, then retry with `APRO` on the same page), and an offline method; confirm where each returns, and that the payment search shape matches the SDK
- [ ] 9.3 Send a webhook with the dashboard "Simulate" button through a tunnel (`KECOM_WEBHOOK_BASE_URL` in dev mode) with a secret saved; confirm the signature check, and whether a per-preference `notification_url` call is signed
- [ ] 9.4 If a Colombian test account is available, confirm whether COP accepts decimals; remove the fraction rule if it does
- [ ] 9.5 Run a full refund and two partial refunds; confirm the refund status and the refund check
- [ ] 9.6 Verify: after any code change from 9.1 to 9.5, run `bash kirki-ecommerce-test unit --filter=Mercadopago`, then `npm run typecheck && npm test` from `resources/app/`

## Workflow follow-up

- Archive the change after the sandbox checks pass and the user approves.
- Release: first release `1.0.0`, `npm run build:payments` (check it lists only the new gateway), publish when the user asks.
