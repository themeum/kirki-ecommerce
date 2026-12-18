## Context

See proposal.md for the motivation. The gateway follows the `payment-gateway` skill (pattern A, hosted
page plus server query) and copies the structure of `payments/kirki-ecommerce-mercado-pago` and
`payments/kirki-ecommerce-revolut`.

### Gateway facts

Sources: **[A]** https://support.billplz.com/api (the API reference; `www.billplz.com/api` redirects
to it), **[Q]** https://support.billplz.com/guide/api-quick-start, **[W]**
https://support.billplz.com/guide/webhooks-and-callbacks, **[S]**
https://support.billplz.com/guide/sandbox-testing. The docs were read on 2026-12-17 (the Payment
Completion section was read verbatim from [A]). Nothing was called yet.

| Item | Fact |
|---|---|
| Product | Bill API v3 (`POST /api/v3/bills`) with the hosted bill page at the bill `url` [A][Q]. [A] calls v3 "no longer in active development" but it works and Create Bill exists only in v3 |
| Hosts | Live `https://www.billplz.com/api/`; sandbox `https://www.billplz-sandbox.com/api/`. Separate accounts, keys and collections per mode [A][S] |
| Auth | HTTP Basic, secret key as user name, empty password. 401 on a wrong key [A][Q] |
| Body | `application/x-www-form-urlencoded` or JSON, JSON answers [A] |
| Create bill | Required: `collection_id`, `email` or `mobile`, `name` (255), `amount` (positive integer, sen), `callback_url`, `description` (200). Optional: `redirect_url`, `due_at`, `deliver` (default false), `reference_1_label` (20), `reference_1` (120), `reference_2_label`, `reference_2` [A]. Minimum amount: docs silent |
| Create answer | `id`, `collection_id`, `paid`, `state`, `amount`, `paid_amount`, `url`, ... [A] |
| Get bill | `GET /api/v3/bills/{id}`: `paid` (bool), `state` = `due`, `paid` or `deleted`, `amount`, `paid_amount`, `collection_id`. Polling is discouraged, GET endpoints are rate limited (100 or 10 per 5 minutes, 429 `RateLimit`) [A] |
| Failed payment | "If payment fails, the Bill remains in `due` state" and can be paid again [A]. `due_at` is informational only; a bill expires 30 days after creation by default [A] |
| Redirect | GET to `redirect_url` with `billplz[id]`, `billplz[paid]`, `billplz[paid_at]`, `billplz[x_signature]` [A] |
| Callback | POST form to `callback_url`: `id`, `collection_id`, `paid`, `state`, `amount`, `paid_amount`, `due_at`, `email`, `mobile`, `name`, `url`, `paid_at`, `x_signature` [A]. Both URLs are set per bill, not in the dashboard [W] |
| Callback retry | Needs HTTP 200 within 20 s. 5 attempts: +15 s, +15 min, +15 min, +24 h (each plus 0–300 s). Then dropped. Each failed attempt lowers the account webhook rank [A][W] |
| Callback events | Sent when payment completes [Q]. [A] elsewhere says "succeeds or fails". Expiry or deletion: docs silent. Order of callback and redirect is not guaranteed [Q][W] |
| X Signature | HMAC-SHA256 of the sorted `keyvalue` pairs joined with `\|`, keyed with a separate X Signature key. The redirect vector `4aab095f...b47b` was checked with `openssl` on 2026-12-17 [A] |
| Currency | MYR only, amounts in sen [A][Q] |
| Refunds | No refund endpoint for bills; docs silent. Payment Orders are outbound payouts [A] |
| Sandbox | Callbacks are sent, but the URL must be public. FPX test banks such as `TEST0001`, `BP-FKR01` [S]. Sandbox account creation page: not read |
| Idempotency | Docs silent for bills (no key on create) |
| SDK | No maintained official PHP SDK found |

### Research result

| Item | Decision |
|---|---|
| Pattern | A (hosted page + server query) |
| Reference gateway to copy | Mercado Pago (retry on the hosted page, hint only) and Revolut (structure, return, tests) |
| Confirmation | Get Bill API. Callback and redirect are hints |
| Attempt id | The bill id, saved before the redirect. It is echoed on both the callback and the redirect |
| Amount format | Minor units: send `invoiced_total` as it is (sen = minor unit of MYR) |
| `supported_currencies()` | `['MYR']` (published, holds for every account) |
| Refund | Not supported: `refund()` throws, the merchant refunds in the Billplz dashboard |
| Webhook events and retry rule | One callback when the bill is paid; 5 attempts over about 24 h; no event for failed, expired or refund |
| Check job | No (reason: a callback covers the paid state; see Decision 11) |
| Core changes needed | None |

