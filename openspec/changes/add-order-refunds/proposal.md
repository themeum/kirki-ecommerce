# Proposal

## Why

Merchants cannot refund an order in Kirki eCommerce. The first refund code (table, routes, actions) was released but never used by a screen, and it is not finished: it blocks every order action after a refund, cannot refund items or shipping, does not touch stock, and lets a merchant delete a refund that a gateway is already paying out.

## What Changes

- A refund request is one of two kinds: a **custom amount**, or **selected order items (with quantities) and/or shipping**. An order can have many refunds.
- A refund is possible while the order is paid (or already refunded) and money is left to refund. The fulfillment status no longer matters.
- Shipping can be refunded. An order counts as fully refunded when all its items are refunded; shipping is optional and a refunded shipping amount does not count.
- A full refund sets the order status and payment status to `refunded`. A refund never cancels an order and never changes its fulfillment status.
- When the selected items cost more than what is left, the refund is capped to what is left. A custom amount above what is left is still refused.
- A custom amount is entered in the order's base currency, because the admin works in it. The backend converts it to the invoiced currency with the exchange rate stored on the order. Refunds and refund items store both amounts, and the gateway receives the invoiced amount.
- A refund can have a preset reason type. The type "other" needs a written reason.
- Restock is a choice for item refunds only. Stock changes when the refund is **completed**.
- A partial refund keeps the payment status `paid`, and all order actions stay available.
- New read endpoint with the refundable data of an order, and new action endpoint to **complete** or **cancel** a refund.
- A refund has the status `pending`, `completed`, `cancelled` or `failed`. Cancelled and failed refunds keep their record and do not count against the refundable amount.
- The gateway call runs in a queue job, so the merchant does not wait for it. When the call fails, the refund becomes `failed` and the timeline shows the reason.
- The merchant can cancel any pending refund. A gateway that can cancel refunds is asked first. When it refuses, or cannot cancel, the refund is still cancelled and the timeline says so.
- A later gateway result updates a cancelled or failed refund. A completed refund is final. The merchant can complete only a pending refund.
- A refund made in the gateway dashboard is recorded as a completed custom amount refund when the gateway reports it by webhook.
- Core PayPal sends an idempotency key, stores the PayPal refund ID, and handles failed and dashboard refunds. bKash refunds complete at once.
- When a gateway has no refund support, or the payment was manual, the refund is recorded as pending and the merchant completes or cancels it.
- The timeline records when a refund is requested, updated, completed, cancelled and failed.
- The admin order response gets refund items and a refund summary.
- A new table stores the items of a refund.
- **BREAKING (never used by a screen):** the custom amount field `invoiced_amount` of the create request becomes `base_amount`, and the idle `PUT` and `DELETE` refund routes are removed. The action endpoint replaces them.

Not in this change: the admin refund screen, the refund email, tax reporting per refund.

## Capabilities

### New Capabilities
- `order-refunds`: What can be refunded on an order, how amounts are calculated, the refund life cycle (request, complete, cancel), its effect on stock and order status, and the refund data in the API.

### Modified Capabilities
- `refund-amount-atomicity`: The refundable total now includes shipping, and a competing item refund is capped instead of refused.
- `order-activity-log`: New `refund-updated` and `refund-failed` activities; refund completion and cancellation are recorded.
- `billplz-payment-gateway`: A refund of a Billplz order is recorded as pending instead of refused, and the merchant completes it.
- `analytics-metrics`: Returns use the stored base amount of a refund. Failed refunds do not count.
- `merchant-home-dashboard`: Net sales use the stored base amount of a refund. Failed refunds do not count.
- `order-list-filters`: "Refund requested" lists orders that have a pending refund, because a refund no longer changes the order status when it is requested.

## Impact

- **Database:** one new table, `kirki_ecommerce_refund_items`, and two new columns on the released `kirki_ecommerce_refunds` table, `base_amount` and `reason_type`, in a new migration that also fills `base_amount` for existing refunds. No released migration changes. `failed` needs no schema change: the released `status` column already lists it.
- **REST API:** new `GET /orders/{order_id}/refundable` and `PATCH /orders/{order_id}/refunds/{id}/action`. `POST /orders/{order_id}/refunds` has a new body. The `PUT` and `DELETE` routes on `/orders/{order_id}/refunds/{id}` are removed.
- **PHP:** refund actions (`DeleteRefundAction` becomes `CancelRefundAction`), new `SendRefundToGatewayJob`, new `OrderManager::record_gateway_refund()`, `RefundService`, `DashboardService`, `AnalyticsQueryService`, the WooCommerce order import, `InventoryService`, `OrderService`, `PerformOrderAction`, `DeleteOrderAction`, `OrderActivityManager`, order resources, `PaymentProvider` (two new methods).
- **Gateway add-ons:** `refund()`, `get_refund()` and `update_refund()` keep their signatures, so released add-ons keep working. Stripe gets refund cancel support, Billplz declares that it has no refund support. Every add-on with refund support is updated for the `failed` status, late results and safe idempotency keys. Those with a refund webhook also record dashboard refunds.
- **Existing data:** orders imported from WooCommerce can have completed refunds without items. They count as custom amount refunds, and the migration fills their base amount. Their order actions, blocked today, become available.
- **Admin app:** response schemas only.
- **Docs:** new `docs/refunds.md`; updates to the order data, concurrency and gateway docs.
