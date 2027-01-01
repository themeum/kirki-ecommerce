# Spec Delta

## MODIFIED Requirements

### Requirement: Sales orders

A **sales order** SHALL be an order whose `payment_status` is `paid`,
`partially_refunded`, `refunding` or `refunded`, and whose `base_currency_code` is the store's current base
currency. The sales date of an order SHALL be its `paid_at`. When `paid_at` is
empty, the sales date SHALL be its `created_at`. Orders with any other payment
status SHALL NOT count in any sales, product, coupon, tax or customer metric.
Orders in another base currency SHALL NOT count in any metric.

#### Scenario: Cash on delivery paid later

- **WHEN** an order is created on Oct 1 with payment status `unpaid` and is marked paid on Oct 5
- **THEN** it counts as a sale on Oct 5 and not on Oct 1

#### Scenario: Fully refunded order keeps its sale

- **WHEN** an order paid on Sep 3 is fully refunded on Sep 20, so its payment status is `refunded`
- **THEN** it still counts in Gross sales on Sep 3, and the refund counts in Returns on Sep 20

#### Scenario: Old base currency

- **WHEN** the store changed its base currency from EUR to USD and an order has `base_currency_code` EUR
- **THEN** that order is left out of every metric

#### Scenario: Partially refunded order keeps its sale

- **WHEN** an order paid on Sep 3 is partially refunded on Sep 20, so its payment status is `partially_refunded`
- **THEN** it still counts in Gross sales on Sep 3, and the refund counts in Returns on Sep 20
