## Context

Facts from the official PayTabs docs, read on 2026-12-11. "Docs silent" items are sandbox
checks in `tasks.md`.

- **Hosts** are per region, and the key works only on its own region
  ([region endpoints](https://support.paytabs.com/en/support/solutions/articles/60000718070)):
  `secure.paytabs.sa` (KSA), `secure.paytabs.com` (UAE), and `secure-egypt`, `secure-oman`,
  `secure-jordan`, `secure-kuwait`, `secure-iraq`, `secure-morocco`, `secure-doha`,
  `secure-global` on `paytabs.com`.
- **No sandbox host.** Test and live are two profile types. A key prefix that tells the mode:
  docs silent.
- **Auth:** the `authorization` header holds the server key. The body is JSON with
  `profile_id` ([HPP setup](https://docs.paytabs.com/manuals/PT-API-Endpoints/Integration-Types-Manuals/Hosted-Payment-Page/HPP-Step-2-Configure-Integration-Method/HPP-Step-2-Landing)).
- **Create:** `POST /payment/request` with `tran_type`, `tran_class`, `cart_id` (1-64),
  `cart_description` (1-128), `cart_currency`, `cart_amount` (decimal), optional `return` and
  `callback` (max 255, HTTPS), `customer_details`, `hide_shipping`. The answer has `tran_ref`
  and `redirect_url`
  ([initiate](https://support.paytabs.com/en/support/solutions/articles/60000992876)).
  `customer_details.country` is ISO alpha-2. The docs say `state` is 2 characters, but their
  samples do not follow this.
- **Currencies:** AED, BHD, EGP, EUR, GBP, HKD, IDR, INR, IQD, JOD, JPY, KWD, MAD, OMR, PKR,
  QAR, SAR, USD. Which of them one account accepts depends on the account. Decimal places per
  currency: docs silent.
- **Return:** a browser `POST` with `cartId`, `tranRef`, `respStatus`, `signature`, and more.
  The signature is HMAC-SHA256 (hex, key = server key) of `http_build_query()` of the other
  non-empty fields sorted by key
  ([signature](https://support.paytabs.com/en/support/solutions/articles/60000718961)).
  It is not sent when the customer closes the browser.
- **Webhook:** two forms, both a JSON `POST` with a `Signature` header = HMAC-SHA256 of the
  raw body with the server key
  ([IPN](https://support.paytabs.com/en/support/solutions/articles/60000710069)).
  - *Callback*: set per request, sent once.
  - *IPN*: set in the dashboard (Developers, Payment Notification). It fires when a
    transaction is created or changed. Without a `200` answer it is retried up to 5 times
    with growing delays. With "Disable Callback" selected, a request that has a `callback`
    sends no IPN.
  - The list of IPN events, and whether a refund sends a callback or IPN: docs silent.
- **Query:** `POST /payment/query` with `tran_ref` (one object) or `cart_id` (an array).
  Limit: 60 a minute by `tran_ref`, 20 a minute by `cart_id`
  ([query](https://docs.paytabs.com/manuals/PT-API-Endpoints/Integration-Types-Manuals/Hosted-Payment-Page/HPP-Step-7-Manage-Transactions/HPP-Step-7-Query-Transaction)).
- **Statuses** (`payment_result.response_status`): `A` authorised, `H` anti-fraud hold,
  `P` pending, `V` voided, `E` error, `D` declined, `X` expired, `C` cancelled. Only `A` is
  success
  ([codes](https://support.paytabs.com/en/support/solutions/articles/60000711358)).
- **Refund:** `POST /payment/request` with `tran_type: refund` and the parent `tran_ref`,
  only for an authorised sale or capture. The answer has a new `tran_ref`
  ([refund](https://docs.paytabs.com/manuals/PT-API-Endpoints/Integration-Types-Manuals/Hosted-Payment-Page/HPP-Step-7-Manage-Transactions/HPP-Step-7-Refund-Transaction)).
- The same `cart_id`, amount, currency, and profile within 2 minutes gives error code 4
  "Duplicate request".
- Can the customer retry on the hosted page after a decline: docs silent. Fee per payment:
  none reported.

| Item | Decision |
|---|---|
| Pattern | A (hosted page + query) |
| Reference gateway | Revolut (webhook only), SSLCommerz (POST return) |
| Confirmation | Query API; the return and the webhook are hints |
| Attempt id | `<order_id>-<12 hex>` in `cart_id` |
| Amount format | decimal at the currency scale |
| `supported_currencies()` | `[]` |
| Refund | pending, completed by the refund webhook |
| Webhook events and retry | IPN, up to 5 retries; callback once |
| Check job | no: the webhook carries the result |
| Core changes | none |

## Decisions

### 1. Client

`PaytabsClient` on `Http`, 30-second timeout, own `User-Agent`. Methods: `request()` (create
and refund), `query_transaction()`, `query_cart()`. A JSON body with `code` and `message` is a
rejection. A connection error, 429, 5xx, or a non-JSON body is an unknown result. The server
key never appears in a message or log.

### 2. Settings

`region` (select), `profile_id` (text), `server_key` (password, `Sanitizer::TRIM`). No
Sandbox Mode switch, because test and live use one host and the profile selects the mode. The
descriptions say so. A missing or unknown region stops the call. `webhook_events()` is not
used.

### 3. Starting a payment

`tran_type` `sale`, `tran_class` `ecom`, a new `cart_id`, `callback` = `webhook_url()`,
`return` = `webhook_url()` plus `paytabs_return=1`, `hide_shipping` true. Customer fields fall
back billing, shipping, customer, and are cut to the limits. Empty fields are left out, and
`state` is sent only when it has 2 characters; PayTabs then asks the customer for what is
missing. Require `tran_ref` and an HTTPS `redirect_url`. Store `cart_id`, `tran_ref`,
amount, currency, and region.

### 4. Routing and order lookup

`webhook()` gets both POSTs. With `paytabs_return` in the query it is the browser return: it
reads the form fields and always ends in a 303. Otherwise it is a webhook. The order comes
from the order ID in `cart_id`, and `cart_id` must equal the stored one (`hash_equals`). A
stale or foreign value makes no API call. A GET return redirects the same way through
`handle_return()`.

### 5. Signatures

A webhook with a bad or missing `Signature` is rejected (HTTP 400) and changes nothing, as
Revolut does. A bad signature on the browser return only logs, and the query decides, because
the return changes nothing without the query.

### 6. Confirmation and settlement

Query by `tran_ref`. The answer must have the stored `cart_id` and be a sale.

- `A`: settle under the order lock (`lifecycle.md` section 5). Compare `cart_amount` and
  `cart_currency` with the order. `payment_transaction_id` = the `tran_ref`.
- `H`: put the order on hold, log, and show the success page. A later `A` webhook settles it.
- `P`: no change.
- `D`, `E`, `V`, `X`, `C`: Decision 7.
- Unknown result: the return shows the success page and logs `critical`; the webhook answers
  400 so PayTabs sends it again.

### 7. Failure

Query by `cart_id` first, because the customer may have retried on the PayTabs page. Any `A`
settles it. Any `H` or `P` changes nothing. Only when all transactions are final failures,
mark the payment failed under the lock, unless it is settled.

### 8. Webhook, no check job

The IPN is the primary notification, because PayTabs retries it. The per-request `callback` is
the fallback for a store with no IPN set up. No check job: the user decided against a scheduled
checker.

The IPN URL can be set only in the dashboard, so the Server Key field description and the doc
tell the merchant to set it up with "Enable Callback". With "Disable Callback", PayTabs ignores
the IPN for a request that has a `callback`, so only the fallback fires. The store keeps sending
`callback` anyway, because without it a store with no IPN would get no notification. The handler
is idempotent, so both can arrive. A message that every retry misses is lost, and the merchant
fixes that order by hand.

### 9. Refunds

Reference `R<order_id>-<earlier refund count>-<minor amount>` as `cart_id`. Send
`tran_type: refund`, the parent `tran_ref`, and `callback`.

- Answer `A` or `P`: store the refund `tran_ref` on the row and keep it pending.
- Other status or a rejection: throw with the PayTabs message.
- Unknown result: query by the reference. A transaction with `A` or `P` is accepted; otherwise
  throw "check the PayTabs dashboard before you try again".

A webhook whose `cart_id` has the refund shape completes it: query the refund `tran_ref`, then
lock the order, find the pending row with that `refund_id`, and complete it on `A` or cancel
it on `D`, `E`, `V`. The lock comes before the row read, because PayTabs can send the webhook
while the core refund transaction is still open.

**Risk:** the docs do not say that a refund sends a webhook. If the sandbox shows that it does
not, the row stays pending. In that case stop and ask the user; the choices are a refund check
job or a manual step.

### Correction during implementation: refund completion

Decision 9 says to lock the order, then find and complete the row. The core refund update
(`UpdateRefundAction`) opens its own transaction, and a second `START TRANSACTION` commits the
first one, so the update cannot run under the order lock. The gateway now takes the order lock
only to wait for the core refund transaction and read the pending row, commits, and then
updates. A `Cache::lock` on the refund reference stops the callback and the IPN from completing
one refund together. When the lock is busy, the webhook answers 400, so PayTabs sends it again.

### Correction during implementation: held payment that is declined

The core state `on_hold_unpaid` allows only "mark as paid" and "cancel". So a held payment
that PayTabs later declines stays on hold, and the merchant cancels it. `docs/paytabs.md` says
this.

## Risks / Trade-offs

- [Refund webhook not documented] → sandbox check before release (Decision 9).
- [`state` rule conflicts in the docs] → send only 2-character values; sandbox check.
- [3-decimal currencies not documented] → send the currency scale; sandbox check with KWD.
- [Customer closes the browser and every webhook fails] → order stays unpaid; documented.
- [Query rate limit] → 429 is an unknown result, so the IPN retries.
