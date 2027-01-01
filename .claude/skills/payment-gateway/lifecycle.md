# Payment lifecycle rules

These rules are the standard for every new gateway. `Sslcommerz.php` and
`Bkash.php` follow them; read the named method when you need the full code.
Core specs behind them: `payment-processing-integrity`,
`payment-webhook-authentication`, `gateway-currency-support`,
`order-payment-provider`, `payment-providers`.

```
place order --> pay() --> shopper on gateway --> return / webhook
                 |                                  (both are HINTS)
                 |                                          |
                 v                                          v
          store attempt id                     ask the gateway (server call)
                                                         |
                                                         v
                                   DB txn + lock_order + re-read order
                                   settled already? -> stop (log if a 2nd payment)
                                   cancelled?       -> log "refund it", stop
                                   amount+currency differ? -> hold + log, stop
                                   else set_transaction_id + mark paid
```

## 1. Outcomes, not booleans

The client maps every response to one of three results. This split is the core
of a safe gateway, because "no answer" can mean the money moved.

| Result   | When                                                                          | Client does                                                |
| -------- | ----------------------------------------------------------------------------- | ---------------------------------------------------------- |
| Success  | HTTP 2xx with a parsed body and a success status                              | return the body array                                      |
| Rejected | A final error status from the gateway (any HTTP code with a clear error body) | throw `<Name>RejectedException` with the gateway's message |
| Unknown  | Timeout, connection error, 5xx, non-JSON body, unclear status                 | throw `<Name>UnknownResultException`                       |

The provider names its own outcomes in the constants class:
`OUTCOME_PAID`, `OUTCOME_ALREADY_PAID`, `OUTCOME_HELD`, `OUTCOME_CANCELLED`,
`OUTCOME_NOT_CONFIRMED`, `OUTCOME_UNKNOWN`, `OUTCOME_FAILED`, and
`SETTLED_OUTCOMES = [PAID, ALREADY_PAID]`.

Framework `Http` returns a response and does not throw. Check `status()` and
`json()` yourself. Set `timeout(<Name>Constant::TIMEOUT_SECONDS)` (30) on every
call. Messages never hold a URL with credentials or a secret.

## 2. Amounts

- `$order->invoiced_total` is an integer in minor units of `$order->currency_code`.
- **Minor-unit API** (Stripe style): send the integer as it is.
- **Decimal API**: send the amount at the currency's own scale:
  `(string) Money::from_minor($minor, $code)->getAmount()` gives `"10.50"` for
  USD, `"1000"` for JPY and `"1.234"` for KWD. Do not use `format_amount()` for
  a new gateway (known gap 3).
- If the gateway docs require exactly 2 decimals for all currencies, list only
  2-decimal currencies in `supported_currencies()`.
- To compare a reported amount, convert it to minor units with
  `Money::to_minor($reported, $code)` and compare integers. Compare currency
  codes with `strtoupper()`.

## 3. `pay(Order $order)`

1. Throw if `!$this->enabled()`.
2. Throw if the currency is not supported (`supports_currency()`), before any call.
3. Build the client. `get_client()` throws when a credential is empty, before any call.
4. Make an attempt id that the gateway will echo back: `$order->id . '-' . bin2hex(random_bytes(6))`
   (SSLCommerz), or the gateway's own payment id (bKash). Never only the order
   id: a second attempt must not match the first. When the gateway's script
   creates the session, send `bin2hex(random_bytes(16))` in the gateway's
   private metadata field and require it on return (Amazon Pay).
5. Send the idempotency key if the API has one (`'kirki-<slug>-' . $order->uuid`).
6. Payload from `<Name>TransactionBuilder`: amount (section 2), currency,
   the attempt id, return URLs from `webhook_url()`, the order UUID as the
   merchant reference, and customer fields cut to the gateway's length limits.
   Fall back billing -> shipping -> customer for each field.
7. Check the answer. A redirect URL must start with `https://`.
8. Store the attempt with `Order::set_payment_metadata()`: attempt id, amount
   and currency that you sent, gateway session id. Never secrets, card data or
   payer account numbers.
9. Only for a gateway with no webhook: schedule `PaymentCheckJob` #0 (section 7).
   A queue error only logs. With a webhook, schedule nothing.
