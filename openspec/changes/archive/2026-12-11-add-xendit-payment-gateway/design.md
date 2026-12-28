## Context

See `proposal.md` for the motivation and `specs/xendit-payment-gateway/spec.md` for the required
behaviour. The research was done on 2026-12-11, from the official docs at `docs.xendit.co` (append
`.md` to a page URL to get its text). Short links:

- **S** = `https://docs.xendit.co/apidocs/create-session.md`, `get-session.md`
- **M** = `https://docs.xendit.co/docs/migrate-to-payment-session.md` (updated 2026-10-22)
- **WS** = `https://docs.xendit.co/apidocs/webhook-notification-sent-defined-webhook-url-updates-payment-session.md`
- **WB** = `https://docs.xendit.co/apidocs/webhook-behavior.md`
- **R** = `https://docs.xendit.co/apidocs/create-a-refund.md`, `get-a-refund.md`
- **RW** = `https://docs.xendit.co/apidocs/refund-webhook-notification.md`

Facts that shape the design:

- **Product.** The Invoice API (`POST /v2/invoices`) is "legacy Payment Link" (M). Its pages
  (`create-invoice`, `invoice-callback`, `get-invoice`) answer 404 on the docs site, and M maps it to
  `POST /sessions`. We use **Payment Sessions** in hosted mode (`session_type: PAY`,
  `mode: PAYMENT_LINK`). Pattern A of the `payment-gateway` skill. Closest models: Revolut (webhook
  only, no job; the gateway's own session has a final `EXPIRED` state) and Mercado Pago (Bearer-style
  JSON API, account-bound currency).
- **Host and auth.** `https://api.xendit.co`, HTTP Basic (S). Test and live use one host with
  separate keys (api-keys page: "separate keys for testing and for running live"). The test hosted
  pages are `checkout-staging.xendit.co` and `dev.xen.to` (get-session). Whether the key prefix
  (`xnd_development_` / `xnd_production_`) tells the mode: docs silent. The Basic username is the
  secret key with an empty password: docs silent in the pages read, standard for Xendit; sandbox check.
- **SDK.** A PHP SDK exists (`xendit/xendit-php`), but it is a generated client for the whole API. We
  write the thin client (about 4 calls).
- **Create session** (S). `POST /sessions`. Required: `reference_id` (≤ 64), `currency`, `amount`
  (number, > 0 for PAY), `country`, `session_type`, `mode`. Currency enum: IDR, PHP, VND, THB, SGD,
  MYR, USD. Country enum: ID, PH, VN, TH, SG, MY. Used: `customer` (`type`, `reference_id`,
  `email` ≤ 50, `mobile_number`, `individual_detail.given_names`, `surname`), `description` (≤ 1000),
  `success_return_url`, `cancel_return_url` (HTTPS), `capture_method` (`AUTOMATIC`), `expires_at`
  (default 30 min; a minimum of 10 min). Response: `payment_session_id` (`ps-…`), `status` `ACTIVE`,
  `payment_link_url`, `expires_at`. There is no generic `id` field.
- **Customer `reference_id`** must be unique per business; a duplicate answers 409 `DUPLICATE_ERROR` (S).
- **Get session** (S). `GET /sessions/{id}`: statuses `ACTIVE`, `COMPLETED`, `EXPIRED`, `CANCELED`.
  `COMPLETED` is paid (M). A completed session carries `payment_id` (`py-…`) and `payment_request_id`.
- **Redirects** (S). After completion, expiry, or when the shopper stops, Xendit opens
  `success_return_url` or `cancel_return_url`. Query arguments and signature: docs silent. So a
  success return is not proof of payment, and the store always reads the session.
- **Webhooks.** URL set in the dashboard Webhook settings only; no registration API found (WB).
  Events `payment_session.completed` and `payment_session.expired` (WS). Payload:
  `{event, business_id, created, data:{payment_session_id, reference_id, status, payment_id, …}}`.
  A failed attempt sends `payment.failure` (M); we do not use it. Retry: up to 6 times, 15 min to 12 h
  apart (about 24 h in all), on a non-2xx answer (WB). The session webhook page declares no
  `x-callback-token` (WS); the refund webhook does (RW). Test mode webhooks: docs silent.
