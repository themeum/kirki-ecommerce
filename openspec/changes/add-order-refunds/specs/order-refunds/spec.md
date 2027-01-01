# Spec Delta

## Purpose

Lets a merchant give back all or part of the money of a paid order, by amount or by item, and keeps the refundable amount, stock, order status and timeline correct from the request until the refund is completed or cancelled.

## ADDED Requirements

### Requirement: An order can be refunded while money is left
The system SHALL accept a refund only when the order's payment status is paid or refunded and its refundable amount is greater than zero. The fulfillment status MUST NOT prevent a refund.

#### Scenario: Paid order that is not shipped
- **WHEN** a merchant refunds a paid, unfulfilled order
- **THEN** the refund is recorded as pending

#### Scenario: Unpaid order
- **WHEN** a merchant refunds an order whose payment status is not paid and not refunded
- **THEN** the request fails with a validation error and no refund is recorded

#### Scenario: Shipping is left after a full refund
- **WHEN** all items of an order are refunded, the order is marked refunded, and the shipping was not refunded
- **THEN** the merchant can still refund the shipping

#### Scenario: Nothing is left
- **WHEN** the refundable amount of an order is zero
- **THEN** a refund request fails with a validation error

### Requirement: The refundable amount includes shipping
The refundable amount of an order SHALL be the order total minus all its pending and completed refunds. The total includes tax and shipping, after discounts. The system SHALL calculate it in the base currency and in the invoiced currency of the order.

#### Scenario: Pending refunds reduce the amount
- **WHEN** an order of 100 has a completed refund of 20 and a pending refund of 30
- **THEN** its refundable amount is 50

#### Scenario: A cancelled refund gives the amount back
- **WHEN** the pending refund of 30 is cancelled
- **THEN** the refundable amount is 80

#### Scenario: A failed refund gives the amount back
- **WHEN** the pending refund of 30 fails
- **THEN** the refundable amount is 80

### Requirement: Cancelled and failed refunds keep their record
A refund SHALL be pending, completed, cancelled or failed. The system MUST keep a cancelled or failed refund with its entries, and MUST NOT count it against the refundable amount or quantities.

#### Scenario: Cancelled refund stays visible
- **WHEN** a merchant cancels a pending refund
- **THEN** the admin order response lists it with the status cancelled and its entries

### Requirement: A refund has one kind
A refund request SHALL contain either a custom amount, or a list of order items and/or shipping. A request with both, or with neither, MUST be refused.

#### Scenario: Custom amount
- **WHEN** a merchant requests a refund of 10 with a reason
- **THEN** one refund of 10 is recorded with one custom item, and it is not linked to any order item

#### Scenario: Items and shipping together
- **WHEN** a merchant selects 2 units of one order item and the shipping
- **THEN** one refund is recorded with one entry for the order item with quantity 2 and one entry for the shipping

#### Scenario: Both kinds in one request
- **WHEN** a request contains a custom amount and order items
- **THEN** it fails with a validation error and no refund is recorded

#### Scenario: Several refunds on one order
- **WHEN** an order has a custom amount refund and money is left
- **THEN** the merchant can request an item refund on the same order

### Requirement: A custom amount cannot exceed the refundable amount
The system SHALL refuse a custom amount that is not greater than zero or is greater than the refundable amount. The amount SHALL be read in the base currency of the order and compared with the refundable amount in that currency.

#### Scenario: Amount too high
- **WHEN** the refundable amount is 50 and a merchant requests a custom amount of 60
- **THEN** the request fails with the "Refund amount exceeds refundable amount" error

#### Scenario: The store changed its base currency
- **WHEN** an order was placed with the base currency USD, the store now uses JPY, and a merchant refunds 10.50
- **THEN** the refund is 10.50 USD

### Requirement: A custom amount is converted with the rate of the order
The system SHALL convert a custom amount to the invoiced currency with the exchange rate stored on the order, and MUST NOT use the current rate. The payment gateway SHALL receive the invoiced amount.

