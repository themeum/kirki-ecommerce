## Context

See `proposal.md` for the motivation and `specs/zip-payment-gateway/spec.md` for the required
behaviour. The research was done on 2026-12-21 from the Zip developer docs. Short links:
**M** = `https://developers.zip.co/v2/` (Merchant API, pages `docs/*` and `reference/*`),
**U** = `https://docs.us.zip.co/` (US pages), **K** = `https://developers.zip.co/v4/` (in-store).
The pages are listed in the sandbox checks where a fact is open.

Facts that shape the design:

- **Zip is two API families, not one.**
  - **Merchant API** (M, AU and NZ first). `POST /checkouts` returns a `uri`; the shopper approves
    there and returns with `result` and `checkoutId`; the store then calls `POST /charges` within
    15 minutes (`M/docs/create-a-charge`). Bearer API key, `Zip-Version: 2021-08-25`
    (`M/reference/create-checkouts`). **No webhook is documented** (`M/llms.txt` lists none).
  - **US gateway** (U, `U/docs/api-implementation`). `POST /orders/authorize` is a browser form post
    signed with HMAC-SHA256 (`X-QP-Signature`, base64, over the sorted key and value pairs). The
    shopper returns with signed query arguments. `callbackUrl` is set **per request** and is called
    for authorization, refund, void and capture. `GET /orders/{orderId}/status` gives
    `Created | Confirmed | Declined | Abandoned` (`U/reference/ordersorderidstatus`), and gives **no
    amount**.
  - A third page set, the Single Merchant Interface (`U/reference/overview`), lists the Merchant API
    again on `global-api.*.au.edge.zip.co/merchant` with AUD, NZD, GBP, USD, ZAR, SGD, MXN. It is the
    same family as M; which host a store must use is docs silent (sandbox check 9.2).
- **Hosts.** Merchant API: `https://merchant-api.com/merchant/` and `https://sand.merchant-api.com/merchant/`
  (`M/reference/api-urls`, `M/docs/sandbox`); AU edge hosts `https://api.prod.au.edge.zip.co/v2` and
  `https://api.sand.au.edge.zip.co/v2` appear on `M/reference/au-loginwithzip-api-urls`. US gateway:
  `https://gateway.us.zip.co/` and `https://gateway.sand.us.zip.co/`. The `v9-US` pages and
  `api.us.zip.co` answer HTTP 404, so whether a "v9" API replaces the gateway is docs silent.
- **Currencies.** Merchant API checkouts accept `AUD`, `USD`, `CAD` (`M/reference/create-checkouts`);
  charges also list `NZD` (`M/reference/create-charges`). `M/page/charges-error-scenarios` says "any
  non-AUD charge request will fail", which contradicts both. The US gateway examples use `USD`. Amounts
  are decimal numbers; AUD, NZD, USD and CAD all have 2 decimals.
- **Merchant API checkout.** Required: `shopper`, `order` (`reference`, `amount`, `currency`),
  `config.redirect_uri`. Shopper prose requires first and last name, email, mobile phone (numerals only) and billing address.
  `order.items[]` must sum to `order.amount`. `config.expires_in` is in hours. States: `created`,
  `approved`, `completed`, `expired`. Return: `?result=Approved|Declined|Referred&checkoutId=…`
  (`M/docs/create-a-checkout`). `GET /checkouts/{id}` reads it (`M/reference/get-checkout`).
- **Merchant API charge.** `POST /charges` body `authority {type: checkout_id, value}`, `reference`,
  `amount`, `currency`, `capture` (default `true`). States `approved | captured | authorised`; delayed
  capture is AU only. `Idempotency-Key` header: the same key returns the saved answer, "including
  500s"; a validation failure is not saved (`M/reference/idempotent-requests`).
- **Merchant API refund.** `POST /refunds` with `charge_id`, `reason`, `amount`, and `reference`
  (required in the reference, absent in the guide). Partial refunds are accepted. Sync or async,
  refund states, and a refund query are docs silent. `Idempotency-Key` applies.
- **US refund.** `POST /orders/{orderId}/refund` with `merchantId`, `currency`, `amount`,
  `merchantReference`; async by default, `?sync=true` returns the result. A reused
  `merchantReference` "returns Success and does nothing" (`U/reference/ordersorderidrefund`).
