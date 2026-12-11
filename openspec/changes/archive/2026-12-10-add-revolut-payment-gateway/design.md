## Context

See `proposal.md` for the motivation and `specs/revolut-payment-gateway/spec.md` for the required
behaviour. The research was done on 2026-12-10.

**The Revolut docs site refuses automated reads** (`developer.revolut.com` answers HTTP 403 to every
fetch, also with a browser User-Agent; only the Hosted Checkout guide was readable once). The facts
below therefore come from three official sources. Short links:

- **O** = the official OpenAPI file of the Merchant API, version `2026-10-06`:
  `https://github.com/revolut-engineering/revolut-openapi/blob/master/yaml/merchant-2026-10-06.yaml`
  (also `json/merchant-2026-10-06.json`). Operation names below are its `operationId`s.
- **H** = Hosted Checkout guide:
  `https://developer.revolut.com/docs/guides/accept-payments/online-payments/hosted-checkout-page/api`.
- **W** = Revolut's own WooCommerce plugin 4.22.13
  (`https://wordpress.org/plugins/revolut-gateway-for-woocommerce/`), read for the webhook signature
  and the webhook registration, which live on unreadable guide pages.

Facts that shape the design:

- **Product.** Merchant API + Hosted Checkout Page. `POST /api/orders` returns `checkout_url`, a page
  hosted by Revolut that offers card, Apple Pay, Google Pay and Revolut Pay (O `createOrder`, H).
  Pattern A of the `payment-gateway` skill. `payments/kirki-ecommerce-mercado-pago` is the closest
  model (Bearer JSON API, HMAC webhook as a hint, hosted page with retry).
- **Hosts and auth.** Live `https://merchant.revolut.com`, sandbox
  `https://sandbox-merchant.revolut.com` (O `servers`). `Authorization: Bearer <secret key>` (O
  `Bearer-Auth`). Every call needs `Revolut-Api-Version: YYYY-MM-DD`; a call without it fails (O
  `info`, parameter `Revolut-Api-Version`). Sandbox and live are separate accounts with separate keys.
- **Signed keys.** A key "with signing enabled" must sign every **production** request with Ed25519
  (`Revolut-Api-Timestamp` + `Revolut-Api-Signature`); sandbox accepts such a key without a signature
  (O parameters `Authorization`, `Revolut-Api-Signature`). Whether signing is on by default for a new
  key: docs silent (unreadable guide). The error for a missing signature: docs silent.
- **SDK.** None for PHP on the Merchant API. W uses its own client. Write the thin client.
- **Create order** (O `Order-Creation-v8`). Required: `amount` (integer, minor units per ISO 4217),
  `currency`. Used: `description`, `customer` (`full_name`, `email`, `phone` in E.164),
  `merchant_order_data.reference` (our reference), `redirect_url` (≤ 2000, http/https, host not
  `localhost` and not an IP), `expire_pending_after` (ISO 8601, `PT1M`–`PT720H`, default 30 days; an
  expired order becomes `failed` and sends `ORDER_FAILED`), `line_items[]`, `shipping`. Default
  `capture_mode` is `automatic`. **No idempotency key on create** (only refund has
  `Idempotency-Key`).
- **Line items.** "Required for merchants collecting payment for one or multiple products/services
  … Omitting this information may trigger additional scrutiny". **If `line_items` are sent, `amount`
  must equal the sum of their `total_amount`.** Item: `name` (≤ 250), `type` (`physical`|`service`),
  `quantity.value`, `unit_price_amount`, `total_amount` (incl. taxes and discounts) (O).
- **Shipping.** "Required for merchants shipping physical goods". `address.street_line_1`, `city`,
  `country_code` (2 letters), `postcode` are required (each ≤ 100), `street_line_2`, `region`
  optional; `contact` needs `email` or `phone` (O).
