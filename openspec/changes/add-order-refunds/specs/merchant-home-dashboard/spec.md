# Spec Delta

## MODIFIED Requirements

### Requirement: Sales metric cards

The overview endpoint SHALL keep returning four metrics, defined as:

1. **Total sales**: the sum of the base-currency total of all counted orders.
2. **Net sales**: Total sales minus the base-currency tax total, minus the
   base-currency shipping total without its tax, minus the base-currency amount
   of completed refunds on counted orders. The tax total already holds the
   shipping tax, so the shipping tax is not taken off a second time.
3. **Orders**: the number of counted orders.
4. **Products sold**: the sum of item quantities on counted orders.

The refund amount SHALL be the base amount stored on the refund. The Home page SHALL NOT show these four metrics. In their place, it
SHALL show the Key numbers section (see the home-customize capability).

#### Scenario: Paid order with tax and shipping

- **WHEN** the only counted order has base total 120.00, tax 10.00 and shipping 10.00, with no refunds
- **THEN** the endpoint returns Total sales 120.00, Net sales 100.00, Orders 1 and Products sold equal to the item quantity of that order

#### Scenario: Shipping with tax

- **WHEN** the only counted order has base total 120.00, tax 10.00 of which 2.00 is shipping tax, and shipping 10.00 that includes the 2.00 tax
- **THEN** the endpoint returns Net sales 102.00

#### Scenario: Partial refund

- **WHEN** that order then gets a completed refund of 20.00 in the base currency
- **THEN** the endpoint returns Total sales 120.00 and Net sales 80.00

#### Scenario: Pending refund

- **WHEN** a refund on a counted order has the status `pending`, `cancelled` or `failed`
- **THEN** Net sales does not change

#### Scenario: Order in another currency

- **WHEN** a counted order was paid in a currency that is not the base currency
- **THEN** its base-currency amounts are used, and the stored base amounts of its refunds are used

#### Scenario: Home does not show the overview metrics

- **WHEN** a completed store opens Home
- **THEN** the page shows the Key numbers section and no "Products sold" card
