## Context

See proposal.md for the motivation. The gateway follows the `payment-gateway` skill (pattern C, signed
form post, with the PayHere payment notification as the proof) and copies the structure of
`payments/kirki-ecommerce-payfast` (the form), `payments/kirki-ecommerce-sslcommerz` (attempt id, one URL
for return and notification, locked settlement) and `payments/kirki-ecommerce-braintree` (refund
and refund check job).

### How the facts were read

The PayHere docs site `support.payhere.lk` sits behind a Cloudflare challenge and answers **HTTP 403**
to `curl` and to the fetch tool. The facts below were read from the **live pages** on 2026-12-18 in
Orca's embedded browser (it passes the challenge; `orca exec --command read` gives the page as
Markdown). They were then compared word by word with older Wayback Machine snapshots (Aug–Oct 2025)
and with the official WordPress.org plugin. Sources:

- **[D]** the live official PayHere knowledge base: Checkout API (page "last updated 4 Sep 2026"),
  Retrieval API (4 Sep 2026), Refund API (4 Sep 2026), JavaScript SDK (1 Sep 2026), Refund Process (11 Jun
  2024), Payment Limits & Fees (4 Sep 2026, same text as 2025), Sandbox & Testing (29 Mar 2024), General
  Questions (4 Sep 2026, same text).
- **[P]** the official PayHere WordPress.org plugin `payhere-payment-gateway` 2.4.6 (author PayHere, code
  of 2026): hosts, hash formulas, form fields and the `md5sig` check. It does not call the Retrieval or
  Refund API.

The 2025 snapshots were **out of date** in these ways, and the design uses the live text:
a partial-refund `amount` field in the Refund API; a live-environment **IP allow-list** for the Merchant
API; the 20 requests per 10 seconds rate limit; HTTP 401 with `status -1` "Access denied for the domain";
a new Checkout "Error Handling" section (`Referer` header, registered domain, `www` host, valid email and
phone, no emojis or script tags); an optional `payment_method` field; and `payhere-2.0.js` for the popup.
The Checkout notification fields, status codes and `md5sig` formula did **not** change.

Nothing was called against PayHere yet. Every point that the docs leave open is in "Open questions"
and has a sandbox task.

### Gateway facts

