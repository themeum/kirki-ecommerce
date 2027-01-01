# Spec Delta

## MODIFIED Requirements

### Requirement: Order activities are recorded with a type and actor
The system SHALL record an order activity as belonging to exactly one order, carrying an activity type from a fixed, known set (order-placed, payment-completed, payment-failed, processing, fulfillment-resumed, shipped, delivered, cancelled, tracking-added, archived, on-hold, partially-refunded, refunded, refund-requested, refund-updated, refund-cancelled, refund-failed, comment-added), and an optional actor (the admin/user who triggered it). System-triggered activities with no human actor SHALL record no actor rather than a fabricated one.

#### Scenario: A system event is recorded with an actor
- **WHEN** an admin performs an action on an order that produces a system activity (e.g. marking it shipped)
- **THEN** the recorded activity stores that admin as the actor

#### Scenario: A system event is recorded with no actor
- **WHEN** an order activity is produced by a process with no acting user (e.g. an automated payment webhook)
- **THEN** the recorded activity stores no actor

#### Scenario: An activity always belongs to exactly one order
- **WHEN** any order activity is recorded
- **THEN** it is associated with exactly one existing order and cannot be created without one

#### Scenario: A refund request is recorded
- **WHEN** an admin initiates a refund for an order
- **THEN** a refund-requested activity is recorded on that order

#### Scenario: A refund deletion is recorded
- **WHEN** an admin or a payment gateway cancels a refund
- **THEN** a refund-cancelled activity with the amount is recorded on that order, and the refund keeps its record with the status cancelled

#### Scenario: The gateway did not cancel the refund
- **WHEN** an admin cancels a sent refund and the gateway refuses or cannot cancel it
- **THEN** the refund-cancelled activity has the reason and says that the gateway can still pay the refund

#### Scenario: A failed refund is recorded
- **WHEN** a gateway call fails or a gateway reports that a refund failed
- **THEN** a refund-failed activity with the amount and the reason is recorded with no actor

#### Scenario: A refund update is recorded
- **WHEN** the reason or the gateway reference of a pending refund is changed through a refund update
- **THEN** a refund-updated activity is recorded on that order

#### Scenario: A refund update without a change is not recorded
- **WHEN** a refund update leaves the refund as it was
- **THEN** no activity is recorded

#### Scenario: A completed refund is recorded
- **WHEN** a refund is completed
- **THEN** a refunded activity is recorded if the order is now fully refunded, and a partially-refunded activity if it is not, with the amount and the restocked quantity

#### Scenario: A gateway completes a refund
- **WHEN** a payment webhook completes a refund that an admin requested
- **THEN** the completion activity stores no actor

### Requirement: Customer-visible activity types come from one allow-list
The system SHALL decide which activity types a customer can see from a single allow-list. Every customer-facing view of an order's activities (the account order details page, the order tracking page and the customer timeline endpoint) SHALL use that list. An activity type that is not on the list SHALL be hidden from customers, so a newly added type stays hidden until it is added to the list. The list SHALL contain the fulfillment types order-placed, processing, fulfillment-resumed, shipped, delivered, cancelled, tracking-added and on-hold. It SHALL NOT contain payment-completed, payment-failed, archived, partially-refunded, refunded, refund-requested, refund-updated, refund-cancelled, refund-failed or comment-added. Admin views SHALL NOT be filtered by this list.

#### Scenario: Fulfillment activity is shown on the order page
- **WHEN** a customer opens their order details page and the order has a shipped activity
- **THEN** the shipped activity appears in the order's activity timeline

#### Scenario: Payment activity is hidden on the order page
- **WHEN** a customer opens their order details page and the order has a payment-completed activity
- **THEN** the payment-completed activity does not appear in the timeline

#### Scenario: Order tracking page uses the same list
- **WHEN** a visitor opens the order tracking page for an order that has a refunded activity
- **THEN** the refunded activity does not appear in the timeline

#### Scenario: Unlisted type is hidden by default
- **WHEN** a new activity type is added to the system and not added to the customer allow-list
- **THEN** no customer-facing view shows activities of that type

#### Scenario: Admin still sees every activity
- **WHEN** an admin requests the activity timeline for an order that has hidden-from-customer activities
- **THEN** the admin timeline still contains every activity, including comments and payment activities

## ADDED Requirements

### Requirement: Payment and refund activities show the base amount
The system SHALL record the amount of a payment-completed or refund activity in both the base currency and the invoiced currency of the order, each with its currency code. The description SHALL show the base amount. For an older activity that has only one recorded amount, the description SHALL show that amount in its recorded currency.

#### Scenario: A foreign currency order
- **WHEN** a payment or a refund is recorded on an order whose invoiced currency is not its base currency
- **THEN** the activity keeps both amounts with their currency codes, and its description shows the base amount

#### Scenario: An older activity
- **WHEN** an activity that was recorded with only an invoiced amount is displayed
- **THEN** its description shows that amount in the invoiced currency