## Goals / Non-Goals

**Goals:**
- A merchant enters a secret key and a collection id, and a shopper pays on the Billplz page.
- An order becomes paid only from a bill query, once, under the order lock.
- No core change, no Composer dependency.

**Non-Goals:**
- Refunds by API, Payment Orders, split rules, bank choice on the store page, bill delivery by
  SMS or email, creating collections by API, X Signature verification, multi-currency.

## Decisions

### 1. Plugin identity

`payments/kirki-ecommerce-billplz/`, name "Kirki eCommerce Billplz", class `Billplz`, id and
`settings_key` `billplz`, `Order: 190`, text domain `kirki-ecommerce-billplz`, `Requires Plugins:
kirki-ecommerce`, `Requires Kirki eCommerce: 1.0.1`, version `1.0.0`. Registration through native
`add_action`/`add_filter`, as the other add-ons (skill hard rule). PHP 7.4 syntax.

### 2. Settings

| Field | Type | Notes |
|---|---|---|
| `secret_key` | `password` | Billplz Settings > Keys & Integration. `Sanitizer::TRIM` |
| `collection_id` | `text` | The merchant creates a collection in the dashboard. `Sanitizer::TEXT` |
| `sandbox` | `checkbox` | Missing value = sandbox |

`validate_settings()` uses `sometimes|string` and `sometimes|boolean`. `supported_currencies()` returns
`['MYR']`. `get_client()` throws when the key is empty. `pay()` throws when the collection id is
empty. The settings have no webhook field: Billplz sets the callback per bill, so
`has_webhook()` returns `false` and the admin dialog shows no URL.

Alternative: create a collection with `POST /api/v3/collections` on save. Rejected: more calls and
failure paths for a one-time dashboard step, and a collection holds the merchant's split and
payment-method choices.

### 3. Client and outcomes

`BillplzClient` on `Http::as_form()` with `Authorization: Basic base64(key:)`, our own
`User-Agent: Kirki Billplz/<version>`, `timeout(30)`. Methods: `create_bill(array)` and
`get_bill(string $id)`. Result classes (`lifecycle.md` section 1): 2xx with a JSON object =
success; 400, 401, 403, 404 or 422 with a JSON body = `BillplzRejectedException` with the Billplz
message (Billplz answers `error.message` as a string or a list: join it); every other status (408,
429, 5xx), a non-JSON body and a connection error = `BillplzUnknownResultException`. The bill id is validated against `^[A-Za-z0-9_-]+$`
before it goes in a path. No message holds the key.

### 4. Amounts

`amount = (int) $order->invoiced_total` (sen). At `pay()` the currency must be `MYR`, else throw
before any call. On settlement, compare `Money`-free integers: `(int) $bill['amount']` and
`(int) $bill['paid_amount']` against `invoiced_total`. Billplz has no currency field, so the
currency check is the stored one (`MYR`) against the order's `currency_code`.

### 5. Bill id is the attempt id

Billplz returns the bill id only in the create answer and echoes it on the callback and the redirect.
The create request has no idempotency key. After a successful create, `pay()` stores
`billplz:<bill id>` with `Order::set_transaction_id()` and the bill id, amount, currency and
collection id in `payment_metadata['gateway']`, then returns the redirect. Order lookup is
`Order::find_by_transaction_id('billplz:<id>')`, then `Order::find_by_transaction_id('<id>')` (after
settlement the transaction id is the plain bill id, Decision 9). The found order must also have a
stored bill id that `hash_equals` the incoming id. The id is read with `Sanitizer::TEXT`.

A second `pay()` for the same order (a retry from the failed page) creates a new bill and replaces the
stored id. A callback for the older bill finds no order and logs a warning; the merchant checks the
Billplz dashboard (documented). If the process dies between the create answer and the save, the bill
is unmatched in the same way. Both are narrow, and the bill is a payable page only for the shopper
who holds its URL.

Alternative: put the order UUID in `reference_1` and match on it. Rejected: neither the callback
nor the redirect echoes the references. `reference_1_label`/`reference_1` still carry the order
number (`Order`, `#<order_number>`) so the merchant sees it in the dashboard.

### 6. Starting a payment

`pay(Order)` per `lifecycle.md` section 3:

1. Throw when disabled, when the currency is not `MYR`, when the key or the collection id is empty
   (each logged first, known gap 1).