10. Return `PaymentActionDTO::from_array(['type' => PaymentActionType::REDIRECT, 'value' => $url])`,
    or `HTML` for patterns C and D. In HTML, escape every value with
    `esc_url()`, `esc_attr()`, or `wp_json_encode()`.

On any exception: `Log::error()` the reason (known gap 1), then
`throw_anyway(sprintf(__('<Name> Payment Error: %s', 'kirki-ecommerce-<slug>'), $msg), Exception::class, <Name>Constant::DEFAULT_EXCEPTION_CODE, $e)`.

## 4. Return, webhook and order lookup

- One URL per provider: `webhook_url()`. POST -> `webhook()`, GET ->
  `handle_return($request)`. Tell a browser return from a server message by a
  query argument on the return URLs (`<NAME>Constant::RETURN_ARGUMENT`).
- No webhook for the merchant to set up: override `has_webhook()` to return
  `false`.
- `webhook()` gets no request object. Read `Superglobals::post()`,
  `Superglobals::query()`, `Superglobals::server('HTTP_...')`, or
  `file_get_contents('php://input')` for a raw JSON body that you must sign-check.
- Read one value with `Sanitizer::apply_rule((string) $value, Sanitizer::TEXT)`
  (see `Sslcommerz::field()`). Keep the raw values only for the signature check.
- A browser return always ends in a **303** to
  `Url::get_checkout_success_url($uuid)` or `get_checkout_failed_url($uuid)`,
  or `home_url()` when no order matches. Catch every `Throwable` in this path,
  log it, and still redirect.
- **Find the order from the attempt id**, then check it equals the attempt id
  stored on the order with `hash_equals()` (`Sslcommerz::find_order_for_tran_id()`).
  A stale or foreign id matches no order and makes no gateway call.
- Verify a signature when there is one. If the gateway also has a query API,
  a bad signature is logged and the query decides. If the signature is the only
  proof, a bad signature rejects the message and changes nothing.
- `webhook()` return value: `true` = handled, or an event you ignore on purpose
  (always acknowledge those). `false` or a throw = HTTP 400 so the gateway
  retries; use it only when a retry can help (no order yet, unknown result).

## 5. Confirm and settle (the only path to "paid")

1. Ask the gateway (validate, query, or execute) for the authoritative state.
   Unknown -> `OUTCOME_UNKNOWN`; send the shopper to the **success** page
   (money may have moved; the failed page offers a second payment) and log
   `critical`. Use the same rule for every outcome where the money moved but
   the order is held (`OUTCOME_HELD_CAPTURED` in Amazon Pay): success page, not
   failed page. Before an execute/complete call, compare the session amount
   with the order; on a mismatch hold the order and do not call it, so no
   money moves.
2. Not a success status -> `OUTCOME_NOT_CONFIRMED`.
3. The reported attempt id must equal the stored one.
4. Make every gateway call **before** the lock. Then
   `DB::begin_transaction()`, `$this->order_service->lock_order($id)`, re-read
   with `find_order_or_fail()`, decide, `DB::commit()`; `DB::rollback()` and
   rethrow on error (`Sslcommerz::apply_settlement()`).
5. Under the lock, in this order:
   - already `paid`/`refunding`/`refunded` -> `OUTCOME_ALREADY_PAID`. If it is
     a different payment, log `critical` "check for a double payment";
   - order is `unpaid_cancelled` or `failed_cancelled` -> log `critical`
     "refund it in the <Name> dashboard" -> `OUTCOME_CANCELLED`;
   - merge the safe gateway fields into the metadata (`STORED_PAYMENT_FIELDS`;
     `set_payment_metadata` replaces the `gateway` key, so merge first);
   - amount or currency differ -> `mark_as_on_hold` (once) + log `critical`
     with expected and received values -> `OUTCOME_HELD`;
   - `set_transaction_id()` (needed for refunds), `mark_payment_as_paid()`,
     `set_payment_provider_fee()` if the gateway reports a fee -> `OUTCOME_PAID`.
6. Risk or fraud flag from the gateway: paid, then on hold, and log
   (`Sslcommerz::mark_risky_payment_as_paid()`; note the order of the two calls
   depends on the current status).
7. Authorize-only gateway: capture now, before the lock, and settle on the
   capture result (known gap 4).

## 6. Failure and cancel

