# Spec Delta

## MODIFIED Requirements

### Requirement: Returns

A **completed refund** SHALL be a refund with status `completed` on a sales
order. Its return date SHALL be the refund's `updated_at`, converted to the
request time zone. Its base amount SHALL be the `base_amount` stored on the
refund. Returns SHALL be one amount
per refund. They SHALL NOT be split into product, shipping and tax, and SHALL NOT
change Taxes or Shipping charges.

#### Scenario: Partial refund

- **WHEN** an order paid on Sep 3 has `base_total` 10000 and `invoiced_total` 9000, and a refund with `base_amount` 2000 and `invoiced_amount` 1800 completes on Sep 20
- **THEN** Returns on Sep 20 is 2000, and Gross sales on Sep 3 does not change

#### Scenario: Refund edited after completion

- **WHEN** a refund completed on Sep 20 is edited on Sep 25 and stays `completed`
- **THEN** its Returns amount moves to Sep 25

#### Scenario: Pending refund

- **WHEN** a refund has status `pending`, `cancelled` or `failed`
- **THEN** it does not count in Returns