- **US test data.** Card `4242 4242 4242 4242`, OTP any code except `00000`, SSN `123-45-6789`
  (`U/docs/testing`). Merchant API test customers come from a toolkit dashboard
  (`M/docs/test-customers`); its test card expiry dates are already in the past.
- **Framework.** `Http` returns a response and does not throw. The core `GET` webhook route calls
  `handle_return()`, and the `POST` route calls `webhook()` and answers 200 or 400.
- **Tests** run on PHP 7.4 in Docker, so the plugin must not use PHP 8 syntax.

### Research result

| Item | Decision |
|---|---|
| Pattern | B for the Merchant API (redirect, then a server charge, as bKash); C for the US gateway (signed form post, as Redsys) |
| Reference gateway to copy | bKash (Merchant API settlement), Mercado Pago (return, check job, refund job), Redsys (signed form) |
| Confirmation | Merchant API: `GET /checkouts/{id}` then charge. US: signed return and callback plus the status query |
| Attempt id | `<order_id>-<12 hex>`, sent as the Zip reference, echoed in `order.reference` / `merchantReference` |
| Amount format | decimal number at the currency's scale (2 decimals for every region in the table) |
| `supported_currencies()` | the one currency of the saved country |
| Refund | Merchant API: sync answer, finished by a short job. US: `?sync=true`, finished by the same job |
| Webhook events and retry rule | Merchant API: none documented. US: one callback per operation; retry rule docs silent |
| Check job | Merchant API: yes, reason "the gateway has no webhook". US: no, the callback covers authorization |
| Core changes needed | none |

## Goals / Non-Goals

**Goals:**

- One add-on that works in every country with a confirmed Zip API, with the same payment rules everywhere.
- The country-specific parts (host, auth, request shape, signature, status names) live in one driver
  per API family, and the lifecycle code does not know them.
- A new country on an existing API, or a new API family, needs no change to the lifecycle code.
- No path marks an order paid without a Zip answer that shows a matching, approved payment.
- No credential, signature or secret reaches a log, an error or the storefront.

**Non-Goals:**

- Core changes.
- Countries whose API or currency the docs do not confirm (GB, SG, ZA, MX); they are a table row each, later.
- A runtime plugin system for drivers. The two drivers are fixed classes in this plugin.
- Zip widgets, tokenisation, Login with Zip, in-store APIs, delayed capture.

## Decisions

### 1. Plugin identity

Folder and slug `kirki-ecommerce-zip`, provider id and settings key `zip`, class prefix `Zip`, text domain
`kirki-ecommerce-zip`, plugin name "Kirki eCommerce Zip", `Order: 230`, `Requires Kirki eCommerce: 1.0.1`,
description "Zip payment gateway for Kirki eCommerce."

### 2. Architecture: a thin core, one driver per API family

```
                        Zip  (PaymentProvider)
        settings · pay() · return · webhook() · settlement under lock
        failure · check job · refund bookkeeping
                           │  knows only
                           ▼
              ZipGateway (contract) ── ZipPayment / ZipSignal / ZipStart / ZipRefundResult
              ▲                                      ▲
    ZipMerchantGateway                         ZipUsGateway
    ZipMerchantClient                          ZipUsClient
    ZipMerchantPayload                         ZipUsPayload  + ZipUsSigner
              ▲                                      ▲
              └────────── ZipRegion rows pick one ───┘
                 (code, label, currency, driver id)
```

Rules that keep it loosely coupled:

- The core never reads a Zip field name, status string or host. It reads `ZipPayment`, whose `state` is one
  of `PAID`, `APPROVED` (the shopper approved and the store must still charge), `PENDING`, `DECLINED`,
  `CANCELLED`, `EXPIRED`.
- A driver never calls `Order::` and never takes a lock. It reads an `Order` only to build a request.
  This makes a driver testable with fake HTTP and no database.
- A driver is chosen by the region row only (`ZipRegions::driver_for($code)`), through a protected
  `make_gateway()` that tests replace.
- Shopper fields and their fallback (billing → shipping → customer) are built once by `ZipShopper` and
  used by both payload classes, so the fallback rule exists in one place.
- Exceptions are shared: `ZipRejectedException` (Zip said no) and `ZipUnknownResultException` (no clear
  answer). A driver maps its own HTTP and status rules to these two (`lifecycle.md` section 1).

