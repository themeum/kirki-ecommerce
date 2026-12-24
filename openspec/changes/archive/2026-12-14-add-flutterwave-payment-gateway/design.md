## Context

The URL in the request (`developer.flutterwave.com/api`) answers HTTP 404. Facts come from the
official docs host `flutterwave-developer-docs-v4-prod.f4b-flutterwave.com` (below: `DOCS`).

| Topic | Fact | Source |
|---|---|---|
| Product | v3 "Flutterwave Standard" hosted page. No v4 hosted checkout found | `DOCS/docs/collections-inflow/flutterwave-standard` |
| Host, auth | `https://api.flutterwave.com`, `Authorization: Bearer <secret key>`. No sandbox host. Test keys hold `_TEST` | `DOCS/docs/authentication` |
| Create | `POST /v3/payments` with `tx_ref` (unique), `amount`, `currency`, `redirect_url`, `customer.email`; answer `data.link` | `DOCS/api/charge/standard` |
| Return | GET to `redirect_url` with `status`, `tx_ref`, `transaction_id`. Cancel has no `transaction_id`. The shopper can retry on the page | standard guide |
| Verify | `GET /v3/transactions/{id}/verify`, `GET /v3/transactions/verify_by_reference?tx_ref=`; `data.status` `successful`/`failed`, `amount`, `currency`, `app_fee` | `DOCS/api/v3/openapi.json` |
| Errors | `{"status":"error","message":"...","data":null}` | openapi |
| Webhook | Set in the dashboard only. Header `verif-hash` equals the merchant's secret hash. `charge.completed` for success and failure. Non-200 is retried 3 times, 30 minutes apart, when retries are enabled | `DOCS/docs/webhooks` |
| Refund | `POST /v3/transactions/{id}/refund`, body `amount`. Answer `data.id`, `data.status` (`completed`, `pending-momo`). Takes 3 to 15 working days. No idempotency field | `DOCS/api/transactions/transaction-refund` |
| Refund webhook | A sample with `id`, `AmountRefunded`, `status`, `FlwRef`, `TransactionId`, and no `event`. Event name and trigger: docs silent | webhooks guide |
| Currencies, decimals, field limits | docs silent. Examples use major units | |

## Goals / Non-Goals

**Goals:** a gateway that follows `.claude/skills/payment-gateway/lifecycle.md`, with return plus webhook confirmation only.

**Non-Goals:** see proposal.md. No check jobs.

## Decisions

| Item | Decision |
|---|---|
| Pattern | A (hosted page + server verify) |
| Reference gateway to copy | Revolut (webhook only, no jobs), SSLCommerz for the client |
| Confirmation | verify API, from the return and from the webhook |
| Attempt id | `tx_ref` = `<order id>-<12 hex>` |
| Amount format | decimal at the currency scale |
| `supported_currencies()` | `[]` |
| Refund | async + refund webhook |
| Webhook events and retry rule | `charge.completed`, refund payload; 3 retries, 30 min |
| Check job | no (user decision) |
| Core changes needed | none |

1. **Files.** `Flutterwave`, `FlutterwaveClient`, `FlutterwaveTransactionBuilder`, `FlutterwaveConstant`, `FlutterwaveRejectedException`, `FlutterwaveUnknownResultException`. `Order: 190`, `Requires Kirki eCommerce: 1.0.1`, no Composer `require`.
2. **Settings.** `secret_key` and `webhook_secret` (label "Secret Hash"), both `password`, both sanitized with `TRIM`. No Sandbox Mode switch: there is one host and the key selects the mode. No public key: the hosted page does not need it.
3. **Client.** Framework `Http`, 30 s timeout, `User-Agent: Kirki Flutterwave/<version>`. Success = 2xx and `status: success`. Rejected = 4xx (not 408, 429) with a message. Everything else = unknown.
4. **`pay()`.** Send `tx_ref`, `amount`, `currency`, `redirect_url` = `webhook_url()` with `flutterwave_return=1`, `customer` (email, name, `phonenumber`, billing then shipping then customer), `meta.order_uuid`. Require an `https://` `data.link`. Store `tx_ref`, amount, currency. Do not send `configuration`: the docs disagree on its name and the defaults are enough.
5. **Order lookup.** The order id is the prefix of `tx_ref`. The order must use this provider, and the stored `tx_ref` must match with `hash_equals`.
6. **Return.** Ignore the `status` argument. With a numeric `transaction_id`, verify by id; without it, verify by `tx_ref`. The answer's `tx_ref` must equal the stored one. `successful` settles. `failed` fails the order (only the return does this). `pending` or an unknown status changes nothing. Unknown result goes to the success page; rejected (no transaction) goes to the failed page.
7. **Webhook.** Reject (`false`, HTTP 400) when no secret hash is saved or `verif-hash` does not match. A charge: find the order from `data.tx_ref`, verify by `data.id`, settle only on `successful`. Never fail an order from a webhook, because the shopper can retry on the page. Other events answer `true`.
8. **Settlement.** Locked path of `lifecycle.md` section 5. Compare `data.amount` (not `charged_amount`, which can include a fee the customer pays) and `data.currency`. Transaction id = Flutterwave numeric `id`. Fee = `app_fee` in minor units.
9. **Refund.** Require a numeric transaction id. Call the refund endpoint with the decimal amount. Rejected or `status: failed` throws. Unknown throws "check the Flutterwave dashboard before you try again" (no idempotency field, so a repeat can refund twice). Otherwise store `data.id` on the row and keep it pending.
10. **Refund webhook.** Same secret hash check. Accept the payload with or without a `data` wrapper, recognised by `TransactionId` / `AmountRefunded`. Find the order by transaction id, lock it, find the pending row whose `refund_id` equals `id`. `completed*` completes, `failed` cancels, anything else stays pending. The signature is the proof here, because no single-refund read endpoint is documented. The lock makes an early webhook wait for the admin's refund transaction.
11. **No check job.** User decision. The webhook and the return cover payments. The merchant resends a lost webhook from the Flutterwave dashboard.
12. **Logo.** `assets/logo.svg` from the user.

## Corrections during implementation

- Decision 10: the refund webhook takes the order lock only to wait for a running admin refund, then
  releases it before it updates the refund. `Order::update_refund()` starts its own transaction, and
  the framework has no nested transactions (`START TRANSACTION` commits the outer one).

## Risks / Trade-offs

- [The refund webhook is poorly documented and may not arrive] → the refund stays pending in the store. Sandbox check first; if no webhook arrives, record a correction and ask the user how a refund completes.
- [No scheduler] → a payment whose return and all webhooks are lost stays unpaid. Documented, with the manual fix.
- [`verif-hash` is a shared secret, not a body signature] → payments are always re-read from the API. Refunds rely on the hash.
- [A repeat of an unclear refund can refund twice] → the error text tells the admin to check the dashboard.

## Open Questions

Sandbox checks, none changes the task list: does test mode send webhooks; the real refund webhook shape; the answer of `verify_by_reference` with no transaction; the return arguments on a plain-permalink URL; the status value on a real cancel.
