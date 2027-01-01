## MODIFIED Requirements

### Requirement: Admin refunds go to Afterpay once

When an admin refunds an Afterpay order, the system SHALL send a refund for the refund amount in the
order currency to Afterpay, for full and partial refunds. A repeat of the same refund after an unclear answer SHALL
use the same request identifier, so Afterpay does not refund twice. A refund that Afterpay refuses or
does not confirm SHALL stop the local refund with a clear error. A refund that Afterpay accepts SHALL
stay pending until a refund check finds it in the payment's refund list, and SHALL then be completed.
When the order stores its checkout token, the system SHALL read only the refunds that Afterpay
accepted, so that a pending or failed refund is never accepted or completed. When the order stores no
checkout token, the refund check SHALL read the payment's refund list by the Afterpay order ID, and
the system SHALL NOT accept a refund from that list after an unclear answer.

#### Scenario: Partial refund

- **WHEN** the admin refunds 10.00 of a 50.00 AUD Afterpay order
- **THEN** Afterpay receives a refund of `"10.00"` AUD for the Afterpay order ID
- **AND** the local refund stays pending until the refund check completes it

#### Scenario: Amount above the remaining amount

- **WHEN** Afterpay answers the refund with `invalid_amount`
- **THEN** the local refund is not created and the admin sees Afterpay's message

#### Scenario: Unclear refund result

- **WHEN** the refund call times out and the accepted refunds do not hold the request identifier
- **THEN** the local refund is not created and the admin sees a message that a repeat does not refund
  twice

#### Scenario: Unclear result of an accepted refund

- **WHEN** the refund call times out and the accepted refunds hold the request identifier
- **THEN** the local refund is created and stays pending until the refund check completes it

#### Scenario: Refund that is not accepted

- **WHEN** the refund check runs and the refund is pending or failed at Afterpay
- **THEN** the local refund stays pending

#### Scenario: Refund check of an order with no checkout token

- **WHEN** the refund check runs for an order that stores no checkout token and Afterpay lists the
  refund on the payment
- **THEN** the local refund is completed

#### Scenario: Unclear result on an order with no checkout token

- **WHEN** the refund call times out for an order that stores no checkout token
- **THEN** the local refund is not created

#### Scenario: Order has no Afterpay payment

- **WHEN** the order has no Afterpay transaction ID
- **THEN** no refund call goes to Afterpay