Alternative considered: one `Zip` class with `if ($region === 'US')` branches. Rejected: every new
country would touch the settlement code, and the two APIs share no request, signature or status rule.
Alternative considered: two plugins (Zip AU/NZ, Zip US). Rejected: the user asked for one add-on for all
countries, and the lifecycle would be copied.

### 3. Region table

> **Superseded** by Correction 2: the order currency picks the region, so there is no country setting and no region table. The list of currencies is in `ZipConstant::CURRENCIES`.

`ZipRegions::all()` returns the rows below. A row is data: `code`, `label`, `currency`, `driver`.

| Code | Country | Currency | Driver | Status |
|---|---|---|---|---|
| AU | Australia | AUD | merchant | confirmed by M |
| NZ | New Zealand | NZD | merchant | M lists NZD for charges only (check 9.3) |
| US | United States | USD | us | confirmed by U gateway pages |
| CA | Canada | CAD | merchant | M lists CAD; no CA page; keep only after check 9.3 |

Every currency in the table has 2 decimals. A row with another scale needs the amount rule of Decision 9
checked first. `supported_currencies()` returns the one currency of the saved country, and `[]` with
none saved (as Mercado Pago). The `select` setting lists the rows, so a new row appears in the admin
without a UI change.

### 4. Settings

> **Amended** by Corrections 1 and 14: the settings are the account type (`api`), `api_key`, `merchant_id`, `secret_key` and `sandbox`. The Merchant API needs only `api_key`; Zip US needs `merchant_id` and `secret_key`.

| Field | Type | Notes |
|---|---|---|
| `country` | `select` | Required. The rows of Decision 3. Sets the currency and the driver. |
| `sandbox` | `checkbox` | Missing value means sandbox. Both drivers have a sandbox host. |
| `api_key` | `password` | Merchant API countries (AU, NZ, CA): the API key from Zip. |
| `merchant_id` | `text` | US: the merchant id that Zip gave you. |
| `secret_key` | `password` | US: the shared secret that signs requests. |

The admin form has no conditional fields (4 field types only), so all credential fields are shown and each
description names the countries that use it. `sanitize_settings()`: `TEXT` for the country and the
merchant id, `TRIM` for keys and secrets, `BOOL` for the switch. `validate_settings()`: `sometimes|string`,
`sometimes|boolean`, and `country` must be a code of the table. `has_webhook()` returns `false`: both
APIs get their URLs on each request (as Billplz). Each driver checks its own credentials in
`ZipGateway::assert_configured()`, called by `get_gateway()`.

### 5. The gateway contract

```
polls(): bool                                       true when Zip sends no notification
assert_configured(): void                           throws when a credential is empty
start(Order, attempt, return_url, callback_url)     -> ZipStart {redirect URL | HTML form, handle}
read_return(query): ZipSignal                       the hint in a browser return
read_notification(raw, query, headers): ?ZipSignal  null = ignore on purpose; throws on a bad signature
lookup(attempt, signal, stored): ZipPayment         read only; Zip's authoritative state
complete(payment, attempt): ZipPayment              the charge step; a driver with none returns it unchanged
refund(Order, Refund, reference): ZipRefundResult   {id, finished}
```

`ZipSignal` is `{attempt, handle, result_hint, signed_amount, signed_currency}`: what a return or a
notification claims. `ZipPayment` is `{state, attempt, handle, transaction_id, amount_minor, currency,
fields}`; `fields` holds only safe values for the order metadata. A notification that is not for an
authorization (the US `operation` field) gives `null`.

### 6. Merchant API driver (AU, NZ, CA)

`ZipMerchantClient(api_key, sandbox)` on `Http`, `timeout(30)`, JSON, `Authorization: Bearer <key>`,
`Zip-Version: 2021-08-25`, own `User-Agent: Kirki Zip/<version>`. Calls: `create_checkout`,
`get_checkout`, `create_charge`, `create_refund`. `create_charge` and `create_refund` send
`Idempotency-Key`; `create_checkout` does not (`M/reference/idempotent-requests`).

| Outcome | Condition |
|---|---|
| Success | HTTP 200 or 201 with a JSON object |
| Rejected | HTTP 400, 401, 402, 403, 404 with `{code, message}`; the code `invalid_state` etc. is kept in the message |
| Unknown | Connection error, timeout, 409, 429, any 5xx, or a body that is not JSON |

