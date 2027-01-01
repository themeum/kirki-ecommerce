# Spec Delta

## MODIFIED Requirements

### Requirement: The order list offers status options in the merchant's vocabulary

The order list SHALL offer a status filter holding one value, whose options are the states a
merchant recognises, plus a default meaning no status filter. The offered options SHALL be: order
placed, order processing, order on hold, order shipped, order delivered, order returned, order
cancelled, payment failed, refund requested, and refunded.

The order list SHALL NOT present the composite internal lifecycle states, which pair a fulfilment
state with a payment state and would offer the merchant several near-identical options for one
recognisable situation.

#### Scenario: The options presented

- **WHEN** a merchant opens the order status filter
- **THEN** the options are the merchant-facing states, each appearing once

#### Scenario: A situation with several internal states

- **WHEN** orders have been shipped but differ in whether they are paid
- **THEN** the merchant is offered a single order shipped option, not one per payment state

### Requirement: Each status option resolves to the condition that defines it

Selecting a status option SHALL narrow the list to the orders in that state, whichever underlying
value carries it. Options describing how far the order has progressed SHALL be resolved against the
order's fulfilment state; options describing money SHALL be resolved against its payment state. Refund
requested SHALL list orders that have a pending refund.

An order SHALL be listed under a fulfilment-derived option regardless of whether it is paid.

#### Scenario: A fulfilment-derived option

- **WHEN** a merchant selects order shipped
- **THEN** the list holds every shipped order
- **AND** holds shipped orders that are paid and shipped orders that are unpaid alike

#### Scenario: A payment-derived option

- **WHEN** a merchant selects payment failed
- **THEN** the list holds only orders whose payment failed, at whatever stage of fulfilment

#### Scenario: A lifecycle-only option

- **WHEN** the order list is requested with refund declined or refund in progress
- **THEN** the request fails with a validation error

#### Scenario: Refund requested

- **WHEN** a merchant selects refund requested
- **THEN** the list holds only orders with a pending refund
- **AND** does not hold an order whose refunds are all completed

#### Scenario: No status selected

- **WHEN** no status is selected
- **THEN** status does not narrow the list

## ADDED Requirements

### Requirement: The order list finds orders by their refunds

Partially refunded SHALL list the orders whose payment status is partially refunded, and refunded
SHALL list the orders whose payment status is refunded, at whatever stage of fulfilment. Refund
failed SHALL list the orders whose refund state is failed. The payment status filter SHALL accept
partially refunded.

#### Scenario: Partially refunded

- **WHEN** the order list is requested with partially refunded
- **THEN** the list holds partially refunded orders that are shipped and that are not shipped alike
- **AND** does not hold fully refunded orders

#### Scenario: Refunded

- **WHEN** the order list is requested with refunded
- **THEN** the list holds orders refunded in this version and orders refunded in an earlier version

#### Scenario: Refund failed

- **WHEN** the order list is requested with refund failed
- **THEN** the list holds orders whose newest refund failed and that have no pending refund
- **AND** does not hold an order whose failed refund was followed by a completed one
