## Context

See `proposal.md` for the motivation and `specs/mercado-pago-payment-gateway/spec.md` for the
required behaviour. The research was done on 2026-12-02 from the Mercado Pago developer docs and the
official PHP SDK 3.16.1 (2026-11-23). Short links: **D** =
`https://www.mercadopago.com.ar/developers/en/docs`, **R** =
`https://www.mercadopago.com.ar/developers/en/reference/online-payments/checkout-pro-preferences`.

Facts that shape the design:

- **Product.** Mercado Pago has two "Checkout Pro" products: the Preferences API
  (`POST /checkout/preferences`, `D/checkout-pro-preferences/*`) and Checkout Pro with Orders
  (`POST /v1/orders`, `D/checkout-pro-orders/*`). Both are live, and the docs mix them. This change
  uses the **Preferences API** only, and every fact below is from its pages unless marked.
- **Gateway pattern.** Pattern A of the `payment-gateway` skill (hosted page + server query API), as
  SSLCommerz. `payments/kirki-sslcommerz` is the model for the structure and the settlement code.
- **Host and auth.** `https://api.mercadopago.com`, `Authorization: Bearer <access token>`. There is
  **no sandbox host**: a test seller account has its own Access Token, which works on the same host.
  `sandbox_init_point` is deprecated: "Do not use this parameter. For integration testing, use
  init_point" (`R/create-preference/post`). Test and live tokens can both start with `APP_USR-`, so
  the prefix does not tell the mode ([llms.txt](https://www.mercadopago.com.ar/developers/en/reference/llms.txt)).
  Token lifetime: docs silent for application credentials (no stated expiry).
- **SDK.** `mercadopago/dx-php` 3.16.1 needs PHP 8.2 and has its own curl transport. Not used.
- **Preference.** All fields optional. Used: `items[]` (`id`, `title`, `description`, `quantity`,
  `currency_id`, `unit_price`), `payer` (`name`, `surname`, `email`, `phone.number`,
  `address.zip_code`, `address.street_name`), `back_urls` (HTTPS only; HTTP URLs are silently
  dropped), `auto_return` (`approved`), `notification_url` (≤ 248 chars, HTTPS),
  `external_reference` (≤ 64 chars of `[A-Za-z0-9_-]`), `expires`, `expiration_date_from`,
  `expiration_date_to`, `date_of_expiration` (offline methods; `yyyy-MM-dd'T'HH:mm:ss.SSSz`). No
  order-level total: the total is the sum of `unit_price * quantity`. `shipments.cost` conflicts
  between pages, and negative prices are docs silent. Response: `id`, `init_point`, `site_id`.
- **Money.** `unit_price` is a JSON number, "two decimal places or none". Currency is fixed by the
  account's site: `MLA` ARS, `MLB` BRL, `MLC` CLP, `MCO` COP, `MLM` MXN, `MPE` PEN, `MLU` UYU. Some
  sites accept USD and convert it once at preference creation (which sites: docs silent). CLP and
  COP take no decimals (Orders cross-border page; preferences docs silent). No API for the account
  site is documented (`GET /users/me` shape is docs silent), but the created preference returns
  `site_id`. Min and max amounts: docs silent.
- **Return.** GET to the `back_urls` with `payment_id` (= `collection_id`), `status`,
  `external_reference`, `merchant_order_id`, `preference_id`, and more. Not signed. `auto_return`
  redirects only approved payments, after up to 40 s; other results return when the shopper clicks
  back. Offline methods return to `pending`.
- **Payment.** `GET /v1/payments/{id}`. `status`: `approved`, `pending`, `in_process`, `authorized`,
  `in_mediation`, `rejected`, `cancelled`, `refunded`, `charged_back`. `in_process` with
  `pending_review_manual` is a manual review, not a payment. Fields used: `id`, `status`,
  `status_detail`, `external_reference`, `transaction_amount` (the price; `total_paid_amount` adds
  installment interest), `currency_id`, `fee_details[]` (`type`, `amount`, `fee_payer`), `order.id`
  (merchant order), `payment_method_id`, `payment_type_id`, `live_mode`, `date_approved`.
  `GET /v1/payments/search?external_reference=…&sort=date_created&criteria=desc` returns
  `{paging, results[]}` (shape from the SDK; the reference publishes no body).
- **More than one payment per preference.** A shopper can try again after a rejection, and can split
  a purchase over two methods ("A single purchase may generate more than one payment_id").
- **Webhooks.** POST with JSON `{id, live_mode, type, date_created, user_id, api_version, action,
  data: {id}}` and the query `?data.id=…&type=payment`. Per preference (`notification_url`, which
  wins) or in the dashboard. Answer 200/201 within 22 s; retries for about 12 days. **Test payments
  send no notifications**; only the dashboard "Simulate" button does
  (`D/checkout-pro-preferences/payment-notifications`). Legacy IPN uses `?topic=…&id=…` and "will be
  discontinued".
- **Signature.** `x-signature: ts=<ms>,v1=<hex>` and `x-request-id`. Manifest
  `id:{data.id};request-id:{x-request-id};ts:{ts};`, leaving out parts that are not present;
  `data.id` comes from the **query string**, lowercased; HMAC-SHA256 with the application's webhook
  secret (dashboard → Webhooks → Configure notifications), hex, compared in constant time. PHP turns
  the query key `data.id` into `data_id`. Docs silent: whether a per-preference `notification_url`
  call is signed, and any test vector.
- **Refunds.** `POST /v1/payments/{id}/refunds`, empty body = full, `{"amount": n}` = partial.
  `X-Idempotency-Key` required (error 4292 without it); key retention docs silent. Limit 180 days
  after approval; error 3024 "Partial refund unsupported for this transaction" for some methods;
  more than one partial refund: docs silent for this API (yes on Orders). Refund `status`: docs
  copy the payment wording (`approved`, `in_process`, `rejected`, `cancelled`). Sync or async: docs
  silent. `GET /v1/payments/{id}/refunds/{refund_id}` exists.
- **Errors.** JSON with `message`, `error`, `status`, `cause[]`. 429 `Retry-After` on Orders; the SDK
  retries only 5xx and transport errors.
- **Framework.** `Http` returns a response and does not throw. The core `GET` webhook route calls
  `handle_return()`, and the `POST` route calls `webhook()` and answers 200 or 400.
- **Tests** run on PHP 7.4 in Docker, so the plugin must not use PHP 8 syntax.

### Research result

| Item | Decision |
|---|---|
| Pattern | A (hosted page + query API) |
| Reference gateway to copy | SSLCommerz |
| Confirmation | Payments API query; webhook and return are hints; HMAC checked when a secret is saved |
| Attempt id | `<order_id>-<12 hex>`, echoed in `external_reference` |
| Amount format | decimal; 2 places, 0 for CLP and COP |
| `supported_currencies()` | the one currency of the saved account country |
| Refund | sync answer, kept pending, completed by a refund check |
| Check job | yes, by `external_reference` search, with two extra checks for offline methods |
| Core changes needed | none |

## Goals / Non-Goals

**Goals:**

- No path marks an order paid without a Payments API answer that shows an approved, matching payment.
- A forged return or webhook cannot change an order or a refund.
- A lost return and a lost webhook do not lose a payment (test mode has no webhooks at all).
- No Access Token, webhook secret or signature reaches a log, an error or the storefront.

**Non-Goals:**

- Core changes.
- Settling a purchase that Mercado Pago split over two payments (it is held for the merchant).
- Chargeback and fraud-alert handling beyond a log entry.
- USD on sites that convert it; Checkout Bricks; saved cards; subscriptions; marketplace split.

## Decisions

### 1. Plugin identity

Folder and slug `kirki-ecommerce-mercado-pago`, provider id and settings key `mercado-pago`, class prefix
`Mercadopago` (one capital, as `Sslcommerz` and `Amazonpay`), text domain
`kirki-ecommerce-mercado-pago`, `Order: 170`, `Requires Kirki eCommerce: 1.0.1`, description
"Mercado Pago payment gateway for Kirki eCommerce."

Files: `Mercadopago`, `MercadopagoClient`, `MercadopagoTransactionBuilder`, `MercadopagoConstant`,
`MercadopagoSignature`, `MercadopagoRejectedException`, `MercadopagoUnknownResultException`,
`MercadopagoPaymentCheckJob`, `MercadopagoRefundCheckJob`.

### 2. Settings, and no Sandbox Mode switch

| Field | Type | Notes |
|---|---|---|
| `access_token` | `password` | Required. "Your integrations → your application → Credentials". Use the test seller's token to test. |
| `country` | `select` | Required. Argentina, Brazil, Chile, Colombia, Mexico, Peru, Uruguay. Sets the currency. |
| `webhook_secret` | `password` | Optional. "Webhooks → Configure notifications → Secret signature". |

`sanitize_settings()`: `TRIM` for the token and the secret, `TEXT` for the country.
`validate_settings()`: `sometimes|string`, and `country` must be one of the seven codes (`MLA`,
`MLB`, `MLC`, `MCO`, `MLM`, `MPE`, `MLU`).

The skill asks for a `sandbox` checkbox whose missing value means sandbox. Mercado Pago has no
sandbox host and the token prefix does not tell the mode, so a switch would change nothing. The
merchant tests with the test seller's token, and the field description says so. The payment's
`live_mode` is stored in the metadata, so an order shows which mode paid it.

Alternative: read the account site with `GET /users/me` and cache it (as Authorize.net). Its
response shape is docs silent and it costs one more call per credential change. The select is
explicit, and Decision 6 catches a wrong choice at the first payment.

### 3. Client and outcomes

`MercadopagoClient(access_token)` on `Http`, `timeout(30)`, JSON, `Authorization: Bearer` header.
Calls: `create_preference`, `get_payment`, `search_payments(external_reference)`, `create_refund`,
`get_refund`. `create_preference` and `create_refund` send `X-Idempotency-Key`.

| Outcome | Condition |
|---|---|
| Success | HTTP 200 or 201 with a JSON object |
| Rejected | HTTP 400, 401, 403, 404 or 422 with a JSON body |
| Unknown | Connection error, timeout, 408, 429, any 5xx, or a body that is not JSON |

Messages hold Mercado Pago's `message` (and the first `cause[].description` when present), never the
URL, headers or token. A 401 message adds "Check the Access Token". The client does not retry.

### 4. Amounts

`MercadopagoConstant::ZERO_DECIMAL_CURRENCIES = ['CLP', 'COP']`. For these, the amount is
`Money::from_minor($minor, $code)`; if it has a fraction, `pay()` throws "Mercado Pago accepts whole
pesos only for COP" (logged) and creates no preference. The store never rounds what the shopper
pays, because a rounded amount would not match the order (Decision 9). Other currencies send the
two-decimal amount. The JSON number is built from the decimal string, so `150.00` is sent as `150`
or `150.0`, which equals the order.

ISO gives CLP 0 decimals, so only COP (ISO 2) can hit the fraction rule. Sandbox check 9.4 confirms
that COP rejects decimals; if it does not, the rule is removed and a correction is recorded.

### 5. Attempt reference

`$order->id . '-' . bin2hex(random_bytes(6))`, sent as `external_reference` and stored on the order.
Lookup (`find_order_for_reference()`, as `Sslcommerz::find_order_for_tran_id()`): the reference must
match `^\d+-[a-f0-9]{12}$`, the order id prefix finds the order, and the stored reference must equal
it (`hash_equals`). Otherwise no order matches, and no API call happens for a return.

### 6. Starting a payment

`pay()`, following `lifecycle.md` section 3:

1. Throw when disabled, when the token or country is empty, or when the currency is not supported.
2. `MercadopagoTransactionBuilder` builds the preference: one item (`id` = order number, `title` =
   "Order #<number>" with the site name, cut to 250, `description` = item names, cut to 250,
   `quantity` 1, `currency_id`, `unit_price` from Decision 4); `payer` with fallbacks billing →
   shipping → customer (name, surname, email, phone digits, zip, street); `external_reference`;
   `back_urls` and `notification_url` (Decision 7); `auto_return: approved` only when the success URL
   is HTTPS (Mercado Pago rejects `auto_return` without a success URL); `expires: true`,
   `expiration_date_from` now, `expiration_date_to` now + 24 h; `date_of_expiration` now + 72 h
   (Decision 13).
3. Idempotency key `kirki-mercado-pago-<attempt>`.
4. The response must have an `init_point` that starts with `https://`. If `site_id` differs from the
   saved country, log both values and throw "The Mercado Pago account is for <site>, but the
   settings say <country>." (No money can move; the preference is left unused.)
5. Store `{attempt, preference_id, amount, currency}` with `set_payment_metadata`.
6. Schedule payment check #0.
7. Return a `REDIRECT` to `init_point`.

One item for the order total is used, because the API has no total field, shipping cost fields
conflict between pages, and negative discount lines are docs silent. The shopper sees the order
number and the total.

### 7. Return URLs and routing

All URLs are `webhook_url()` with arguments, so no core route is needed:

- `back_urls.success|pending|failure`: `?mercado_pago_return=success|pending|failure`.
- `notification_url`: `webhook_url()` with no argument.

A GET with `mercado_pago_return` goes to `handle_return()`. A POST goes to `webhook()`; if it carries
`mercado_pago_return`, `webhook()` sends the same 303 redirect.

### 8. Return handling

1. Read `external_reference` and `payment_id` (digits only; `null` and empty mean none).
2. No matching order (Decision 5) → 303 home, no API call.
3. No payment id → no change: failure → failed page; success or pending → success page (the check
   job is already running).
4. `get_payment(payment_id)`. Its `external_reference` must equal the stored attempt; otherwise log
   a warning and 303 home.
5. Map the status (Decision 9 and 11) to a page:

| Outcome | Page |
|---|---|
| `PAID`, `ALREADY_PAID`, `HELD_CAPTURED`, `PENDING`, `UNKNOWN` | success |
| `FAILED`, `ORDER_CANCELLED`, `NOT_CONFIRMED` | failed |

Every return ends in a 303. `handle_return()` catches every `Throwable`, logs it, and redirects home.

### 9. Confirmation and settlement

`confirm(order, payment)` with a payment already read from the API (all calls before the lock):

| Payment status | Outcome |
|---|---|
| `approved` | settle under the lock (below) |
| `pending`, `in_process`, `authorized` | `OUTCOME_PENDING`, no change |
| `rejected`, `cancelled` | failure path (Decision 11) |
| `refunded`, `charged_back`, `in_mediation`, other | `OUTCOME_NOT_CONFIRMED`, warning log, no change |

Settlement, as `Sslcommerz::apply_settlement()`: `DB::begin_transaction()`, `lock_order()`, read the
order again, then in order:

- paid / refunding / refunded → `OUTCOME_ALREADY_PAID`; critical log when the stored payment id
  differs ("check for a double payment");
- `unpaid_cancelled` / `failed_cancelled` → critical log "refund it in Mercado Pago" →
  `OUTCOME_ORDER_CANCELLED`;
- merge `STORED_PAYMENT_FIELDS` (`payment_id`, `status`, `status_detail`, `payment_method_id`,
  `payment_type_id`, `transaction_amount`, `currency_id`, `merchant_order_id`, `live_mode`,
  `date_approved`) into the metadata;
- `transaction_amount` (via `Money::to_minor`) or `currency_id` (upper case) differs → `mark_as_on_hold`
  once + critical log with both values → `OUTCOME_HELD_CAPTURED` (money moved, success page). This
  also covers a purchase split over two payments: each part is smaller than the order, so the merchant
  checks it in Mercado Pago;
- `set_transaction_id(payment_id)`, `mark_payment_as_paid()`, and
  `set_payment_provider_fee()` with the sum of `fee_details[].amount` where `fee_payer` is
  `collector` → `OUTCOME_PAID`.

Mercado Pago has no risk flag on an approved payment (a review is `in_process`), so there is no
"paid then hold" path.

### 10. Webhook

`webhook()`:

1. A POST with `mercado_pago_return` → return path (Decision 7).
2. A legacy IPN (`topic` query argument and no `type`) → `true`, no action.
3. Type from `Superglobals::query('type')`, or the JSON body `type`. Not `payment` → `true`; a
   `topic_chargebacks_wh` or `stop_delivery_op_wh` type also logs a warning with the id.
4. Payment id from `Superglobals::query('data_id')` (PHP's name for `data.id`), or the body
   `data.id`; digits only, else `true` with a warning.
5. If `webhook_secret` is saved: `MercadopagoSignature::verify()` (Decision 12). A failed check logs a
   warning and processing continues, because the Payments API answer decides (`lifecycle.md`
   section 4).
6. `get_payment()` → `external_reference` → order (Decision 5). No order → `true` (a payment of
   another integration on the same account).
7. `confirm()`. A `rejected` or `cancelled` payment from a webhook changes nothing (Decision 11).
   `OUTCOME_UNKNOWN` → `false` (400, Mercado Pago retries); every other outcome → `true`.

### 11. Failure

A rejected payment is not final while the preference is open, because the shopper can try again on
the Mercado Pago page. So:

- From a **failure return**: `search_payments(attempt)`. An approved payment → settle it. An open one
  (`pending`, `in_process`, `authorized`) → `OUTCOME_PENDING`. Otherwise, under the lock,
  `mark_payment_as_failed()` unless the order is settled → `OUTCOME_FAILED`. Search unknown →
  `OUTCOME_UNKNOWN`.
- From a **webhook** or a **check**: no change.

A later approved payment still goes through settlement (Decision 9).

### 12. Webhook signature

`MercadopagoSignature::verify(secret, data_id, request_id, x_signature)`: parse `ts` and `v1` from
the header (comma-separated `key=value`), build `id:<lowercase data_id>;request-id:<request_id>;ts:<ts>;`
leaving out a part whose value is empty, compute `hash_hmac('sha256', manifest, secret)`, compare
with `hash_equals`. Headers come from `Superglobals::server('HTTP_X_SIGNATURE')` and
`HTTP_X_REQUEST_ID`. No timestamp window: replay of a real notification only re-runs an idempotent
check. A test builds the vector from the documented manifest, because the docs publish none.

### 13. Payment check job

`MercadopagoPaymentCheckJob(order_id, attempt, check)` on queue `mercado-pago-payment-checks`.
Delays `[300, 600, 2700, 18000, 64800, 86400, 100800]`: the skill's five checks (5 min to 24 h),
then 48 h and 76 h after the start. The two extra checks cover offline methods that expire at 72 h
(Decision 6), because test mode sends no webhook and a live webhook can be lost.

Each check: settled order → stop, no call; stored attempt differs → stop (critical log if the search
for the older attempt finds an approved payment); `search_payments(attempt)` → an approved payment →
`confirm()`; otherwise schedule the next check; after the last check, log a warning. Checks never fail
an order (Decision 11). Dispatch goes through a protected method, and a queue error only logs.

### 14. Refunds

`refund()`:

- Needs `payment_transaction_id`; otherwise throws, before any call.
- Body: none when the refund is the whole order total and no earlier refund exists (full refund),
  else `{"amount": <decimal at Decision 4 scale>}`.
- Idempotency key: `kirki-mercado-pago-` + the first 32 hex characters of
  `sha256(order_id . '|' . earlier_refund_count . '|' . invoiced_amount . '|' . <UTC hour>)`. Key
  retention is docs silent, so the UTC hour window of Amazon Pay is used: a repeat in the same hour
  cannot refund twice, and a refused refund can be tried again in the next hour.
- `approved` or `in_process` → store the refund `id` on the row, keep it pending, schedule
  `MercadopagoRefundCheckJob`. `rejected` / `cancelled` → throw with the status detail.
- Rejected (for example 2024 / 15016 too old, 3024 partial unsupported, insufficient balance) →
  throw with the Mercado Pago message. Unknown → throw "Mercado Pago did not confirm the refund.
  Check the Mercado Pago dashboard. A repeat in the same hour does not refund twice."

The refund is not completed inside `refund()`, because `CreateRefundAction` sets the order status
after it returns (`lifecycle.md` section 8).

`MercadopagoRefundCheckJob(order_id, refund_id, check)` on queue `mercado-pago-refund-checks`,
delays `[60, 3600, 18000, 64800, 172800, 345600]`. Mercado Pago usually answers a refund at once, so
the first check runs after 1 minute instead of 1 hour; the rest are the skill's delays. `get_refund`
→ `approved` → `COMPLETED` through `Order::update_refund`; `rejected` / `cancelled` → `CANCELLED` +
warning; otherwise check again; a row that is not pending stops.

### 15. Logo

`assets/logo.svg` must be the official Mercado Pago mark, supplied by the user. The build stops
without it. It is checked for scripts, event attributes and external references before it is added.

## Risks / Trade-offs

- [Test payments send no webhooks.] → Return + check jobs settle every test payment; the webhook is
  tested with the dashboard "Simulate" button (sandbox check 9.3).
- [A per-preference `notification_url` may arrive unsigned.] → A failed signature check only logs;
  the Payments API decides. Sandbox check 9.3 records whether it is signed.
- [A purchase split over two payments is held, not paid.] → Documented in `docs/mercado-pago.md`
  "Where this differs"; the merchant decides in the dashboard.
- [A COP total with cents cannot be paid.] → Clear error; documented; sandbox check 9.4 may remove the
  rule.
- [Wrong account country setting.] → Caught at the first preference (Decision 6), before any money
  moves; the error names both values.
- [A webhook can take longer than 22 s when the API is slow (30 s timeout).] → Mercado Pago retries,
  and settlement is idempotent.
- [Payment search response shape comes from the SDK, not the reference.] → Unit tests use the SDK
  shape; sandbox check 9.2 confirms it.
- [`external_reference` copied from the preference to each payment is implied, not stated.] →
  Sandbox check 9.1. Without it, lookup would need the merchant order's `preference_id`.

## Migration Plan

New plugin, no data migration. Release: version `1.0.0`, `npm run build:payments`, publish when the
user asks. Rollback: remove the gateway from the catalog; installed copies keep working.

## Open Questions

- Whether more than one partial refund is allowed on the Payments API (docs silent). The code sends
  each one; Mercado Pago's rejection message is shown if it refuses. Sandbox check 9.5.
- Whether `auto_return` works for non-card methods (the docs disagree). It changes only whether the
  shopper clicks "back"; the return code handles both.

## Corrections during implementation

- **Decision 1, test files.** The signature tests are in `tests/Unit/Payment/MercadopagoClientTest.php`
  with the client tests, so the change has no separate `MercadopagoSignatureTest.php`.
- **Decision 2, `get_client()`.** It checks only the Access Token. `pay()` checks the country. A
  webhook or a check job needs no country, so a missing country must not make them fail.
- **Decision 6, item title.** The title is "Order #<number>" with no site name. The site title can
  hold HTML entities, and the product names in the description already tell the shopper what they
  pay for.
- **Decision 8, return with no payment ID.** A paid order goes to the success page also for a
  failure return with no payment ID, so a reload of an old link does not show a failed page.
- **Decision 13, failed orders.** A check stops only for a settled order, not for a failed one,
  because a later approved payment still settles a failed order (Decision 11).
- **Decision 14, full refund body.** "Empty body" is sent as the empty JSON object `{}`. Sandbox
  check 9.5 confirms that Mercado Pago reads it as a full refund.
- **Decision 15, logo.** The user asked to fetch the logo. `assets/logo.svg` is the official compact
  Mercado Pago mark (the handshake on the light-blue oval, no wordmark, 29x20), copied unchanged
  from Mercado Pago's own WooCommerce plugin (`github.com/mercadopago/cart-woocommerce`,
  `assets/images/products/credits/tooltip-logo.svg`). It has no script, event attribute, external
  reference or raster image. The wide wordmark was not used, because the admin list shows icons in a
  20x20 box.
- **Docs layout.** `docs/mercado-pago.md` follows `docs/amazon-pay.md`: 6. Webhooks, 7.
  Troubleshooting, 8. "Where this differs from the official Mercado Pago plugin".
- **Integration test.** `ConcurrencySafetyTest` also has a refund case (pending, then completed by a
  refund check), as Amazon Pay has.