#### Scenario: Custom amount on an order in another currency
- **WHEN** an order has the base currency USD, the invoiced currency EUR and the stored rate 0.9, and a merchant refunds 10
- **THEN** the refund has a base amount of 10.00 USD and an invoiced amount of 9.00 EUR, and the gateway gets 9.00 EUR

#### Scenario: The current rate changed
- **WHEN** the store's rate for EUR is changed to 0.8 after that order was placed, and a merchant refunds 10
- **THEN** the invoiced amount is still 9.00 EUR

#### Scenario: Invoiced currency without decimals
- **WHEN** an order has the base currency USD, the invoiced currency JPY and the stored rate 150, and a merchant refunds 10
- **THEN** the invoiced amount is 1500 JPY

### Requirement: A refund has a base amount and an invoiced amount
The system SHALL store each refund and each of its entries with an amount in the base currency and an amount in the invoiced currency of the order. Item and shipping amounts SHALL come from the totals stored on the order in each currency. A refund that takes all of the refundable base amount SHALL take all of the refundable invoiced amount.

#### Scenario: Last refund takes the rounding
- **WHEN** an order is refunded in several parts until no base amount is left
- **THEN** the base amounts add up to the base total, and the invoiced amounts add up to the invoiced total

#### Scenario: Refund made before the base amount was stored
- **WHEN** the plugin is updated on a store that has a refund of 18 EUR on an order of 100 USD that was invoiced as 90 EUR
- **THEN** that refund gets a base amount of 20 USD

### Requirement: A refund can have a preset reason
A refund request SHALL accept an optional reason type: does not fit, damaged or faulty, not as described, wrong item sent, changed mind, arrived late, lost in transit, or other. A written reason SHALL be required for the type other, and optional in all other cases. The system SHALL store both and return both in the admin order response.

#### Scenario: Preset reason
- **WHEN** a merchant requests a refund with the reason type changed mind and no written reason
- **THEN** the refund is recorded with that reason type

#### Scenario: Other without a written reason
- **WHEN** a merchant requests a refund with the reason type other and no written reason
- **THEN** the request fails with a validation error and no refund is recorded

#### Scenario: No reason
- **WHEN** a merchant requests a refund without a reason type
- **THEN** the refund is recorded without a reason type

#### Scenario: Unknown reason type
- **WHEN** a request contains a reason type that is not in the list
- **THEN** the request fails with a validation error and no refund is recorded

### Requirement: Item quantities are limited to what is not refunded yet
For each order item, the system SHALL allow at most the ordered quantity minus the quantity in pending and completed refunds. Each order item MUST belong to the order and MUST appear at most once in a request.

#### Scenario: Remaining quantity
- **WHEN** 1 of 2 units of an item is already in a refund and a merchant requests 2 units
- **THEN** the request fails with a validation error

#### Scenario: Item of another order
- **WHEN** a request contains an order item of a different order
- **THEN** the request fails with a validation error

### Requirement: Item amounts follow what the customer paid
The amount for units of an order item SHALL be their share of the item's paid total, after discounts and with tax. When all units of an item are refunded in any number of steps, the amounts MUST add up to exactly the item's paid total, unless a refund was capped.

#### Scenario: Total that does not divide evenly
- **WHEN** 2 units of an item cost 116.71 in total and the units are refunded one at a time
- **THEN** the first refund is 58.36 and the second is 58.35

### Requirement: Shipping is refunded once and in full
The system SHALL refund the shipping of an order as one entry with the full paid shipping amount, with its tax. Shipping MUST be refused when it was free or is already in a pending or completed refund.

#### Scenario: Shipping refunded a second time
- **WHEN** the shipping is already in a refund and a merchant selects it again
- **THEN** the request fails with a validation error

#### Scenario: Free shipping
- **WHEN** the customer paid no shipping and a merchant selects the shipping
- **THEN** the request fails with a validation error