`start()`: `POST /checkouts` with `shopper` (name, email, numeric phone, billing address),
`order` (`reference` = attempt, `amount`, `currency`, one `SKU` item "Order #<number>" for the total,
`shipping.pickup` and address), `config.redirect_uri` = return URL, `config.expires_in` = 24. The
answer's `uri` must start with `https://`. `handle` = the checkout `id`.

`lookup()`: `GET /checkouts/{handle}`. State `approved` → `APPROVED`; `completed` → `PAID` only when the
charge id is known (below); `created` → `PENDING`; `expired` → `EXPIRED`. The checkout's `order.reference`
must equal the attempt, and its amount and currency fill `ZipPayment`. `result=Declined|Referred` in
the return is only a hint; Zip's checkout state decides. A declined checkout stays `created` until it expires.

`complete()`: `POST /charges` with `authority {checkout_id, handle}`, `reference` = attempt,
`amount`, `currency`, `capture: true`, `Idempotency-Key: kirki-zip-<attempt>`. State `captured` or
`approved` → `PAID` with `transaction_id` = the charge `id`. A charge that comes back `authorised`
(delayed capture) is `PENDING` and the core logs it, because the store does not capture later (known gap 4).

A checkout that is already `completed` with no stored charge id (a process died after the charge) is
recovered by calling `complete()` again with the same `Idempotency-Key`, which returns the saved charge.
If Zip refuses it, the order is held with a critical log (check 9.4).

### 7. US gateway driver

> **Built from the docs** (Corrections 13 to 16). It is not verified against a Zip US account. Where this decision says the authorize call is a browser form post, Correction 13 replaces it.

`ZipUsClient(merchant_id, secret, sandbox)` on `Http`, `timeout(30)`, own `User-Agent`, header
`QP-Territory: US`. `ZipUsSigner` signs: HMAC-SHA256 with the secret, base64; for a JSON body the whole
body, for form or query values the sorted key and value pairs without the signature (`U/docs/api-implementation`).
Verification uses `hash_equals` on the same computation. Calls: `status(orderId)`, `refund(orderId, …)`.

`start()` returns `ZipStart::form()`: an auto-submit `<form method="post">` to `…/orders/authorize` with
`merchantId`, `merchantReference` = attempt, `amount`, `currency`, `callbackUrl`, `redirectConfirmUrl`,
`redirectCancelUrl`, the shopper fields, and the signature. This form is ready to submit, so the
"no `<form>` in unfinished markup" trap does not apply. Every value is escaped with `esc_attr()`.

`read_return()` and `read_notification()` verify the signature over the received values. A bad
signature throws; the core logs and changes nothing. The signed `amount`, `currency`, `orderId`,
`merchantReference` and `success` become the `ZipSignal`.

`lookup()`: `GET /orders/{orderId}/status` (signed). `Confirmed` → `PAID`; `Created` → `PENDING`;
`Declined` → `DECLINED`; `Abandoned` → `CANCELLED`. The status answer has no amount, so the amount and
currency come from the **verified signal**, and a payment is never `PAID` from an unverified signal. The
Zip order id is the `transaction_id`. There is no charge step, so `complete()` returns the payment.

`polls()` is `false`: the callback and the signed return carry the result. `ZipUsGateway::refund()`
uses `?sync=true`, so the answer is the result.

### 8. Attempt reference and order lookup

The attempt is `$order->id . '-' . bin2hex(random_bytes(6))`. The return URL and the callback URL are
`webhook_url()` with `zip_return=1` and `zip_attempt=<attempt>`. Lookup (as `Mercadopago::find_order_for_reference()`):
the attempt must match `^\d+-[a-f0-9]{12}$`, the order id prefix finds the order, and the stored attempt
must equal it with `hash_equals`. A stale or foreign attempt matches no order and makes no Zip call.

Whether Zip keeps our query arguments on the return is docs silent (check 9.5). The US return echoes
`merchantReference`, so the US lookup needs no argument. If the Merchant API drops them, the lookup
falls back to the checkout `id` that is stored at `pay()` under the metadata; this is a recorded correction, not a code path now.

### 9. Starting a payment

`pay()`, following `lifecycle.md` section 3:

1. Throw when disabled, when no country is saved, or when the currency is not supported.
2. `get_gateway()` (region → driver, `assert_configured()`), before any call.
3. Check the shopper fields that the driver needs (the Merchant API needs a numeric phone and a billing
   address). A missing field throws "Zip needs <field> to continue", logged, with no call.