- **Refunds** (R). `POST /v3/refunds` with header `api-version: 2024-11-11`. Required: `reference_id`
  (1–255, new for each refund), `payment_id` (the `py-…` id, not the payment request id), `reason`
  (`FRAUDULENT`, `DUPLICATE`, `REQUESTED_BY_CUSTOMER`, `CANCELLATION`, `OTHERS`). Optional `amount`
  (> 0, in the payment's currency; omitted = full), `metadata`. Statuses `PENDING`, `SUCCEEDED`,
  `FAILED`. Partial refunds depend on the channel (errors `PARTIAL_REFUND_NOT_SUPPORTED`,
  `PARTIAL_REFUND_COUNTS_EXCEEDED`, `MAXIMUM_REFUND_AMOUNT_REACHED`, `REFUND_IN_PROGRESS`). Duplicate
  `reference_id` answers 409 `DUPLICATE_ERROR`. `GET /v3/refunds/{id}` reads one. Another guide
  (`refund-payment-request`) shows `payment_request_id`; the API reference wins.
- **Refund webhook** (RW). `refund.succeeded` / `refund.failed`, `x-callback-token` header,
  `data.refund_id`, `data.reference_id`, `data.payment_id`, `data.status`, `data.amount`,
  `data.currency`. `refund.succeeded` means Xendit sent the refund to the channel.
- **Rate limits** (docs `rate-limits.md`). Test 60 requests per minute per endpoint; live 600. 429
  `RATE_LIMIT_EXCEEDED`. User-Agent rules: docs silent.
- **Docs silent, sandbox checks.** Amount as decimal or minor units (examples are integers); whether
  the session response echoes `amount` and `currency`; the idempotency header on create; the
  `reference_id` uniqueness of a session; the maximum `expires_at`; whether a shopper can retry after a
  failed payment on the page; test-mode webhooks; whether `customer` is required for PAY; the create
  refund response id field; the currency each country accepts (USD is in the enum, with no country
  tie).

### Research result

| Item | Decision |
|---|---|
| Pattern | A (hosted page + query API) |
| Reference gateway to copy | Revolut (no job, webhook, refund webhook, final expired state); Mercado Pago (country and currency) |
| Confirmation | `GET /sessions/{id}`; return and webhook are hints |
| Attempt id | `<order_id>-<12 hex>` as the session `reference_id`, echoed in `data.reference_id` |
| Amount format | decimal number at the currency's scale (sandbox check) |
| `supported_currencies()` | the one currency of the saved country; `[]` with no country |
| Refund | async: kept pending, completed by `refund.succeeded` / `refund.failed` |
| Webhook events and retry rule | `payment_session.completed`, `payment_session.expired`, `refund.succeeded`, `refund.failed`; 6 retries, 15 min to 12 h, after a non-2xx |
| Check job | no: the webhook covers paid, expired and refund states (`lifecycle.md` section 7) |
| Core changes needed | none |

## Goals / Non-Goals

**Goals:**

- No path marks an order paid without a Xendit API answer that shows a `COMPLETED`, matching session.
- A forged return or webhook cannot change an order or a refund.
- No secret key reaches a log, an error or the storefront.
- The smallest plugin that follows `lifecycle.md`: one client, one builder, one provider.

**Non-Goals:**

- Core changes.
- A check job. A webhook that no retry delivers is lost: the payment or refund stays open until the
  merchant fixes it (Decision 10).
- Checking the `x-callback-token` (Decision 8).
- Product line items, payment method filters, locale, saved cards, manual capture, USD.
- Cancelling the Xendit session of an older attempt (it expires, Decision 6).

## Decisions

### 1. Plugin identity

Folder and slug `kirki-ecommerce-xendit`, provider id and settings key `xendit`, class prefix
`Xendit`, text domain `kirki-ecommerce-xendit`, `Order: 190`, `Requires Kirki eCommerce: 1.0.1`,
plugin name "Kirki eCommerce Xendit", description "Xendit payment gateway for Kirki eCommerce."
Files: `Xendit`, `XenditClient`, `XenditTransactionBuilder`, `XenditConstant`,
`XenditRejectedException`, `XenditUnknownResultException`.

### 2. Settings

| Field | Type | Notes |
|---|---|---|
| `secret_key` | `password` | Required. "Xendit Dashboard, Settings, API keys. Use a test-mode key to test, a live key to take real payments." |
| `country` | `select` | Required. Account country: ID, PH, VN, TH, SG, MY. Fixes the currency. |

The webhook URL is shown by core in the edit dialog. The `description` of `secret_key` says how to add
it in the dashboard (Decision 8). `sanitize_settings()`: `TRIM` for the key, `TEXT` for the country.
`validate_settings()`: `sometimes|string`, and `sometimes|in:ID,PH,VN,TH,SG,MY` for the country.
`get_client()` throws when the key is empty.

**No sandbox switch.** Test and live share one host and the key decides the mode, so a switch would
change nothing (`architecture.md` section 3, "No sandbox host"). The field description says which key
tests. A missing country means no currency is accepted by `pay()`.

`supported_currencies()`: `ID→IDR`, `PH→PHP`, `VN→VND`, `TH→THB`, `SG→SGD`, `MY→MYR`; `[]` with no
country, and `pay()` then throws "Choose the Xendit account country". The map is our reading of the two
enums; sandbox check 9.4 confirms it and shows whether USD works in any country.

### 3. Client and outcomes

`XenditClient(secret_key)` on `Http`, `timeout(30)`, JSON, `Authorization: Basic base64(key + ':')`,
`User-Agent: Kirki Xendit/<XenditConstant::VERSION>`. The refund calls add `api-version: 2024-11-11`.
Calls: `create_session`, `get_session`, `create_refund`, `get_refund`.

| Outcome | Condition |
|---|---|
| Success | HTTP 2xx with a JSON body |
| Rejected | HTTP 400, 401, 403, 404, 409 or 422 with a JSON body |
| Unknown | Connection error, timeout, 408, 429, any 5xx, or a body that is not JSON |

Messages hold Xendit's `message` (or `error_code`), never the URL, the headers or the key. A 401 or 403
message adds "Check the secret key". The client does not retry.

### 4. Amounts

`invoiced_total` is an integer in the minor units of the order currency. Xendit takes a number; we send
the decimal at the currency's scale: `(float) Money::from_minor($minor, $code)->getAmount()`
(`lifecycle.md` section 2), for `session.amount` and `refund.amount`. Compared values are converted
back with `Money::to_minor()` and compared as integers, with upper-case codes. If a sandbox call shows
that Xendit wants minor units, only the builder and the refund line change (sandbox check 9.2).

### 5. Attempt reference

`$order->id . '-' . bin2hex(random_bytes(6))` (≤ 64), sent as the session `reference_id` and stored
with the session id. Lookup (`find_order_for_reference()`, as Revolut): the reference must match
`^\d+-[a-f0-9]{12}$`, the id prefix finds the order, and the stored reference must equal it
(`hash_equals`). Otherwise no order matches and no API call happens. The customer `reference_id` is
`kirki-` + the attempt reference, because Xendit needs it unique (S). The refund reference has another
shape (Decision 11), so refund webhooks never match an attempt.

### 6. Starting a payment

`pay()`, following `lifecycle.md` section 3:

1. Throw when disabled, when the key or the country is empty, or when the currency is not the one of
   the country (before any call).
2. `XenditTransactionBuilder` builds the session: `reference_id`, `session_type: PAY`,
   `mode: PAYMENT_LINK`, `currency`, `amount`, `country`, `capture_method: AUTOMATIC`, `description`
   "Order #<number>", `customer` (`type: INDIVIDUAL`, `reference_id`, `email` cut to 50,
   `mobile_number` only when it is E.164 after removing spaces, dashes and brackets,
   `individual_detail.given_names` and `surname`; fallback billing → shipping → customer),
   `success_return_url`, `cancel_return_url` (Decision 7), `expires_at` (now + 24 hours, ISO 8601 UTC,
   `XenditConstant::EXPIRES_AFTER_SECONDS`).
3. `create_session()`. The answer needs a `payment_session_id` and a `payment_link_url` that starts with
   `https://`.
4. Store `{reference, session_id, amount, currency}` with `set_payment_metadata`.
5. Return a `REDIRECT` to `payment_link_url`.

On any exception: `Log::error()` and `throw_anyway(__('Xendit Payment Error: %s'))`.

**No product lines.** The docs give no rule for the sum of `items` against `amount`, and the page does
not need them. Revolut's sum rule is not needed here. **24 hours** because bank transfer and
over-the-counter channels need more than the default 30 minutes; sandbox check 9.2 confirms the maximum.
An abandoned order fails 24 hours after checkout and sends the failed email (as Revolut after 12 h).

No idempotency key exists for create (docs silent). `pay()` runs once per placement; after an unknown
result it throws (logged), and a session that Xendit did create expires unpaid.

### 7. Return URL and routing

Both URLs are `webhook_url()` + `?xendit_return=success|cancel&reference=<attempt>`. A GET goes to
`handle_return()`; a POST goes to `webhook()`.

`handle_return()`: read the argument and the reference; find the order (Decision 5), else 303 home with
no API call; `get_session(stored id)`; `confirm()` (Decision 9); 303:

| Outcome | Page |
|---|---|
| `PAID`, `ALREADY_PAID`, `HELD`, `UNKNOWN` | success |
| `PENDING` (session `ACTIVE`) | success for the success argument, failed for the cancel argument |
| `FAILED` (expired), `ORDER_CANCELLED`, `NOT_CONFIRMED` | failed |

Every return catches every `Throwable`, logs it and redirects to home. A cancel return reads the session
too, because the shopper may have paid before the cancel link. It changes nothing while the session is
`ACTIVE`.

### 8. Webhook

`webhook()` reads the raw body from `php://input`.

1. A body that is not JSON, or has no `event` → `true` with a warning.
2. Event not in `payment_session.completed`, `payment_session.expired`, `refund.succeeded`,
   `refund.failed` → `true`.
3. A `refund.*` event → Decision 11. Otherwise find the order from `data.reference_id`
   (Decision 5). No order → `true`, no API call (other integrations, older attempts).
4. `data.payment_session_id` must equal the stored session id (`hash_equals`), else warning, `true`.
5. `get_session()` → `confirm()`. `OUTCOME_UNKNOWN` → `false` (HTTP 400, so Xendit retries); every
   other outcome → `true`.

**The token is not checked.** The webhook only names a session; the answer of `GET /sessions/{id}`
decides, and the stored id must match, so a forged webhook can only cause one read. The session webhook
page declares no token (WS). This saves a settings field and a verifier, and follows `lifecycle.md`
section 4 (a message with a query API behind it is only a hint). Alternative: an optional
`webhook_token` field with a `hash_equals` check that only logs a warning. Rejected: it protects
nothing that the API read does not.

The merchant adds the store webhook URL in the Xendit dashboard (Settings, Webhooks) for the
payment session events and the refund events. The `secret_key` description says so, and
`docs/xendit.md` has the steps.

### 9. Confirmation and settlement

`confirm(order, session)` takes a session that was read before the lock. The session `payment_session_id`
must equal the stored id, and `reference_id`, when present, must equal the stored attempt; otherwise
warning and `OUTCOME_NOT_CONFIRMED`.

| Session `status` | Outcome |
|---|---|
| `COMPLETED` | settle under the lock (below) |
| `ACTIVE` | `OUTCOME_PENDING`, no change |
| `EXPIRED` | failure (below) |
| `CANCELED` (not set by us) and other | `OUTCOME_NOT_CONFIRMED`, warning log |

Settlement, as `Revolut::confirm()` and `Sslcommerz::apply_settlement()`: `DB::begin_transaction()`,
`lock_order()`, read the order again, then in order:

- paid / refunding / refunded → `OUTCOME_ALREADY_PAID`; critical log when the stored transaction id
  differs ("check for a double payment");
- `unpaid_cancelled` / `failed_cancelled` → critical log "refund it in Xendit" → `OUTCOME_CANCELLED`;
- merge `STORED_PAYMENT_FIELDS` into the metadata: session `status`, `payment_id`,
  `payment_request_id`, and `paid_amount` / `paid_currency` when the session reports them;
- amount or currency differ from the order → `mark_as_on_hold` once + critical log → `OUTCOME_HELD`
  (money moved, success page). When the session reports no amount, the stored amount and currency of the
  attempt stand in (the session was created for them);
- `set_transaction_id(payment_id)` (the refund API needs it), `mark_payment_as_paid()` →
  `OUTCOME_PAID`. A `COMPLETED` session with no `payment_id` puts the order on hold with a critical log
  and gives `OUTCOME_HELD` (see "Corrections during implementation"), because the refund would be impossible.

No fee is stored: the docs give no field for it.

**Failure.** The Xendit docs say nothing about a retry on the page after a failed payment, and a failed
attempt never ends the session. `EXPIRED` is the final state of the gateway's own session (the same case as
a Revolut order, `lifecycle.md` section 6), so any path that reads it fails the store payment under the
lock, unless the order is settled → `OUTCOME_FAILED`. `payment.failure` is not subscribed.