### Requirement: An item refund is capped to the refundable amount
When the selected items and shipping cost more than the refundable amount, the system SHALL record the refund for the refundable amount and keep the selected quantities. The amounts of the entries MUST add up to the refund amount.

#### Scenario: A custom amount refund already covers a part
- **WHEN** an order of 100 has a custom amount refund of 30 and a merchant selects all items, worth 100
- **THEN** the refund amount is 70 and all selected quantities count as refunded

### Requirement: Refunds go to the gateway when it supports them
When the order has a gateway payment and the gateway supports refunds, the system SHALL record the refund as pending and send it to the gateway in the background. A sent refund SHALL stay pending until the gateway or the merchant completes it. When the gateway call fails, the refund SHALL become failed, and the system MUST NOT send it again.

#### Scenario: The request does not wait
- **WHEN** a merchant refunds an order paid with a gateway that supports refunds
- **THEN** the response shows a pending refund before the gateway is called

#### Scenario: Gateway accepts
- **WHEN** the gateway accepts the refund
- **THEN** the refund is pending and has the gateway reference

#### Scenario: Gateway finishes at once
- **WHEN** the gateway answers that the refund is already completed
- **THEN** the refund is completed without an action of the merchant

#### Scenario: Gateway call fails
- **WHEN** the gateway refuses the refund or gives no clear result
- **THEN** the refund is failed, its amount is refundable again, and the timeline has the message

#### Scenario: Cancelled before it was sent
- **WHEN** a merchant cancels a refund before it is sent to the gateway
- **THEN** the gateway is not called

#### Scenario: Gateway confirms by webhook
- **WHEN** the gateway reports that a pending refund succeeded
- **THEN** the refund is completed

#### Scenario: Gateway reports a failure
- **WHEN** the gateway reports that a pending refund failed
- **THEN** the refund is failed, its amount is refundable again, and the timeline has an entry

### Requirement: A second try does not refund twice
When a refund failed and the merchant requests the same amount again in the same hour, a gateway that supports idempotency keys SHALL get the same key as before.

#### Scenario: Second try after an unclear result
- **WHEN** a refund of 20 failed with no clear result and the merchant requests 20 again within the same hour
- **THEN** the gateway gets the same idempotency key

### Requirement: Refunds without gateway support are settled by the merchant
When the order has no gateway payment, or the gateway does not support refunds, the system SHALL record the refund as pending without contacting a gateway. The merchant SHALL be able to complete or cancel it.

#### Scenario: Offline payment
- **WHEN** a merchant refunds an order paid with cash on delivery
- **THEN** the refund is pending until the merchant completes or cancels it

#### Scenario: Gateway without refund support
- **WHEN** a merchant refunds an order paid with a gateway that has no refund support
- **THEN** the refund is recorded as pending, and the refundable data tells that the merchant must send the money manually

### Requirement: Completing a refund applies once
A merchant or a gateway SHALL be able to complete a pending refund. A merchant MUST NOT complete a cancelled or failed refund. Completing a refund that is already completed MUST change nothing: no second stock change, status change or timeline entry.

#### Scenario: Merchant completes a manual refund
- **WHEN** a merchant completes a pending refund
- **THEN** its status is completed and the timeline names the merchant

#### Scenario: Repeated webhook
- **WHEN** a gateway reports the same completed refund two times
- **THEN** stock and the timeline change once

#### Scenario: Merchant completes a failed refund
- **WHEN** a merchant completes a failed refund
- **THEN** the request fails with a validation error and the refund stays failed

### Requirement: A merchant can cancel a pending refund
The system SHALL let a merchant cancel a pending refund, and SHALL keep a timeline entry. A completed, cancelled or failed refund MUST NOT be cancelled.

#### Scenario: Cancel a manual refund
- **WHEN** a merchant cancels a pending refund that no gateway has
- **THEN** the refund is cancelled, and its amount and quantities are refundable again

#### Scenario: Cancel a completed refund
- **WHEN** a merchant cancels a completed refund
- **THEN** the request fails with a validation error and the refund stays completed