2. `BillplzTransactionBuilder` builds the payload: `collection_id`, `name`, `email`,
   `amount`, `callback_url`, `redirect_url`, `description` (`Order #<number>`, cut to 200),
   `reference_1_label` `Order`, `reference_1` the order number (cut to 120), `deliver` `false`.
   Name and email fall back billing → shipping → customer, and the name is cut to 255. No `mobile`
   is sent (see Corrections during implementation). `due_at` is not sent.
3. `callback_url` = `redirect_url` = `webhook_url()`. Billplz POSTs the callback and redirects the
   browser with GET, so core routes them to `webhook()` and `handle_return()`. On plain
   permalinks `webhook_url()` already holds a `?`; whether Billplz appends `billplz[...]` with `&`
   in that case is docs silent (sandbox check, Open Questions).
4. `create_bill()`; require a non-empty `id` and a `url` that starts with `https://`; store
   (Decision 5); return `PaymentActionDTO` `REDIRECT` to `url`. On any exception: `Log::error()`
   the reason, then `throw_anyway("Billplz Payment Error: %s")`.

No check job is scheduled (Decision 11).

### 7. Browser return

`handle_return()` reads `billplz[id]` from `Superglobals::query('billplz')` (PHP turns
`billplz[id]=x` into an array). No bill id or no order: 303 to `home_url()`, no API call. Otherwise
`confirm()` (Decision 8) and a 303:

| Outcome | Page |
|---|---|
| `PAID`, `ALREADY_PAID`, `HELD`, `UNKNOWN` | success |
| `NOT_CONFIRMED`, `CANCELLED` | failed |

(`HELD` and `UNKNOWN` mean the money may have moved: success page, `lifecycle.md` section 5.) Every
return ends in a 303, catches every `Throwable`, logs it and redirects home. The `paid` and
`x_signature` values on the URL are never trusted.

### 8. Confirmation

`confirm(Order)`: `get_bill(stored id)`; `Rejected` → `NOT_CONFIRMED` (logged); `Unknown` → `UNKNOWN`
with a critical log. The bill must have `id` equal to the stored id (`hash_equals`). `state`:

| Bill | Result |
|---|---|
| `paid` is true and `state` is `paid` | settle (Decision 9) |
| `due` | `NOT_CONFIRMED`, no change (the shopper can pay again) |
| `deleted` | `NOT_CONFIRMED`, no change |

A `paid` bill with another `collection_id` than the setting: critical log, no change (`NOT_CONFIRMED`).

### 9. Settlement

All API calls come first. Then `DB::begin_transaction()`, `lock_order()`, re-read, decide, commit
(`lifecycle.md` section 5): already paid/refunding/refunded → `ALREADY_PAID` (critical log when the
stored bill id differs); `unpaid_cancelled` or `failed_cancelled` → critical log "refund it in the
Billplz dashboard" → `CANCELLED`; merge `STORED_PAYMENT_FIELDS` (`bill_id`, `collection_id`,
`state`, `amount`, `paid_amount`, `paid_at`) into the metadata; amount, paid amount or currency
differ → `mark_as_on_hold` once + critical log with both values → `HELD`; else
`set_transaction_id(<bill id>)` (the prefix goes away; Billplz reports no separate transaction id
unless "Extra Payment Completion Information" is on, which we do not need) and
`mark_payment_as_paid()` → `PAID`. Billplz reports no fee.

### 10. Callback

`webhook()` reads `Superglobals::post('id')` with `Sanitizer::TEXT`. A callback is only a hint:

- No `id`, or no order for it (Decision 5): return `true` (log a warning for an unknown id).
- Otherwise `confirm()`. `PAID`, `ALREADY_PAID`, `HELD`, `CANCELLED`, `NOT_CONFIRMED` → `true`
  (handled; a `due` bill is not a failure). `UNKNOWN` → `false` (HTTP 400, so Billplz retries).
- The callback never fails the order (Decision 12).

The `x_signature` is not checked. Reason: the lookup needs a stored bill id, and the bill query decides
the state with our secret key, so a forged callback cannot settle an order, and it costs at most one
read per known bill id. Verifying it would need a second secret that the merchant must enable and copy
from the dashboard. Alternative: an optional X Signature Key field that rejects a bad signature before
the query. Rejected for now; the vector is documented in Context and is easy to add later.

### 11. No scheduled checks