4. Attempt (Decision 8). Amount: `(string) Money::from_minor($minor, $code)->getAmount()` as a number.
5. `gateway->start()`. A redirect URL must start with `https://`.
6. Store `{attempt, handle, amount, currency, country}` with `set_payment_metadata`.
7. When `polls()` is true, schedule payment check #0. The charge happens later, in `complete()`, and
   the shopper must approve first, so check #0 after `start()` is early enough.
8. Return `REDIRECT`, or `HTML` for a form.

On any exception: `Log::error()`, then `throw_anyway(sprintf(__('Zip Payment Error: %s'), …))`.

### 10. Return handling

`handle_return(Request)` (GET) and the POST path of `webhook()` (a POST return, flagged by
`zip_return`) call `handle_browser_return()`:

1. `signal = gateway->read_return(query)`. A throw (bad signature) → log, 303 home.
2. Find the order (Decision 8). None → 303 home, no Zip call.
3. `process(order, signal)` (Decision 11).
4. Redirect: `PAID`, `ALREADY_PAID`, `HELD`, `PENDING`, `UNKNOWN` → success page;
   `FAILED`, `NOT_CONFIRMED`, `CANCELLED` → failed page.

Every return ends in a 303, and the method catches every `Throwable`.

### 11. Confirmation and settlement

`process(order, signal)` makes every Zip call before the lock:

1. `payment = gateway->lookup()`. `UnknownResult` → `OUTCOME_UNKNOWN`.
2. The attempt reported by Zip must equal the stored one.
3. `APPROVED` → compare the approved amount and currency with the order **before** `complete()`. A
   difference → hold the order once, critical log, do not call `complete()` (no money moves). Equal →
   `payment = gateway->complete()`.
4. `PAID` → `apply_settlement()`. `PENDING` → `OUTCOME_PENDING`. Failure states → Decision 12.

`apply_settlement()` is the locked path of `lifecycle.md` section 5, as `Mercadopago`: transaction, lock,
read again; settled → `ALREADY_PAID` (critical log for a different transaction id); cancelled →
critical log "refund it in Zip" → `CANCELLED`; merge `STORED_PAYMENT_FIELDS` into the metadata; amount or
currency differ → hold once + critical log → `HELD`; else `set_transaction_id`, `mark_payment_as_paid`.
Zip reports no per-payment fee in the docs read, so there is no fee call.

### 12. Failure

- `DECLINED` or `CANCELLED` from the US status, or a Merchant API checkout that stays `created`: the
  shopper may retry on the Zip page, so one decline is not final. The order is not failed; the shopper
  goes to the failed page (the Mercado Pago rule, `lifecycle.md` section 6).
- `EXPIRED`: the Merchant API checkout has reached its final state (`config.expires_in` 24 h). Under
  the lock, `mark_payment_as_failed()` unless the order is settled → `OUTCOME_FAILED`. Any path that
  reads the checkout may do it (the Revolut rule). The US `Abandoned` is not treated as expiry, because
  the docs do not say it is final.

### 13. Notification (US)

> **Built** (Correction 14). For the Merchant API, `webhook()` answers `true` and does nothing.

`webhook()` is called for the callback POST:

1. A POST with `zip_return` → return path (Decision 10).
2. `signal = read_notification(raw body, query, headers)`. A bad signature throws → log a warning, return
   `true` (a retry cannot fix a bad signature). A notification that is not an authorization (refund,
   capture, void) → `null` → `true`.
3. Find the order by `merchantReference`; none → `true`.
4. `process()`. `OUTCOME_UNKNOWN` → `false` (400, so Zip retries; the retry rule is docs silent, check 9.6);
   every other outcome → `true`.

For the Merchant API (`polls()` true) `webhook()` answers `true` and does nothing.

### 14. Payment check job (Merchant API only)

Reason, as `lifecycle.md` section 7 requires: **the gateway has no webhook**. `ZipPaymentCheckJob(order_id,
attempt, check)` on queue `zip-payment-checks`, delays `[300, 600, 2700, 18000, 64800]`, only scheduled
when `polls()` is true. Each check: settled order → stop with no call; stored attempt differs → stop
(critical log when the older attempt was approved); otherwise `process(order, signal-from-metadata)`. The
checks run until the checkout is `EXPIRED` (which fails the order, Decision 12) or the last one ends with
a warning log. A checkout that Zip approves late is charged only inside Zip's 15 minute window; after it,
the checkout is `expired`, no money moved, and the order fails. Dispatch goes through a protected method;
a queue error only logs.

