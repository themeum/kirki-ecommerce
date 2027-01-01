# Proposal

## Why

After a partial refund, an order still shows "Paid", and after a full refund its order status loses the fulfillment state ("Refunded" for an order that is shipped and for one that is not). Merchants cannot see in the order list which orders have a pending or failed refund.

This change builds on `add-order-refunds`, which is implemented but not archived. Archive that change first.

## What Changes

- New payment status `partially_refunded`. `refunded` exists already. No other payment status is added: pending, failed and cancelled stay statuses of the refund.
- 12 new order statuses, one for each fulfillment status (unfulfilled, processing, on hold, shipped, delivered, cancelled): `partially_refunded_*` and `refunded_*`.
- A completed refund sets the payment status and the matching order status. When the gateway takes a completed refund back, both are calculated again.
- The rule for a full refund does not change: an order is `refunded` when all its items are refunded. Shipping is optional.
- A partially refunded order has the same order actions as a paid order. A refunded order can only be archived.
- A partially refunded order counts as paid in reports, stock, refunds, "Orders to ship" and the storefront.
- The amount spent of a customer leaves out completed refunds.
- The admin order list and order details get a calculated `refund_state` (`pending`, `failed` or `null`), read from the refunds that the list already loads. No database column is added.
- The order list API gets the status filters `partially-refunded` and `refund-failed`.
- A late or repeated gateway message cannot move a partially refunded or refunded order back to paid, unpaid or failed.
- The gateway add-ons treat `partially_refunded` as paid.
- **Cleanup:** core no longer writes the order status `refunded`. A refunded order from a new WooCommerce import gets `refunded_cancelled`.
- **Cleanup:** the order statuses `refund_requested`, `refund_in_progress`, `refund_declined`, `returned_pending_refund` and `refunded_partially` are removed from core. No released add-on uses them and there is no old refund data. `refunded` is deprecated, because stores have imported orders with it.
- **Cleanup:** the order list filters `refund-in-progress` and `refund-declined` are removed from the API and from the admin app.
- **Cleanup:** the payment status `refunding` is deprecated. It cannot be removed yet, because 12 released add-ons use the constant.

Not in this change: the admin app (badges, labels, filter options and buttons for the new statuses), the admin refund screen with its actions (Try again, Paid back another way), a "Close order" action, the status `partially_refunded` for a partly refunded order in the WooCommerce import, and a correction of orders that were partially refunded before this version.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `order-refunds`: A partial refund changes the payment status and the order status. A full refund keeps the fulfillment state in the order status. The API gives the refund state.
- `order-list-filters`: The API finds partially refunded orders and orders with a failed refund. Refund in progress and refund declined are removed.
- `merchant-home-dashboard`: Counted orders include partially refunded orders.
- `home-attention`: Orders to ship include partially refunded orders.
- `analytics-metrics`: Sales orders include partially refunded orders.
- `payment-processing-integrity`: Late payment messages do not change an order with refunded money.

## Impact

- **Core PHP:** `PaymentStatus`, `OrderStatus`, `OrderListStatus`, `order-state-matrix.json`, `Order`, `OrderService`, `OrderManager`, `RefundService`, `UpdateRefundAction`, `PerformOrderAction`, `OrderMapper` (WooCommerce import), `CustomerService`, `DashboardService`, `AnalyticsQueryService`, PayPal, the order resources, `Utils`, and the storefront order views.
- **Admin app:** only the list of allowed status values, because one order with an unknown status stops the whole order list, and the removal of two filter options.
- **Gateway add-ons:** each add-on that compares the payment status with `paid`.
- **API:** new values in `status` and `payment_status`, and the new field `refund_state`. No field is removed. Two status filter values are removed.
- **Third parties:** code that compares `payment_status` only with `paid` does not see a partially refunded order as paid. Code that compares the order status with `refunded` does not see new full refunds. See design.md, Risks.
- **Database:** no schema change. `payment_status` and `order_status` are `varchar(50)`.
- **Docs:** `docs/refunds.md`, `docs/order-data-and-calculations.md`, `docs/payment-gateways.md`, `docs/home.md`, `docs/analytics.md`, and the payment-gateway skill.
