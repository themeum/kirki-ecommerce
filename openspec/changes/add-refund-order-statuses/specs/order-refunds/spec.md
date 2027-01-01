# Spec Delta

## MODIFIED Requirements

### Requirement: An order can be refunded while money is left
The system SHALL accept a refund only when the order's payment status is paid, partially refunded or refunded, and its refundable amount is greater than zero. The fulfillment status MUST NOT prevent a refund.

#### Scenario: Paid order that is not shipped
- **WHEN** a merchant refunds a paid, unfulfilled order
- **THEN** the refund is recorded as pending

#### Scenario: Second refund
- **WHEN** a merchant refunds a partially refunded order that has money left
- **THEN** the refund is recorded as pending

#### Scenario: Unpaid order
- **WHEN** a merchant refunds an order whose payment status is not paid, not partially refunded and not refunded
- **THEN** the request fails with a validation error and no refund is recorded

#### Scenario: Shipping is left after a full refund
- **WHEN** all items of an order are refunded, the order is marked refunded, and the shipping was not refunded
- **THEN** the merchant can still refund the shipping

#### Scenario: Nothing is left
- **WHEN** the refundable amount of an order is zero
- **THEN** a refund request fails with a validation error

### Requirement: A later gateway result updates the refund
When a gateway reports a result for a cancelled or failed refund, the system SHALL follow it: a success completes the refund with all effects of a completion, and a failure makes a cancelled refund failed. A failure or a cancel of a completed refund SHALL also change its status, and SHALL take back the effects of its completion. The payment status and order status SHALL then follow the refunds that are still completed. A result that is still open MUST NOT change a completed refund. A merchant MUST NOT change a completed refund.

#### Scenario: Success after a cancel
- **WHEN** a refund was cancelled and the gateway reports that it succeeded
- **THEN** the refund is completed, and its restock and the full-refund check are done

#### Scenario: Success after an unclear call
- **WHEN** a refund failed with no clear result and the gateway reports a succeeded refund of the same amount
- **THEN** that refund is completed and no second refund is recorded

#### Scenario: Failure after completion
- **WHEN** the gateway reports a failure for a completed refund
- **THEN** the refund is failed, its amount and units are refundable again, and the timeline shows the failure

#### Scenario: Failure of the only refund
- **WHEN** the only completed refund of an order fails, and it was a partial or a full refund
- **THEN** the order is paid again with the order status of its fulfillment status, and it reserves its units again if it is not delivered

#### Scenario: Failure of one of two refunds
- **WHEN** two completed refunds made the order refunded, and the gateway reports that one failed
- **THEN** the order is partially refunded, and only the restock of the failed refund is taken back

#### Scenario: Restocked units were sold again
- **WHEN** a completed refund with restock fails and its units are no longer available
- **THEN** the refund is failed, and the available quantity goes below zero

#### Scenario: Failure after the order was cancelled
- **WHEN** a completed partial refund of an order that was cancelled later fails
- **THEN** the refund is failed and the stock does not change

### Requirement: Refunds made in the gateway dashboard are recorded
When a gateway reports by webhook a succeeded refund that matches no refund of the store, the system SHALL record a completed custom amount refund with no creator and no restock. Its amount MUST NOT exceed the order total minus completed refunds.

#### Scenario: Partial refund in the dashboard
- **WHEN** 20 of an order of 100 is refunded in the gateway dashboard
- **THEN** the order has a completed custom amount refund of 20 and is partially refunded

#### Scenario: Full refund in the dashboard
- **WHEN** the whole payment is refunded in the gateway dashboard
- **THEN** the order is marked refunded

#### Scenario: Repeated webhook of a dashboard refund
- **WHEN** the gateway reports the same dashboard refund two times
- **THEN** one refund is recorded

### Requirement: A partial refund does not stop the order
Requesting a refund MUST NOT change the order status, payment status or fulfillment status. Completing a refund that does not fully refund a paid order SHALL set the payment status to partially refunded and the order status to the partially refunded status of its fulfillment status. It MUST NOT change the fulfillment status. All order actions SHALL stay available as for a paid order without refunds, and they SHALL keep the payment status partially refunded.

#### Scenario: Refund requested
- **WHEN** a merchant requests a partial refund of a paid order
- **THEN** the order is still paid until the refund is completed

#### Scenario: Partial refund of an unfulfilled order
- **WHEN** a partial refund of a paid, unfulfilled order is completed
- **THEN** its payment status is `partially_refunded`, its order status is `partially_refunded_unfulfilled`, and its fulfillment status is unfulfilled

#### Scenario: Ship after a partial refund
- **WHEN** a merchant marks that order as shipped
- **THEN** its order status is `partially_refunded_shipped` and its payment status is still `partially_refunded`

