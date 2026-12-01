# amazon-pay-payment-gateway Specification

## Purpose
Defines how a store takes and refunds Amazon Pay payments through the Amazon Pay hosted checkout,
so that an order becomes paid only when Amazon Pay confirms a captured charge that matches the order.
## Requirements

### Requirement: Merchant configures Amazon Pay credentials, region and environment

The system SHALL provide an online payment provider with the id `amazon-pay`. Its settings SHALL be
the Region (US, UK, EU or JP), Merchant ID, Store ID, Public Key ID, Private Key, and a Sandbox Mode
flag. A missing Sandbox Mode value SHALL be treated as enabled, so that no live call occurs before
the merchant turns it off.

#### Scenario: Provider is registered

- **WHEN** the Amazon Pay plugin is active
- **THEN** the store's provider registry resolves the id `amazon-pay`
- **AND** the provider reports `is_offline` as `false`

#### Scenario: Credentials are missing

- **WHEN** a customer starts a payment and a credential setting is empty
- **THEN** the payment does not start, no call goes to Amazon Pay, and the reason is logged

#### Scenario: Sandbox Mode has no saved value

- **WHEN** a request is built and the Sandbox Mode setting has no saved value
- **THEN** the request uses the Amazon Pay sandbox environment

### Requirement: Private key is accepted as pasted and checked on save

