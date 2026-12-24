# Design

## Context

See proposal.md for the motivation. Facts from the code that shape the approach:

- `CreateRefundAction`, `UpdateRefundAction` and `DeleteRefundAction` exist, with their routes, DTOs and requests. All are on `origin/main`, but no screen uses them.
- Gateway add-ons call `OrderManager::get_refund()` and `OrderManager::update_refund(UpdateRefundPayloadDTO)` with status `pending`, `completed` or `cancelled`. They write the gateway reference with `$refund->update(['refund_id' => ...])`.
- `CreateRefundAction` calls `$provider->refund()` inside the transaction that holds the order lock. Released add-ons (for example PayTabs) wait on that lock in their webhook, so that they see the refund with its reference.
- Database transactions do not nest: a second `START TRANSACTION` commits the first one.
- The base `PaymentProvider::refund()` returns `true` and does nothing. 13 of the 26 add-ons do not override it. Billplz overrides it only to throw.
- Stock of an order stays in `committed_quantity` until the order is **delivered and paid** (not until it ships). Cancelling releases it. Orders imported from WooCommerce never reserved stock.
- `release_committed()` and `confirm_committed()` take from a quantity that all orders share. If one order releases too much, it takes the reservation of another order.
- `OrderStatus::REFUNDED` is not in `order-state-matrix.json`, so `OrderStatus::get_state()` throws a plain exception for it.
- `Money::to_minor($amount)` without a currency uses the base currency. `RefundCreateRequest` does this today, which is wrong for an order in another currency.
- `v1.1.0` is released. The next version is 1.1.1, so new code uses `@since 1.1.1`.

## Goals / Non-Goals

**Goals:**
- One place for refund arithmetic, one place that settles a refund.
- Released gateway add-ons keep working without an update.

**Non-Goals:**
- The admin refund screen, the refund email, and a refund badge in the order list.
- Refund events or hooks for third parties. Add them with the first consumer (the email change).
- Tax split per refund entry. Entry amounts include tax.
- A refund state machine in `order-state-matrix.json`.

## Decisions

### 1. One new table, no change to `refunds`

`kirki_ecommerce_refund_items`:

| Column | Type | Notes |
| --- | --- | --- |
| `id` | id | |
| `refund_id` | unsigned bigint | FK to `refunds`, cascade on delete |
| `type` | string(50) | `order_item`, `shipping`, `custom` |
| `order_item_id` | unsigned bigint, null | FK to `order_items`, null on delete. Set for `order_item` only |
| `quantity` | integer, default 0 | Refunded units. 0 for shipping and custom |
| `invoiced_amount` | bigint | Order currency, minor units, tax included, after the cap |
| `should_restock` | boolean, default 0 | The merchant's choice |
| `restocked_quantity` | integer, default 0 | Units that belong to this refund and really went back to stock. Written on completion |
| timestamps | | |

The kind of a refund is the type of its entries. A refund without entries (WooCommerce import) is a custom amount refund, so there is no backfill.

`restocked_quantity` lets the stock code find what an order still reserves with one sum, without a look at the refund status.

*Alternative:* a JSON column on `refunds`. Rejected: quantities per item could not be summed in a query.

### 2. `RefundService` does all arithmetic

New `app/Services/RefundService.php`. The GET endpoint, the POST action, the completion and the order resource use it.

```
completed  = sum(refunds where completed)
pending    = sum(refunds where pending)
refundable = invoiced_total - completed - pending
full when  completed - completed shipping entries >= invoiced_total - invoiced_shipping_total
           (completed >= invoiced_total when the items cost nothing)

item amount for q units, r units already refunded, Q ordered:
  round(item_total * (r + q) / Q) - round(item_total * r / Q)
```

`item_total` is `order_items.invoiced_total` (after discounts, tax included). The difference of two rounded totals makes the last unit take the rest: 116.71 gives 58.36, then 58.35.

`invoiced_payment_provider_fee` is not used. The old code subtracted it, but the column is not part of `invoiced_total`.

**Cap:** go through the entries in request order, shipping last, and give each `min(amount, what is left)`. The sum is always exact. Quantities stay as selected.

The full rule follows the product decision: an order is fully refunded when all its items are refunded, and shipping is optional. A refunded shipping amount does not count, so on an order of 100 with 10 shipping, 80 for items plus 10 for shipping is a partial refund. A custom amount counts as item money. The rule compares money and not quantities, because a custom amount has no quantities, and because refunding all quantities always reaches the item total or takes everything that is left.