| Item | Fact |
|---|---|
| Product | **Checkout API**: an HTML form POST to PayHere; the shopper pays on the PayHere page; PayHere calls our `notify_url` and sends the shopper to `return_url` or `cancel_url` [D Checkout]. No "create session" call exists, so there is no redirect URL from the server |
| Hosts | Live `https://www.payhere.lk`, sandbox `https://sandbox.payhere.lk`. Sandbox is a separate deployment: a sandbox account has its own Merchant ID, secret and API keys, and cannot be converted to live [D Sandbox][P] |
| Form action | `<host>/pay/checkout`. Live must be `https://www.payhere.lk/pay/checkout` **with `www`**: without it PayHere shows error `PH-0022` [D Checkout][P] |
| Required form fields | `merchant_id`, `return_url`, `cancel_url`, `notify_url`, `first_name`, `last_name`, `email`, `phone`, `address`, `city`, `country`, `order_id`, `items`, `currency`, `amount`, `hash` (required since 2023-01-16) [D Checkout]. `email` must be a valid email and `phone` a valid phone number (HelaPay fails without them). Optional: `delivery_address`, `delivery_city`, `delivery_country`, `item_name_N`, `item_number_N`, `amount_N`, `quantity_N`, `platform`, `custom_1`, `custom_2`, `payment_method` (skips the method choice: `VISA`, `MASTER`, `AMEX`, `HELAPAY`, `FRIMI`, `QPLUS`). Length limits: docs silent. Values must hold no emojis, script tags or executable content, or PayHere shows "Something went wrong" [D Checkout] |
| Hash | `strtoupper(md5(merchant_id . order_id . number_format(amount, 2, '.', '') . currency . strtoupper(md5(merchant_secret))))`. Never in the browser [D Checkout][P] |
| Merchant Secret | Per **domain or app**, not per account: the merchant adds the domain in Integrations and waits up to 24 h for approval; the Merchant ID is per account [D Checkout]. A payment is accepted only when it starts **from the registered domain**, with the secret of that domain, and when the **browser request sends a `Referer` header** (not `no-referrer`). Only one Integration record per domain is supported. Otherwise PayHere shows "Unauthorized Payment Request" [D Checkout error handling] |
| Currencies | LKR, USD, EUR, GBP, AUD [D General Questions][D notify `payhere_currency`]. The Checkout page text says "LKR/USD". PayHere LITE accepts only LKR and USD; PLUS, PREMIUM and EDU accept all five; GOV accepts LKR [D Limits]. Always 2 decimals |
| Limits | Per-payment limit by plan: LITE Rs. 50,000, PLUS Rs. 250,000, PREMIUM and EDU Rs. 1,000,000. A payment over the limit shows "Over Limit" on the PayHere page [D Limits] |
| Methods | Cards (Visa, MasterCard, Amex, Discover, Diners), HelaPay, wallets (Frimi, Genie, iPay, Q Plus, Sampath Vishwa) [D General Questions]. Notification `method` values: VISA, MASTER, AMEX, EZCASH, MCASH, GENIE, VISHWA, PAYAPP, HNB, FRIMI [D Checkout] |
| Notification | POST `application/x-www-form-urlencoded` to `notify_url`: `merchant_id`, `order_id`, `payment_id`, `payhere_amount`, `payhere_currency`, `status_code`, `md5sig`, `custom_1`, `custom_2`, `method`, `status_message`, and for Visa or MasterCard `card_holder_name`, `card_no` (masked), `card_expiry` [D Checkout]. The plugin also reads `captured_amount` (docs silent) [P] |
| Status codes | `2` success, `0` pending, `-1` canceled, `-2` failed, `-3` chargedback [D Checkout] |
| `md5sig` | `strtoupper(md5(merchant_id . order_id . payhere_amount . payhere_currency . status_code . strtoupper(md5(merchant_secret))))`, built from the values **as posted**. The official sample uses `$_POST` text, and the official plugin re-formats the amount to 2 decimals [D Checkout][P]. Not signed: `payment_id`, `method`, `status_message`, `captured_amount`, card fields |
| Return | PayHere redirects the browser to `return_url` or `cancel_url`. **No payment status is passed** to them; the merchant reads its own database [D Checkout]. HTTP method of the redirect: docs silent |
| Notify rules | `notify_url` must be public; it cannot be tested on localhost [D Checkout]. Retry rule, a time limit and the sandbox behaviour: **docs silent** |
| Retrieval API | `GET <host>/merchant/v1/payment/search?order_id=<our order_id>` with `Authorization: Bearer <token>`. Answer `{status, msg, data:[{payment_id, order_id, date, status, currency, amount, customer, amount_detail{gross, fee, net, exchange_rate...}, payment_method{method, card_no}}]}`. Only **successful** payments are returned (`status -1` "No payments found" otherwise). `data[*].status`: `RECEIVED`, `REFUND REQUESTED`, `REFUND PROCESSING`, `REFUNDED`, `CHARGEBACKED`. PayHere does not check that an order id is unique, so several payments can match [D Retrieval]. In live it works only from the domains on the API key **and from server IPs that PayHere has allow-listed** (the merchant emails the server IP to support@payhere.lk) [D Retrieval, Refund] |
| Auth for Retrieval and Refund | An API key (Settings > API Keys; the docs say tick "Automated Charging API") gives an **App ID** and **App Secret**. `POST <host>/merchant/v1/oauth/token`, header `Authorization: Basic base64(app_id:app_secret)`, body `grant_type=client_credentials`; answer `{access_token, token_type:"bearer", expires_in:599, scope:"SANDBOX"}` [D Retrieval, Refund][P `PayHereToken`]. Rate limit: **20 requests per 10 seconds** under `/merchant/v1/` [D]. The token call sends `Content-Type: application/x-www-form-urlencoded` [D] |
| Auth errors | `{"error":"invalid_token","error_description":"Access token expired: ..."}` or `{"status":-2,"msg":"Authentication error","data":null}` (domain not allowed), or **HTTP 401** with `{"status":-1,"msg":"Access denied for the domain","data":null}`. In the sandbox the API key's allowed domain can be set to `*` [D Retrieval, Refund]. HTTP status of the other two bodies: docs silent. `status -1` therefore means "no payments found" on HTTP 200 and "access denied" on HTTP 401 |
| Refund API | `POST <host>/merchant/v1/payment/refund`, JSON `{"payment_id":"...","description":"..."}` (or `authorization_token` for Hold on Card). For a **partial refund** the body also holds `"amount": "100.50"` (decimal text) [D Refund, since the 4 Sep 2026 update]. Answer `{"status":1,"msg":"Successfully processed the refund","data":<refund number>}`; `status`: `1` success, `0` error initiating, `-1` refund failed (`msg` says why), `-2` authentication error. Whether several partial refunds of one payment are allowed, and the payment status after a partial refund: **docs silent** |
| Refund rules | The Refund Process article (11 Jun 2024) still says "PayHere supports only full refunds", but the Refund API page (4 Sep 2026) documents `amount`: the newer, more specific page wins and the sandbox checks it (Open question 8). **Card methods only** (Visa, MasterCard, Amex, Discover, Diners); Frimi, Genie, eZcash, mCash and Vishwa cannot be refunded through PayHere. An instant refund (same day) is a void; a later refund waits for funds ("Waiting funds"), then "Refund processing", then "Refund processed" and reaches the card in 5–10 days. No fee [D Refund Process] |
| Refund status | No refund endpoint and **no refund notification** documented. The Retrieval API shows the payment status `REFUND REQUESTED` / `REFUND PROCESSING` / `REFUNDED` [D Retrieval] |
| Idempotency | Docs silent for the checkout, the notification and the refund |
| Test cards | Success: Visa `4916217501611292`, MasterCard `5307732125531191`, Amex `346781005510225`. Any other card fails. Decline cards for insufficient funds, limit exceeded, do not honor and network error exist [D Sandbox]. Sandbox payments are simulated |
| Charging, Authorize, Capture, Recurring, Preapproval | Separate products for saved cards, Hold on Card and subscriptions [D]. Out of scope |
| SDK | No maintained official PHP SDK. `payhere-woocommerce` and the wp.org plugin are plugins, not an SDK |