A failure or cancel message can be forged and must not fail a real payment.
Confirm it with a query (`Sslcommerz::resolve_failure()`):
success in the query -> settle; still pending -> unknown; final failure ->
`mark_payment_as_failed()` under the lock, unless the order is settled.
Without a query API, a cancel return changes nothing; the webhook (or the
check job, when there is no webhook) decides later. The shopper goes to the failed page.

When the shopper can try again on the gateway page after a rejection (Mercado
Pago), one rejected payment is not final. Fail the order only from a failure
return, and only when a search by the attempt reference finds no approved and
no open payment (`Mercadopago::resolve_failure()`). A webhook or a check job
never fails the order then.

Exception: when the gateway has its own order with a final failed state (a
Revolut order becomes `failed` when it expires, or `cancelled`), that state is
not one rejected payment but the end of the checkout page. Then the return, a
webhook or a check that reads it from the API may fail the store order under the
lock, unless it is settled (`Revolut::confirm()`). The gateway sends a webhook
when the order expires (Revolut: `ORDER_FAILED`), so no check is needed for it.

## 7. Webhook first, check jobs only without a webhook

A lost return must not lose a payment. **Rely on the webhook where the gateway
has one and it can carry the result. Do not add a check job then.** Revolut is
the model: no job, only the return and the webhook (`Revolut::handle_notification()`).

Decide from the official docs, never from memory (`research.md`):

- Does the gateway send a webhook for each final state that you need (paid,
  failed or expired, refund completed or failed)? If yes, use the webhook.
