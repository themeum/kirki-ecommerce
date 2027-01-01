# Order Refunds

Pay back all or a part of a paid order. A refund is a custom amount, or a selection
of order items and/or the shipping. It is **pending** first, and it changes the order
and its stock only when it is **completed**.

This version has the REST API and the refund engine. The admin refund screen and a
refund email are not built yet.

- [1. Quick start](#1-quick-start)
- [2. What can be refunded](#2-what-can-be-refunded)
- [3. Amounts](#3-amounts)
- [4. Life cycle](#4-life-cycle)
- [5. Stock](#5-stock)
- [6. API](#6-api)
- [7. Gateways](#7-gateways)
- [8. Troubleshooting](#8-troubleshooting)
- [9. Where this differs from WooCommerce](#9-where-this-differs-from-woocommerce)

---

## 1. Quick start

The examples use a paid order of 110.00: two units of one item for 100.00, and 10.00 of
shipping. All routes need an admin user.

1. Read what can be refunded:

   ```
   GET /orders/12/refundable
   ```

2. Refund one unit and the shipping, and put the unit back to stock:

   ```
   POST /orders/12/refunds
   { "items": [{ "order_item_id": 5, "quantity": 1 }], "include_shipping": true, "should_restock": true, "reason_type": "damaged_or_faulty" }
   ```

   The order now has a pending refund of 60.00. If the payment gateway supports refunds,
   a background job sends the refund to it.

3. Complete the refund, when you sent the money yourself:

   ```
   PATCH /orders/12/refunds/3/action
   { "action": "complete" }
   ```

   A gateway with a refund webhook or a refund check completes the refund itself. The order
   is now `partially_refunded`.

---

## 2. What can be refunded

An order can be refunded when its `payment_status` is `paid`, `partially_refunded` or `refunded`,
and money is left. The fulfillment status does not matter: an unfulfilled, shipped, delivered or
cancelled order can be refunded.

One request makes one kind of refund:

| Kind | Fields | Restock |
|---|---|---|
| Custom amount | `base_amount` | No |
| Items and/or shipping | `items`, `include_shipping`, `should_restock` | Optional, for all selected items |

A request with both kinds is refused. An order can have many refunds.

**Reason.** Both kinds accept an optional `reason_type` and `reason`:

| `reason_type` | Label |
|---|---|
| `does_not_fit` | Doesn't fit |
| `damaged_or_faulty` | Damaged or faulty |
| `not_as_described` | Not as described |
| `wrong_item_sent` | Wrong item sent |
| `changed_mind` | Changed mind |
| `arrived_late` | Arrived late |
| `lost_in_transit` | Lost in transit |
| `other` | Other. `reason` is then required |

---

## 3. Amounts

Each refund and each of its entries has two amounts:

- `base_amount`: in the **base currency** of the order. The admin works with this amount, and
  the reports and the order timeline use it.
- `invoiced_amount`: in the **invoiced currency**, which the customer paid. The payment gateway
  uses it.

- **Refundable amount** = order total − pending refunds − completed refunds.
- **Item:** what the customer paid for the units, after discounts and with tax. The amounts
  of all units always add up to the paid total of the line. For 116.71 over two units, one
  unit is 58.36 and the other is 58.35. Both amounts come from the totals stored on the line.
- **Shipping:** the whole shipping charge with its tax, one time for each order.
- **Custom amount:** any amount up to the refundable amount. A larger amount is refused. You
  enter it in the base currency, and the store converts it with the exchange rate stored on
  the order. Example: with the rate 0.9, a refund of 10.00 USD is 9.00 EUR. A later change of
  the store's rates has no effect.

A refund that takes all of the base amount that is left also takes all of the invoiced amount
that is left. Refunds in several parts therefore end at exactly both order totals.

An item refund is **capped** to the refundable amount. Example: 60.00 of a 100.00 order was
refunded as a custom amount. A refund of all items is then recorded for 40.00. The refund
keeps the selected quantities.

**Full or partial.** An order is fully refunded when completed refunds pay back all its
items. Shipping is optional: refunded shipping does not count, and it can be refunded after
the full refund. A custom amount counts as item money.

---

## 4. Life cycle

```
request ──> pending ──> completed ──> failed or cancelled (late gateway result)
               ├──────> failed ─────> completed (late gateway result)
               └──────> cancelled ──> completed or failed (late gateway result)
```

| Step | Who | What changes |
|---|---|---|
| Request | Merchant | The refund is recorded, and a job sends it to the gateway if the gateway supports refunds. The order does not change. |
| Update | Gateway | The gateway reference changes. |
| Complete | Merchant or gateway | Stock changes (section 5). The order becomes partially refunded, or refunded after a full refund. |
| Fail | Gateway | The refund stays in the list as failed, and the timeline shows the reason. The amount and the units are refundable again. |
| Cancel | Merchant or gateway | The refund stays in the list as cancelled. The amount and the units are refundable again. |

Each step adds an entry to the order timeline, with the user who did it. A gateway has no
user. Customers do not see refund entries.

- **A merchant cannot change a completed refund.** Only the gateway can. A gateway can also repeat
  its message, and nothing happens again.
- **You can cancel each pending refund.** When a gateway has the refund, the store asks it to
  cancel too. Most gateways cannot do that. The refund is then cancelled in the store only, and
  the timeline says that the gateway can still pay it. Check the gateway dashboard before you
  make a new refund.
- **A late result wins.** If a gateway pays a refund that is cancelled or failed in the store, the
  refund becomes completed, with its stock change. A merchant cannot change a cancelled or failed
  refund.
- **A gateway can take back a completed refund.** If the gateway reports that a completed refund
  failed or was cancelled, the store follows it. The amount and the units are refundable again. The
  order goes back to `partially_refunded` when another refund is completed, and to `paid` when none
  is. Section 5 tells what happens to the stock.
- **The gateway call runs in the background.** It runs one time only, because a second call could
  pay twice. If you cancel the refund before the job runs, the gateway never gets it.
- **Order status.** A completed refund sets `payment_status` and `order_status`. The fulfillment
  status stays as it was, and it is a part of the order status:

  | Completed refunds | `payment_status` | `order_status` | Order actions |
  |---|---|---|---|
  | None | `paid` | For example `paid_shipped` | All |
  | A part of the items, or only shipping | `partially_refunded` | `partially_refunded_shipped` | The same as for a paid order |
  | All items | `refunded` | `refunded_shipped` | Archive only |

  The last part is `unfulfilled`, `processing`, `on_hold`, `shipped`, `delivered` or `cancelled`.
  A refund does **not** cancel the order and does not give back its coupon use.
- **A partially refunded order counts as paid** in the reports and in "Orders to ship".
- **The amount spent of a customer leaves out completed refunds.** An order of 100.00 with a
  completed refund of 20.00 counts as 80.00. Pending, failed and cancelled refunds do not count.
  An imported refunded order without a refund record counts as 0.00.
- **Late payment messages do not change a refunded order.** When money was refunded, a gateway
  message that the payment is paid, unpaid or failed is ignored. This also applies to a lost
  dispute in Stripe: the order stays partially refunded.
- **Orders with the status `refunded`.** Before 1.1.1 a full refund and a WooCommerce import set this
  order status. Such an order still shows as refunded and takes no order actions.

**In the order list API,** `refund_state` tells about a pending or failed refund (section 6), and these
filters find the orders. The order list screen does not offer `refund-failed` and
`partially-refunded` yet.

| Filter | Value of `status` | Orders |
|---|---|---|
| Refund requested | `refund-requested` | A refund is pending |
| Refund failed | `refund-failed` | The newest refund failed, and none is pending |
| Partially refunded | `partially-refunded` | The payment status is `partially_refunded` |
| Refunded | `refunded` | The payment status is `refunded` |

---

## 5. Stock

Stock changes when the refund is **completed**, never at the request. `should_restock`
puts the refunded units back:

| Order | What happens to the restocked units |
|---|---|
| Not delivered, or delivered and not paid | They move from committed to available. |
| Delivered, returned, or imported from WooCommerce | They are added to available. |
| Cancelled | Nothing. The cancel gave them back. |
| Fully refunded before it was shipped | Nothing. The full refund gave them back. |

Variants that are deleted or do not track inventory are skipped. `restocked_quantity` tells
how many units really went back.

A full refund also ends the stock reservation of the order:

- **Shipped:** the units left the store, so they are only taken out of committed.
- **Not shipped:** the units go back to available, except the units that you refunded without
  restock.

If the gateway takes back a completed refund (section 4), the restocked units leave the available
stock again. An order that was refunded and is not delivered also gets its reservation back. The
available quantity can go below zero, because the units can be sold in the meantime. A cancelled
order changes no stock.

---

## 6. API

| Route | Use |
|---|---|
| `GET /orders/{order_id}/refundable` | What can be refunded now |
| `POST /orders/{order_id}/refunds` | Request a refund |
| `PATCH /orders/{order_id}/refunds/{id}/action` | `complete` or `cancel` a pending refund. Any other refund gives an error, but to complete a completed refund again changes nothing |

### Refundable data

```json
{
  "order_id": 12,
  "currency_code": "USD",
  "base_currency_code": "USD",
  "is_refundable": true,
  "is_gateway_refund": true,
  "can_restock": true,
  "invoiced_total_money_object": { "raw": 110, "display": "$110.00", "currency": { "code": "USD", "symbol": "$" } },
  "base_total_money_object": { "raw": 110, "...": "" },
  "invoiced_refunded_money_object": { "raw": 0, "...": "" },
  "invoiced_pending_money_object": { "raw": 0, "...": "" },
  "invoiced_refundable_money_object": { "raw": 110, "...": "" },
  "items": [
    {
      "order_item_id": 5,
      "product_name": "Test Product",
      "variant_name": "",
      "product_image": null,
      "quantity": 2,
      "refunded_quantity": 0,
      "refundable_quantity": 2,
      "invoiced_total_money_object": { "raw": 100, "...": "" },
      "invoiced_refundable_money_object": { "raw": 100, "...": "" }
    }
  ],
  "shipping": { "is_refundable": true, "invoiced_total_money_object": { "raw": 10, "...": "" } }
}
```

- Each `invoiced_*_money_object` has a `base_*_money_object` next to it. The example shows only
  the first one. The order response does the same.
- `is_gateway_refund`: `false` means that you must send the money yourself.
- `can_restock`: `false` means that `should_restock` has no effect.
- `refunded_quantity` counts pending and completed refunds, not cancelled or failed ones.
- The amount of an item is for all its refundable units. The request can record less, because
  of the cap in section 3.

### Order response

The write routes return the order. Each entry of `refunds` has `items`, and the order has a
`refund_summary`:

| Field | Meaning |
|---|---|
| `refunds[].status` | `pending`, `completed`, `cancelled` or `failed` |
| `refunds[].reason_type` | One of the values in section 2, or `null` |
| `refunds[].items[]` | `type` (`order_item`, `shipping`, `custom`), `order_item_id`, `quantity`, `invoiced_amount_money_object`, `should_restock`, `restocked_quantity`. Empty for an imported refund |
| `refund_state` | `pending` when a refund is pending, `failed` when the newest refund failed and none is pending, or `null`. The order list has it too |
| `refund_summary.refund_status` | `none`, `partial` or `full`. Counts completed refunds only |
| `refund_summary.invoiced_refunded_money_object` | Completed refunds |
| `refund_summary.invoiced_pending_money_object` | Pending refunds |
| `refund_summary.invoiced_refundable_money_object` | Order total − pending − completed refunds |
| `refund_summary.invoiced_net_payment_money_object` | Order total − completed refunds. Zero when the order is not paid |

---

## 7. Gateways

| Gateway | A refund request | Who completes it |
|---|---|---|
| Offline payment, manual order | Recorded only | The merchant |
| Gateway without refund support, for example Billplz, Mollie, Klarna, Razorpay or Square | Recorded only. Send the money in the dashboard of the gateway | The merchant |
| PayPal, Stripe, Xendit, PayTabs, Revolut, Flutterwave and others with refund support | Sent to the gateway | The gateway, with a webhook or a scheduled check |
| bKash | Sent to the gateway | The store at once, because bKash finishes a refund immediately |

If the gateway refuses the refund, or gives no clear answer, the refund becomes **failed** and the
timeline shows the message. After an unclear answer, check the gateway dashboard before you try again.

**Refunds made in the gateway dashboard.** The store records such a refund as a completed custom
amount refund, with the reason "Refunded in the payment gateway." It does not restock. If the
order has a pending or failed refund with the same amount and no gateway reference, the store
completes that one instead of a new one.

| Gateway | Recorded in the store |
|---|---|
| PayPal, Stripe, Amazon Pay (needs the IPN) | Yes |
| Flutterwave, Revolut, Xendit, PayTabs, Mercado Pago | Yes, when the gateway sends its webhook for the refund. The docs of these gateways do not confirm that for a dashboard refund, so test it in the sandbox |
| Braintree, Afterpay, Clearpay, SSLCommerz, bKash | No. They send no webhook for it. Always start the refund in the store: a refund that you add later is sent to the gateway and pays the customer again |
| Gateways without refund support | No. Add the refund in the store and complete it |

**PayPal.** The webhook needs the event `PAYMENT.REFUND.FAILED` too. Add it to an existing webhook in
the PayPal Developer Dashboard. Without it, a refund that PayPal fails later stays pending.

**Complete by hand.** You can complete a refund that a gateway has, for example when its
webhook was lost. Check the dashboard of the gateway first. If the gateway later reports a
failure, the refund becomes failed, and the store takes back its stock and order changes.

**Stripe.** Stripe can cancel only a refund that waits for the bank details of the customer.
The plugin needs the webhook events `refund.updated` and `refund.failed` to see a later
result. A webhook that the plugin made before version 1.0.2 does not have them: clear the
webhook secret in the Stripe settings and save.

**For developers.** A provider supports refunds when its class overrides
`PaymentProvider::refund()`. Override `supports_refund()` only to return `false`, and
`cancel_refund()` only when the gateway can cancel a sent refund.

- `refund()` runs in a job that holds the order lock. Return `true` when the gateway accepted the
  refund, or `RefundStatus::COMPLETED` when the money is already returned. An exception, `false` or
  a `WP_Error` makes the refund failed.
- Finish a refund later with `Order::update_refund()` and the status `completed`, `failed` or
  `cancelled`.
- For a succeeded refund that the store does not know, call
  `Order::record_gateway_refund($order, $gateway_refund_id, $invoiced_amount)`. You can repeat the
  call: it records a refund one time.

---

## 8. Troubleshooting

| Message or symptom | Cause and fix |
|---|---|
| `Invalid order status for refund.` | The order is not paid. |
| `Refund amount exceeds refundable amount.` | Pending refunds count too. Cancel a pending refund, or use a smaller amount. |
| `You can refund at most 1 of ...` | The other units are in a pending or completed refund. |
| `The shipping of this order cannot be refunded.` | The shipping was free, or it is already in a refund. |
| `There is no money to refund for this request.` | The selected items cost nothing, no money is left, or the amount is zero in the invoiced currency. |
| The timeline says that the gateway can still pay a cancelled refund | The gateway did not cancel it, or its plugin is not active. Check the gateway dashboard. |
| A completed refund became failed | The gateway reported later that the customer did not get the money. The timeline shows it. Make a new refund. |
| The available stock is below zero after a refund failed | The restocked units were sold again before the gateway reported the failure. Correct the stock, or refund the units another way. |
| A refund is failed | The gateway refused it, or gave no clear answer. Read the reason in the timeline. Check the gateway dashboard, then make a new refund. |
| `A cancelled or failed refund cannot be changed.` | Only a pending refund can be completed or cancelled. Make a new refund. |
| A refund stays pending with no gateway reference | The background job did not run yet, or it stopped during the gateway call. Check that WP-Cron works, and check the gateway dashboard before you make a new refund. |
| A refund stays pending | The webhook of the gateway did not arrive, or the gateway sends none. Check the gateway dashboard, then complete the refund. |

---

## 9. Where this differs from WooCommerce

- **A refund has two steps.** WooCommerce records a refund as done at once. Here it is
  pending until the gateway or the merchant completes it.
- **Shipping is not needed for a full refund.** WooCommerce sets an order to refunded when
  nothing is left to refund. Here it happens when all items are refunded.
- **A partial refund has its own status.** WooCommerce keeps the order status. Here the payment
  status becomes partially refunded.
- **Restock happens later.** WooCommerce restocks when you make the refund. Here it happens on
  completion, and one choice covers all selected items.
- **No free amounts for one line.** You select units, and the store calculates the amount. For
  another amount, use a custom refund. It is not linked to items and does not restock.
- **No tax split.** An item refund is the price with tax in one amount. Refunds do not reduce
  the tax reports.
- **The admin enters the base currency.** WooCommerce uses the order currency. Here a custom
  amount is in the base currency, and the store converts it for the customer.
- **A reason has a type.** WooCommerce has only free text. The preset types are fixed, and there
  is no setting to change them.
- **The reason cannot be changed** after the request.
- **Shipping is refunded as a whole.** For a part of the shipping, use a custom amount.
- **No refund can be deleted.** You can cancel a pending refund, and it stays in the list.
  WooCommerce lets you delete a refund.
- **The gateway is called in the background.** WooCommerce calls it while you wait, and records no
  refund when it fails. Here the refund is recorded first, and a refusal makes it failed.
- **Not every dashboard refund is recorded.** It depends on the webhook of the gateway
  (section 7).
- **No choice between a gateway refund and a manual refund.** If the gateway supports refunds,
  the refund is always sent to it.
- **No refund email and no admin screen yet.** Customers get no message and do not see the
  refund entries.
