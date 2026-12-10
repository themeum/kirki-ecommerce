## Purpose

Defines how a store takes and refunds Omise card payments with Omise.js and the Charges API, so
that an order becomes paid only when Omise reports a successful, captured charge that matches the
order.

## ADDED Requirements

### Requirement: Merchant configures Omise keys

The system SHALL provide an online payment provider with the id `omise`. Its settings SHALL be the
Public Key, the Secret Key, and an optional Webhook Secret. The system SHALL store the Secret Key with every character unchanged.
The system SHALL reject a save when one key is a test key and the other is a live key, and SHALL
treat a key that holds `_test_` as a test key. The system SHALL read the supported currencies from
the Omise account, and SHALL allow every currency when the account cannot be read.

#### Scenario: Provider is registered

- **WHEN** the Omise plugin is active
- **THEN** the store's provider registry resolves the id `omise`
- **AND** the provider reports `is_offline` as `false`

#### Scenario: Keys are missing

- **WHEN** a customer starts a payment and a key setting is empty
- **THEN** the payment does not start
- **AND** the customer sees an error, and no call goes to Omise

#### Scenario: Test and live keys are mixed

- **WHEN** the merchant saves a test Public Key with a live Secret Key
- **THEN** the save fails with a validation message

#### Scenario: Account currencies

- **WHEN** the Omise account reports its supported currencies
- **THEN** the provider accepts only those currencies
- **AND** the result is cached, and a failed read is cached for a shorter time

### Requirement: Credentials do not reach logs or errors

The system SHALL NOT write the Secret Key, a card token, or a request that holds them to a log
entry, an order note, or an error message.

#### Scenario: A charge call fails

- **WHEN** a call to Omise fails
- **THEN** the log entry and the error message do not hold the Secret Key or the card token

### Requirement: Starting a payment shows the Omise.js card form

The system SHALL, on order placement, store a new random attempt token on the order and return
markup that loads Omise.js and opens the Omise card form with the Public Key, the order amount in
the smallest currency unit, and the order currency. The system SHALL NOT receive card data. When
the shopper closes the form, the system SHALL send the shopper to the failed-payment page.

#### Scenario: Payment starts

- **WHEN** a customer places an order that uses Omise
- **THEN** the order stores the attempt token, the amount, and the currency
- **AND** the page loads `https://cdn.omise.co/omise.js` and opens the card form

#### Scenario: Shopper closes the form

- **WHEN** the shopper closes the card form with no token
- **THEN** the browser goes to the failed-payment page of the order
- **AND** the order does not change

### Requirement: Card submission creates the charge on the server

The system SHALL accept the card token as a browser POST that holds the order UUID, the attempt
token, and the card token. The system SHALL require the attempt token to equal the stored one with
`hash_equals` before any call to Omise. The system SHALL create the charge with the order amount,
the order currency, `capture` on, a `return_uri` on the webhook URL, a `ref_id` that is unique for
the attempt, a per-charge webhook endpoint when the webhook URL is HTTPS, and metadata with the order
ID and the attempt token. The system SHALL store the charge ID on the order and SHALL send the
shopper to `authorize_uri` when it is present.

#### Scenario: Charge needs 3-D Secure

- **WHEN** Omise returns a pending charge with `authorize_uri`
- **THEN** the system stores the charge ID on the order
- **AND** the browser goes to `authorize_uri` with a 303 redirect

#### Scenario: Charge succeeds at once

- **WHEN** Omise returns a successful, paid charge
- **THEN** the order settles through the confirmation path
- **AND** the browser goes to the success page

#### Scenario: Attempt token does not match

- **WHEN** a card submission has an attempt token that differs from the stored one
- **THEN** no call goes to Omise
- **AND** the browser goes to the store home page

### Requirement: An order is paid only after Omise confirms the charge

The system SHALL mark an order paid only after `GET /charges/{id}` shows `status` `successful` and
`paid` true, the charge metadata attempt token equals the stored one, and the charge amount and
currency equal the order. The card submission, the customer return, the webhook, and the payment
check SHALL all use this one path. The path SHALL make every Omise call before it takes the order
lock, and SHALL re-read the order under the lock.

#### Scenario: Charge matches the order

- **WHEN** the charge is successful and its amount and currency match the order
- **THEN** the order gets the charge ID as the transaction ID
- **AND** the order becomes paid

#### Scenario: Amount or currency differs

- **WHEN** the charge amount or currency differs from the order
- **THEN** the order goes on hold once
- **AND** a critical log entry holds the expected and the received values

#### Scenario: Order is settled already

- **WHEN** the order is paid, refunding, or refunded
- **THEN** the order does not change
- **AND** a different charge ID gives a critical log entry about a double payment

#### Scenario: Order is cancelled

- **WHEN** the order is cancelled and a charge is successful
- **THEN** the order does not change
- **AND** a critical log entry tells the merchant to refund it in Omise

#### Scenario: Two confirmations arrive together

- **WHEN** a return and a webhook confirm the same charge at the same time
- **THEN** the order settles one time

### Requirement: Customer return is confirmed with a server query