### 15. Refunds

`refund()` needs `payment_transaction_id`, and refuses a value that is not a Zip transaction id. The
reference is `order_id-earlier_refund_count-invoiced_amount` (`Sslcommerz::refund_trans_id()`).

- Merchant API: `POST /refunds` with `charge_id`, `reference`, `reason` (the refund reason or "Refund by
  merchant", cut to 255), `amount` at the currency's scale. `Idempotency-Key` = `kirki-zip-` + the
  first 32 hex of `sha256(reference . '|' . <UTC hour>)`. Zip may keep a refused answer under the same
  key, so the UTC hour window (Amazon Pay) lets a refused refund be tried again later. Say it in the error and in the doc.
- US: `POST /orders/{orderId}/refund?sync=true`, `merchantReference` = a reference that holds the UTC
  hour as well, because a reused reference "returns Success and does nothing" (an old failed one would
  look successful).
- Rejected → throw with Zip's message. Unknown → throw "Zip did not confirm the refund. Check Zip
  before you try again."
- A 2xx answer with an id stores the id on the row (`$refund->update(['refund_id' => …])`), keeps it
  `pending`, and schedules `ZipRefundCheckJob`, because core sets the order status after `refund()`
  returns. Neither API has a documented refund query, so the job does **not** read Zip: its one check,
  after 1 minute, completes a refund that still is `pending` with the stored id, through
  `Order::update_refund`, inside the `Cache::lock()` on the refund reference (`Paytabs::finish_refund()`).
  It does nothing for a row that is not pending, so a repeat completes once. This relies on a
  synchronous refund result, which sandbox check 9.7 must confirm; if Zip refunds later, the
  correction is a refund status read.

### 16. Logo and docs

`assets/logo.svg` must be the official Zip mark from the user. The build stops without it. `docs/zip.md`
follows `docs/mercado-pago.md`, with a section per country family (credentials, sandbox data) and a last
section "Where this differs from the official Zip plugins".

## Risks / Trade-offs

- [The Zip docs conflict on hosts, currencies and the US API generation.] → The region table and the
  driver `Constant` hold every host and currency, so a sandbox answer is a one-line change. Each conflict is a
  sandbox check (9.1 to 9.3); a country stays in the table only if its check passes.
- [The US gateway may be replaced by a "v9" API.] → The US pages for v9 answer 404 and the gateway docs
  are the only readable US API, so the driver follows them. The US row can be removed in one line, and a
  new driver can replace `ZipUsGateway` without touching the core.
- [Merchant API has no webhook, so a lost return needs the check job.] → Decision 14. A late approval
  outside the 15 minute charge window is lost to Zip, and the order fails by expiry.
- [The charge can succeed while the process dies before settlement.] → Idempotent re-charge in
  Decision 6 recovers the charge id; otherwise the order is held with a critical log.
- [Zip may drop our query arguments on the return URL.] → Check 9.5; fallback in Decision 8.
- [No documented refund query.] → Decision 15 assumes a synchronous answer; check 9.7.
- [The US amount is not in the status answer.] → The signed signal supplies it; a payment is never
  `PAID` from an unverified signal.
- [Two drivers need two sets of sandbox credentials, and the US ones come from Zip.] → The tasks mark the
  US checks as blocked on credentials, and the plugin can ship the Merchant API countries first by
  removing the US row.

## Migration Plan

New plugin, no data migration. Release: version `1.0.0`, `npm run build:payments`, publish when the user
asks. Rollback: remove the gateway from the catalog; installed copies keep working.

## Open Questions

- Whether Zip adds a notification to the Merchant API later. The code does not change: the driver's
  `polls()` returns `false` and the check job is no longer scheduled.
- Whether the shopper's mobile number is optional on Merchant API checkouts (the prose says required;
  check 9.5). It decides only whether `pay()` stops early or lets Zip refuse the request.

## Sandbox checks that the docs leave open