- **Order response** (O `Order-v8`): `id` (UUID), `type` (`payment`, `refund`, …), `state`,
  `amount`, `currency`, `outstanding_amount`, `checkout_url`, `merchant_order_data.reference`,
  `payments[]` (`id`, `state`, `decline_reason`, `amount`, `currency`, `payment_method.type`,
  `risk_level`, `fees[]` with `type` `fx|acquiring`, `amount`, `currency`). Order `state`:
  `pending`, `processing`, `authorised` (manual capture), `completed` ("successfully captured and
  settled"), `cancelled`, `failed`. `GET /api/orders/{order_id}` reads it (O `retrieveOrder`).
- **Retry on the page.** After a decline the page shows "Try again", the `checkout_url` stays valid,
  and each attempt adds a `payments[]` entry to the same order (H). A declined payment does not make
  the order final; the order becomes `failed` only on expiry (H, O).
- **Return.** "For the Hosted Checkout Page, `redirect_url` is the post-success URL — the customer is
  redirected only after a successful payment" (O). There is no fail or cancel return. Which query
  arguments Revolut adds: docs silent (H says only "the order ID from the URL parameters").
- **Webhooks.** Registered **only by API**: `POST /api/webhooks {url, events}` returns `id`, `url`,
  `events`, `signing_secret`; `GET /api/webhooks` lists, `DELETE /api/webhooks/{id}` removes; at most
  **10** per account (422 above that) (O `createWebhook`). W registers on settings save in the same
  way. Payload: `{event, order_id, merchant_order_ext_ref}`, where `merchant_order_ext_ref` is our
  `merchant_order_data.reference` (O `Webhook-Order-Event`). Order events: `ORDER_COMPLETED`,
  `ORDER_AUTHORISED`, `ORDER_CANCELLED`, `ORDER_FAILED`, `ORDER_PAYMENT_DECLINED`,
  `ORDER_PAYMENT_FAILED`, and others. Refund orders send the same events with their own `order_id`
  (O `webhookEvent`). Source IPs: live `35.246.21.235`, `34.89.70.170`; sandbox `35.242.130.242`,
  `35.242.162.241` (O). Retry policy: see "Corrections during implementation" (3 retries, 10 minutes apart, after a 4xx).
- **Signature.** Headers `Revolut-Signature` and `Revolut-Request-Timestamp` (O). W computes
  `'v1=' . hash_hmac('sha256', 'v1.' . $timestamp . '.' . $raw_body, $signing_secret)` and compares
  with `hash_equals` (W `api/class-revolut-webhook-controller.php`). Several signatures in one header
  during secret rotation and a timestamp window: docs silent (unreadable guide).
- **Refunds** (O `refundOrder`). `POST /api/orders/{order_id}/refund {amount, currency, description,
  merchant_order_data}`; only for a `completed` order; several partial refunds up to the order
  amount. It creates a new order with `type: refund` and `related_order_id`. **Asynchronous: up to 2
  days** to a final state. `Idempotency-Key` header supported; retention docs silent. From version
  `2026-09-22`, a declined Revolut Pay refund answers **200** with the refund order and
  `payments[].decline_reason`; a declined card refund answers **400** without the reason. The
  example of a declined refund has order `state: processing` and payment `state: declined`.
- **Errors.** `Error-v2`: `code` (string or integer), `message` (not always present), `timestamp`.
  Statuses: 400, 401, 403, 404, 409 (refund), 422, 500 (O).
- **Currencies.** The supported list is on a Help Center page (unreadable). W declares 27:
  AED, AUD, BGN, CAD, CHF, CZK, DKK, EUR, GBP, HKD, HUF, ILS, ISK, JPY, MXN, NOK, NZD, PLN, QAR,
  RON, SAR, SEK, SGD, THB, TRY, USD, ZAR (W `class-wc-payment-gateway-revolut.php`). Minimum: a card
  payment needs at least about $0.005 (O `amount`).
- **Framework.** `Http` returns a response and does not throw. The core `GET` webhook route calls
  `handle_return()`, and the `POST` route calls `webhook()` and answers 200 or 400. Tests run on
  PHP 7.4 in Docker.

### Research result

| Item | Decision |
|---|---|
| Pattern | A (hosted page + query API) |
| Reference gateway to copy | Mercado Pago (structure, client, refunds); SSLCommerz (settlement) |
| Confirmation | `GET /api/orders/{id}`; return and webhook are hints; HMAC checked |
| Attempt id | `<order_id>-<12 hex>` in `merchant_order_data.reference`, echoed as `merchant_order_ext_ref` |
| Amount format | integer minor units, sent as it is |
| `supported_currencies()` | `[]`: Revolut decides (see Corrections) |
| Refund | async: kept pending, completed by the refund-order webhook |
| Check job | none; return and webhook only (Decision 13) |
| Core changes needed | none |

## Goals / Non-Goals

**Goals:**

- No path marks an order paid without a Revolut API answer that shows a `completed`, matching order.
- A forged return or webhook cannot change an order or a refund.
- A lost return and a lost webhook do not lose a payment.
- No secret key, signing secret or signature reaches a log, an error or the storefront.

**Non-Goals:**

- Core changes.
- Ed25519 request signing (the docs that describe the message are unreadable, and an unsigned key
  works); the merchant creates a key without signing.
- Cancelling the Revolut order of an older attempt (it expires in 12 hours).
- Scheduled payment and refund checks (no job; a lost webhook is not recovered).
- Acting on `risk_level` (it is a card score before authorisation, not a post-payment fraud flag);
  it is stored in the metadata only.

## Decisions

### 1. Plugin identity

Folder and slug `kirki-ecommerce-revolut`, provider id and settings key `revolut`, class prefix
`Revolut`, text domain `kirki-ecommerce-revolut`, `Order: 180`, `Requires Kirki eCommerce: 1.0.1`,
plugin name "Kirki eCommerce Revolut", description "Revolut payment gateway for Kirki eCommerce."

Files: `Revolut`, `RevolutClient`, `RevolutTransactionBuilder`, `RevolutConstant`,
`RevolutRejectedException`, `RevolutUnknownResultException`. No separate signature class: the check is one HMAC line in the provider.

### 2. Settings

| Field | Type | Notes |
|---|---|---|
| `secret_key` | `password` | Required. "Revolut Business → APIs → Merchant API → Secret key. Create the key without request signing." |
| `sandbox` | `checkbox` | Sandbox Mode. A missing value means sandbox. Use a key from `sandbox-business.revolut.com`. |

Stored by the provider, never shown as fields and never accepted from the request:
`webhook_id`, `webhook_fingerprint` (Decision 10). The signing secret is stored in `webhook_secret`.

`sanitize_settings()`: `TRIM` for the key, `BOOL` for the switch. `validate_settings()`:
`sometimes|string` and `sometimes|boolean`. `get_client()` throws when the key is empty.

### 3. Client and outcomes

`RevolutClient(secret_key, sandbox)` on `Http`, `timeout(30)`, JSON. Headers on every call:
`Authorization: Bearer`, `Revolut-Api-Version: 2026-10-06` (`RevolutConstant::API_VERSION`),
`User-Agent: Kirki Revolut/<RevolutConstant::VERSION>`. Calls: `create_order`, `get_order`,
`create_refund` (with `Idempotency-Key`), `list_webhooks`, `create_webhook`, `delete_webhook`.

| Outcome | Condition |
|---|---|
| Success | HTTP 2xx with a JSON body (or an empty body for `delete_webhook`) |
| Rejected | HTTP 400, 401, 403, 404, 409 or 422 with a JSON body |
| Unknown | Connection error, timeout, 408, 429, any 5xx, or a body that is not JSON |

Messages hold Revolut's `message` (or the `code` when no message), never the URL, headers or key. A
401 or 403 message adds "Check the secret key and Sandbox Mode. Keys with request signing are not
supported." The client does not retry. The version is pinned so a Revolut change cannot alter
response shapes; `2026-10-06` is the newest and includes the 200 answer for declined Revolut Pay
refunds.

### 4. Amounts

`invoiced_total` is already in ISO 4217 minor units of the order currency (moneyphp), which is what
Revolut takes, so it is sent as it is, for JPY and ISK too. Compared values are integers and
upper-case codes. `supported_currencies()` returned the 27 codes of W at first (now `[]`, see Corrections); the account may accept fewer,
and Revolut's create error is shown (logged) in that case (sandbox check 9.6).

### 5. Attempt reference

`$order->id . '-' . bin2hex(random_bytes(6))`, sent as `merchant_order_data.reference` and stored
on the order with the Revolut order id. Lookup (`find_order_for_reference()`, as Mercado Pago): the
reference must match `^\d+-[a-f0-9]{12}$`, the id prefix finds the order, and the stored reference
must equal it (`hash_equals`). Otherwise no order matches and no API call happens. A refund
reference has another shape, so refund-order webhooks never match.

### 6. Starting a payment

`pay()`, following `lifecycle.md` section 3:

1. Throw when disabled or when the key is empty. (The currency check was removed: Revolut decides.)
2. `RevolutTransactionBuilder` builds the order: `amount`, `currency`, `description`
   "Order #<number>", `customer` (`full_name`, `email`, and `phone` only when it is E.164 after
   removing spaces, dashes and brackets; fallback billing → shipping → customer), `merchant_order_data.reference`,
   `redirect_url` (Decision 7), `expire_pending_after: PT12H` (Decision 11), `line_items` (Decision
   8), `shipping` (Decision 8).
3. `create_order()`. The response needs an `id` and a `checkout_url` that starts with `https://`.
4. Store `{reference, revolut_order_id, amount, currency, sandbox}` with `set_payment_metadata`.
5. Return a `REDIRECT` to `checkout_url`.

No idempotency key exists for create. `pay()` runs once per placement; after an unknown result it
throws (logged), and an order that Revolut did create expires unpaid after 12 hours.

### 7. Return URL and routing

`redirect_url` = `webhook_url()` + `?revolut_return=1&reference=<attempt>`. Revolut opens it only
after a successful payment. A GET goes to `handle_return()`; a POST without `revolut_return` goes to
`webhook()`.

`handle_return()`: find the order by `reference` (Decision 5), else 303 home with no API call;
`get_order(stored revolut_order_id)`; `confirm()` (Decision 9); 303 to the page:

| Outcome | Page |
|---|---|
| `PAID`, `ALREADY_PAID`, `HELD_CAPTURED`, `PENDING`, `UNKNOWN` | success |
| `FAILED`, `ORDER_CANCELLED`, `NOT_CONFIRMED` | failed |

Every return ends in a 303. It catches every `Throwable`, logs it, and redirects home.

Alternative: read the order id that Revolut may add to the URL. Its name is docs silent, and our own
reference already gives the order and its stored Revolut id.

### 8. Line items and shipping

Product lines: `name` (product name, cut to 250), `type` `physical` when `is_physical_product`, else
`service`, `quantity.value` = quantity, `unit_price_amount` = `invoiced_price`, `total_amount` =
`invoiced_total`. Plus one `service` line "Shipping" with `invoiced_shipping_total` when it is above
zero. **If the sum of `total_amount` is not equal to `invoiced_total`** (order-level tax, coupons,
fees, rounding), send one `service` line "Order #<number>" for `invoiced_total` instead.

`shipping` is sent only when the shipping address has all four required fields (street line 1,
city, 2-letter country, postcode) and an email or a phone for `contact`; values cut to the limits.

How the other gateways do it: Stripe sends product lines and a shipping rate and never checks the
sum; Mercado Pago always sends one total line (no total field); Afterpay sends product lines for
display only (separate total). Revolut has both a total and a strict sum rule, so the store sends
the detail when it adds up and the Mercado Pago single line when it does not.

### 9. Confirmation and settlement

`confirm(order, revolut_order)`, with the Revolut order already read from the API (every call
before the lock). The Revolut order `id` must equal the stored id, `type` must be `payment`, and
`merchant_order_data.reference`, when present, must equal the stored attempt; otherwise warning log
and `OUTCOME_NOT_CONFIRMED`.

| Revolut order `state` | Outcome |
|---|---|
| `completed` | settle under the lock (below) |
| `pending`, `processing`, `authorised` | `OUTCOME_PENDING`, no change |
| `failed`, `cancelled` | failure (Decision 11) |
| other | `OUTCOME_NOT_CONFIRMED`, warning log |

Settlement, as `Sslcommerz::apply_settlement()`: `DB::begin_transaction()`, `lock_order()`, read the
order again, then in order:

- paid / refunding / refunded → `OUTCOME_ALREADY_PAID`; critical log when the stored transaction id
  differs ("check for a double payment");
- `unpaid_cancelled` / `failed_cancelled` → critical log "refund it in Revolut Business" →
  `OUTCOME_ORDER_CANCELLED`;
- merge `STORED_PAYMENT_FIELDS` into the metadata: Revolut order `state`, `amount`, `currency`, and
  from the completed payment `payment_id`, payment `state`, `payment_method.type`, `risk_level`;
- `amount` or `currency` differ from the order → `mark_as_on_hold` once + critical log with both
  values → `OUTCOME_HELD_CAPTURED` (money moved, success page);
- `set_transaction_id(revolut_order_id)` (the refund API needs the order id), `mark_payment_as_paid()`,
  and `set_payment_provider_fee()` with the sum of the completed payment's `fees[].amount` whose
  currency equals the order currency (other currencies are skipped) → `OUTCOME_PAID`.

The completed payment is the last `payments[]` entry with state `completed` or `captured`. If none
is found, the order state still decides and no fee is stored.

### 10. Webhook registration

`save_settings()` override (as `Stripe::save_settings()`):

1. Drop `webhook_*` keys from the incoming data.
2. No secret key → save, with no webhook fields.
3. `fingerprint = sha256(sandbox . '|' . secret_key . '|' . webhook_url())`. Same as the stored one
   and a signing secret is stored → keep the stored webhook fields (this also covers the
   enable/disable save, which passes the current settings).
4. Otherwise, with the new key and mode: `list_webhooks()`, `delete_webhook()` for each one whose
   `url` equals `webhook_url()`, then `create_webhook({url: webhook_url(), events: [ORDER_COMPLETED,
   ORDER_CANCELLED, ORDER_FAILED]})`, and store `id`, the fingerprint, and `signing_secret` in `webhook_secret`.
5. Any rejected or unknown result → throw "Revolut did not register the webhook: <message>". Nothing
   is saved. This also tells the merchant at once that a key is wrong.

The store needs a public HTTPS URL anyway (`redirect_url` refuses `localhost`), so a failed
registration on a local site is expected; dev mode uses `KECOM_WEBHOOK_BASE_URL`.

The signing secret is in the `webhook_secret` setting, which the admin settings API returns to the
admin, the same as the secret key and Stripe's `webhook_secret`.

Alternative: no webhook, only the return and checks (as bKash). Rejected by the user: a lost
return would wait 5 minutes for the first check, and the order-level `failed` would wait for a check.

### 11. Failure and expiry

Revolut never returns on a decline, and the shopper can try again on the page, so a single declined
payment changes nothing (the `ORDER_PAYMENT_DECLINED` and `ORDER_PAYMENT_FAILED` events are not
subscribed). Each Revolut order is created with `expire_pending_after: PT12H`. An order-level
`failed` or `cancelled` state from `GET /api/orders/{id}` is final at Revolut, so any path that reads
it (webhook, check, return) marks the store payment failed under the lock, unless the order is
settled → `OUTCOME_FAILED`. The customer gets the normal "payment failed" email and can pay again
with a new attempt.

This differs from the skill rule for gateways with retry ("a webhook or a check never fails the
order"), which exists because one rejected payment is not final there. Here the failure is the
gateway's own final order state, not one payment. The skill gets this case (task 8.6).

### 12. Webhook

`webhook()`:

1. Raw body from `php://input`, headers from `Superglobals::server('HTTP_REVOLUT_SIGNATURE')` and
   `HTTP_REVOLUT_REQUEST_TIMESTAMP`. A body that is not JSON or has no `event` → `true` with a
   warning (a retry cannot help).
2. Signature, when a signing secret is stored: expected `v1=` + HMAC-SHA256 of
   `v1.<timestamp>.<raw body>`; the header may hold several comma-separated values, and any match
   passes (`hash_equals`). A failed check logs a warning and processing continues, because the API
   answer decides (`lifecycle.md` section 4). No timestamp window: a replay only re-runs an
   idempotent check.
3. Event not in `ORDER_COMPLETED`, `ORDER_CANCELLED`, `ORDER_FAILED` → `true`.
4. A `merchant_order_ext_ref` of the refund shape → refund webhook (Decision 14). Otherwise the order
   comes from the reference (Decision 5). No order → `true`, no API call (other integrations,
   older attempts).
5. Payload `order_id` must equal the stored Revolut order id (`hash_equals`), else warning, `true`.
6. `get_order()` → `confirm()`. `OUTCOME_UNKNOWN` → `false` (400, so Revolut sends it again: 3 more times, 10 minutes apart, official `webhookEvent`
   docs);
   every other outcome → `true`.

### 13. No scheduled checks

The gateway has no check job. A payment is confirmed by the customer return or by a webhook, and a
refund by its webhook. Revolut sends a webhook again only after an HTTP 4xx answer or a timeout, 3
more times, 10 minutes apart (O `webhookEvent`). A webhook that no retry delivers is lost: the
payment or the refund stays open until the merchant fixes it in Revolut Business. This was the
user's decision, taken after this limit was shown.

### 14. Refunds

`refund()`:

- Needs `payment_transaction_id` in UUID form; otherwise throws before any call.
- Reference and `Idempotency-Key`: `<order_id>-r-` + the first 24 hex characters of
  `sha256(order_id . '|' . earlier_refund_count . '|' . invoiced_amount . '|' . <UTC hour>)`. Key
  retention is docs silent, so the UTC-hour window of Amazon Pay and Mercado Pago is used: a repeat
  in the same hour cannot refund twice, and a refused refund can be tried again in the next hour.
- Body `{amount: invoiced_amount, currency, description: "Refund for order #<number>",
  merchant_order_data: {reference}}`.
- Answer 200 or 201: if the refund order `state` is `failed` or `cancelled`, or a payment state is
  `declined`, `failed` or `cancelled` → throw with the `decline_reason`. Otherwise store the refund
  order `id` on the row (`refund_id`), keep it pending.
- Rejected (400 declined card refund, 409, 422) → throw with the Revolut message. Unknown → throw
  "Revolut did not confirm the refund. Check Revolut Business before you try again. A repeat in the
  same hour does not refund twice."

The refund is not completed inside `refund()` (`lifecycle.md` section 8).

Refund webhook (user request; Revolut sends the same order events for a refund order, with its own
`order_id` and our refund reference as `merchant_order_ext_ref`, O `webhookEvent`): the reference
matches `^(\d+)-r-[a-f0-9]{24}$`. Find the order, check its provider, and find the pending refund
row whose `refund_id` equals the payload `order_id` (UUID). `get_order(refund order id)` →
`completed` → `COMPLETED` through `Order::update_refund`; `failed` / `cancelled` or a declined
payment → `CANCELLED` + warning; otherwise no change. Unknown API result → `false` (400). Any other
miss → `true`.

### 15. Logo

`assets/logo.svg` must be the official Revolut mark, supplied by the user. The build stops without
it. It is checked for scripts, event attributes and external references, and shown at 20×20.

## Risks / Trade-offs

- [Docs site unreadable; some facts come from W, not the docs.] → Every such fact is marked, and
  sandbox checks 9.2–9.6 confirm them. A wrong fact is recorded under "Corrections during
  implementation".
- [A key with request signing fails in production only.] → Field description and docs say to create
  a key without signing; the 401/403 message names it. Sandbox cannot show this error (it accepts
  signed keys unsigned).
- [The account accepts fewer currencies than the 27.] → Revolut's create error is logged and shown as
  the payment error; documented.
- [Line items that do not add up fall back to one line.] → No money risk; Revolut sees less detail
  for those orders only.
- [The 10-webhook limit on the account.] → Same-URL webhooks are deleted first; a 422 is shown on
  save.
- [The webhook of a previous key or mode stays on the old account.] → Harmless (no order matches its
  calls); documented.
- [Revolut may add its own query arguments to `redirect_url`.] → Only `revolut_return` and
  `reference` are read.
- [A store order fails 12 hours after an abandoned checkout and sends the failed email.] → The user
  chose this; documented in `docs/revolut.md`.

## Migration Plan

New plugin, no data migration. Release: version `1.0.0`, `npm run build:payments`, publish when the
user asks. Rollback: remove the gateway from the catalog; installed copies keep working.

## Open Questions

- Whether `GET /api/orders/{id}` echoes `merchant_order_data.reference` (O lists it on `Order-v8`).
  The check in Decision 9 runs only when it is present. Sandbox check 9.2.
- Whether a completed payment carries `fees[]` at once. Without them no fee is stored. Sandbox check
  9.2.

## Corrections during implementation

- **Decision 8, line items (confirmed, no change).** `RecalculateCartAction` builds `base_total` as
  the sum of the item totals (tax included) plus the shipping total, and the shipping total is
  subtotal − discount + shipping tax (`build_shipping_result()`). `invoiced_shipping_total` is that
  shipping total, so the shipping line already holds the shipping tax. In a single-currency order
  the lines add up exactly. Only an order in another currency, where each amount is converted on its
  own, can be off by a minor unit and fall back to the single line.
- **Decision 9, stored fields.** The Revolut amount and currency are stored as `paid_amount` and
  `paid_currency`, so they do not replace the `amount` and `currency` that `pay()` stored.
- **Decisions 2 and 10, manual webhook (user request).** Revolut Business also lets the merchant
  create a webhook by hand, and it shows the signing secret then. A new optional `webhook_secret`
  field (`password`, `TRIM`, `sometimes|string`) takes that secret. With a value, `save_settings()`
  registers nothing and stores no `webhook_*` registration fields; empty, the automatic registration
  runs as before. The registered signing secret is stored in the same `webhook_secret` field, so one
  value is used for the signature check. A `webhook_secret` that equals the stored one, while a
  stored fingerprint exists, is the registered secret that the form sends back: it stays automatic.
  Any other value is manual. A webhook that the store registered before the switch stays on the
  Revolut account; its calls fail the signature check (warning only) and the API still decides.
- **Sandbox, 2026-12-10: webhook list shape.** `GET /api/webhooks` answers `{"webhooks": [...]}`
  (O `retrieveWebhookList`, confirmed live), not a bare list. `RevolutClient::list_webhooks()` read
  a bare list, so a same-URL webhook was never found, and the next registration failed with "Webhook
  with URL ... already exists". It now reads the `webhooks` key. Live check: a forced registration
  deletes the old webhook, creates one, and leaves exactly one on the account.
- **Sandbox, webhook retry rule.** The "docs silent" note in the facts is wrong. The official
  `webhookEvent` text says: answer 2xx-3xx to acknowledge; after an HTTP 4xx or a timeout, Revolut
  sends the event 3 more times, 10 minutes apart. Decision 13 follows from this.
- **Sandbox, refund webhooks.** A refund order sends `ORDER_COMPLETED` to the store webhook with
  `merchant_order_ext_ref` = our refund reference (`<order id>-r-<24 hex>`). A 1.00 USD partial, a
  second 2.00 USD partial and a full refund each went `pending` to `completed` in about 15 seconds
  through the webhook alone, with no job. The signature (`v1=` HMAC over `v1.<timestamp>.<body>`)
  checked out on real deliveries. A webhook that is answered 400 and retried was not triggered.
- **Sandbox, payment.** One Google Pay payment (USD): the return URL got no query argument from
  Revolut beyond ours; `GET /api/orders/{id}` echoed `merchant_order_data.reference`; there was no
  `fees` field; the order was paid. A declined card followed by a paid card was not tested.
- **Sandbox, currencies (resolved: no list).** The API error for an invalid currency lists 32 codes.
  The sandbox rejected BGN, which was on the 27-code list, and accepted CLP, COP, INR, KRW, PHP and
  RSD, which were not. Which currencies work also depends on the merchant account and the payment
  method, so no fixed list is right. `supported_currencies()` now returns `[]` (the base class then
  accepts every code), the `SUPPORTED_CURRENCIES` constant and the check in `pay()` are removed, and
  Revolut's own refusal is shown to the customer and logged. This replaces every "27 codes" line above.
- **Core refund rule (not Revolut).** The refundable amount is the order total, minus earlier
  pending and completed refunds, minus the shipping total (`CreateRefundAction`). A refund needs a
  paid order that is delivered or cancelled.
- **Decision 15, logo.** The user supplied `assets/logo.svg`: a 16×16 square Revolut mark with an
  internal clip path only, no script, event attribute or external reference.