- What is the retry rule? Many gateways retry for a short time only (Revolut:
  3 more times, 10 minutes apart, and only after an HTTP 4xx answer or a
  timeout). Do not assume that a gateway keeps sending. A webhook that no retry
  delivers is lost, so write this limit in `docs/<slug>.md` ("Where this differs
  from ...") and tell the merchant to fix such an order by hand.
- Answer 2xx for a webhook that you handled or ignored on purpose. Answer 4xx
  only when the gateway API gave no clear result, so the gateway retries.

Add a check job only when one of these is true, and write which one in
`design.md`:

- the gateway has no webhook (bKash);
- the webhook does not cover a state that you need, for example the refund
  finishes with no event;
- the payment method settles days later and the webhook does not cover it
  (bank debit, boleto, OXXO, vouchers);
- test mode sends no webhook, and the return cannot settle test payments
  (Mercado Pago). Prefer a sandbox note in the doc over a job for test mode alone.

A job, when needed:

- `<Name>PaymentCheckJob implements ShouldQueue`, `use Queueable`, own
  `QUEUE` constant, public scalar properties (`order_id`, attempt id, `check`),
  `on_queue(static::QUEUE)` in the constructor. `handle()` gets the provider
  with `Payment::get_provider('<id>')`, checks `instanceof`, and calls
  `run_payment_check()`.
- Delays: `PAYMENT_CHECK_DELAYS_SECONDS = [300, 600, 2700, 18000, 64800]`
  (5 min, 15 min, 1 h, 6 h, 24 h after start). Each delay counts from the
  check before. A method that settles days later uses longer delays, for
  example 1 h, 6 h, 1 d, 2 d, 4 d, 7 d. For offline methods, set their expiry in
  the create request and add checks past it (Mercado Pago: expiry 72 h, extra
  checks at 48 h and 76 h).
- When the store itself makes the charge call (pattern B or D+), schedule
  check #0 **before** the call, so a process that dies during the call still
  gets a check. A check that finds no transaction never fails the order.
- A check stops when the order is settled or the attempt is not the stored
  one (log `critical` if that older attempt succeeded). After the last check,
  log a warning.
- Dispatch through a protected `dispatch_payment_check()` method, so tests can
  replace it. Wrap the dispatch in try/catch and log; a queue error must not
  stop `pay()`.

Older add-ons (bKash, SSLCommerz, Amazon Pay, Mercado Pago, Braintree, Afterpay,
Clearpay) have jobs. Do not copy a job from them when the new gateway has a
webhook for the same state.

## 8. Refunds

Core (`CreateRefundAction`) holds a transaction and the order lock, creates the
refund row, then calls `refund()` only if `payment_transaction_id` is set. A
throw removes the row. The return value is ignored.

- Always override `refund()` (known gap 2).
- No refund API: throw "<Name> cannot refund through the store. Refund the
  payment in the <Name> dashboard."
- Rejected -> throw with the gateway message. Unknown -> query the refund
  status if the API has one (`Bkash::confirm_refund_with_status()`); otherwise
  throw "did not confirm the refund. Check the dashboard before you try again."
- Make the refund reference deterministic, so a repeat after an unknown result
  is deduplicated by the gateway: `order_id-earlier_refund_count-amount`
  (`Sslcommerz::refund_trans_id()`). If the gateway keeps idempotency keys
  forever and may keep a refused answer too, add a time window (Amazon Pay:
  the UTC hour), or a refused refund can never be retried with the same amount.
  Say the window in the refund error and in the doc.
- Do not complete a refund row inside `refund()` even when the gateway answers
  "refunded" at once: `CreateRefundAction` sets the order status after
  `refund()` returns. Keep it pending and let the refund webhook complete it (or the refund check,
  when the gateway has no refund webhook).
- Amount: `$refund->invoiced_amount` (minor units, order currency), section 2.
- Refund finishes later: store the gateway reference on the row
  (`$refund->update(['refund_id' => $ref])`), keep it `pending`, and let the
  gateway's refund webhook finish it. A refund can be its own order or object
  with its own webhook event (Revolut: an order of type `refund`, same `ORDER_*`
  events, our refund reference in `merchant_order_ext_ref`). Use a reference
  shape that tells a refund from a payment. On the webhook: find the order, find
  the pending row whose `refund_id` equals the gateway refund id, read the refund
  from the API, and finish it (`Revolut::confirm_refund()`). Only when the
  gateway has no refund webhook, schedule `<Name>RefundCheckJob` (delays 1 h,
  6 h, 24 h, 72 h, 168 h; add a first check after 1 minute if the gateway
  usually answers at once, Mercado Pago). Finish it with
  `Order::update_refund(UpdateRefundPayloadDTO::from_array(array_merge($refund->to_array(), ['invoiced_amount' => $refund->invoiced_amount, 'status' => RefundStatus::COMPLETED])))`.
- A refund webhook must not complete the same refund twice, and a repeat for a row that is done answers
  `true` (a `false` makes the gateway send it again for nothing). Answer `false` for a missing row only
  when the refund reference has the shape that this store makes: core commits the row after `refund()`
  returns, so a webhook that arrives first finds no row, and a retry then helps (Splitit).
- Read the vendor's full webhook list, with the example bodies, before you choose the events. Some refund
  events carry the plan only (Splitit `RefundSucceeded`, `RefundFailed`): read the plan and check every
  pending row of the order. A dispute body can have no event-type field (Splitit): detect it by its own
  status field. A paid order that a dispute or a plan cancel touches goes on hold; the add-on never
  refunds or cancels it by itself.
- `Order::update_refund()` opens its own transaction, and transactions do not nest, so do not call
  it inside `DB::begin_transaction()`. To wait for the core refund transaction and to finish once:
  read the pending row under the order lock, commit, then update, all inside a `Cache::lock()` on
  the gateway's refund reference (`Paytabs::finish_refund()`).

## 9. Settings

- Admin fields: credentials (`password` type for secrets), `sandbox`
  (`checkbox`), and only the options the merchant must choose. Put setup facts
  in `description` (for example "Use the API password, not the panel
  password", IP allow-lists).
- `sanitize_settings()`: `Sanitizer::TEXT` for ids, `Sanitizer::TRIM` for
  passwords, secrets and keys (TEXT strips characters such as `<a` and breaks
  them), `Sanitizer::BOOL` for switches. Merge with the parent result.
- `validate_settings()`: `'sometimes|string'` / `'sometimes|boolean'`. Partial
  saves must work.
- A missing `sandbox` value means sandbox. No live call happens before the
  merchant turns it off. Exception: a gateway with no sandbox host whose
  credential alone selects the mode gets no switch (`architecture.md` section 3).
- `supported_currencies()`: a fixed list only when the gateway publishes one that
  holds for every account and payment method. `[]` when it depends on the account
  or the payment method, or no API tells you (Revolut). The gateway then refuses
  the currency itself, and you show its message. Test one wrong and one odd
  currency against the sandbox before you decide: a list copied from another
  plugin can be wrong (Revolut's was).