### Requirement: A gateway that can cancel is asked first
When a pending refund was sent to a gateway that can cancel refunds, the system SHALL ask the gateway first. The refund SHALL be cancelled in the store also when the gateway refuses or cannot cancel. The timeline MUST then say that the gateway can still pay the refund.

#### Scenario: Gateway accepts the cancel
- **WHEN** a merchant cancels a sent refund and the gateway cancels it
- **THEN** the refund is cancelled and the timeline has an entry

#### Scenario: Gateway refuses or cannot cancel
- **WHEN** a merchant cancels a sent refund and the gateway refuses or has no way to cancel refunds
- **THEN** the refund is cancelled, and the timeline has the reason and the warning

#### Scenario: The refund completes during the cancel
- **WHEN** the refund is completed while the cancel request runs
- **THEN** the refund stays completed and the cancel request fails

### Requirement: A later gateway result updates the refund
When a gateway reports a result for a cancelled or failed refund, the system SHALL follow it: a success completes the refund with all effects of a completion, and a failure makes a cancelled refund failed. A failure or a cancel of a completed refund SHALL also change its status, and SHALL take back the effects of its completion. A result that is still open MUST NOT change a completed refund. A merchant MUST NOT change a completed refund.

#### Scenario: Success after a cancel
- **WHEN** a refund was cancelled and the gateway reports that it succeeded
- **THEN** the refund is completed, and its restock and the full-refund check are done

#### Scenario: Success after an unclear call
- **WHEN** a refund failed with no clear result and the gateway reports a succeeded refund of the same amount
- **THEN** that refund is completed and no second refund is recorded

#### Scenario: Failure after completion
- **WHEN** the gateway reports a failure for a completed refund
- **THEN** the refund is failed, its amount and units are refundable again, and the timeline shows the failure

#### Scenario: Failure of a full refund
- **WHEN** a completed refund made the order refunded, and the gateway reports that it failed
- **THEN** the order is paid again with the order status of its fulfillment status, and it reserves its units again if it is not delivered

#### Scenario: Failure of one of two refunds
- **WHEN** two completed refunds made the order refunded, and the gateway reports that one failed
- **THEN** the order is paid again, and only the restock of the failed refund is taken back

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
- **THEN** the order has a completed custom amount refund of 20 and stays paid

#### Scenario: Full refund in the dashboard
- **WHEN** the whole payment is refunded in the gateway dashboard
- **THEN** the order is marked refunded

#### Scenario: Repeated webhook of a dashboard refund
- **WHEN** the gateway reports the same dashboard refund two times
- **THEN** one refund is recorded

### Requirement: Restock happens when the refund is completed
For an item refund with restock selected, the system SHALL add the refunded quantities to the available stock when the refund is completed. It MUST NOT change stock at the request, for a custom amount, for a refund without restock, for a variant that does not track inventory, or for a deleted variant.

#### Scenario: Request does not change stock
- **WHEN** a merchant requests an item refund with restock
- **THEN** the stock is the same until the refund is completed

#### Scenario: Order is not delivered
- **WHEN** a refund of 1 unit with restock is completed on a paid order that still reserves its stock
- **THEN** 1 unit moves from committed to available

#### Scenario: Order is delivered
- **WHEN** a refund of 1 unit with restock is completed on a delivered order
- **THEN** the available quantity rises by 1 and the committed quantity does not change

#### Scenario: Order is already cancelled
- **WHEN** a refund with restock is completed on a cancelled order, whose stock was given back when it was cancelled
- **THEN** the stock does not change

### Requirement: Restocked units leave the order's reservation
After units of an order are restocked, a later shipment, delivery, cancellation or deletion of that order SHALL release or confirm only the units that the order still reserves. The reserved stock of other orders MUST NOT change.

#### Scenario: Cancel after a partial restock
- **WHEN** an order of 3 units has 1 unit refunded and restocked, and is then cancelled
- **THEN** 2 units move from committed to available

