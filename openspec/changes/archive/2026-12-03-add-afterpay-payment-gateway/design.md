## Context

See `proposal.md` for the motivation and `specs/` for the required behaviour. The research was done
on 2026-12-03 from the Afterpay Online API v2 docs and the Clearpay UK docs. Each fact has its
source. "Docs silent" items are sandbox checks in `tasks.md` group 9.

Facts that shape the design:

- **Hosts.** Production `https://global-api.afterpay.com`, sandbox
  `https://global-api-sandbox.afterpay.com`, for AU, NZ, CA and UK
  ([introduction](https://developers.afterpay.com/afterpay-online-developer/main/api-reference/reference/introduction.md)).
  One Clearpay page names `https://api.sandbox.clearpay.co.uk` as the sandbox host; more pages, also
  the Clearpay refund and certification pages, name the global host
  ([Clearpay test environments](https://developers.clearpay.co.uk/v-2/guides/api-development/test-environments.md)).
  US merchants use Cash App Afterpay, which is a separate product
  ([quickstart](https://developers.afterpay.com/afterpay-online-developer/guides/api-development/api-quickstart)).
- **Auth.** HTTP Basic: Merchant ID as the user, Secret Key as the password. 401 on wrong
  credentials. An OAuth2 client-credentials option also exists; Basic is enough
  ([authentication](https://developers.afterpay.com/afterpay-online-developer/main/api-reference/reference/introduction/authentication.md)).
- **Headers.** `Authorization`, `Content-Type: application/json` (POST), `Accept: application/json`,
  and a `User-Agent` that is required before live transactions. Example:
  `MyAfterpayModule/1.0.0 (E-Commerce Platform Name/1.0.0; PHP/7.0.0; Merchantname/600032000) https://merchant.example.com`
  ([request headers](https://developers.afterpay.com/afterpay-online-developer/main/api-reference/reference/introduction/request-headers.md)).
- **Errors.** JSON body `{errorCode, errorId, message, httpStatusCode}`. 5xx can have an empty body
  ([errors](https://developers.afterpay.com/afterpay-online-developer/main/api-reference/reference/introduction/errors.md)).
- **Get Configuration.** `GET /v2/configuration` returns `minimumAmount` (may be absent) and
  `maximumAmount` as Money. Call about once a day
  ([get configuration](https://developers.afterpay.com/afterpay-online-developer/main/api-reference/reference/configuration/get-configuration.md)).
- **Create Checkout.** `POST /v2/checkouts`. Required: `amount`, `consumer.email`,
  `merchant.redirectConfirmUrl` and `merchant.redirectCancelUrl`. Optional: `merchantReference`,
  `billing`, `shipping` (Contact: `name`, `line1`, `area1`, `region`, `postcode`, `countryCode` are
  required when the object is sent), `items` (max 100, `price` is the unit price), `taxAmount`,
  `shippingAmount`, `discounts`. 201 gives `token`, `expires`, `redirectCheckoutUrl`. 422
  `invalid_object`, `unsupported_payment_type` (amount outside limits), `unsupported_currency`
  ([create checkout](https://developers.afterpay.com/afterpay-online-developer/main/api-reference/reference/checkouts/create-checkout-1.md)).
- **Return.** Confirm URL gets `status=SUCCESS&orderToken=<token>`; cancel URL gets
  `status=CANCELLED&orderToken=<token>`. The method is not stated; it is a browser redirect, so GET
  ([create a checkout](https://developers.afterpay.com/afterpay-online-developer/main/guides/api-development/api-quickstart/create-a-checkout.md)).
- **Capture Full Payment** (Immediate Payment Flow). `POST /v2/payments/capture` with `token` and
  `merchantReference`. 201 with `id` (Afterpay order ID), `token`, `status` `APPROVED` or `DECLINED`,
  `paymentState`, `originalAmount`, `refunds`. 402 `invalid_token` (invalid, expired or missing), 412
  `invalid_order_transaction_status` (consumer has not confirmed). Idempotent on the token. Capture
  must happen within 180 minutes of token receipt. Read timeout 70 s
  ([capture full payment](https://developers.afterpay.com/afterpay-online-developer/main/api-reference/reference/payments/capture-full-payment.md),
  [immediate capture](https://developers.afterpay.com/afterpay-online-developer/main/guides/api-development/api-quickstart/immediate-capture.md)).
- **Get Payment By Token.** `GET /v2/payments/token:{token}`: the Payment, or 404 `not_found` when no
  order exists for the token
  ([get payment by token](https://developers.afterpay.com/afterpay-online-developer/main/api-reference/reference/payments/get-payment-by-token.md)).
- **Refund.** `POST /v2/payments/{orderId}/refund` with `amount`, `requestId` (max 64),
  `merchantReference` (max 85, must be sent with `requestId` for idempotency),
  `refundMerchantReference` (max 128). 201 with `refundId` and `refundedAt`. Full or partial, up to the
  captured amount. 422 `invalid_amount` when over the available amount, 412 for an ineligible order.
  Refund `requestId` idempotency lasts "longer than 24 hours" (exact time docs silent). 409 means the
  first request is still running
  ([create refund](https://developers.clearpay.co.uk/api-reference/create-refund),
  [API introduction](https://developers.clearpay.co.uk/v-2/api-introduction.md)).
- **Money.** `{amount: "10.00", currency}`; exactly 2 decimals, no separators. Currency enum AUD,
  NZD, USD, CAD, GBP; it must match the merchant account (422 `unsupported_currency`).
- **No webhooks.** The v2 docs index has no webhook, IPN or notification page.
- **No fee and no risk flag** per payment in the Payment object.
- **Sandbox.** Credentials come from the account manager, not self-serve. Test consumers are made in
  the test checkout (SMS code `111111`). CVV `000` approves and `051` declines at capture
  ([test environments](https://developers.afterpay.com/afterpay-online-developer/main/guides/api-development/test-environments.md)).
  Live credentials only after Afterpay certification (integration standards, customer experience,
  refunds) ([testing your integration](https://developers.clearpay.co.uk/v-2/testing-your-clearpay-integration.md)).
- **Scheme rules.** Restricted goods include donations, gift cards, pre-orders, subscriptions and
  high-risk digital goods. Online goods must be delivered within 14 days. No liability for returns more
  than 120 days after approval
  ([Global Merchant Scheme Rules](https://www.clearpay.co.uk/en-GB/for-retailers/merchant-scheme-rules)).
- **Core.** `pay()` runs once when the order is placed. "Try Again" makes a new order. Core has no
  authorize-then-capture step (skill known gap 4) and no hook that hides a gateway by cart total.
  `CreateRefundAction` sets `refund_requested` after `refund()` returns, so a refund must not be
  completed inside `refund()`.
- **Tests** run on PHP 7.4 in Docker, so the plugin must not use PHP 8 syntax.

## Goals / Non-Goals

**Goals:**

- No path marks an order paid without a server answer that shows an `APPROVED` payment for the
  stored token, with the order amount and currency.
- A forged or stale return cannot change an order or use a capture.
- An unclear capture does not lose a payment and does not take money twice.
- No Secret Key or authorization header reaches a log, an error or the storefront.

**Non-Goals:**

- Core changes.
- Deferred Payment Flow, Express Checkout, on-site messaging, Cash App Afterpay, Cross Border Trade,
  reversal calls, disputes.

## Decisions

### 1. Plugin identity

Folder and slug `kirki-afterpay`, provider id and settings key `afterpay`, class prefix `Afterpay`,
text domain `kirki-ecommerce-afterpay`, `Order: 140`, `Requires Kirki eCommerce: 1.0.1`, plugin name
"Kirki Afterpay", description "Afterpay and Clearpay payment gateway for Kirki eCommerce."

Alternative: two plugins (`kirki-afterpay` and `kirki-clearpay`). Rejected: the API, hosts and code
are the same; only the region, currency and brand name differ. Two plugins would double the release
work and the class names would clash in the shared namespace.

### 2. Pattern and reference

Pattern B (redirect, then a server capture), with bKash as the model: provider, thin client,
transaction builder, constants, two exception types, payment check job and refund check job. The
attempt id is the Afterpay checkout token. It is unique per checkout, and Afterpay echoes it on the
return (`orderToken`) and in every Payment (`token`).

The checkout URL comes from the API (`redirectCheckoutUrl`), so `pay()` returns a `REDIRECT` and the
store loads no `afterpay.js`.

### 3. Settings and brand

Fields: `region` (`select`: `AU` Australia, `NZ` New Zealand, `CA` Canada, `GB` United Kingdom;
no default), `merchant_id` (`text`), `secret_key` (`password`), `sandbox` (`checkbox`; missing =
sandbox). Sanitize: `TEXT` for `region` and `merchant_id`, `TRIM` for `secret_key`, `BOOL` for
`sandbox`. Validate: `sometimes|string|in:AU,NZ,CA,GB` for region, `sometimes|string` and
`sometimes|boolean` for the rest. Descriptions say the credentials come from the Afterpay or
Clearpay account manager, that sandbox and live credentials differ, and that live credentials come
after certification.

`AfterpayConstant::REGIONS` maps each region to its currency (`AUD`, `NZD`, `CAD`, `GBP`) and its
brand (`Afterpay`, or `Clearpay` for `GB`). After `parent::__construct()` loads the settings, the
constructor sets `title` to the brand. The admin form and checkout both read the title, so a UK
store shows "Clearpay" everywhere.

The icon is `assets/logo.svg` (Afterpay mark, also used by the catalog). For `GB` the constructor
uses `assets/clearpay.svg` in the same folder when it exists, built from `icon_url()` by replacing the
file name. No core change.

**Change after review.** There is no default Region. `AfterpayConstant::DEFAULT_REGION` is removed. With no Region (or an unknown one), `supported_currencies()` returns all four currencies, the brand is Afterpay, and the credential check does not compare the account currency.

**Correction during implementation.** No official Clearpay SVG was found. At the user's request, both
logos are now vector traces of two reference screenshots the user gave: `assets/clearpay.svg` (arrows
on a mint square) and `assets/logo.svg` (green Cash App Afterpay `$` square). Both are square marks
without the wordmark, because the admin list draws an icon in a 20 by 20 box and a wide logo showed
only about 6 pixels high. They are not official artwork, and the traces are rough at large sizes. For `GB`, `brand_icon()` gives an empty
icon when `assets/clearpay.svg` does not exist, so a UK store never shows the Afterpay mark under the
Clearpay name. Replace both files with the official SVGs before release; no code change is needed.

### 4. Credential check on save

`validate_settings()` runs the parent rules and the rules above. Then, when both `merchant_id` and
`secret_key` are in the merged settings (saved values plus the new ones), and one of the credential,
region or sandbox values changed, it calls Get Configuration with the new values:

| Result | Save |
|---|---|
| 200 and `maximumAmount.currency` equals the region currency | succeeds; the limits cache for these credentials is replaced |
| 200 and another currency | `ValidationException` on `region`: "This Afterpay account uses {currency}. Select the matching region." |
| 401 | `ValidationException` on `secret_key`: "Afterpay did not accept the Merchant ID and Secret Key for {Sandbox / Live}." |
| Other rejection or unknown | succeeds; `Log::warning` with the error code |

An unclear answer must not block a save, because the merchant may need to save while Afterpay is
down. Stripe already does network work on save (`save_settings()`), so this is a known pattern.

### 5. Client and outcomes

`AfterpayClient` on `Http`, with the calls `get_configuration`, `create_checkout`,
`capture_payment`, `get_payment_by_token`, `get_payment`, `create_refund`. Headers: Basic
`authorization`, `accept: application/json`, `user-agent`
`KirkiAfterpay/<add-on version> (Kirki eCommerce/<core version>; PHP/<PHP_VERSION>; Merchant/<merchant_id>) <home_url()>`.
Timeout: `TIMEOUT_SECONDS = 30` for reads and checkout create, `CAPTURE_TIMEOUT_SECONDS = 75` for
capture and refund, because Afterpay sets a 70 s read timeout on those.

| Outcome | Condition |
|---|---|
| Success | HTTP 200 or 201 with a JSON object |
| Rejected | HTTP 400, 401, 402, 404, 410, 412 or 422 with a JSON `errorCode` |
| Unknown | Connection error, timeout, 408, 409, 429, any 5xx, any other code, or a body that is not JSON |

`AfterpayRejectedException` keeps `error_code()` and `http_status()`, because the provider branches
on them. Messages hold the `errorCode`, the `errorId` and Afterpay's `message` only; never the URL
with credentials, the headers or the body. The client does not retry.

### 6. Amounts

Afterpay takes exactly 2 decimals, and every region currency has 2 decimals, so amounts are
`(string) Money::from_minor($minor, $code)->getAmount()` and compare as integers with
`Money::to_minor()`. `format_amount()` is not used (skill known gap 3).

### 7. Amount limits

`Afterpay::amount_limits()` reads Get Configuration and caches the result with `Cache` for 24 h by
`md5(environment|merchant_id)`, and a failure for 5 min (the Authorize.net pattern). `pay()` throws
(and logs) when the order total is below `minimumAmount` or above `maximumAmount`. When the limits
are unknown, `pay()` continues and Afterpay's 422 `unsupported_payment_type` decides.

### 8. Starting a payment

`pay()`:

1. Throws when disabled, when the currency is not the region currency, when a credential is empty,
   or when the total is outside the limits. Each reason is logged first (skill known gap 1).
2. `AfterpayTransactionBuilder` builds the checkout: `amount`; `merchantReference` = order UUID;
   `consumer` (`email`, `givenNames`, `surname`, `phoneNumber`, falling back billing → shipping →
   customer); `billing` and `shipping` Contact objects only when every required Contact field is
   present (country as ISO code); `items` (max 100: `name`, `sku`, `quantity`, unit `price` from
   `invoiced_price`); `shippingAmount` from `invoiced_shipping_total`; `merchant.redirectConfirmUrl`
   and `merchant.redirectCancelUrl` (Decision 9). Text is cut to the documented limits.
3. Calls Create Checkout. The `redirectCheckoutUrl` must start with `https://`, and `token` must be a
   non-empty string.
4. Stores `{token, amount, currency, expires}` with `set_payment_metadata`.
5. Returns a `REDIRECT` action.

No check job starts in `pay()`. Afterpay takes no money until the store captures, so an abandoned
checkout needs no check.

### 9. Return URLs and routing

Both URLs are `webhook_url()` with query arguments, so no core route is needed:

- Confirm: `?afterpay_return=confirm&order=<uuid>`. Afterpay adds `status` and `orderToken`.
- Cancel: `?afterpay_return=cancel&order=<uuid>`.

A GET goes to `handle_return()`. `webhook()` (POST) answers a POST that carries `afterpay_return` with
the same 303, in case a browser posts the return; any other POST returns `true` and changes nothing,
because Afterpay sends no webhooks. Every return ends in a 303, and `handle_return()` catches every
`Throwable` and logs it.

### 10. Order lookup and token check

Read `order` and `orderToken` with `Sanitizer::TEXT`. Find the order by UUID; it must use the
`afterpay` provider. Its stored token must equal `orderToken` (`hash_equals`). Otherwise log a
warning and redirect (home when no order, failed page when the token differs). No Afterpay call
happens before this check passes.

### 11. Confirmation

`confirm(order, token)` makes every Afterpay call before the lock:

- Order already settled → success page, no call.
- Cancel return → failed page, no call, no change.
- Confirm return → Capture Full Payment with `token` and `merchantReference`:

| Answer | Action |
|---|---|
| 201 `APPROVED` | settle (Decision 12) |
| 201 `DECLINED` | fail (Decision 13) |
| 402 `invalid_token` | read Get Payment By Token: a Payment → follow its `status`; 404 → fail |
| 412 `invalid_order_transaction_status` | the consumer did not confirm: failed page, no change |
| Other rejection | log, failed page, no change |
| Unknown | Get Payment By Token: a Payment → follow its `status`; 404 or unknown → `OUTCOME_UNKNOWN` |

`OUTCOME_UNKNOWN` sends the customer to the success page (money may have moved), logs `critical`,
and schedules a payment check with the token (Decision 14).

A 402 can also mean the token was already captured on an earlier request. Get Payment By Token tells
the two cases apart, so a captured payment is never failed.

### 12. Settlement under the lock

As bKash: `DB::begin_transaction()`, `lock_order()`, read the order again. Already paid, refunding or
refunded → `OUTCOME_ALREADY_PAID` (log `critical` when the stored Afterpay order ID differs).
Cancelled order → log `critical` "refund it in the Afterpay Business Hub", `OUTCOME_ORDER_CANCELLED`
(failed page). Payment `token` differs from the stored token → hold + `critical`. Merge the safe
fields into the metadata (`STORED_PAYMENT_FIELDS`: `id`, `token`, `status`, `paymentState`,
`originalAmount`, `merchantReference`, `created`). `originalAmount` amount and currency must equal the
order (minor-unit compare); otherwise hold + log, `OUTCOME_HELD_CAPTURED` (success page, as Amazon
Pay). Then `set_transaction_id(id)` and `mark_payment_as_paid()` → `OUTCOME_PAID`.

### 13. Failure

A failure comes only from a server answer (Decision 11). Under the lock, `mark_payment_as_failed()`
unless the order is settled. The cancel URL and a `status=CANCELLED` value change nothing.

### 14. Payment check job

`AfterpayPaymentCheckJob(order_id, token, check)` on queue `afterpay-payment-checks`, delays
`[300, 600, 2700, 18000, 64800]`. Each check stops when the order is settled or failed, or the stored
token differs. It reads Get Payment By Token: a Payment → settle or fail by `status`; 404 → call
Capture Full Payment again (safe: idempotent on the token, and the store already asked for this
capture), while the token is younger than 180 minutes; after that, 404 is final and the check logs a
warning and stops with no order change. Dispatch goes through a protected method, and a queue error
only logs.

### 15. Refunds

`refund()`:

- Needs `payment_transaction_id` (the Afterpay order ID); otherwise throws.
- `requestId`: a UUID-format string from the first 32 hex characters of
  `sha256("kirki-afterpay|" . order_id . "|" . earlier_refund_count . "|" . invoiced_amount . "|" . UTC hour)`.
  A repeat in the same hour sends the same id and body, so Afterpay returns the first answer and does
  not refund twice. The hour lets a refused refund be tried again later with the same amount
  (Amazon Pay lesson). `merchantReference` = order UUID (sent with `requestId`, as the docs require),
  `refundMerchantReference` = `<order_number>-<refund id>`.
- Amount at 2 decimals in the order currency.
- 201 → store `refundId` on the refund row (`refund_id`), keep it pending, schedule
  `AfterpayRefundCheckJob`. Rejected (`invalid_amount`, `precondition_failed`, `invalid_object`) →
  throw with Afterpay's message. 409 or unknown → Get Payment: a refund in `refunds` with our
  `requestId` → treat as accepted; otherwise throw "Afterpay did not confirm the refund. Try again
  within the hour; a repeat does not refund twice."

`AfterpayRefundCheckJob(order_id, refund_row_id, check)` on queue `afterpay-refund-checks`, delays
`[60, 3600, 18000, 64800]`: Get Payment → the `refundId` is in `refunds` → complete with
`Order::update_refund`; not found or unknown → check again; after the last check, log a warning.
Afterpay refunds are synchronous, so the first check (60 s) normally completes the row.

## Risks / Trade-offs

- [The Clearpay sandbox host may be `api.sandbox.clearpay.co.uk`, not the global host.] → Host is a
  constant per environment; sandbox check 9.2 with a UK account. If it differs, add a per-region host
  map (no spec change).
- [Afterpay may require that `items`, `shippingAmount`, `taxAmount` and `discounts` add up to
  `amount`.] → Docs silent. The builder sends items and shipping; sandbox check 9.3 with a discounted
  order. If Afterpay rejects a mismatch, send discounts and tax so the sum matches.
- [The gateway shows at checkout even when the cart total is outside the limits.] → `pay()` stops
  the payment and logs it, but the shopper sees core's generic message (known gap 1). Hiding the
  gateway needs a core hook; listed as a follow-up in `docs/afterpay.md`.
- [Afterpay certification may require on-site messaging or the Afterpay logo on product pages.] →
  Out of scope; the doc says so. A separate change can add messaging.
- [No webhook: a lost return leaves the order unpaid.] → Afterpay takes no money without the store's
  capture, so the shopper is not charged. The order stays unpaid, as in Amazon Pay.
- [Capture after 180 minutes fails.] → The check job stops capturing after the window.
- [The Secret Key is stored in `wp_options`, like every gateway secret.] → Same as other gateways;
  the field is a password field and the key never leaves the server.

## Corrections during implementation

- **Clearpay icon.** See Decision 3: the icon is empty for `GB` until an official `clearpay.svg`
  is added.
- **Core version in the `User-Agent`.** The provider reads the core version through a protected
  `core_version()` method (`app()->version()` in a `try`), so a test can replace it and a missing
  container gives an empty version instead of an error.
- **Token check before the store.** The settlement compares the Payment token with the stored token
  before it merges the Payment fields into the metadata. Merging first would replace the stored
  token and hide a mismatch.

## Migration Plan

New plugin, no data migration. Release: version `1.0.0`, `npm run build:payments`, publish when the
user asks. Rollback: remove the gateway from the catalog; installed copies keep working.

## Open Questions

- Checkout token lifetime (`expires`): stored for the doc; confirm the value in the sandbox.
- Whether Capture Full Payment accepts a `requestId`: not sent; idempotency is on the token.