The system SHALL accept a PEM private key (PKCS#1 or PKCS#8) pasted into a single-line field, with
or without its line breaks, and SHALL store a valid PEM key. The system SHALL reject a key that
cannot be read as an RSA private key when the settings are saved, and SHALL NOT change the saved key
in that case.

#### Scenario: Key pasted without line breaks

- **WHEN** the merchant saves a PKCS#8 key whose line breaks the browser removed
- **THEN** the saved key is a valid PEM key that signs requests

#### Scenario: Invalid key

- **WHEN** the merchant saves text that is not an RSA private key
- **THEN** the save fails with a validation error that names the Private Key field
- **AND** the previously saved key does not change

### Requirement: Key environment matches Sandbox Mode

When the Public Key ID starts with `SANDBOX-` or `LIVE-`, the system SHALL reject settings where that
prefix does not match Sandbox Mode, so a sandbox key is never used in live mode or the reverse.

#### Scenario: Sandbox key with Sandbox Mode off

- **WHEN** the merchant saves a Public Key ID that starts with `SANDBOX-` and turns Sandbox Mode off
- **THEN** the save fails with a validation error

### Requirement: Secrets do not reach logs, errors or the storefront

The system SHALL NOT write the Private Key, a request signature, or an authorization header to a log
entry, an order note, an error message, or any storefront output.

#### Scenario: A signed request fails

- **WHEN** an Amazon Pay request fails
- **THEN** the log entry and the error message hold no private key, signature or authorization header

### Requirement: Requests are signed with the Amazon Pay V2 algorithm

The system SHALL sign every Amazon Pay API request with `AMZN-PAY-RSASSA-PSS-V2` (RSASSA-PSS, SHA-256,
MGF1 SHA-256, salt length 32) over the canonical request, and SHALL send the request to the host of
the configured region.

#### Scenario: Signature verifies with the public key

- **WHEN** the system signs a canonical request with a test key
- **THEN** the signature verifies with the matching public key as RSASSA-PSS with salt length 32

#### Scenario: Region selects the host

- **WHEN** the Region is EU
- **THEN** API requests go to `pay-api.amazon.eu` with the region header `eu`

### Requirement: Accepted currencies follow the merchant region

The system SHALL declare `USD` as the only currency for the US region, `JPY` for the JP region, and
the Amazon Pay multi-currency list (AUD, GBP, DKK, EUR, HKD, JPY, NZD, NOK, ZAR, SEK, CHF, USD) for
the UK and EU regions. The system SHALL reject a payment for an existing order in another currency
before it calls Amazon Pay.

#### Scenario: US store order in EUR

- **WHEN** a customer places an order in EUR with Amazon Pay and the Region is US
- **THEN** the customer sees an error that says Amazon Pay accepts only USD
- **AND** no order is created

### Requirement: Amounts are sent at the currency's own scale

The system SHALL send each amount as a decimal string with the number of decimals of its currency,
so a JPY amount has no decimals and a USD amount has two.

#### Scenario: JPY order

- **WHEN** a customer pays an order of 1000 JPY
- **THEN** Amazon Pay receives the amount `1000` with the currency `JPY`

### Requirement: Starting a payment opens the Amazon Pay hosted checkout

The system SHALL start a payment with a checkout payload, signed by the server, for one capture of the
order total in the order currency, with the order UUID as the merchant reference, a new private
attempt token, and return URLs on the store. It SHALL store the attempt token on the order, and SHALL
send the customer to Amazon Pay with the regional Amazon Pay script.

#### Scenario: Payment starts

- **WHEN** a customer pays for an order of 25.00 USD with Amazon Pay
- **THEN** the checkout response contains the regional Amazon Pay script and a signed payload for
  `25.00` `USD` with the order UUID as the merchant reference
- **AND** the order stores the attempt token, the amount and the currency
- **AND** the payload holds no private key

#### Scenario: Gateway is disabled

- **WHEN** payment starts and Amazon Pay is disabled
- **THEN** the payment does not start and no call goes to Amazon Pay

### Requirement: An order becomes paid only on a confirmed matching capture

The system SHALL mark an order paid only when Amazon Pay, in a server-to-server response, reports a
`Captured` charge whose captured amount and currency equal the order total and currency, and whose
checkout session carries the order's reference and stored attempt token. It SHALL record the charge
id as the transaction id, and SHALL apply these order changes in one transaction under the order lock.

#### Scenario: Successful payment

- **WHEN** the customer returns with a checkout session id, Complete Checkout Session reports
  `Completed`, and Get Charge reports `Captured` for the exact order total
- **THEN** the order is marked as paid with the charge id as its transaction id
- **AND** the customer is redirected to the checkout success page

#### Scenario: Captured amount does not match

- **WHEN** Amazon Pay reports a captured charge for an amount or currency that differs from the order
- **THEN** the order is not marked as paid
- **AND** the order is put on hold where its status allows it, and the mismatch is logged

#### Scenario: Session belongs to another attempt

- **WHEN** the return carries a checkout session whose attempt token differs from the token stored on
  the order
- **THEN** Complete Checkout Session is not called and the order does not change

### Requirement: Repeated or parallel confirmations settle once

The system SHALL treat a repeated return, a parallel return, and a scheduled check for one payment as
one settlement. An order that is already paid SHALL NOT be paid again, and its payment activity SHALL
be recorded once.

#### Scenario: Return is reloaded after payment

- **WHEN** the customer reloads the return URL for an order that is already paid
- **THEN** the order stays paid with one payment activity
- **AND** the customer is redirected to the checkout success page

### Requirement: The session amount is checked before completion

The system SHALL compare the checkout session's charge amount and currency with the order before it
calls Complete Checkout Session, and SHALL NOT complete a session that does not match.

#### Scenario: Session amount differs

- **WHEN** the checkout session reports an amount that differs from the order total
- **THEN** Complete Checkout Session is not called
- **AND** the order is put on hold and the mismatch is logged

### Requirement: Declined and cancelled payments leave no paid order

The system SHALL mark the payment as failed only when Amazon Pay, in a server-to-server response,
reports a declined or Amazon-cancelled session or charge. A buyer cancel or an expired session SHALL
leave the payment status unchanged. In both cases the customer SHALL go to the checkout failed page.

#### Scenario: Payment is declined

- **WHEN** the customer returns and Amazon Pay reports the session `Canceled` with reason `Declined`
- **THEN** the order payment is marked as failed
- **AND** the customer is redirected to the checkout failed page

#### Scenario: Buyer cancels on the Amazon Pay page

- **WHEN** the customer cancels on the Amazon Pay page and returns to the cancel URL
- **THEN** the order payment status does not change
- **AND** the customer is redirected to the checkout failed page

### Requirement: An unclear result is checked later

When Amazon Pay gives no clear result while a payment is confirmed, the system SHALL send the customer
to the checkout success page, SHALL leave the order unchanged, and SHALL schedule checks of that
checkout session until it is settled, failed, or the checks end.

#### Scenario: Complete Checkout Session times out

- **WHEN** Complete Checkout Session gives no clear result
- **THEN** the order does not change and the customer goes to the checkout success page
- **AND** a check of that checkout session is scheduled

#### Scenario: A later check finds the capture

- **WHEN** a scheduled check finds a `Captured` charge that matches the order
- **THEN** the order is marked as paid

### Requirement: Refunds are sent to Amazon Pay and completed later

The system SHALL send an admin refund to Amazon Pay for the refund amount in the order currency, with
an idempotency key that is the same when the admin repeats a refund after an unclear result. It SHALL
keep an accepted refund pending, and SHALL complete or cancel it when Amazon Pay reports `Refunded`
or `Declined`.

#### Scenario: Refund is accepted

- **WHEN** an admin refunds 10.00 USD of a paid Amazon Pay order and Amazon Pay answers
  `RefundInitiated`
- **THEN** the refund is pending with the Amazon Pay refund id
- **AND** a refund check is scheduled

#### Scenario: Refund check finds the refund done

- **WHEN** a refund check gets `Refunded` for a pending refund
- **THEN** the refund is completed

#### Scenario: Amazon Pay rejects the refund

- **WHEN** Amazon Pay rejects the refund request
- **THEN** the admin sees the Amazon Pay reason and no refund is recorded

### Requirement: Notifications are verified and used only as a hint

The system SHALL accept Amazon Pay notifications at the provider webhook URL, SHALL verify their AWS
SNS signature with a certificate from an Amazon SNS host, and SHALL reject a notification that fails
verification. A verified notification SHALL only trigger the same server-to-server check of the
charge or refund that it names.

#### Scenario: Verified refund notification

- **WHEN** a verified notification names a refund of a pending Amazon Pay refund
- **THEN** the system checks that refund with Amazon Pay and updates it from the answer

#### Scenario: Forged notification

- **WHEN** a notification has an invalid signature or a certificate URL outside Amazon SNS
- **THEN** the request is rejected with a client error
- **AND** no call goes to Amazon Pay and no order or refund changes