Billplz has a callback for the paid state with 5 attempts over about 24 hours [W], and the redirect is
a second path, so no payment check job. Limits to write in `docs/billplz.md`: a payment whose redirect
and all 5 callbacks failed (store down for more than a day) stays unpaid; the merchant sets it paid
by hand after checking the bill in Billplz. A failed or abandoned bill sends no event [Q]; the order
stays unpaid. Sandbox sends callbacks but needs a public URL; for a local site use
`KECOM_WEBHOOK_BASE_URL` with a tunnel (skill, section 9 of the definition of done).

### 12. Failure and expiry

A `due` bill can be paid again and has no short expiry, so one failed try is not final (Mercado Pago
model, `lifecycle.md` section 6). The gateway never calls `mark_payment_as_failed()`. A return with
an unpaid bill sends the shopper to the failed page and changes nothing. Abandoned orders stay unpaid
under the store's own unpaid-order handling. Alternative: `DELETE /api/v3/bills/{id}` on cancel.
Rejected: [A] says a deleted bill reappears when paid, and a store cancel would then race a payment.

### 13. Refunds

`refund()` always throws: "Billplz cannot refund through the store. Refund the payment in the Billplz
dashboard." (known gap 2; core removes the row on a throw.) Docs silent about a bill refund API; if
the sandbox shows one, that is a new change.

### 14. Logo

`assets/logo.svg` is, for now, the official Billplz "BZ" mark (the favicon of `main.billplz.com`): a
square SVG with no script, event attribute or external reference, checked at 20×20. The user replaces
it later with their own file.

## Risks / Trade-offs

- [Older bill paid after a second attempt] → logged warning, documented, merchant checks the dashboard.
- [Lost callbacks and redirect] → documented; no check job by design.
- [Create Bill is v3, "no longer in active development"] → pinned in the constants class; docs
  say what to do if Billplz retires it.
- [Get Bill rate limit] → a call only for a known bill id; at most one call per hint.
- [No X Signature check] → the bill query is the proof (Decision 10).
- [Sandbox bill `url` may be `http://`] → open question; accept `https://` only.

## Migration Plan

New add-on, no stored-data change. Roll back by deactivating the add-on.

## Open Questions

None open. The sandbox answered each one (see Corrections during implementation). The one point that
no sandbox check can show without a public store is whether Billplz sends a callback for a failed
payment; the code does not depend on it (a callback for a due bill changes nothing).

## Corrections during implementation

Sandbox checks, 2026-12-17, against `www.billplz-sandbox.com` with `curl`, then with the real add-on
(temporary integration test, deleted after) and the sandbox payment simulator.

- **Bill `url` is `https://`** in the sandbox. The sample in the docs showed `http://`; the check stays.
- **Minimum amount:** Create Bill accepts `amount=1`; `0` gives 422 "Amount must be greater than 0".
  A payment method on the bill page can have its own minimum (not tested).
- **`redirect_url` with an existing `?`** (plain permalinks): Billplz appends `&billplz[id]=…&billplz[paid]=…&billplz[paid_at]=…&billplz[x_signature]=…`. Works.
- **Redirect after a failed payment:** Billplz still redirects, with `billplz[paid]=false` and an empty `paid_at`.
  The bill stays `due`, the transaction is `failed`, and paying the same bill again makes it `paid`.
  This confirms Decision 12. The simulator has `Successful payment` and `Failed payment` links.
- **Callback for a failed payment:** not observed (the sandbox needs a public callback URL).
- **Mobile:** Billplz refuses a bill whose mobile it cannot read (422 "Mobile is invalid"), and it
  accepts local forms (`0123456789`) and other countries (`+14155552671`). A refused phone would fail
  a payment for an optional field, and the email is enough. **Change:** the builder sends no `mobile`.
- **`paid_at` of Get Bill** is ISO 8601 (`2026-12-17T15:45:23.903+08:00`), not the callback format.
  The store keeps it as text.
- **Errors:** 401 `{"error":{"type":"Unauthorized","message":["Access denied"]}}`; 404 for an unknown
  bill or collection `{"error":{"type":"RecordNotFound","message":["ActiveRecord::RecordNotFound"]}}`;
  422 lists every missing field in `message`. The client joins the list.
- **Name:** Billplz upper-cases the name in its answer. The store ignores it.
- **Form body:** the create request works as `application/x-www-form-urlencoded`.
- **Full run:** pay → bill created through the real client → an unpaid return goes to the failed page
  and changes nothing → a failed payment and a callback leave the order unpaid → a good payment on
  the same bill, then the return and the callback, settle the order once with the bill ID as the
  transaction ID and one payment-completed activity → `refund()` throws the dashboard message.