#### Scenario: Cancel after a partial refund
- **WHEN** a merchant cancels a partially refunded order that is not shipped
- **THEN** its order status is `partially_refunded_cancelled`, and the units it still reserves go back to stock

#### Scenario: Imported order with a partial refund
- **WHEN** an order imported from WooCommerce has a partial refund and is paid
- **THEN** its order actions are available

### Requirement: A full refund marks the order as refunded
An order SHALL become fully refunded when its completed refunds cover the paid total of all its items, in the base currency. Shipping is optional: a refunded shipping amount MUST NOT count towards a full refund. A custom amount SHALL count as item money. When the items cost nothing, the refunds MUST cover the order total. The payment status SHALL then be refunded, and the order status SHALL be the refunded status of the order's fulfillment status.

#### Scenario: All items, without shipping
- **WHEN** an order of 110 with 10 shipping has completed refunds of 100 for its items
- **THEN** the order is refunded

#### Scenario: Shipping does not count
- **WHEN** an order of 110 with 10 shipping has completed refunds of 90 for items and 10 for shipping
- **THEN** the order is partially refunded

#### Scenario: Pending refunds do not count
- **WHEN** refunds of 100 are requested and not completed
- **THEN** the order stays paid

### Requirement: A refund does not cancel the order
A refund MUST NOT cancel an order or change its fulfillment status. After a full refund, the merchant SHALL be able to archive the order, and all other order actions, including adding or removing tracking, MUST be refused with a validation error.

#### Scenario: Order that is not shipped
- **WHEN** a paid, unfulfilled order is fully refunded
- **THEN** its order status is `refunded_unfulfilled`, its payment status is `refunded`, and its fulfillment status is still unfulfilled

#### Scenario: Delivered order
- **WHEN** a delivered, paid order is fully refunded
- **THEN** its order status is `refunded_delivered`

#### Scenario: Action on a refunded order
- **WHEN** a merchant marks a refunded order as shipped, or adds tracking to it
- **THEN** the request fails with a validation error and the order does not change

#### Scenario: Archive a refunded order
- **WHEN** a merchant archives an order with a `refunded_*` order status
- **THEN** the order is archived

## ADDED Requirements

### Requirement: Orders with the earlier refunded status stay valid
An order whose order status is `refunded`, from an earlier version or an earlier WooCommerce import, SHALL stay readable and listed as refunded. Its order actions SHALL stay refused. A new WooCommerce import SHALL give a refunded order the order status `refunded_cancelled`.

#### Scenario: Order refunded in an earlier version
- **WHEN** a merchant opens an order with the order status `refunded`
- **THEN** it is shown as refunded and offers no order action

#### Scenario: New import
- **WHEN** a refunded WooCommerce order is imported
- **THEN** its order status is `refunded_cancelled` and its payment status is `refunded`

#### Scenario: Its refund is taken back
- **WHEN** the gateway reports that the only completed refund of such an order failed
- **THEN** the order is paid, with the order status of its fulfillment status

### Requirement: A partially refunded order counts as paid
Wherever the system treats a paid order differently from an unpaid one, it SHALL treat a partially refunded order as paid. This includes the end of the stock reservation at delivery, and the storefront order pages.

#### Scenario: Delivery
- **WHEN** a partially refunded order is delivered
- **THEN** its stock reservation ends, as for a paid order

#### Scenario: Payment on the storefront
- **WHEN** a shopper opens a partially refunded order
- **THEN** the page shows "Partially refunded" and starts no payment

### Requirement: The customer amount spent leaves out completed refunds
The amount spent in the customer list SHALL be the total of the paid orders of the customer minus their completed refunds, in the base currency. Pending, failed and cancelled refunds MUST NOT reduce it. A refunded order without a completed refund record SHALL count as zero. Sorting by amount spent SHALL use the same value.

#### Scenario: Partial refund
- **WHEN** a customer has one order of 100 with a completed refund of 20 and a pending refund of 5
- **THEN** the amount spent is 80

#### Scenario: Shipping is kept
- **WHEN** all items of an order of 60 are refunded and the shipping of 10 is kept
- **THEN** the order counts with 10

#### Scenario: Imported refunded order without a refund record
- **WHEN** a refunded order has no completed refund record
- **THEN** the order counts with 0

### Requirement: The admin order responses show the refund state
The admin order list and the admin order response SHALL give a refund state for each order: `pending` when a refund is pending, `failed` when no refund is pending and the newest refund failed, and `null` in all other cases. The number of database queries of the list MUST NOT depend on the number of orders on the page.

#### Scenario: Pending refund
- **WHEN** an order has a failed refund and a pending refund
- **THEN** its refund state is `pending`

#### Scenario: Failed refund
- **WHEN** the newest refund of an order failed and no refund is pending
- **THEN** its refund state is `failed`

#### Scenario: Second try succeeded
- **WHEN** a refund failed and a newer refund is completed
- **THEN** the refund state is `null`
