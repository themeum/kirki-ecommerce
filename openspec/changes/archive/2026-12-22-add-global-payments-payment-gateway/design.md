## Context

See `proposal.md` for the motivation and `specs/` for the required behaviour.

Facts from the Global Payments documentation. "Docs silent" items are sandbox checks.

- Hosts: `https://apis.sandbox.globalpay.com/ucp` and `https://apis.globalpay.com/ucp`. Header
  `X-GP-Version: 2021-03-22`.
- Token: `POST /accesstoken` with `app_id`, `nonce`, `secret = SHA512(nonce + app_key)`, and
  `grant_type=client_credentials`. A token can have limited `permissions` and a short life.
  ([access token](https://developer.globalpayments.com/api/access-token.md))
- Hosted page: `POST /links` with `type=HOSTED_PAYMENT_PAGE`. One use, 24 hours. Billing
  address fields are mandatory.
  ([HPP guide](https://developer.globalpayments.com/docs/payments/online/hosted-payment-page-guide.md))
- Hosted page result: a POST to `return_url` with the transaction JSON, signed in
  `X-GP-Signature` = SHA512(JSON + app_key). The page shows the reply of that URL.
  ([webhooks](https://developer.globalpayments.com/api/definitions/webhooks.md))
- `status_url`: the docs say the hosted page uses it only for alternative payment methods.
- Amounts are strings in minor units. A card decline can come with HTTP 200, in
  `action.result_code`.
- Refund: `POST /transactions/{id}/refund`. No refund webhook is documented.
- Currencies: the account decides. Regions use the same two hosts.
- Regions: app creation in the developer portal offers United States, Canada, United Kingdom,
  Ireland, and Europe (seen by the user). The public docs do not list the countries of Europe.

## Goals / Non-Goals

**Goals:**

- No path marks an order paid without a matching transaction query.
- A forged request cannot change an order or fail a real payment.
- The App Key and access tokens with server permissions do not reach a log, an error, or the
  browser.

**Non-Goals:** core and framework changes, wallets, saved cards, recurring charges, capture
later, provider fee tracking.

## Decisions

### 1. Own thin client, no SDK

`globalpayments/php-sdk` needs PHP 8.2 and the project targets 7.4. `GlobalpaymentsClient` uses
the framework `Http`, with a 30-second timeout and the User-Agent
`Kirki GlobalPayments/<version>`. It maps each response to success, rejected, or unknown. An HTTP 5xx answer is
unknown, with one exception: `detailed_error_code` `50024` ("currency card combination not allowed")
is a refusal, so it is rejected. The sandbox sends it as HTTP 502 `SYSTEM_ERROR_DOWNSTREAM` for a
sale in SGD, AUD, HKD, and INR (seen on 2026-12-22). Other downstream errors stay unknown, because
the card can be charged.

When a payment cannot start (no hosted page link, or no card dialog), `pay()` does not throw. It
logs the error and returns a redirect to the checkout failed page. Kirki eCommerce sends the
customer to the success page when a gateway throws, and this change stays inside the add-on.
The order stays unpaid and no payment check is scheduled. Nothing can be charged at this point.
For an HTTP 5xx answer, the client logs the status and the `detailed_error_description`.
HTTP 200 with a `DECLINED` or `ERROR` result is not a success.

The server token is cached and renewed under `Cache::lock()`, keyed by mode and App ID, as
`BkashClient::get_token()` does. No token goes to the browser.

### 2. Settings

`app_id`, `app_key` (password, `Sanitizer::TRIM`), `country` (select, merchant account country),
`sandbox`. A missing `sandbox` value means sandbox. `has_webhook()`
returns `false`, because each request sends its URLs.

There is no account name setting. The link request needs one, and the access token answer lists
the accounts of the app. The client uses `transaction_processing_hpp` when the list has it, else
`transaction_processing`, and keeps the name for one hour. A custom account name is not supported.

`country` lists only the supported countries, and validation accepts an empty value or one of
them. Global Payments publishes no country list, so the list is the countries that the sandbox
accepted in a card enrollment check on 2026-12-22 with a European account:

`AE`, `AT`, `AU`, `BE`, `BG`, `BR`, `CA`, `CH`, `CY`, `CZ`, `DE`, `DK`, `EE`, `ES`, `FI`, `FR`,
`GB`, `GR`, `HK`, `HR`, `HU`, `IE`, `IN`, `IT`, `KR`, `LK`, `LT`, `LU`, `LV`, `MO`, `MT`,
`MX`, `MY`, `NL`, `NO`, `NZ`, `PH`, `PK`, `PL`, `PT`, `RO`, `SE`, `SG`, `SI`, `SK`, `TR`, `TW`,
`US`, `WS`, `ZA`.

`JP` passed the check and is left out, because a Japanese business takes JPY, which the plugin
refuses (Decision 3).

A sandbox pass does not prove that a business in that country can open a live account. An empty
value keeps the fallback to the customer's country. A saved country that is not in the list is
treated as empty.

There is no checkout type setting. The account country decides it. These Asia Pacific countries
use card fields, and every other country and an empty value use the hosted page:

`AU`, `BD`, `BN`, `BT`, `CN`, `FJ`, `FM`, `HK`, `ID`, `IN`, `JP`, `KH`, `KI`, `KR`, `LA`, `LK`,
`MH`, `MM`, `MN`, `MO`, `MV`, `MY`, `NP`, `NR`, `NZ`, `PG`, `PH`, `PK`, `PW`, `SB`, `SG`, `TH`,
`TL`, `TO`, `TV`, `TW`, `VN`, `VU`, `WS`

The list is in the constants class. Only the supported ones among them can now be selected:
`AU`, `HK`, `IN`, `KR`, `LK`, `MO`, `MY`, `NZ`, `PH`, `PK`, `SG`, `TW`, `WS`. A saved `checkout_type` value is ignored.

### 3. Currencies and amounts

`supported_currencies()` returns the currencies that passed a sandbox charge and payment page
on 2026-12-22, out of all ISO currencies: `BGN`, `CAD`, `CHF`, `CZK`, `DKK`, `EUR`, `GBP`, `HUF`, `NOK`, `PLN`, `RON`, `SEK`, `TRY`,
`USD`. Every other ISO currency was refused.
Core hides the gateway and refuses the order for any other currency. Add one only after a test. The amount is `invoiced_total` in minor units, as a
string. Two documentation pages
disagree on the JPY scale: the ecommerce currency page says to multiply JPY by 100. The sandbox
refuses JPY, so it cannot be checked. Do not add JPY to the list until Global Payments confirms the
GP API scale.
The payment page allows cards only. BLIK and bank payment were built and then removed.

### 4. Attempt id

`<order id>-<12 hex>`, sent as the transaction `reference`. The order lookup reads the id and
compares the whole value with the stored attempt with `hash_equals`.

### 5. One URL, told apart by an action argument

All URLs are `webhook_url()` with `globalpayments_action`: `return`, `status`, `cancel`. The card
dialog also uses `enroll`, `authenticate`, `charge`, `method`, and `challenge` (Decision 8).
`cancel` arrives as GET and goes to `handle_return()`. It changes nothing and goes to the failed
page.

### 6. Confirm and settle

One path for every message: `GET /transactions/{id}`, then match reference, amount, and
currency, then lock the order and re-read it, as `Sslcommerz::apply_settlement()` does.

| Transaction status | Result |
|---|---|
| `CAPTURED`, `FUNDED` | paid |
| `PENDING`, `INITIATED` | success page, order stays unpaid, a later message settles it |
| `DECLINED`, `REJECTED`, `REVERSED` | failure path |
| `PREAUTHORIZED` or unknown | not confirmed, log |

A signed hosted page result that says `CAPTURED` or `FUNDED` settles without a query, because the
query can lag (see "Corrections during implementation"). The reference, amount, and currency
checks and the lock are the same. All other messages are decided by the query. A bad signature
logs a warning, and the query decides.

### 7. Hosted page: failure and retry

The docs do not say if the shopper can try again on the page. So one declined transaction is not
final. A failure return fails the order only when a search by reference finds no paid and no
open transaction, as `Mercadopago::resolve_failure()` does. A status message never fails the
order.

### 8. Card fields for Asia Pacific

The hosted page is not available in Asia Pacific, so an Asia Pacific account country (Decision 2)
opens a card dialog in checkout. The code is restored from the version that was built and tested before.

- The browser gets the pinned `globalpayments.js` and a single-use token with only the
  `PMT_POST_Create_Single` permission. Card data does not reach the server.
- The steps enroll, authenticate, and charge run 3-D Secure, with method and challenge
  notifications. A failed authentication stops the charge. A card that is not enrolled is charged
  without authentication, and the merchant has the fraud liability.
- The charge is a sale, once, under a lock. A complete sale answer settles at once.
- The browser calls use the store's own REST URL, not `webhook_url()`. The dialog needs a public
  HTTPS store address.
- The sale uses the `transaction_processing` account. The automatic `_hpp` choice (Decision 2) is
  only for the payment page.

### 9. HTML reply (agreed exception to CLAUDE.md §2a)

The hosted page shows the reply of `return_url`, so the reply is a small HTML page that moves
the top window to the store page. The framework can send only a redirect from `webhook()`. One
method, `send_reply()`, sets the status and content type, prints the escaped body, and ends the
request. It is `protected`, so tests replace it. The user chose this over a framework change.
Replace it when the framework can send this reply.

### 10. Refunds

`POST /transactions/{id}/refund` with the amount and a deterministic reference
(`order_id-earlier_refund_count-amount`) and an idempotency header. The row stays pending with
the refund transaction id. `GlobalpaymentsRefundCheckJob` queries it after 1 minute, 1 hour,
6 hours, 24 hours, 72 hours, and 168 hours. A rejected refund throws the gateway message.

### 11. Check jobs

`GlobalpaymentsPaymentCheckJob` searches by the reference of the attempt, because the sandbox
sent no `status_url` message for a card payment. The refund check job is necessary, because
refunds have no webhook.

## Risks / Trade-offs

- [The return POST is the only documented card result] → sandbox test decides (Decision 11).
- [The documentation disagrees on the link request shape, the idempotency header name, and the
  script version] → build from the reference pages, keep these values in the constants class,
  and correct them in the sandbox stage. Some rework is possible.
- [The country list comes from a sandbox check, not from a published list] → a supported country
  can be missing, or a listed one can be refused when live. Change the constant when Global
  Payments confirms the list.

## Open Questions

Answered by the sandbox stage in `tasks.md`, after the integration. Record each answer here as a
"Correction during implementation" note.

## Corrections during implementation

- **A query can lag after a decline.** The hosted page posted a signed `DECLINED` result, but the
  search still showed that transaction as open, so the order stayed unpaid on the success page. A
  signed declined result now counts for its own transaction. The search still protects the order:
  another paid or open transaction keeps it.
Card fields were removed (group 11) and then restored (group 13). The notes below apply.

- **Decision 10.** The documented refund body takes only the amount. The deterministic value
  (`order_id-earlier_refund_count-amount`) is the idempotency key only, not a `reference`.
  Sandbox check: a refund that Global Payments refused can be sent again with the same key.

Sandbox results, 2026-12-22 (merchant account in Europe):

- **Link request.** The `order` shape is accepted. `account_name` is mandatory. This account
  needs `transaction_processing_hpp` for the link; `transaction_processing` gives HTTP 501
  "Invalid data in MERCHANT_ID field". Localhost URLs are accepted at creation.
- **Account country.** A country that does not match the merchant account is rejected.
- **Tokens.** The server token has all link, transaction, and authentication permissions. Card
  tokenization needs the restricted `PMT_POST_Create_Single` token.
- **Idempotency.** `X-GP-Idempotency` works: a repeat gives HTTP 409 `DUPLICATE_ACTION`.
- **Search (Decision 6, 7).** A search by reference also returns authentication records
  (`AUT_`), refunds, and one `INITIATED` record with an empty type for each new link. The client
  now keeps only payment records. Without this, a declined hosted order would stay pending.
- **3-D Secure.** Frictionless, failed, and challenge-required cards match the code. A card with
  no method URL works.
- **Refund.** `GET /transactions/{id}` can give 404 for some seconds after a refund. The first
  check is after 1 minute, and it retries.
- **Browser calls (Decision 5).** The step, method, and challenge URLs use the store's own REST
  URL, not `webhook_url()`. In development, `webhook_url()` can name a tunnel, and the browser
  blocks that cross-origin call.
- **Localhost.** `/initiate` refuses a `localhost` `challenge_return_url`. The card dialog needs a
  store with a public HTTPS address.
- **Browser tests (public tunnel).** Card fields: a frictionless and a challenge card reach the
  bank check, and the challenge card order is paid. Hosted page: a card with 3-D Secure returns
  a signed JSON body with the full transaction, and the signature is valid.
- **Query lag (Decision 6).** A new sale is not at once visible to `GET /transactions/{id}`. The
  answer to the sale is now settled directly when it is complete. The hosted return can also
  come before the query shows a final state.
- **Check jobs (Decision 11).** The sandbox sent no `status_url` message for a card payment, in
  card fields or on the hosted page. `GlobalpaymentsPaymentCheckJob` was added. The first check
  is after 60 seconds, then the standard delays.