| # | Question | Source of the doubt |
|---|---|---|
| 9.1 | Which Merchant API host serves AU and NZ merchants: `merchant-api.com` or the `au.edge` host | `M/reference/api-urls` vs `…/au-loginwithzip-api-urls` |
| 9.2 | Is the Single Merchant Interface (`global-api.*.au.edge.zip.co`) the same API as M | `U/reference/overview` |
| 9.3 | Which currencies a charge accepts (NZD, CAD, USD) | `M/page/charges-error-scenarios` vs `create-charges` |
| 9.4 | A `completed` checkout: the charge id source, and a repeat charge with the same key | docs silent |
| 9.5 | Our query arguments on `redirect_uri`; is the mobile phone required; `result` value names (`cancelled`) | `M/docs/create-a-checkout` |
| 9.6 | US callback retry rule; where the form signature field goes; whether `/confirm` is needed | `U/docs/api-implementation` |
| 9.7 | Refund result: sync or later, refund states, a repeat with the same reference | `M/reference/create-refunds`, `U/…/refund` |
| 9.8 | US minimum and maximum order amount, and Merchant API limits | docs silent |

## Corrections during implementation

All values below were read from the Zip **sandbox** (`https://sand.merchant-api.com/merchant`) on
2026-12-21 with a test merchant account, by `curl`. They replace what the docs
said or what this design assumed.

1. **One credential.** The **private key** is the Bearer API key. A request with it reaches the API
   (`GET /checkouts/x` answers `404 checkout_not_found`); a made-up key answers `403 Forbidden`, no key
   `401`, and the **public key** as Bearer `403`. The public key is only the merchant identifier on the
   Zip page (`...checkout?co=<id>&m=<public key>`).
   The Merchant API needs neither, so the settings are `api_key` (password) and `sandbox` (checkbox).
   The live host answers `403` for a sandbox key, so the switch is a real separation.
2. **The order currency picks the region; there is no country setting.** Checkout ids carry a region
   prefix (`au-co_...`), and the docs say the currency decides the region. Billing address is optional
   (Correction 5). `ZipRegion` and `ZipRegions` are not built; `ZipConstant::CURRENCIES` holds the list.
3. **Currency list from the API itself.** `POST /checkouts` with an unsupported currency answers
   `400` with `"order.currency" must be one of [AED, AUD, BHD, CAD, CZK, GBP, KWD, MXN, NZD, OMR, PHP,
   PLN, SAR, USD, ZAR]`. That is the list. **Zip rounds every amount to 2 decimals** (`50.005` became
   `50.01`), so BHD, KWD and OMR (3 decimals) would be charged a different total; they are not
   supported. `supported_currencies()` is AED, AUD, CAD, CZK, GBP, MXN, NZD, PHP, PLN, SAR, USD, ZAR.
   This account is enabled for **AUD only**: NZD, CAD, GBP, MXN, AED, CZK, PLN and SAR answer a
   plain-text `500`; USD answers `401`; PHP answers a Cloudflare Access sign-in page; ZAR answers a
   Cloudflare block from `payflex.co.za`. These are account or sandbox limits, not code limits, and
   they are not proof that the currency works. Only AUD is proven end to end. A `500` on a checkout
   create is shown to the merchant as "Zip refused the checkout for <currency>. Check that your Zip
   account is set up for it." (no money can have moved on a create).
4. **US gateway deferred.** The only credentials are for the Merchant API, so the US gateway driver
   (tasks group 3) cannot be verified and is not built. USD is in the API's own list, so a US
   merchant with a Merchant API key works through the same driver.
5. **Optional fields.** Phone, billing address, items and shipping are all optional. `shopper.email`
   must be valid (`400`). Phone is accepted as any string at create. `first_name` is limited to 100
   characters. The billing country must be a 2-letter code that Zip supports (`Australia` and `XX` give
   `400 Billing country not supported`; lower case `au` is accepted). Items are not checked against the
   total. A repeated `order.reference` creates a new checkout. A `redirect_uri` with a query string is
   stored unchanged.
6. **Error body.** `{"error": {"code", "message", "details": [{"name", "message", "code"}]}}`, not the
   `{code, message, items}` of the docs. A charge of an unapproved checkout answers `400
   checkout_not_approved`. A checkout reads `state: "created"` after creation. `config.expires_in`
   is echoed.
7. **Still to verify with a person.** Approving a sandbox checkout needs the Zip page (a browser step
   that this project does not automate). These stay sandbox checks: the return arguments and how Zip
   appends them to `redirect_uri`, the `approved` and `completed` states, the charge answer, the
   charge lookup, and the refund answer.
