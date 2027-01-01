# Spec Delta

## MODIFIED Requirements

### Requirement: Counted orders

The sales metrics and the top selling products SHALL use only counted orders. A
counted order SHALL have a payment status of `paid`, `partially_refunded`,
`refunding` or `refunded`.
Orders with any other payment status (for example `pending`, `unpaid`,
`processing`, `failed` or `cancelled`) SHALL NOT be counted. Metrics SHALL cover
all time, with no date filter.

#### Scenario: Unpaid cash on delivery order

- **WHEN** an order is placed with cash on delivery and its payment status is `unpaid`
- **THEN** it does not change any metric or the top selling products

#### Scenario: Order is marked paid

- **WHEN** the merchant marks that order as paid
- **THEN** the next overview response includes it in every metric

#### Scenario: Partial refund

- **WHEN** a counted order gets a completed partial refund
- **THEN** it is still counted
