# Spec Delta

## ADDED Requirements

### Requirement: A late payment message does not change a refunded order

When an order is partially refunded or refunded, a gateway message that reports
its payment as paid, unpaid or failed SHALL NOT change the payment status, the
order status or the payment time, and SHALL NOT add a payment entry to the
timeline or send an email. This SHALL also hold for gateway add-ons that do not
know the status `partially_refunded`.

#### Scenario: Repeated paid message after a partial refund

- **WHEN** a gateway sends its "payment succeeded" message again for a partially refunded order
- **THEN** the order stays partially refunded, its payment time does not change, and the timeline has one payment entry

#### Scenario: Late failure message

- **WHEN** a gateway reports a failed payment attempt for a refunded order
- **THEN** the order stays refunded and no payment-failed email is sent