#### Scenario: Deliver after a partial restock
- **WHEN** an order of 3 units has 1 unit refunded and restocked, and is then delivered
- **THEN** the committed quantity falls by 2

### Requirement: A partial refund does not stop the order
Requesting a refund, or completing a refund that does not fully refund the order, MUST NOT change the order status, payment status or fulfillment status. All order actions SHALL stay available as for an order without refunds.

#### Scenario: Ship after a partial refund
- **WHEN** a paid, unfulfilled order is partially refunded
- **THEN** the merchant can mark it as shipped, and its payment status is still paid

#### Scenario: Imported order with a partial refund
- **WHEN** an order imported from WooCommerce has a partial refund and is paid
- **THEN** its order actions are available

### Requirement: A full refund marks the order as refunded
An order SHALL become fully refunded when its completed refunds cover the paid total of all its items, in the base currency. Shipping is optional: a refunded shipping amount MUST NOT count towards a full refund. A custom amount SHALL count as item money. When the items cost nothing, the refunds MUST cover the order total. The order status and payment status SHALL then be refunded.

#### Scenario: All items, without shipping
- **WHEN** an order of 110 with 10 shipping has completed refunds of 100 for its items
- **THEN** the order is refunded

#### Scenario: Shipping does not count
- **WHEN** an order of 110 with 10 shipping has completed refunds of 90 for items and 10 for shipping
- **THEN** the order stays paid

#### Scenario: Pending refunds do not count
- **WHEN** refunds of 100 are requested and not completed
- **THEN** the order stays paid

### Requirement: A refund does not cancel the order
A refund MUST NOT cancel an order or change its fulfillment status. After a full refund, other order actions MUST be refused with a validation error.

#### Scenario: Order that is not shipped
- **WHEN** a paid, unfulfilled order is fully refunded
- **THEN** its order status and payment status are refunded, and its fulfillment status is still unfulfilled

#### Scenario: Action on a refunded order
- **WHEN** a merchant marks a refunded order as shipped
- **THEN** the request fails with a validation error

### Requirement: A refunded order holds no reserved stock
When an order becomes fully refunded while it still reserves stock, the system SHALL end the reservation. For an order that was not shipped, the reserved units SHALL become available, except units refunded without restock. For a shipped order, the reserved units SHALL be removed without becoming available.

#### Scenario: Not shipped, refunded by custom amount
- **WHEN** a custom amount fully refunds a paid order of 2 units that was not shipped
- **THEN** the 2 units move from committed to available

#### Scenario: Not shipped, refunded without restock
- **WHEN** all items of an order that was not shipped are refunded without restock
- **THEN** the committed quantity falls and the available quantity does not change

### Requirement: Merchants can read the refundable data of an order
The system SHALL give, for one order, the order total, the completed, pending and refundable amounts, whether a refund is possible, whether a gateway processes it, whether restock has an effect, the shipping amount, and for each item its ordered, refunded and refundable quantity with the paid total and the refundable amount. Each amount SHALL be given in the base currency and in the invoiced currency.

#### Scenario: Order with a pending item refund
- **WHEN** 1 of 2 units of an item is in a pending refund
- **THEN** the data shows a refunded quantity of 1 and a refundable quantity of 1 for that item

#### Scenario: Unknown order
- **WHEN** the order does not exist
- **THEN** the response is a not-found error

### Requirement: The admin order response shows refunds
The admin response of an order SHALL contain its refunds with their entries, and a summary with the completed, pending and refundable amounts, the net payment, and a refund status of none, partial or full. The refund status SHALL count completed refunds only. Each amount SHALL be given in the base currency and in the invoiced currency.

#### Scenario: Partially refunded order
- **WHEN** an order of 333.32 has completed refunds of 68.36
- **THEN** the summary shows a net payment of 264.96 and the refund status partial

#### Scenario: Imported refund without entries
- **WHEN** an order has a refund imported from WooCommerce
- **THEN** the refund is shown with an empty list of entries, and its amount counts in the summary