The system SHALL handle the GET return from `authorize_uri` by finding the order from the order UUID,
reading the stored charge ID, and confirming the charge. The system SHALL send the shopper with a
303 redirect to the success page when the order is paid or the result is unknown, and to the failed
page when the charge failed or expired. The system SHALL catch every error on this path and still
redirect.

#### Scenario: 3-D Secure succeeds

- **WHEN** the shopper returns and the charge is successful
- **THEN** the order is paid and the browser goes to the success page

#### Scenario: Charge is still pending

- **WHEN** the shopper returns and the charge is still pending
- **THEN** the browser goes to the success page
- **AND** a payment check is scheduled and a critical log entry is written

#### Scenario: Charge failed

- **WHEN** the shopper returns and the charge status is `failed` or `expired`
- **THEN** the order is marked failed unless it is settled
- **AND** the browser goes to the failed page

#### Scenario: No matching order

- **WHEN** the return has an unknown order UUID, or the order has no stored charge ID
- **THEN** no call goes to Omise
- **AND** the browser goes to the store home page

### Requirement: Webhook is a hint that a server query confirms

The system SHALL accept a POST to the webhook URL without a return argument as an Omise event. The
system SHALL read only the event key and the charge ID from it, SHALL find the order from the
retrieved charge metadata, and SHALL confirm the charge as in the confirmation requirement. The
system SHALL return true for an event it does not handle on purpose, and for a charge that matches
no order. The system SHALL return false only when a retry can help.

#### Scenario: charge.complete arrives

- **WHEN** a `charge.complete` event names a charge that is successful in Omise
- **THEN** the matching order is paid

#### Scenario: Forged event

- **WHEN** an event names a charge that is not successful in Omise, or a charge of another order
- **THEN** no order is paid, and no order is failed by the event alone

#### Scenario: Event is not handled

- **WHEN** the event is `refund.create` or another unhandled event
- **THEN** the system answers true and changes nothing

### Requirement: Unknown charge result is not treated as failure

The system SHALL treat a timeout, a connection error, a 5xx answer, or a body that is not JSON as an
unknown result. On an unknown result for charge creation, the system SHALL send the shopper to the
success page, SHALL write a critical log entry with the `ref_id`, and SHALL NOT mark the order
failed.

#### Scenario: Charge creation times out

- **WHEN** the charge call times out
- **THEN** the shopper goes to the success page
- **AND** the log tells the merchant to check the Omise dashboard for the `ref_id`
- **AND** the order is not marked failed

#### Scenario: Charge creation is rejected

- **WHEN** Omise rejects the charge with an error object
- **THEN** the order is marked failed unless it is settled
- **AND** the shopper goes to the failed page

### Requirement: Optional webhook signature check

When the merchant sets a Webhook Secret, the system SHALL accept a webhook only if one value of the
`Omise-Signature` header equals the HMAC-SHA256 of `<Omise-Signature-Timestamp>.<raw body>` made with the
Base64-decoded secret. The system SHALL reject a Webhook Secret that is not Base64. Without a Webhook
Secret, the system SHALL accept the event and read the charge from Omise.

#### Scenario: Signature does not match

- **WHEN** a Webhook Secret is set and the signature is missing or wrong
- **THEN** the webhook is rejected and no charge is read

#### Scenario: Secret rotation

- **WHEN** the header holds two signatures and one matches
- **THEN** the webhook is accepted

### Requirement: One delayed check recovers a lost return or webhook

The Omise docs do not guarantee that a webhook is delivered again after a failure, and Omise sends no
`charge.complete` event for a card charge without 3-D Secure. So the webhook is the main signal, and the
system SHALL schedule one payment check job, 1 hour after a charge is stored. A check SHALL stop when the order is settled or
the charge is not the stored one. A queue error SHALL NOT stop the payment.

#### Scenario: Return is lost

- **WHEN** the shopper never returns and the charge succeeds in Omise
- **THEN** a scheduled check settles the order

#### Scenario: Charge is still pending at the check

- **WHEN** the check runs and the charge is still pending
- **THEN** a warning log entry tells the merchant to check the Omise dashboard
- **AND** no more checks run

### Requirement: Admin refunds go to Omise

The system SHALL send an admin refund to `POST /charges/{id}/refunds` with the refund amount in the
smallest currency unit and metadata that holds the refund row ID. The system SHALL store the Omise
refund ID on the refund row and keep the row pending. A scheduled refund check SHALL complete the row
when Omise reports the refund `closed`. When the result is unknown, the system SHALL look for a
refund with the same metadata before it throws. A refund that Omise rejects SHALL throw with the
Omise message.

#### Scenario: Full or partial refund

- **WHEN** an admin refunds an amount of a paid order
- **THEN** Omise receives that amount
- **AND** the refund row stays pending with the Omise refund ID

#### Scenario: Refund check completes the row

- **WHEN** the refund check finds the refund `closed`
- **THEN** the refund row becomes completed one time

#### Scenario: Refund is rejected

- **WHEN** Omise rejects the refund
- **THEN** the refund throws with the Omise message and the core removes the row

#### Scenario: Refund result is unknown

- **WHEN** the refund call times out and no refund with the row ID is found
- **THEN** the refund throws a message that tells the admin to check the Omise dashboard before a retry

#### Scenario: Order has no transaction ID

- **WHEN** the order has no stored transaction ID
- **THEN** core does not call `refund()`