### Research result

| Item | Decision |
|---|---|
| Pattern | C (signed form post, `HTML` action) |
| Reference gateway to copy | PayFast (form), SSLCommerz (attempt id, one URL, locked settlement, return handling), Braintree (refund, full against partial, and refund check job) |
| Confirmation | Signed notification (`md5sig`) plus amount, currency, merchant and attempt checks. The signature is the only proof (Decision 8) |
| Attempt id | `<order id>-<12 hex>` as the PayHere `order_id`, echoed in the notification |
| Amount format | Decimal text with 2 decimals, from minor units (`Money::from_minor`) |
| `supported_currencies()` | `['LKR', 'USD', 'EUR', 'GBP', 'AUD']` (Decision 12) |
| Refund | Async: card refund by API, full or partial with `amount` (as Braintree), row stays pending, **refund check job** (no refund webhook) |
| Webhook events and retry rule | One notification per payment result with `status_code` `2/0/-1/-2/-3`; no refund event; retry rule: **docs silent** |
| Check job | Payment: **no** (a notification covers every payment state; Decision 10). Refund: **yes**, reason "no refund webhook" (`lifecycle.md` section 7) |
| Core changes needed | None |

## Goals / Non-Goals

**Goals:**
- A merchant enters a Merchant ID and Merchant Secret, and a shopper pays on the PayHere page.
- An order becomes paid only from a verified notification, once, under the order lock.
- An admin can refund a card payment, in full or in part, and the refund completes when PayHere says so.
- No core change, no Composer dependency.

**Non-Goals:**
- On-site popup (`payhere.js`, `payhere-2.0.js`), Hold on Card (Authorize and Capture), recurring
  payments, saved cards (Charging and Preapproval API), line items, `platform` and `custom_*` fields,
  a state for chargebacks, the optional `payment_method` field, a fee from the Retrieval API, a check job
  for a lost payment notification, multi-merchant domains.

## Decisions

### 1. Plugin identity

`payments/kirki-ecommerce-payhere/`, plugin name "Kirki eCommerce PayHere", class `Payhere`, id and
`settings_key` `payhere`, `Order: 200` (the highest today is 190, Billplz), text domain
`kirki-ecommerce-payhere`, `Requires Plugins: kirki-ecommerce`, `Requires Kirki eCommerce: 1.0.1`,
version `1.0.0`. Title shown to shoppers: "PayHere". Registration through native
`add_action`/`add_filter`, as the other add-ons (skill hard rule). PHP 7.4 syntax.

### 2. Settings

| Field | Type | Notes |
|---|---|---|
| `merchant_id` | `text` | PayHere Side Menu > Integrations. `Sanitizer::TEXT` |
| `merchant_secret` | `password` | The secret of the store's **domain**: add the domain in Integrations (one record per domain) and wait for approval. `Sanitizer::TRIM` |
| `app_id` | `text` | Optional. Only for refunds. API key from Settings > API Keys with the "Automated Charging API" permission and the store's domain. In live, PayHere also needs the store server's **IP address allow-listed** (email it to support@payhere.lk); in the sandbox set the key's allowed domain to `*`. `Sanitizer::TEXT` |
| `app_secret` | `password` | Optional. Only for refunds. `Sanitizer::TRIM` |
| `sandbox` | `checkbox` | Missing value = sandbox. Sandbox needs sandbox credentials of all four fields |

`validate_settings()` uses `sometimes|string` and `sometimes|boolean`. `get_client()` throws when the
Merchant ID or the Merchant Secret is empty. `has_webhook()` returns `false`: PayHere gets the
notification URL with each payment, so the merchant sets nothing in the dashboard and the admin dialog
shows no URL. One set of credentials with a mode switch (as Billplz). Alternative: separate live and
sandbox fields. Rejected: no other gateway here does it, and a merchant uses one mode at a time.

### 3. The form (pattern C)

`pay(Order)` returns `PaymentActionDTO` `HTML` with **one `<form method="post">`** to
`<host>/pay/checkout` with hidden inputs, escaped with `esc_attr()`/`esc_url()`, and **one constant inline
script** (below). The storefront `renderPaymentGatewayHTML()` puts the markup in a `div`, re-creates and runs
its inline scripts, then submits the first form (`resources/site/ts/utils/payment.ts`). The form needs no
submit script of its own (PayFast adds one that submits a second time; this gateway does not). A test checks
that the markup holds exactly one form, no secret, and that the script is the same constant text for every
order (no order value inside it).