### 10. No scheduled checks

The gateway has no check job. Xendit sends a webhook for every final state we need (paid, expired,
refund succeeded, refund failed) and sends it again up to six times, 15 minutes to 12 hours apart, for
about 24 hours (WB). The payment is also confirmed by the shopper return. A webhook that no retry delivers
(the store was down for more than a day) is lost: the order or refund stays open until the merchant
resends the event from the Xendit dashboard (Webhook tab) or fixes the order by hand. `docs/xendit.md`
says this in "Where this differs". Whether test mode sends webhooks is docs silent: if it does not, the
return settles test payments (sandbox check 9.3).

### 11. Refunds

`refund()`:

- Needs a `payment_transaction_id` that starts with `py-`; otherwise throws before any call.
- Reference: `<order_id>-r-` + the first 24 hex characters of
  `sha256(order_id . '|' . earlier_refund_count . '|' . invoiced_amount . '|' . <UTC hour>)`. Xendit
  answers 409 for a repeated `reference_id`, which stops a double refund; the hour window lets the same
  amount be sent again after a refused refund (as Revolut and Amazon Pay).
- Body `{reference_id, payment_id, amount, reason: REQUESTED_BY_CUSTOMER, metadata: {order_number}}`.
  `amount` is `invoiced_amount` as a decimal (Decision 4); no `currency` field exists.
