## Context

See `proposal.md` for the motivation and `specs/` for the required behaviour.

Facts that shape the design. Each fact has its source. "Docs silent" items are in "Open questions".

- **Product.** Omise Charges API with Omise.js. The pre-built form loads in an iframe on Omise's
  domain, so card data never reaches the store page (https://docs.omise.co/omise-js). The card
  token is single-use and short-lived (https://docs.omise.co/tokens-api). Payment Links+ is a
  separate API with a separate key, a dashboard-made template, and an undocumented return payload
  (https://docs.omise.co/payment-links-apis/international), so this change does not use it.
- **Hosts.** `https://api.omise.co` for charges, refunds, and account. No sandbox host: test keys
  (`skey_test_`, `pkey_test_`) select test mode (https://docs.omise.co/api-authentication/international).
  Tokens come from `vault.omise.co` and are made by Omise.js only.
- **Auth.** HTTP Basic, secret key as the user, empty password. Form-encoded bodies in all examples
  (https://docs.omise.co/charges-api). Header `Omise-Version` selects the API version. The latest
  is `2019-05-29` (https://docs.omise.co/api-versioning/international).
- **Charge.** `POST /charges` with `amount` and `currency` (smallest unit; JPY has 0 decimals;
  https://docs.omise.co/currency-and-amount/international), `card`, `return_uri` (needed for 3-D
  Secure), `capture` (default true), `ref_id` (once per account), `metadata`, and
  `webhook_endpoints` (up to two HTTPS URLs, not localhost, not an IP address). Statuses:
  `failed`, `expired`, `pending`, `reversed`, `successful`. `paid` means captured. `authorize_uri`
  is the 3-D Secure redirect (https://docs.omise.co/3d-secure). After the return, the docs say to
  query the charge.
- **Limits.** Per account country, min/max in smallest unit: Thailand 2000/15000000, Japan
  100/6000000, Singapore 100/2000000, Malaysia 100/10000000.
- **Account.** `GET /account` returns `supported_currencies`, `country`, `currency`
  (https://docs.omise.co/account-api).
- **Webhooks.** One static endpoint per account, set in the dashboard only. A charge can carry its
  own `webhook_endpoints`, and then its events go only there. `charge.complete` is not sent for
  non-3DS card charges. Retries are not guaranteed (the webhook FAQ), but the testing page
  mentions a retry on non-200, so the two pages conflict. Signature: `Omise-Signature` HMAC-SHA256
  over `<timestamp>.<raw body>` with the base64-decoded secret
  (https://docs.omise.co/api-webhooks/international). The docs say to confirm with a `GET` on the
  resource ID.
- **Errors.** `{object: "error", code, message, location}` with HTTP 400, 401, 403, 404, 429, 500
  (https://docs.omise.co/api-errors). A declined card is a charge with `failure_code`, not an
  error object.
- **Refunds.** `POST /charges/{id}/refunds` with `amount`, optional `metadata` and `reason`. Limits:
  fewer than 15 partial refunds, within 365 days. Refund statuses are not listed; the example shows
  `closed`. List and retrieve: `GET /charges/{id}/refunds`, `GET /charges/{id}/refunds/{refund_id}`
  (https://docs.omise.co/refunds-api). Webhook event: `refund.create` only.
- **Core.** `PaymentProvider`, `webhook()` and `handle_return()`, `OrderManager`, and the refund
  flow work as in `.claude/skills/payment-gateway/lifecycle.md`. The `webhook()` method gets no
  request, and `RedirectResponse::send()` ends the request, so it can redirect.
- **Reference.** `payments/kirki-ecommerce-amazon-pay` is the model: a checkout that the gateway's
  script starts, an attempt token that the store creates and checks, and a settlement path under
  the order lock. `payments/kirki-ecommerce-sslcommerz` is the model for the check jobs.
- **Tests** run on PHP 7.4 in Docker, so the plugin must not use PHP 8 syntax.

## Goals / Non-Goals

**Goals:**

- No path marks an order paid without a successful, captured, matching charge from `GET /charges/{id}`.
- A forged browser request or webhook cannot pay or fail an order.
- A lost return and a lost webhook do not lose a payment.
- No secret key or card token reaches a log, a note, or an error.

**Non-Goals:**

- Core changes.
- Redirect and QR methods, Payment Links+, saved cards, recurring charges, authorize-then-capture.
- Fee tracking (the fee unit is not documented), and a manual check action in the admin.

## Decisions

| Item | Decision |
|---|---|
| Pattern | D: Omise.js script starts the checkout |
| Reference gateway to copy | Amazon Pay (script, attempt token, settlement), SSLCommerz (check jobs) |
| Confirmation | Server query `GET /charges/{id}` |
| Attempt id | 32 hex characters, stored on the order, sent in charge `metadata`, required with `hash_equals` |
| Amount format | Minor units: send `$order->invoiced_total` as it is |
| `supported_currencies()` | From `GET /account`, cached; `[]` on failure |
| Refund | Async-safe: pending row + `OmiseRefundCheckJob` |
| Check job | One check after 1 hour, with the webhook as the main signal (Omise does not guarantee webhook delivery) |
| Core changes needed | None |

### 1. Own thin client, no SDK

`OmiseClient` uses the framework `Http` with Basic auth, the `Omise-Version: 2019-05-29` header, and
a 30-second timeout. It has `get_account`, `create_charge`, `get_charge`, `create_refund`,
`get_refund`, and `list_refunds`. It maps every response to one of three outcomes:

| Outcome | Condition |
|---|---|
| Success | HTTP 2xx with a JSON object whose `object` is not `error` |
| Rejected | An `object: error` body (any 4xx), or a charge with `failure_code` at creation |
| Unknown | Connection error, timeout, 5xx, 429, non-JSON body |

`OmiseRejectedException` and `OmiseUnknownResultException` carry the two failure outcomes. A 401 is
Rejected and the message says to check the keys. Messages hold the Omise `code` and `message` only,
never a token or a key.

### 2. Settings and environment

Fields: `public_key` (text), `secret_key` (password). There is no sandbox switch, because the key
holds the environment. `validate_settings()` requires `pkey_` and `skey_` keys, and requires both to
be test keys or both to be live keys. `sanitize_settings()` uses `Sanitizer::TRIM` for both keys.
The description tells the merchant where to find the keys (Dashboard, Keys) and that the account
needs 3-D Secure enabled by Omise support for 3-D Secure payments in test mode.

### 3. Currencies

`supported_currencies()` reads `GET /account`, keeps `supported_currencies` in upper case, caches
it for 12 hours under a key that holds a hash of the secret key, and caches a failure for 5
minutes, then returns `[]`, as `Authorizenet` does. The account list covers card and debit
charges, which is the only method here.

### 4. Starting a payment (`pay()`)

1. Throw when the gateway is disabled, when the currency is not supported, or when a key is empty.
2. Make `attempt = bin2hex(random_bytes(16))`.
3. Store `{attempt, amount, currency}` with `Order::set_payment_metadata()`.
4. Return `HTML` markup: `<script src="https://cdn.omise.co/omise.js">`, then a script that calls
   `OmiseCard.configure({publicKey})` and `OmiseCard.open({amount, currency, locale,
   onCreateTokenSuccess, onFormClosed})`. `onCreateTokenSuccess(token)` builds a hidden form with
   `omise_return=card`, the order UUID, the attempt, and `omise_token`, and POSTs it to
   `webhook_url()`. `onFormClosed` sets `window.location` to the failed-payment URL. All values go
   through `wp_json_encode(..., JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)`.
   The script URL goes through `esc_url()`.
5. On any exception: `Log::error()`, then `throw_anyway()` as in `lifecycle.md` section 3.

`OmiseCard.open` may need a user click (docs silent). If the sandbox check shows that it does, the
markup shows a "Pay with card" button that calls `open`.

### 5. Card submission and charge creation

`webhook()` reads `omise_return` from the query string. For `card` it calls
`handle_card_submission($data)` and ends with a 303 redirect.

```
find order by UUID (Order::find_by_uuid), must use this provider and be unpaid
hash_equals(stored attempt, posted attempt)    else home 303, no call
validate token pattern  /^tokn_(test_)?[0-9a-z]+$/
POST /charges  amount, currency, card, capture=true, return_uri, ref_id,
               metadata[order_id], metadata[attempt], webhook_endpoints[] (if https)
Rejected  -> Log, fail order (unless settled), failed page
Unknown   -> Log critical with ref_id, success page, no order change
Success   -> store charge_id in the metadata (merge), schedule the payment check,
             then: authorize_uri set -> 303 to authorize_uri
                   else confirm(charge) -> outcome URL
```

`ref_id` is `'kirki-omise-' . $order->uuid . '-' . substr($attempt, 0, 12)`. A token is single-use,
so one attempt has one charge. A second page load that re-POSTs the same token is rejected by Omise
(`used_token`) and fails nothing, because the order does not change on a rejected repeat while a
charge ID is stored.

The return URL is `webhook_url()` with `omise_return=result` and `order=<uuid>`. No secret is in a URL.

### 6. Customer return (GET)

`handle_return($request)` reads `omise_return=result` and `order`. It finds the order, reads the
stored charge ID, calls `get_charge`, and runs `confirm()`. No charge ID or no order gives a 303 to
`home_url()` with no call. Every `Throwable` is logged and ends in a 303.

### 7. Confirm and settle

`confirm(Order, array $charge)`:

1. The charge ID must equal the stored one, and `metadata.attempt` must equal the stored attempt
   (`hash_equals`).
2. `status` `successful` and `paid` true -> settle. `pending` -> `OUTCOME_UNKNOWN` (not confirmed).
   `failed`, `expired`, `reversed` -> `OUTCOME_FAILED`. This is safe, because the data came from
   `get_charge` and not from the browser. The order is marked failed under the lock, unless it is
   settled.
3. Settle follows `lifecycle.md` section 5 in `apply_settlement()`: `DB::begin_transaction()`,
   `lock_order()`, re-read, then in order: already settled -> `OUTCOME_ALREADY_PAID` (critical log
   for a different charge ID); cancelled -> critical log -> `OUTCOME_CANCELLED`; merge the safe
   fields (`charge_id`, `amount`, `currency`) into the metadata; `Money`-free compare of
   `(int) $charge['amount']` with `invoiced_total` and `strtoupper` of the currency -> otherwise
   `mark_as_on_hold` once, critical log, `OUTCOME_HELD`; `set_transaction_id(charge_id)`,
   `mark_payment_as_paid()`, `OUTCOME_PAID`.
4. Outcome to URL: paid, already paid, held, unknown -> success page; failed, not confirmed after
   a final status -> failed page. A held order whose money moved goes to the success page.

### 8. Webhook

A POST with no `omise_return` is an Omise event. `handle_webhook_event(string $raw)` decodes the
JSON and reads `key` and `data.id`. For `charge.complete` (and `charge.create`, `charge.capture`,
`charge.expire`, `charge.reverse`, `charge.update`) it calls `get_charge(data.id)`, reads
`metadata.order_id`, finds the order, requires the same provider, and runs `confirm()`. A charge
with no matching order, or any other event, returns true. A `Rejected` answer from the query (for
example not found) returns true. An `Unknown` answer returns false, so Omise may retry.

The signature check is optional (added after the user asked for it). The `webhook_secret` setting is a
Base64 string. When it is set, `webhook()` computes HMAC-SHA256 of `<Omise-Signature-Timestamp>.<raw body>`
with the decoded secret, and compares it with every comma-separated value of `Omise-Signature` using
`hash_equals` (two values appear during a secret rotation). No match returns false and logs a warning.
The timestamp age is not checked, because the docs make it optional and a retry carries an old timestamp.
Without the setting, the query is the only proof, and it needs the secret key. A forged event makes at
most one `GET` call.

### 9. One delayed payment check

The webhook is the main signal. The Omise docs say that Omise "does not currently guarantee automatic
retries" for failed deliveries (another docs page says the opposite), and Omise sends no
`charge.complete` for a card charge without 3-D Secure. So the webhook alone can lose a paid order, and
the store keeps one fallback check. The 5-step schedule of the other gateways is not needed, because the
webhook covers the normal case.

`OmisePaymentCheckJob` (queue constant, public scalars `order_id`, `charge_id`) calls
`Omise::run_payment_check()`. The delay is one value, `PAYMENT_CHECK_DELAY_SECONDS = 3600`. The job is
scheduled once, when the charge ID is stored (Decision 5) or when a return has no result. The check stops
when the order is settled or the stored charge differs. It runs `get_charge` and `confirm()`. A result that
is still unknown, or a read with no result, logs a warning that tells the merchant to check the Omise
dashboard, and it schedules nothing more. Dispatch goes through `dispatch_payment_check()` inside
try/catch.

The refund check keeps its own schedule (Decision 10), because a refund has no webhook event after it is
created.

### 10. Refund

`refund(Order $order, Refund $refund)`:

1. Throw when the order has no transaction ID or charge ID.
2. `create_refund(charge_id, (int) $refund->invoiced_amount, metadata[refund_row_id] = $refund->id)`.
3. Rejected -> throw with the Omise message. Unknown -> `list_refunds`, and find one whose
   `metadata.refund_row_id` matches; if found, continue as success; otherwise throw "did not
   confirm the refund. Check the Omise dashboard before you try again."
4. Success -> `$refund->update(['refund_id' => $omise_refund_id])`, keep it `pending`, schedule
   `OmiseRefundCheckJob`. Do not complete the row here (`lifecycle.md` section 8).

`OmiseRefundCheckJob` (delays 1 h, 6 h, 24 h, 72 h, 168 h) calls `get_refund`. Status `closed`
completes the row with `Order::update_refund(...)`. A row that is not pending is skipped. Any other
status leaves it pending. The last check logs a warning.

A refund webhook is not used (`refund.create` fires on creation only), so nothing can complete a
refund twice.

### 11. Payload builder

`OmiseTransactionBuilder` builds the charge fields: `amount`, `currency` (lower case as the docs
show; compare in upper case), `description` (`Order #<order_number>`, cut to 255), `metadata`, and
`return_uri`. The customer fields are not needed by the Charges API for cards, so none are sent.
There are no line items.

## Open questions (docs silent, sandbox checks)

1. Whether a pending 3-D Secure charge has `status` `pending` and `authorize_uri` on retrieve.
2. What Omise answers for a duplicate `ref_id` (error, or the first charge). Until it is known, an
   unknown result on charge creation has no automatic recovery (Decision 5).
3. Whether `OmiseCard.open` needs a user click, and whether `onFormClosed` fires on every close.
4. Whether a 3-D Secure charge ever returns to `return_uri` with a still-pending status for a
   shopper who succeeded (the check job covers it).
5. Whether Omise sends webhooks to a `webhook_endpoints` URL that carries a query string, and
   whether a non-200 answer causes a retry (the docs conflict).
6. The refund `status` values other than `closed`, and whether a refund is final at once.
7. Whether `fee` and `fee_vat` are in the charge currency or the funding currency (fee tracking
   is out of scope until this is known).
8. The unit and meaning of the `Omise-Version` change for the account default, and whether the
   `2019-05-29` header is accepted on every account.
9. Whether the account's `supported_currencies` covers the currencies that really work for
   charges, with a cap per country.

## Correction during implementation (answers to the open questions)

Answers marked "tested" come from the user's manual sandbox test. The others are opinions, not tests.

1. **Tested.** A pending 3-D Secure charge keeps its `authorize_uri`. The plugin redirects to it.
2. **Not tested.** Omise does not document a rule for a duplicate `ref_id`. Treat a lost response on
   charge creation as a case for a manual check in the Omise dashboard. A test with the same `ref_id`
   twice would settle it.
3. **Tested.** `OmiseCard.open` opens without a user click. No click handler is needed.
4. **Not tested.** Possible. The check job (one check after 1 hour) covers it.
5. **Partly tested.** A webhook to the per-charge URL arrived through ngrok with a signature and got
   HTTP 200. Whether Omise retries a failed webhook is unknown, so the 1-hour check stays.
6. **Not tested.** No Omise refund was made in the sandbox. The plugin completes a refund only at
   `closed`. Any other status keeps the row pending, and the refund check job asks again.
7. **Not tested.** Fee tracking stays out of scope.
8. **Opinion.** The `2019-05-29` header worked on the test account. The code keeps it.
9. **Opinion.** The account `supported_currencies` list is used as is. A USD address hid Omise on a
   test store, which is the safe result.

## Risks / Trade-offs

- **No automatic recovery for an unknown charge creation result.** The order stays unpaid, the
  shopper sees the success page, and the log names the `ref_id`. The merchant checks the dashboard.
  Question 2 may allow a recovery later.
- **Card only.** Many Omise merchants also want PromptPay. It is a later change, because it needs
  source creation, a QR page, and no refund through Omise.
- **Webhook per charge.** Events go only to the per-charge URL. A merchant's own static endpoint
  does not see these charges. The doc says so.
