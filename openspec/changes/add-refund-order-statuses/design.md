# Design

## Context

- `order-state-matrix.json` has 18 order statuses. Each one is a unique pair of a fulfillment status and a payment status, and `OrderStatus::find_by_pair()` needs that. The admin app reads the same file.
- `OrderService::apply_order_action()` writes the order status, fulfillment status and payment status together from the matrix. A status that is not in the matrix makes `get_state()` throw.
- `OrderStatus` has released refund constants without matrix entries. Core writes only `REFUNDED`.
- `apply_order_action()` returns true when the action has no transition. So `mark_payment_as_paid()` on an order that is already paid sets `paid_at` again and logs a second payment.
- The order list loads `refunds` with one query per page. `refunds.order_id` and `refunds.status` are indexed.
- About 26 add-ons compare the payment status with `paid`, or with `[paid, refunding, refunded]`. 12 of them already require core 1.1.1.
- The admin refund screen does not exist yet.

## Goals / Non-Goals

**Goals:** one source for the two refund payment statuses; no extra column; released add-ons stay safe without an update.

**Non-Goals:** see the proposal.

## Decisions

### 1. 12 order statuses in the matrix

`partially_refunded_{unfulfilled,processing,on_hold,shipped,delivered,cancelled}` and `refunded_{same six}`.

- A `partially_refunded_*` entry copies the actions and transitions of the paid entry with the same fulfillment status, and each target is the `partially_refunded_*` status of the paid target. So `completed` maps to `partially_refunded_delivered`, and it has `archive-order`.
- A `refunded_*` entry has only `archive-order` and no transitions. `archive-order` does not use a transition.
- Pairs stay unique, so `find_by_pair()` does not change.

Alternative: keep one `refunded` status. It hides if the goods were shipped, and the pair lookup cannot find it. Alternative: also add `refund_processing_*` and `refund_failed_*` (24 statuses). They repeat the status of a refund, and an order can have several refunds.

### 2. One method writes the statuses

`RefundService::get_payment_status(Order $order)` returns `refunded` when `is_fully_refunded()`, `partially_refunded` when completed refunds are greater than zero, and `paid` otherwise.

`OrderService::update_payment_status(Order $order, string $payment_status)` writes that status with the order status of the pair. `UpdateRefundAction::settle()` and `unsettle()` both use it, after the order is read again.

- A partial result is written only when the current payment status is `paid`. An imported `refunded` order without refund records therefore stays refunded. An order that a dispute made unpaid stays unpaid. A full refund is written always, as now.
- The fulfillment status `returned` has no matrix entry, because returns are not supported yet. Core creates no such orders, so there is no special case for it.
- The public `OrderService::mark_refund_as_completed()` keeps its signature and return value, and writes the order status of the pair.
- The stock code keeps its order: `end_refunded_reservation()` gets the order as it was before the change.

### 3. A shared "is paid" rule

`PaymentStatus::get_paid_statuses()` returns `paid`, `partially_refunded`, `refunding`, `refunded`: the payment was received. Dashboard, analytics, the storefront payment step and the add-ons use it.

Places that mean "paid and not fully refunded" check `paid` and `partially_refunded`: `has_reserved_stock()`, `mark_as_delivered()`, and the "Orders to ship" query.

The customer amount spent is the total of the paid orders minus the completed refunds (user decision). It is one subquery in the customer list, so that sorting uses the same value. A refunded order without a completed refund record counts as zero, as before.

`OrderService::count_prior_orders()` leaves out refunded orders by `order_status`. It changes to the payment status `refunded`, which covers old and new orders.

### 4. The guard is in core

`OrderManager::mark_payment_as_paid()`, `mark_payment_as_unpaid()` and `mark_payment_as_failed()` return false first, when the payment status is `partially_refunded` or `refunded`. Released add-ons that see `partially_refunded` as "not paid" are then safe.

The guard does not cover `paid`. That is released behavior, and a lost dispute uses `mark_payment_as_unpaid()` on a paid order.

`PerformOrderAction::guard()` adds the two tracking actions to every status in the matrix. It must not add them for the payment status `refunded`, because adding tracking also marks the order as shipped.

### 5. Add-ons

- All 26 add-ons use `PaymentStatus::get_paid_statuses()` and set `Requires Kirki eCommerce: 1.1.1` (user decision). On an older core the method is a fatal error. Core 1.0.1 and later reads the requirement from the catalog and does not offer the version to an older store.
- An add-on gets a new version only when its current version is already released.

### 6. `refund_state` is calculated

An `Order` accessor reads the loaded `refunds`: `pending` when one is pending, else `failed` when the refund with the highest ID failed, else null. The name is not `refund_status`, because `refund_summary.refund_status` already means none, partial or full.

The "Refund failed" filter compares the status of the newest refund in a subquery, and needs that no refund is pending.

Alternative: a stored column. It needs a schema change and can become wrong, and the list already has the data.

### 7. Admin app

The user keeps the frontend out of this change. Only the strict status enums get the new values, because the order list and the order page fail to load on an unknown value. Until the frontend follows, the payment badge shows "Unknown" for `partially_refunded`, the new filters are not offered, and the tracking buttons stay visible on a refunded, shipped order (the API refuses them).

### 8. Cleanup of the old refund statuses

The payment add-ons are the only third-party code (user decision), so the released add-ons decide what can go:

- **Removed:** the order statuses `refund_requested`, `refund_in_progress`, `refund_declined`, `returned_pending_refund`, `refunded_partially`, and the list filters `refund-in-progress` and `refund-declined`. No released add-on uses them. The released refund API could save `refund_requested`, but no screen used it, and the user confirmed that there is no old refund data.
- **Deprecated:** the order status `refunded`. Stores have it from the WooCommerce import.
- **Deprecated:** `PaymentStatus::REFUNDING`. Nothing sets it, but 12 released add-ons name the constant, so without it they stop with a fatal error when core is updated first.
- The seeder and the WooCommerce import write the new statuses. The import has the fulfillment status cancelled, so the result is `refunded_cancelled`.
- The status enum and the badges of the admin app keep the removed values until the frontend work, so that seeded development orders still load.

## Risks / Trade-offs

- [Third-party code compares `payment_status` only with `paid`, or the order status with `refunded`] → The values are additions. The docs and the changelog name them and recommend the shared rule.
- [A dispute of a partially refunded order is lost] → Stripe calls `mark_payment_as_unpaid()`, which the guard ignores, so the order stays partially refunded. The dispute also put the order on hold, so the merchant sees it. Documented.
- [`mark_as_on_hold()` on a `refunded_*` order adds a timeline entry without a status change] → It threw an error before. Add-ons check for a settled order first.
- [Orders partially refunded before this version show "Paid"] → Their next completed refund corrects them. The user confirmed that there is no old refund data. The WooCommerce import still gives `paid` with a partial refund.
- [An older core reads the new statuses after a downgrade] → Order actions fail for those orders. Downgrade is not supported.

## Migration Plan

No data migration. Release core 1.1.1 first, then the add-ons.
