# paytabs-payment-gateway Specification

## Purpose
Defines how a store takes and refunds PayTabs payments through the hosted payment page, so
that an order becomes paid only when the PayTabs Query API confirms an authorised sale that
matches the order.

## Requirements

### Requirement: Merchant configures PayTabs credentials

The system SHALL provide an online payment provider with the id `paytabs`. Its settings SHALL
be the Region, the Profile ID, and the Server Key. The Region SHALL select the PayTabs host.
The system SHALL store the Server Key with every character unchanged, and SHALL NOT write it
to a log entry or an error message.

#### Scenario: Provider is registered

- **WHEN** the PayTabs plugin is active
- **THEN** the provider registry resolves the id `paytabs`
- **AND** the provider reports `is_offline` as `false`

#### Scenario: A setting is missing

- **WHEN** a customer starts a payment and the region, profile ID, or server key is empty
- **THEN** the payment does not start, and no call goes to PayTabs

### Requirement: Starting a payment redirects the customer to PayTabs

The system SHALL create a PayTabs sale with the order total, the order currency, and a new
cart ID that holds the order ID and a random part. It SHALL store the cart ID, the
transaction reference, the amount, and the currency on the order, and SHALL redirect the
customer to the HTTPS page URL that PayTabs returns.

#### Scenario: Payment starts

- **WHEN** a customer pays for an order of 100.00 SAR with PayTabs
- **THEN** PayTabs receives a sale request for 100.00 `SAR`
- **AND** the customer is redirected to the returned page

#### Scenario: PayTabs rejects the request

- **WHEN** PayTabs answers with an error
- **THEN** the system logs the reason and shows a payment error

### Requirement: An order is paid only after PayTabs confirms it

The system SHALL mark an order paid only when a query to PayTabs reports an authorised sale
with the stored cart ID, and the amount and currency equal the order. The system SHALL settle
one payment once.

#### Scenario: Confirmed payment

- **WHEN** the query reports status `A` with the order amount and currency
- **THEN** the order is paid and stores the transaction reference

#### Scenario: Amount differs

- **WHEN** the query reports status `A` with another amount or currency
- **THEN** the order is put on hold and is not paid

#### Scenario: Return and webhook arrive together

- **WHEN** both confirm the same transaction
- **THEN** the order is paid once

### Requirement: Customer returns to the store

The system SHALL accept the PayTabs browser POST and SHALL always redirect the customer to a
store page. It SHALL show the success page when the payment is confirmed, held, or has no
clear result, and the failed page when the payment failed.

#### Scenario: Successful return

- **WHEN** the customer returns after an authorised payment
- **THEN** the order is paid and the customer sees the success page

#### Scenario: Unknown cart ID

- **WHEN** a return names a cart ID that no order stores
- **THEN** no call goes to PayTabs and the customer is redirected to the home page

### Requirement: PayTabs webhooks are authenticated

The system SHALL accept a webhook only when its `Signature` header matches the raw body and
the server key.

#### Scenario: Valid webhook

- **WHEN** a signed webhook reports an authorised payment and the query confirms it
- **THEN** the order is paid and the system answers with success

#### Scenario: Bad signature

- **WHEN** the signature is missing or does not match
- **THEN** the system answers with a client error and the order does not change

#### Scenario: Query has no result

- **WHEN** the query for a signed webhook gives no clear result
- **THEN** the system answers with a client error, so PayTabs sends the webhook again

### Requirement: IPN is primary and the callback is the fallback

The system SHALL accept the PayTabs IPN in the Default Web and Basic Web formats, SHALL ask for
a callback with each payment and refund, and SHALL tell the merchant to set up the IPN. It SHALL
NOT run a scheduled check.

#### Scenario: IPN arrives

- **WHEN** a signed IPN in either format names an authorised payment and the query confirms it
- **THEN** the order is paid

#### Scenario: No IPN is set up

- **WHEN** only the callback of the payment request arrives
- **THEN** the order is confirmed in the same way

### Requirement: Held and failed payments

The system SHALL put an order on hold when PayTabs reports status `H`. It SHALL mark a payment
failed only when a query for the cart ID shows only final failures. A failure message SHALL
NOT change a settled order.

#### Scenario: Declined payment

- **WHEN** every transaction of the cart ID is declined, cancelled, expired, or in error
- **THEN** the payment is marked failed

#### Scenario: Customer retried and paid

- **WHEN** a declined message arrives and another transaction of the cart ID is authorised
- **THEN** the order is paid

#### Scenario: Forged failure on a paid order

- **WHEN** a failure return arrives for a paid order
- **THEN** the order stays paid

### Requirement: Merchant refunds a PayTabs payment

The system SHALL send a full or partial refund to PayTabs. An accepted refund SHALL stay
pending until a PayTabs webhook and a query confirm it. A refund that PayTabs does not accept
SHALL NOT be recorded.

#### Scenario: Refund accepted

- **WHEN** PayTabs accepts a refund
- **THEN** the refund is pending and stores the PayTabs refund reference

#### Scenario: Refund confirmed

- **WHEN** a signed webhook names a pending refund and the query reports status `A`
- **THEN** the refund is completed once

#### Scenario: Refund rejected

- **WHEN** PayTabs rejects the refund
- **THEN** the merchant sees the PayTabs message and no refund is recorded
