# Spec Delta

## MODIFIED Requirements

### Requirement: Order activities are recorded with a type and actor
The system SHALL record an order activity as belonging to exactly one order, carrying an activity type from a fixed, known set (order-placed, payment-completed, payment-failed, processing, fulfillment-resumed, shipped, delivered, cancelled, tracking-added, archived, on-hold, partially-refunded, refunded, refund-requested, refund-updated, refund-deleted, comment-added), and an optional actor (the admin/user who triggered it). System-triggered activities with no human actor SHALL record no actor rather than a fabricated one.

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
- **THEN** a refund-deleted activity with the amount is recorded on that order, and stays after the refund is removed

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

## ADDED Requirements

### Requirement: Payment and refund activities show the base amount
The system SHALL record the amount of a payment-completed or refund activity in both the base currency and the invoiced currency of the order, each with its currency code. The description SHALL show the base amount. For an older activity that has only one recorded amount, the description SHALL show that amount in its recorded currency.

#### Scenario: A foreign currency order
- **WHEN** a payment or a refund is recorded on an order whose invoiced currency is not its base currency
- **THEN** the activity keeps both amounts with their currency codes, and its description shows the base amount

#### Scenario: An older activity
- **WHEN** an activity that was recorded with only an invoiced amount is displayed
- **THEN** its description shows that amount in the invoiced currency