### 3. Three actions, and only one settles

```
POST   /refunds ----------------> CreateRefundAction --> provider->refund()
                                        |
                                        v
                                    [pending]
                                     |     |
PATCH  /action complete --+          |     |
PUT    status completed --+--> UpdateRefundAction (lock order, read again)
webhook / check job ------+          |     |
                                     |     +--> cancelled: delete + activity
                                     +--------> completed: restock, close, activity
PATCH  /action cancel ----+               ^
DELETE /refunds/{id} -----+--> DeleteRefundAction
PUT    status cancelled --+      |
                                 +--> provider->cancel_refund() if it was sent
```

- `UpdateRefundAction` is the trusted settlement. It locks the order, reads the refund again, and does nothing if it is already completed. This gives idempotency for repeated webhooks and for a merchant who races a webhook.
- `DeleteRefundAction` is the merchant's cancel. It asks the gateway first, without a transaction, then passes `cancelled` to `UpdateRefundAction`. If the refund is completed when that returns, it fails with a validation error.
- The class names stay, because they are released. No new action classes.
- The actor of completion and cancel activities is the current user, so a webhook has none. Today the code uses the creator of the refund.
- The line that resets `created_at` on completion is removed. Analytics uses `updated_at`.

`CreateRefundAction` keeps the gateway call inside the transaction, because released add-ons depend on it. *Alternative:* commit first and call the gateway after. It would hold the lock for less time, but a fast webhook could then see a refund without its reference and ignore it.

### 4. Gateway capabilities on `PaymentProvider`

```php
public function supports_refund()                            // true when the class overrides refund()
public function cancel_refund(Order $order, Refund $refund)  // base: throws "cannot cancel a refund"
```

- `supports_refund()` checks with reflection which class declares `refund()`. The 13 add-ons without a refund method then report "no support" without a release of each one.
- Billplz overrides `supports_refund()` with `false`. With an old Billplz version, a refund request still fails with its own message.
- `cancel_refund()` returns when the gateway cancelled the refund, and throws a `ValidationException` with the reason in all other cases.
- Core PayPal does not override it: PayPal has no API to cancel a capture refund.
- Stripe overrides it. Stripe can cancel a refund only in the `requires_action` state and refuses in all others, so this helps with few payment methods. Stripe must store the refund reference in `refund()`; today only the webhook stores it.
- Stripe's webhook reads only the first refund of a charge and ignores `failed` and `canceled`. With many refunds per order this misses confirmations, so it must go through all refunds of the charge.
- `charge.refunded` is sent only when a refund is made. Stripe reports a later result with `refund.updated` and `refund.failed`, so the add-on listens to these events too. An existing webhook gets them when the merchant clears the webhook secret and saves the settings.
- Stripe's `refund()` accepts `requires_action` as a sent refund. Before, it threw an error, and the refund continued at Stripe without a local record.

**"Was it sent?"** is derived, not stored: the order has a transaction ID, its provider is registered, and the provider supports refunds. If the provider is not registered but the refund has a `refund_id`, the cancel is refused with "activate the gateway". *Alternative:* a column on `refunds`. Rejected to keep the released table unchanged; see Risks.

### 5. Order status

- A request or a partial refund does not touch the three status columns. `payment_status` stays `paid`, because `apply_order_action()` writes the status pair from the matrix, and because dashboard and analytics count paid orders and subtract completed refunds.
- `is_refund_initiated` stays as a column and a response field. It means "the order has a refund": set on the first refund, cleared when the last one is cancelled. `PerformOrderAction::guard()` no longer uses it. This also unblocks imported orders.
- `guard()` answers with the existing "not available for the order's current status" validation error when the status is not in the matrix.
- Full refund: `OrderService::mark_refund_as_completed()` sets `order_status` and `payment_status` to `refunded` and leaves the fulfillment status alone. A refund moves money: it does not cancel an order, and it does not prove that the goods came back. `refunded` is not in the state matrix, so the order takes no more actions.
- `ReviewEligibilityService::find_open_order()` skips refunded orders, because an unshipped refunded order keeps an open fulfillment status but is not on its way.
- The "Refund requested" list filter uses `where_has('refunds', pending)` or the old status.

