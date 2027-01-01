# Spec Delta

## MODIFIED Requirements

### Requirement: Needs your attention checks

The Needs your attention section SHALL show three checks, each counted from
the data as it is now and not from the Home period. Archived orders SHALL NOT
count.

1. **Orders to ship**: orders whose fulfillment status is `unfulfilled` or
   `processing` and whose payment status is `paid` or `partially_refunded`, or
   is `unpaid` with an offline payment method.
2. **Payments to collect**: orders whose payment status is `unpaid` with an
   offline payment method and whose fulfillment status is not `cancelled`,
   plus orders whose payment status is `failed` and that were created in the
   last 7 days.
3. **Out of stock**: variants that the Inventory list shows for its "Out of
   stock" filter: tracked variants with an available quantity of 0 or less,
   and untracked variants that are marked out of stock.

An order uses an offline payment method when the payment method saved on the
order is marked offline.

#### Scenario: Unpaid bank transfer order

- **WHEN** an order paid with an offline method has payment status `unpaid` and fulfillment status `unfulfilled`
- **THEN** it counts in Orders to ship and in Payments to collect

#### Scenario: Online payment not finished

- **WHEN** an order paid with an online method has payment status `unpaid`
- **THEN** it counts in neither Orders to ship nor Payments to collect

#### Scenario: Old failed payment

- **WHEN** an order with payment status `failed` was created 8 days ago
- **THEN** it does not count in Payments to collect

#### Scenario: Archived order

- **WHEN** a paid, unfulfilled order is archived
- **THEN** it does not count in Orders to ship

#### Scenario: Same count as the inventory filter

- **WHEN** the Inventory list with the Out of stock filter shows 7 variants
- **THEN** the Out of stock check shows 7

#### Scenario: Partially refunded order

- **WHEN** an unfulfilled order is partially refunded
- **THEN** it counts in Orders to ship
