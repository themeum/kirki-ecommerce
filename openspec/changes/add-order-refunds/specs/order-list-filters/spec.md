# Spec Delta

## MODIFIED Requirements

### Requirement: Each status option resolves to the condition that defines it

Selecting a status option SHALL narrow the list to the orders in that state, whichever underlying
value carries it. Options describing how far the order has progressed SHALL be resolved against the
order's fulfilment state; options describing money SHALL be resolved against its payment state; and
options that exist only as a lifecycle state SHALL be resolved against that lifecycle state. Refund
requested SHALL list orders that have a pending refund, and orders in the refund-requested lifecycle
state.

An order SHALL be listed under a fulfilment-derived option regardless of whether it is paid.

#### Scenario: A fulfilment-derived option

- **WHEN** a merchant selects order shipped
- **THEN** the list holds every shipped order
- **AND** holds shipped orders that are paid and shipped orders that are unpaid alike

#### Scenario: A payment-derived option

- **WHEN** a merchant selects payment failed
- **THEN** the list holds only orders whose payment failed, at whatever stage of fulfilment

#### Scenario: A lifecycle-only option

- **WHEN** a merchant selects refund declined
- **THEN** the list holds only orders in the refund-declined lifecycle state

#### Scenario: Refund requested

- **WHEN** a merchant selects refund requested
- **THEN** the list holds the orders with a pending refund and the orders in the refund-requested lifecycle state
- **AND** does not hold an order whose refunds are all completed

#### Scenario: No status selected

- **WHEN** no status is selected
- **THEN** status does not narrow the list