- Answer: if the refund `status` is `FAILED` → throw. Otherwise (`PENDING` or `SUCCEEDED`) store the
  refund id on the row (`refund_id`) and keep it pending.
- Rejected (400, 409 and the like) → throw with the Xendit message. Unknown → throw "Xendit did not
  confirm the refund. Check the Xendit dashboard before you try again. A repeat in the same hour does not
  refund twice."

Refund webhook: `data.reference_id` matches `^(\d+)-r-[a-f0-9]{24}$`. Find the order, check the
provider, and find the pending refund row whose `refund_id` equals `data.refund_id`. `get_refund()` →
`SUCCEEDED` → `COMPLETED` through `Order::update_refund`; `FAILED` → `CANCELLED` + warning; `PENDING` →
no change. Unknown API result → `false` (HTTP 400). Any other miss → `true`. A refund is never completed
twice (only a pending row is read).

### 12. Logo

`assets/logo.svg` must be the official Xendit mark, supplied by the user. The build stops without it. It
is checked for scripts, event attributes and external references, and shown at 20×20.

## Risks / Trade-offs

- [Amount may be minor units, not decimal.] → The unit tests pin the decimal; sandbox check 9.2 sends
  PHP 10.50 and IDR 10000. Only the builder and refund line change if it differs.