### 6. Stock

`Order::has_reserved_stock()` is new: false for imported, cancelled, returned, refunded, and delivered-and-paid orders. `DeleteOrderAction` has the same rule inline and will use the method.

On completion, for each entry with `should_restock` and a variant that still exists and tracks inventory:

| Order | Stock change | `restocked_quantity` |
| --- | --- | --- |
| Reserves stock | committed to available | quantity |
| Cancelled | none, the cancel gave it back | 0 |
| Refunded before it was shipped | none, the full refund gave it back | 0 |
| Delivered, returned, imported, or refunded after it was shipped | available + quantity | quantity |

Units that an order still holds = `quantity - sum(restocked_quantity)`. `release_all_reserved_stock()`, `confirm_all_reserved_stock()` and `DeleteOrderAction` use this instead of `quantity`.

When a full refund closes the order, after the restock of the last refund:
- shipped: confirm all held units;
- not shipped: confirm the units refunded without restock, release the rest.

This is a stock change only. The order is not cancelled, and its coupon usage stays used.

A custom amount refund never restocks. When it closes an unshipped order, the reservation ends in the same way as when the order is cancelled.

### 7. API

`GET /orders/{order_id}/refundable`

```json
{
  "order_id": 12, "currency_code": "EUR",
  "is_refundable": true, "is_gateway_refund": true, "can_restock": true,
  "invoiced_total_money_object": {}, "invoiced_refunded_money_object": {},
  "invoiced_pending_money_object": {}, "invoiced_refundable_money_object": {},
  "items": [{
    "order_item_id": 5, "product_name": "", "variant_name": "", "product_image": null,
    "quantity": 2, "refunded_quantity": 1, "refundable_quantity": 1,
    "invoiced_total_money_object": {}, "invoiced_refundable_money_object": {}
  }],
  "shipping": { "is_refundable": true, "invoiced_total_money_object": {} }
}
```

`refunded_quantity` counts pending and completed refunds.

`POST /orders/{order_id}/refunds` with exactly one of:

```json
{ "invoiced_amount": 10, "reason": "" }
{ "items": [{ "order_item_id": 5, "quantity": 1 }], "include_shipping": true, "should_restock": true, "reason": "" }
```

`items` can be empty when `include_shipping` is true. A selection with a total of 0 is refused. The custom amount keeps the released field name, so the current body still works. `should_restock` with a custom amount is refused.

`PATCH /orders/{order_id}/refunds/{id}/action` with `{ "action": "complete" | "cancel" }`. This follows `PATCH /orders/{id}/action`.

All write endpoints return the order resource, as today. `OrderResource.refunds[]` gets `items`, and the resource gets `refund_summary` (`refund_status`, completed, pending, refundable, net payment). Net payment is the order total minus completed refunds when the order was paid. The customer resource does not change.

### 8. Amount currency

`RefundCreateRequest` converts with the order's currency. This corrects a released behaviour that was wrong for orders outside the base currency.

## Risks / Trade-offs

- [A merchant removes the gateway add-on while a refund is pending, and the gateway never stored a reference] → the refund counts as manual and can be cancelled while the gateway pays it. Documented. If it happens in practice, store the fact on the refund.
- [The gateway call times out after it accepted the refund] → the local refund is rolled back, as today. The add-ons already check for this or tell the merchant to look in the gateway's dashboard.
- [The order lock is held during the gateway call] → only actions on the same order wait. Unchanged from today.
- [Most gateways refuse to cancel a sent refund] → the refund stays pending with a clear message, and the merchant can still complete it.
- [Gateways that finish at once and send no webhook, for example bKash, leave the refund pending] → the merchant completes it with the action endpoint.
- [A merchant completes a refund that the gateway later reports as failed] → the update is ignored, because completed is final. The gateway docs already tell the merchant to check the dashboard.
- [A cancel between two refunds of one item can move a rounding cent] → the refundable amount limits the total, so it can never exceed what was paid.

## Migration Plan

1. The new migration runs on update, listed under `// Since v1.1.1` in `config/migrations.php`. It creates a table only.
2. Rollback: an older version ignores the table. Refunds created by the new version stay valid rows in `refunds`.
3. Release the Stripe and Billplz add-ons after core. They do not raise their minimum core version, because the new methods are only called by the new core.