8. **Shape.** With one driver, `polls()` and `read_notification()` are not in the contract. They return
   with the first driver that needs them (the US gateway), as one more method each.
9. **Older attempts need no check.** Zip charges a checkout only when the store calls `POST /charges`.
   The store calls it only for the checkout that the order stores, so an older, approved checkout is
   never charged and expires on its own. A check of an older attempt stops with no Zip call and no
   critical log (Decision 14 said otherwise).
10. **Order lookup by checkout id.** The return names the checkout, so `pay()` stores
    `zip:<checkout id without its region prefix>` as the provisional transaction id and
    `find_by_transaction_id()` finds the order. The stored handle must also match (`hash_equals`).
    The prefix is removed because the Zip docs show the return id as `co_...` and the API id as
    `au-co_...`; the API read always uses the stored full id. No query argument of ours is needed.
    After settlement the transaction id is the charge id, so a reload of an old return address goes
    to the home page.
11. **Charge states.** Only a `captured` charge with an id is paid. Any other charge state (the docs
    list `authorised` and `approved`) is not paid and writes a critical log entry. Sandbox check 10.2
    confirms the state of an immediate capture.
12. **Verified in the sandbox with the real provider** (a temporary integration test, deleted after the
    run): `pay()` redirects to `https://sandbox.zip.co/checkout?...`, a check of an open checkout
    changes nothing and schedules the next one, a declined return goes to the failed page, a made-up
    checkout id goes home, a wrong key and a sandbox key on the live host answer "Forbidden. Check the
    API key and the sandbox switch.", and an NZD order on an AUD-only account names NZD.
13. **The US driver is built from the docs and is not verified.** The user asked for both drivers and
    will test Zip US when the account is ready, so `ZipUsGateway` follows `docs.us.zip.co` and no sandbox
    answer. Two places differ from Decision 7: **authorize is a server-side JSON call**, not a browser
    form post. Every doc example is JSON with the `X-QP-Signature` **header** (marked required), and a
    browser form cannot set a header. The docs say the answer is a 302 with no body, so the client sends
    with `redirection => 0` and reads `Location`; it must start with `https://`. A missing or odd
    answer is a refusal, because an authorize call moves no money. **No length limit is applied** to any
    US value, because the docs give none. The US status answer has no amount, so the amount and the
    currency come from the signed return or callback; `ZipSignal` carries them, and a payment is never
    paid without a verified signal. Open for the US sandbox: whether the `Location` is the Zip page, the
    return and callback formats, the retry rule, `capture` and `/confirm`, and the order limits.
14. **Account type setting.** USD is served by both Zip APIs and the docs name no rule to pick one, so
    the merchant selects it (`api`: `merchant` or `us`; missing means `merchant`). Zip US takes USD only
    (`US_CURRENCIES`). The provider asks the gateway whether it needs checks (`polls()`), and
    `webhook()` reads a callback through `read_notification()`.
15. **Order lookup by attempt for Zip US.** Its return and callback carry our `merchantReference`, so
    the provider finds the order by the attempt (the order id before the dash, the stored attempt equal
    by `hash_equals`). The order stores no Zip order id until the return, so `start()` returns an empty
    handle, `pay()` sets no provisional transaction id, and `process()` takes the order id from the
    signal. Settlement stores the Zip order id as the transaction id (refunds need it).
16. **Signature checks of Zip US.** The data is the raw body for JSON, and for a query the sorted names
    and values without the signature. PHP renames `customer.firstName`, so the return is verified from
    the raw query string (`QUERY_STRING`). The docs do not say whether values are signed decoded or as
    sent (their samples differ), so a return is accepted when it matches in any of three readings
    (`rawurldecode`, `urldecode`, as sent), and each reading is a real HMAC with the secret. A callback
    whose operation is a refund, a void or a capture is ignored (the refund also sends a callback).
    The cancel address is ours: `webhook_url()?zip_return=cancel&zip_attempt=<attempt>`, because the
    docs do not say what a cancel carries. A cancel only sends the shopper to the failed page.
17. **Zip US refund.** `POST /orders/{orderId}/refund?sync=true` with `merchantId`, `currency`, `amount`,
    `merchantReference` and `callbackUrl`. `success: true` is the only accepted answer, and the refund
    reference is the refund id. The reference holds the UTC hour (as in Decision 15), because Zip says a
    reused reference returns success and does nothing. The completion job is the same as for the
    Merchant API.