- [Country-to-currency map is our reading.] → Sandbox check 9.4; a wrong pair shows Xendit's own error.
- [The session may need `items` or a different `customer`.] → Sandbox check 9.2; the builder is one class.
- [Test mode may send no webhook.] → The return settles; documented.
- [A lost webhook after 24 hours.] → Documented; the merchant can resend from the dashboard.
- [A shopper pays on a session after a cancel return and a second attempt.] → Settlement under the lock
  finds the order paid (critical log, "check for a double payment") or cancelled (critical log).
- [Abandoned orders fail after 24 hours and send the failed email.] → Documented.
- [USD is in Xendit's enum but has no country tie.] → Not supported; sandbox check 9.4 may add it.

## Migration Plan

New plugin, no data migration. Release: version `1.0.0`, `npm run build:payments`, publish when the user
asks. Rollback: remove the gateway from the catalog; installed copies keep working.

## Open Questions

- Whether the session response echoes `amount`, `currency` and `reference_id`. Decision 9 uses them only
  when present. Sandbox check 9.2.
- Which dashboard setting turns on the session and refund webhooks, and whether the expired event
  needs its own switch (as the legacy invoice did). Sandbox check 9.3; the doc steps follow the result.
- The id field of the create-refund response (`id`, `refund_id`). The client reads both; sandbox check
  9.5.

## Corrections during implementation

- **Decision 9, completed session without a payment ID.** The design said `OUTCOME_NOT_CONFIRMED`.
  That sends the shopper to the failed page, which offers a second payment, while the money moved. The
  order is put on hold once with a critical log and the outcome is `OUTCOME_HELD` (success page), as for
  a wrong amount.
- **Decision 4, amount comparison.** The reported amount is cast to a float and compared exactly with the
  expected decimal, with no tolerance. A check of 5,000,001 amounts at scale 2 found no difference after a
  JSON round trip, or when the amount comes back as a string or a plain number. It is not converted to
  minor units: a conversion that rounds could hide a mismatch. A real sandbox answer that differs shows
  as an order on hold, with a critical log (task 9.2).
- **Logo.** `assets/logo.svg` is the official Xendit mark that the user supplied (16×16, five paths, no
  script, event attribute or external reference). It replaced the temporary Simple Icons mark.