**Referer trap.** PayHere requires the `Referer` header on the browser request and refuses a payment
without it [D Checkout error handling]. Kirki eCommerce serves the checkout page with `Referrer-Policy:
no-referrer` (`PrivacyHeadersMiddleware`, released on `origin/main`, so it is core and not ours to change),
because the order UUID in a URL works as a secret link. The form post from that page would carry no
`Referer`. The constant script therefore adds `<meta name="referrer" content="origin">` to `document.head`
before the storefront submits the form. A `meta` referrer policy overrides the header for later requests,
and `origin` sends only `https://store.example/` (scheme, host, port), so the UUID path never leaves the
store. PayHere then sees the registered domain. No core change. Whether the browsers and PayHere accept this
is **docs silent**, so it is the first sandbox check (Open question 13). If it fails, stop and ask: the
fallback is a core change to the checkout response header, which is released code (CLAUDE.md section 4).

The form fields are the required ones plus `delivery_address`, `delivery_city`, `delivery_country`
when the order has shipping. No `item_name_N`/`amount_N` lines: the docs do not say whether they must
add up to `amount`, and one `items` text is enough (`lifecycle.md` section 2, "send no optional field you
do not need"). `items` is `Order #<order number>`. Customer values fall back billing, then shipping,
then customer. `address` is line 1 plus `, ` plus line 2. `country` is the country name
(`CountryData::get_country_name()`; the docs' sample is "Sri Lanka"). Free-text values (names, address,
city, `items`) are cleaned before they go in the form: tags stripped, characters outside the Basic
Multilingual Plane (emojis) removed, because PayHere refuses emojis and script content [D]. PayHere's field
length limits are docs silent; the builder cuts nothing until the sandbox shows a limit (Open question 1).
`email` and `phone` are sent as the order holds them. The store's phone is optional and PayHere wants a valid
one (HelaPay fails without it), so an empty phone is **sent empty and documented**: the doc and the setting
description tell the merchant to make phone required at checkout, and the sandbox records what PayHere does
(Open question 1). Alternative: refuse to start the payment without a phone. Rejected: a store that does not
collect phones could never use PayHere, and the shopper only sees the known "unpaid" badge (known gap 1).

### 4. Amounts and currencies

`amount = (string) Money::from_minor($order->invoiced_total, $currency)->getAmount()`, which gives
`"1050.50"` for the five currencies (all have 2 decimals). The `hash` uses this exact string, and so
does the form. A reported amount is converted back with `Money::to_minor($reported, $code)` and compared
as an integer (Decision 9).

### 5. Attempt id is the PayHere `order_id`

PayHere echoes `order_id` in the notification, and the return carries nothing, so the attempt id is the
only key. `pay()` makes `<order id>-<12 hex>` (`bin2hex(random_bytes(6))`; digits, lower-case hex and
`-` only, so no character problem) and stores it in `payment_metadata['gateway']` with the amount and
currency that it sent. Lookup: match `^(\d+)-[0-9a-f]{12}$`, load the order by that integer id, then
require `hash_equals(stored attempt id, incoming)` (as `Sslcommerz::find_order_for_tran_id()`). A stale
or foreign id matches no order and the gateway makes no API call. The attempt id and `payment_id` are
read with `Sanitizer::TEXT`.

A second `pay()` for the same order (retry from the failed page) makes a new attempt and replaces the
stored one. A signed success for the older attempt finds the order but not the stored id: no change and
a **critical** log "check PayHere and refund it" (`lifecycle.md` section 7, older attempt). Alternative:
settle any attempt of the order. Rejected: it could pay one order twice without a trace, and the skill
rule is one stored attempt.

PayHere does not check that an order id is unique [D Retrieval], so the random part also keeps two
orders of two stores on one PayHere account apart.

### 6. Return URLs and notification URL

All three go to `webhook_url()` (one route, `payment/webhook/payhere`):

- `notify_url` = `webhook_url()` (a server POST).
- `return_url` = `add_query_arg(['payhere_return' => 'success', 'order' => '<order uuid>'], webhook_url())`.
- `cancel_url` = the same with `payhere_return=cancel`.

The return carries no payment state, so the order UUID in our own URL is the only way to find the
order on return. The UUID already appears in the success and failed page URLs, so it is not a new
secret. `add_query_arg` handles plain permalinks that already hold a `?`. `handle_return()` (GET)
reads both arguments; `webhook()` first checks `payhere_return` and, for a browser POST return, answers
with a 303 and `->send()` (SSLCommerz). Whether PayHere redirects with GET or POST, and whether it
keeps our query string, is docs silent (Open question 3); the official plugin sends `?key=...` and
`?wc-api=...` URLs, so a query string is expected to survive.

### 7. Browser return

`success` goes to `Url::get_checkout_success_url($uuid)`, `cancel` to
`Url::get_checkout_failed_url($uuid)`, no matching order or any unexpected value to `home_url()`. Every
path ends in a 303, catches every `Throwable`, logs it and redirects home. **No return changes an
order**, and none calls PayHere: a success marker can be forged, and the notification is the proof. The
shopper may reach the success page a moment before the notification settles the order. Same as
Revolut and Razorpay, and written in the doc.

### 8. Notification and proof

`webhook()` reads `Superglobals::post()`, then:

1. `payhere_return` on the query: browser POST return (Decision 6). Stop.
2. No `order_id`, or an `order_id` that is not an attempt id of ours: warning, return `true`.
3. **Signature**: `md5sig` must equal `strtoupper(md5(merchant_id . order_id . payhere_amount .
   payhere_currency . status_code . strtoupper(md5(merchant_secret))))` on the posted text, compared
   with `hash_equals(strtoupper(...), strtoupper($md5sig))`; the posted `merchant_id` must equal the
   saved one. Fail: log a warning, change nothing, return `false` (HTTP 400; Revolut does the same on a
   bad signature). The amount is never re-formatted before the hash (the official plugin does, the docs
   do not).
4. Find the order (Decision 5): none → warning, `true`; stored attempt differs → critical log only for
   status `2`, `true`.
5. Switch on `status_code` (Decision 9).

**The signature is the only proof, and no query backs it.** The Retrieval API could confirm a success,
but it needs a second set of credentials (App ID and App Secret) that are optional here, works in live
only from allow-listed domains, and shows only successful payments, so it can never confirm a failure.
The skill rule "prefer a query" does not apply when the query is unavailable by default. The
notification is signed with the Merchant Secret, so a forger needs the secret. Residual risks: a replay
of a genuine success only repeats a settled order; the unsigned fields (`payment_id`, `method`,
`status_message`, `captured_amount`) are never used for a money decision. Alternative: use the
Retrieval API to confirm when the App credentials exist. Rejected for now (two paths to test, two
behaviours to explain); easy to add later.

### 9. Settlement and failure

Under `DB::begin_transaction()`, `lock_order()` and a re-read (`lifecycle.md` section 5), with no
gateway call at all (nothing to ask PayHere):

| `status_code` | Action |
|---|---|
| `2` success | settle: already `paid`/`refunding`/`refunded` → `ALREADY_PAID` (critical log "check for a double payment" when the stored `payment_id` differs); order `unpaid_cancelled` or `failed_cancelled` → critical log "refund it in the PayHere dashboard" → `CANCELLED`; merge `STORED_PAYMENT_FIELDS` (`payment_id`, `payhere_amount`, `payhere_currency`, `status_code`, `method`) into the metadata; amount (`Money::to_minor` against `invoiced_total` and the stored amount) or currency (`strtoupper`) differs → `mark_as_on_hold` once + critical log with both values → `HELD`; else `set_transaction_id(payment_id)` and `mark_payment_as_paid()` → `PAID` |
| `0` pending | no change, info log, `true` |
| `-1` canceled | no change, `true` (the order stays unpaid under the store's own unpaid-order handling) |
| `-2` failed | under the lock: settled or cancelled order → nothing; else `mark_payment_as_failed()` once. `true` |
| `-3` chargedback | no change, critical log "chargeback on order N, check PayHere", `true` |
| other | warning, `true` |

A failure is safe to record because the message is signed (it cannot fail a real payment by forgery),
and core lets a failed order become paid later: the order state matrix has `mark-as-paid` for every
failed state except `failed_cancelled` (`resources/data/order-state-matrix.json`). So a decline followed
by a good try on the same attempt still settles. Whether the PayHere page lets the shopper retry after a
decline is docs silent (Open question 5); this design works for both. `captured_amount` (read by the
official plugin to add a "discount" fee) is unsigned and undocumented: ignored (Open question 7).

No fee is set: the notification carries none (the Retrieval API does, but Decision 8 avoids it).

### 10. No payment check job

PayHere has a notification for each payment result (paid, failed, canceled, pending, chargedback), so
no payment check job (`lifecycle.md` section 7). The **retry rule is docs silent**. If a notification is
lost (store down, HTTP error), the order stays unpaid and the merchant sets it paid by hand after they
check the payment in the PayHere dashboard; `docs/payhere.md` says so ("Where this differs from the
official PayHere plugin"). Open question 4 asks the sandbox and PayHere support. If PayHere confirms no
retry, a Retrieval-API check job for stores with App credentials is the follow-up change (not in this one:
the credentials are optional, so the job could not cover every store).

### 11. Client, token and outcomes

`PayhereClient` on `Http` with our own `User-Agent: Kirki PayHere/<version>`, `timeout(30)`. Methods:
`fetch_token()` (private use), `search_payments(string $order_id)`, `refund_payment(string $payment_id,
string $description)`. Hosts and paths come from `PayhereConstant`. Result classes
(`lifecycle.md` section 1), decided from the HTTP status for 401 and otherwise from the **JSON body**, because
the HTTP status of PayHere's other error bodies is docs silent. The rate limit (20 requests per 10 s) is far
above what an admin refund and its checks send, so the client does not throttle:

| Answer | Result |
|---|---|
| **HTTP 401**, whatever the body (the body is `status -1` "Access denied for the domain" or an `error`) | `PayhereRejectedException` with a message that names the API key's domain and the live IP allow-list |
| HTTP 2xx JSON with `status` `1` (refund) or `1` / `-1` (search: `-1` on HTTP 200 = no payments, an empty list) | success |
| other JSON with `status` `-1`, `-2` or `0` on refund, `-2` on search, or an `error` field other than an expired token | `PayhereRejectedException` with `msg` or `error_description` |
| `error` = `invalid_token` | drop the token, get a new one, repeat the call **once**; if it fails again, Rejected |
| timeout, connection error, 5xx, non-JSON, any other shape | `PayhereUnknownResultException` |

**No token cache.** The token lives 599 s [D], and tokens are needed only for an admin refund and the
refund checks, so a fresh token per client instance is cheap, avoids the cache-lock code of
`BkashClient::get_token()` and a stored credential. The retry on `invalid_token` covers a token that
PayHere invalidated when another was issued (docs silent). Alternative: cache the token with `Cache::lock()`
as bKash. Rejected as extra code for a rare path. No message holds the App Secret, a token or an
`Authorization` header.

### 12. `supported_currencies()`

`['LKR', 'USD', 'EUR', 'GBP', 'AUD']`: the five currencies that PayHere publishes [D General
Questions]. The skill prefers `[]` when support depends on the account, and it does here (LITE has
only LKR and USD, GOV only LKR). But a form post has no API answer that the store could show: a refused
currency appears on the PayHere page, not in the store. Listing the published five keeps out every
currency that PayHere cannot take, and a merchant on a smaller plan sees PayHere's page message for the
rest. Open question 10 checks what that page shows. Alternative: `[]`. Rejected for the same reason.

### 13. Starting a payment

`pay(Order)` per `lifecycle.md` section 3: throw when disabled, when the currency is not supported, when
the Merchant ID or the Merchant Secret is empty (each logged first, known gap 1); make the attempt id;
build the fields and the `hash` (`PayhereTransactionBuilder` and `PayhereSignature`); store the attempt
(`order_id`, `amount`, `currency`) with `set_payment_metadata()` **before** returning the form; return
`HTML` (the form and the constant referrer script of Decision 3). On any exception: `Log::error()` the reason, then `throw_anyway("PayHere Payment Error: %s")`.
No `set_transaction_id()` before payment: the notification finds the order from the attempt id, so no
prefix trick is needed.

### 14. Refund

Same shape as Braintree (`Braintree::refund()`: `is_full_refund`, `earlier_refund_count`, a read of the payment after an unknown result, then a pending row, `refund_id` and a check): a full or a partial refund of
the stored payment, then a pending row and a check. `refund(Order, Refund)` checks, **before any call**, in this
order, and throws a message that names the PayHere dashboard each time (`CreateRefundAction` removes the row on a
throw):

1. no `payment_transaction_id` (no PayHere payment id yet);
2. the stored `method` is one of the documented non-card methods `EZCASH`, `MCASH`, `GENIE`, `VISHWA`, `FRIMI`
   (a deny list: the docs do not say whether `PAYAPP`, `HNB` or `HELAPAY` are cards, so PayHere decides for
   those);
3. no App ID or App Secret saved.

Then `refund_payment(payment_id, description, amount)`. `description` is the refund reason cut to 100 characters,
or `Refund of order #<number>`. `amount` is `null` when the refund is the whole order total and no earlier refund
exists (the documented base call, no `amount` field), and otherwise the refund amount as decimal text
(`Money::from_minor(...)->getAmount()`, `"100.50"`). PayHere's own rules then apply: a second full refund, an
over-refund or a wallet payment come back as Rejected and the admin sees the PayHere message. Results:

- success (`status` 1): `$refund->update(['refund_id' => (string) data])`, keep the row `pending`, schedule
  `PayhereRefundCheckJob` #0, return `true`. A refund is **never completed inside `refund()`** (core sets the
  order status after it returns, `lifecycle.md` section 8).
- Rejected: throw "PayHere Refund Error: <msg>".
- Unknown (timeout, 5xx, no clear answer): PayHere has no idempotency key (docs silent), so a repeat could refund
  twice. For a **full** refund, ask `search_payments(attempt id)`: a payment shown as `REFUND REQUESTED`, `REFUND
  PROCESSING` or `REFUNDED` means PayHere took it, so treat it as accepted (the row keeps an empty `refund_id`).
  For a **partial** refund the payment status may not change (docs silent), so the read proves nothing: throw
  "PayHere did not confirm the refund. Check the PayHere dashboard before you try again." Same message when the full
  refund read shows `RECEIVED`.

### 15. Refund check job

Reason: PayHere sends no refund notification. `PayhereRefundCheckJob implements ShouldQueue` (`order_id`,
`refund_id` row id, `check`), queue `payhere-refund-checks`, handled through `Payment::get_provider('payhere')`
(`instanceof Payhere`) and `run_refund_check()`. Delays
`REFUND_CHECK_DELAYS_SECONDS = [60, 3600, 21600, 86400, 259200, 604800]` (1 min because an instant refund is a
same-day void; then up to 7 days, since a delayed refund waits for funds). Each check: stop when the order is gone
or the row is not `pending`; `search_payments(attempt id)`; find the entry whose `payment_id` equals the stored
transaction id (as text; PayHere returns a number). The completion rule has one documented case and one open case:

- **Full refund:** `REFUNDED` completes the row, once, under the lock (`Order::update_refund(UpdateRefundPayloadDTO::from_array(array_merge($refund->to_array(), ['invoiced_amount' => $refund->invoiced_amount, 'status' => RefundStatus::COMPLETED])))`).
- **Partial refund:** the docs do not say which payment status a partially refunded payment shows (it may stay
  `RECEIVED`, or show a refund status). **Provisional rule:** the same as a full refund (`REFUNDED` completes). A
  sandbox probe (task 7.1) answers it **before** the check code is written, and the answer replaces this rule in a
  "Correction during implementation" note. If PayHere never reports a partial refund, the row stays pending and
  the last check logs a warning that tells the merchant to confirm it in the PayHere dashboard and mark it
  complete by hand.

Other results: `REFUND REQUESTED`, `REFUND PROCESSING`, `RECEIVED` or an entry not found → next check;
`CHARGEBACKED` → critical log, stop; an Unknown or Rejected result → warning, next check. After the last check a
warning says the refund is still pending in the store: check PayHere. Dispatch goes through a protected
`dispatch_refund_check()` that tests can replace; a queue error is logged and never fails the refund.

### 16. Logo

`assets/logo.svg` must be the official PayHere logo as an SVG. The official WordPress.org plugin ships
only PNG files (`payhere_long_banner.png`, `favicon.png`, card logos), and the skill forbids a drawn or
converted substitute. **The task stays open until the user gives the file.** The build stops without it
(`npm run build:payments`).

### 17. Skill and doc updates

`docs/payhere.md` (structure of `docs/sslcommerz.md`, with a "Where this differs from the official PayHere
plugin" section: no on-site popup, no Hold on Card, no recurring or saved cards, no wallet refund, no line items,
no check job, success page before the notification, merchant secret per domain, no `payment_method` shortcut).
Merchant setup in the doc: register the store's domain and use its secret; one Integration record per domain;
make phone required at checkout; for refunds create an API key (sandbox allowed domain `*`, live the store's
domain) and email the server IP to support@payhere.lk.

The `payment-gateway` skill gets: how to read docs behind Cloudflare (the **live page in Orca's embedded browser**
with `orca exec --command read`; Wayback snapshots and the gateway's own WordPress.org plugin only as a cross
check, because the snapshots here were 14 months old and missed a partial-refund field, an IP allow-list and a
`Referer` rule: always compare the "last updated" dates); a signed-form gateway whose return carries no state
(our own marker and order UUID on the return URL; a return never changes an order); a gateway that needs the
`Referer` header while the checkout page sends `Referrer-Policy: no-referrer` (a constant inline script adds
`<meta name="referrer" content="origin">`); a signature that is the only proof when the query API needs extra
credentials; a status code whose meaning depends on the HTTP status (`-1`); and a refund check through a
payment search.

## Risks / Trade-offs

- [Lost notification, retry rule unknown] → documented; the merchant checks PayHere and sets the order
  paid by hand; Open question 4; follow-up job if PayHere confirms no retry.
- [Success page before the notification] → the order shows unpaid for a moment; documented. Same as
  Revolut and Razorpay.
- [MD5-based signature] → PayHere's design; the Merchant Secret never leaves the server, the comparison
  is `hash_equals`, and money decisions use only signed fields.
- [Unsigned `payment_id`] → used as the refund id. A forger who holds a genuine signed message could
  change it. They would need the signed message of a payment, and the settlement stores the first valid one
  for an unpaid order only. Accepted.
- [Merchant secret is per domain] → a store on a new domain needs a new secret; documented in the field
  description and the doc.
- [A delayed refund waits for the merchant's funds] → the row can stay pending for days; the last check logs a
  warning.
- [Partial refund status unknown] → the completion rule is provisional (Decision 15) and a sandbox probe decides
  it before the check code is written. Worst case a partial refund row stays pending and the merchant completes
  it by hand after the warning.
- [Refund docs contradict] → the Refund Process article says full only, the Refund API page documents `amount`.
  The newer page wins; PayHere refuses what it cannot do and the admin sees its message.
- [No `Referer` on the form post] → PayHere refuses the payment. The meta tag is the add-on-only fix; if the sandbox
  shows it does not work, stop and ask about a core header change (Decision 3).
- [Live API needs a whitelisted server IP] → refunds fail with HTTP 401 until the merchant emails the IP to PayHere;
  the setting description, the error message and the doc say so. Shared hosting with a changing IP is a limit.
- [Docs change] → the live pages were updated on 4 Sep 2026; the sandbox tasks re-check each Open question.

## Migration Plan

New add-on, no stored-data change. Roll back by deactivating the add-on.

## Open Questions

Each one is a sandbox task. The docs are silent; record each answer as a "Correction during
implementation" note.

1. Length limits and allowed characters of `order_id`, `items`, names, `address`, `city`; does PayHere
   refuse a form with an empty `phone`, `address` or `city`, and does an empty phone break only HelaPay? (The
   store's phone is optional; the decision is to send it empty and document it. If PayHere refuses every empty
   phone, report it and decide again.) Does the emoji and tag cleaning of Decision 3 hide anything the shopper
   typed that PayHere would accept?
2. Does the sandbox accept a `hash` built from `order_id` `<id>-<hex>`, and what does a wrong `hash` show?
3. Is the return a GET or a POST, and does PayHere keep the query string of `return_url`, `cancel_url` and
   `notify_url` (including on a plain-permalink site that already has a `?`)?
4. Does the sandbox call `notify_url`, how fast, what does it do after a non-2xx answer or a timeout (retry
   count and spacing), and does it need a public URL (use `KECOM_WEBHOOK_BASE_URL` and a tunnel)? Ask
   PayHere support for the live rule.
5. Is a notification sent for a failed payment (`-2`) and for a cancel (`-1`)? Can the shopper retry on the
   PayHere page after a decline, and does the same attempt then get a `2`?
6. Which methods give status `0` (pending), and does a later notification follow?
7. What is `captured_amount`? Is it ever different from `payhere_amount`?
8. Refund in the sandbox: does it work with sandbox App credentials; the HTTP status of error bodies and of
   `invalid_token`; the answer for a repeated full refund; the answer for a wallet payment; **a partial refund with
   `amount`: is it accepted, can one payment have several, and which `status` does the Retrieval API show for the
   payment after it** (decides Decision 15); an `amount` above the payment; how long `REFUND REQUESTED` and
   `REFUND PROCESSING` last; does a new token invalidate an older one?
9. Rate limit of `/merchant/v1/` and whether `search` also returns a payment that PayHere shows as
   "Waiting funds".
10. What does the PayHere page show for a currency that the merchant's plan does not accept?
11. Is the sandbox Merchant Secret also bound to a domain, and which domain?
12. Does `payhere_amount` in the notification always have 2 decimals (the signature uses it as posted)?
13. **Referer.** Does the browser send `Referer: https://store.example/` after the constant script adds `<meta
    name="referrer" content="origin">` (check the request in the browser's network tab, in Chrome, Safari and
    Firefox), and does PayHere then accept the payment? What does PayHere show without it? If the meta tag does
    not work, stop and ask about a core change.
14. Does the sandbox also require the payment to start from the registered domain, and does it work from a
    tunnel domain such as the `KECOM_WEBHOOK_BASE_URL` host (the sandbox domain list and the `Referer` host must
    match)?
15. Live API access: confirm with PayHere support how a merchant gets the server IP allow-listed and what happens
    when the host's IP changes.

## Corrections during implementation

Written while building (2026-12-18). The sandbox checks of group 9 have not run yet.

- **Return argument name.** The order UUID argument is `payhere_order`, not `order` (Decision 6). WordPress
  reserves `order` as a query variable, and on a plain-permalink site the return URL is a REST route with a
  query string, so a core name could change how the request is parsed.
- **Refund completion has no lock.** Decision 15 said "under the lock, once". The check job re-reads the
  refund row and completes it only while it is `pending`, as `SslcommerzRefundCheckJob` and
  `MercadopagoRefundCheckJob` do. Checks of one refund run one after another through the queue, so a lock
  adds nothing.
- **Search `status 0`.** The Retrieval API lists `0` as "payment pending". The client treats `0` and `-1` on a
  payment search as an empty list (nothing successful to show), and `-2` as a refusal.
- **`wp_strip_all_tags` for tag removal.** phpcs flags `strip_tags()`. The builder uses `wp_strip_all_tags()`
  (it removes script and style blocks with their content). The shared Unit stub of that function was weaker
  than WordPress, so it now mirrors core.
- **The POST return branch of `webhook()` is not unit-tested.** `RedirectResponse::send()` ends the request.
  The redirect logic is `handle_browser_return()`, which the tests call directly (same as SSLCommerz).
- **User-Agent** is `Kirki eCommerce PayHere/1.0.0` (the Billplz form), not `Kirki PayHere/<version>`.
- **Logo.** The logo is the file that the user gave (`Name=PayHere.svg`, 16×16 viewBox, 37 KB). It has no
  script, event attribute or external reference. It embeds two PNG images as `data:` URIs, so it is not a pure
  vector. It was copied byte for byte. It is served by the local site (HTTP 200, `image/svg+xml`).
- **Local sandbox install.** The skill's symlink recipe leaves the admin icon empty, because `icon_url()` reads the
  real path of the class file. A real copy shows the logo. The skill now says so.
- **Pre-existing failures, not part of this change.** `RevolutTest` "Wrong signature is logged and the api
  decides" fails 3 times at the branch base (`32db21907`) without any change of this work: the test expects
  the Revolut webhook to continue after a bad signature, and the code returns `false`. Not touched.
