# omise-payment-gateway Specification

## Purpose

Defines how a store takes and refunds Omise card payments with Omise.js and the Charges API, so
that an order becomes paid only when Omise reports a successful, captured charge that matches the
order.

## Requirements

### Requirement: Merchant configures Omise keys

The system SHALL provide an online payment provider with the id `omise`. Its key settings SHALL be the
Public Key, the Secret Key, and an optional Webhook Secret. It SHALL also have the Sandbox Mode and
payment method settings. The system SHALL store the Secret Key with every character unchanged.
The system SHALL reject a Public Key or a Secret Key of the wrong type, and SHALL NOT read the test or
live mode from a key. The system SHALL read the supported currencies from the Omise account, and SHALL
allow every currency when the account cannot be read.

#### Scenario: Provider is registered

- **WHEN** the Omise plugin is active
- **THEN** the store's provider registry resolves the id `omise`
- **AND** the provider reports `is_offline` as `false`

#### Scenario: Keys are missing

- **WHEN** a customer starts a payment and a key setting is empty
- **THEN** the payment does not start
- **AND** the customer sees an error, and no call goes to Omise

#### Scenario: Test and live keys are mixed

- **WHEN** the merchant saves a test Public Key with a live Secret Key and Sandbox Mode on
- **THEN** the save fails because Omise reports a live account, not because of the key text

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

The system SHALL accept the card token or the source as a browser POST that holds the order UUID, the
attempt token, and the token or source ID. The system SHALL require the attempt token to equal the
stored one with `hash_equals` before any call to Omise. The system SHALL create the charge with the
order amount, the order currency, `capture` on, a `return_uri` on the webhook URL, a `ref_id` that is
unique for the attempt, a per-charge webhook endpoint when the webhook URL is HTTPS, and metadata with
the order ID and the attempt token. The system SHALL store the charge ID on the order and SHALL send
the shopper to `authorize_uri` when it is present.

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
- **AND** a critical log entry is written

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

- **WHEN** the event is not a charge event and not `refund.create`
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

### Requirement: No scheduled checks

The system SHALL NOT schedule a job to check a payment or a refund. The webhook and the browser
return update a payment, and the webhook completes a refund.

#### Scenario: Return is lost

- **WHEN** the shopper never returns and the charge succeeds in Omise
- **THEN** the webhook settles the order

### Requirement: Admin refunds go to Omise

The system SHALL send an admin refund to `POST /charges/{id}/refunds` with the refund amount in the
smallest currency unit and metadata that holds the refund row ID. The system SHALL store the Omise
refund ID on the refund row and keep the row pending. On a `refund.create` event, the system SHALL read
the refund from Omise and complete the row when Omise reports it `closed`. When the result is unknown, the system SHALL look for a
refund with the same metadata before it throws. A refund that Omise rejects SHALL throw with the
Omise message.

#### Scenario: Full or partial refund

- **WHEN** an admin refunds an amount of a paid order
- **THEN** Omise receives that amount
- **AND** the refund row stays pending with the Omise refund ID

#### Scenario: Refund webhook completes the row

- **WHEN** a `refund.create` event names a refund that is `closed` in Omise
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

### Requirement: Sandbox Mode matches the Omise account

The system SHALL provide a Sandbox Mode setting that is off by default. It SHALL decide whether the
account is in test or live mode from the answer of Omise, and SHALL NOT decide it from the text of a
key. With Sandbox Mode on, the system SHALL start a payment only when Omise reports that the account
is not live. With Sandbox Mode off, the system SHALL NOT start a payment when Omise reports a test
account. A payment that already started SHALL still be confirmed and refunded.

#### Scenario: Sandbox Mode with a test account

- **WHEN** Sandbox Mode is on and Omise reports a test account
- **THEN** the payment starts

#### Scenario: Sandbox Mode with a live account

- **WHEN** Sandbox Mode is on and Omise reports a live account
- **THEN** the save fails with a validation message
- **AND** no payment starts

#### Scenario: Live mode with a test account

- **WHEN** Sandbox Mode is off and Omise reports a test account
- **THEN** the save fails with a validation message
- **AND** no payment starts

#### Scenario: Omise cannot be reached in Sandbox Mode

- **WHEN** Sandbox Mode is on and the account cannot be read
- **THEN** no payment starts

#### Scenario: Omise cannot be reached in live mode

- **WHEN** Sandbox Mode is off and the account cannot be read
- **THEN** the payment starts

### Requirement: Merchant chooses the other payment methods

The system SHALL provide one option list setting that holds Google Pay, Apple Pay, GrabPay, TrueMoney
(app), ShopeePay (QR), Alipay CN, Alipay HK, GCash, DANA, KakaoPay, Touch 'n Go, Rabbit LINE Pay,
Boost, DuitNow Online Banking/Wallets, DuitNow QR, Malaysia FPX, Maybank QR, Krungsri, Bangkok
Bank, KBank, Krungthai, and SCB mobile banking, Installments, Konbini, Pay-easy, Online Banking
(Japan), PromptPay, PayNow, Atome, Atome QR, PayPay, ShopeePay (app), WeChat Pay, OCBC Digital, and
TrueMoney QR. The options SHALL be in groups. A method is on when it is in the list. A store
that has never saved the list SHALL start with PromptPay and TrueMoney (app). A saved empty list SHALL
stay empty. The system SHALL ignore a value that is not a known method. The Omise
payment form SHALL offer the card and the turned-on methods that the form supports, and no other.

#### Scenario: New installation

- **WHEN** the merchant opens the Omise settings for the first time
- **THEN** PromptPay and TrueMoney (app) are added, and no other method

#### Scenario: Merchant removes the default methods

- **WHEN** the merchant removes both default methods and saves
- **THEN** the list stays empty

#### Scenario: No method is turned on

- **WHEN** a customer starts a payment and the list is empty
- **THEN** the form offers the card only

#### Scenario: Methods are turned on

- **WHEN** GrabPay and Google Pay are on
- **THEN** the form offers the card, GrabPay, and Google Pay

#### Scenario: Google Pay merchant ID

- **WHEN** Google Pay is on and a Google Pay merchant ID is set
- **THEN** the form receives that merchant ID

#### Scenario: Unknown value

- **WHEN** a save holds a value that is not a known method, or the same method two times
- **THEN** the stored list holds each known method one time and nothing else

### Requirement: Wallet settings show only while the wallet is on

The payment settings form SHALL show the Google Pay merchant ID as a field of the Google Pay option,
and the Apple Pay merchant ID, certificate, and private key as required fields of the Apple Pay
option. It SHALL show them only while that option is added. A hidden value SHALL be kept when the
merchant saves.

#### Scenario: Switch is off

- **WHEN** Google Pay is not added
- **THEN** the form does not show the Google Pay merchant ID

#### Scenario: Switch is turned on

- **WHEN** the merchant adds Apple Pay
- **THEN** the merchant ID, certificate, and private key fields show under it, before any save

#### Scenario: Switch is turned off again

- **WHEN** the merchant removes an option, saves, and adds it later
- **THEN** the fields hold the saved values

### Requirement: A source payment is charged only for a turned-on method

When the form returns a source, the system SHALL read the source from Omise before it creates a
charge. It SHALL create the charge only when the source type is a turned-on method and the source
amount and currency equal the order. It SHALL send the shopper to `authorize_uri`, and SHALL settle
the order only through the confirmation path.

#### Scenario: Redirect method

- **WHEN** the shopper picks a turned-on redirect method
- **THEN** a charge is created from the source
- **AND** the browser goes to `authorize_uri`

#### Scenario: Method is turned off

- **WHEN** a submission holds a source of a method that is off
- **THEN** no charge is created
- **AND** the browser goes to the failed page

#### Scenario: Source amount differs

- **WHEN** the source amount or currency differs from the order
- **THEN** no charge is created

#### Scenario: Source cannot be read

- **WHEN** Omise gives no result for the source
- **THEN** no charge is created
- **AND** the browser goes to the failed page

### Requirement: Installment and Japanese payments

The system SHALL accept a source of an installment type only when Installments is on, and an
`econtext` source only when Konbini, Pay-easy, or Online Banking is on. The same amount and currency
check as for other sources SHALL apply. A payment that the customer completes later SHALL leave the
order unpaid until Omise reports the charge successful.

#### Scenario: Installment source

- **WHEN** Installments is on and the form returns an `installment_kbank` source that matches the order
- **THEN** a charge is created and the browser goes to `authorize_uri`

#### Scenario: Convenience store payment is not yet paid

- **WHEN** the charge of an `econtext` source is pending
- **THEN** the order stays unpaid
- **AND** a later webhook for the successful charge marks it paid

### Requirement: QR payments show in a popup

For PromptPay, PayNow, Atome QR, and TrueMoney QR, the system SHALL show the QR code of the charge
in a popup on the checkout page. The popup SHALL check the payment while it is open and SHALL send
the shopper to the success page when the charge is paid, and to the failed page when it fails or
expires. A status request SHALL require the private attempt token of the order. The popup SHALL NOT
decide the order state: the order is paid only through the confirmation path.

#### Scenario: Shopper pays the QR code

- **WHEN** the popup is open and Omise reports the charge successful
- **THEN** the order settles
- **AND** the browser goes to the success page

#### Scenario: QR code expires

- **WHEN** Omise reports the charge expired
- **THEN** the browser goes to the failed page

#### Scenario: Shopper closes the popup

- **WHEN** the shopper closes the popup before the payment
- **THEN** the browser goes to the failed page and the order stays as it is
- **AND** a later webhook for a successful charge still marks it paid

#### Scenario: Status request without the attempt token

- **WHEN** a status request has no attempt token or a wrong one
- **THEN** it returns no order information

### Requirement: Methods outside the Omise form are separate checkout options

For Atome, Atome QR, PayPay, ShopeePay (app), WeChat Pay, OCBC Digital, and TrueMoney QR, each
turned-on method SHALL be its own payment option at checkout. It SHALL use the keys and Sandbox Mode
of the Omise settings, and SHALL be offered only when Omise is enabled, the method is on, and the
order currency fits the method. The server SHALL create the charge. Confirmation, webhooks, and
refunds SHALL work as for other Omise payments. These methods SHALL NOT appear in the payment
settings lists of the admin; their switches in the Omise settings are the only control.

#### Scenario: Payment settings list

- **WHEN** the PayPay setting is on and the merchant opens the payment settings
- **THEN** the list shows Omise and no PayPay row
- **AND** checkout offers PayPay for a JPY order

#### Scenario: Redirect option

- **WHEN** the shopper picks PayPay and places the order
- **THEN** the server creates a PayPay charge
- **AND** the browser goes to `authorize_uri`

#### Scenario: Method is off

- **WHEN** the PayPay setting is off
- **THEN** checkout does not offer PayPay

#### Scenario: Atome without a phone number

- **WHEN** the shopper picks Atome and the order has no phone number
- **THEN** no charge is created and the shopper sees why

#### Scenario: Refund

- **WHEN** the merchant refunds an order that was paid with such a method
- **THEN** the refund goes to its Omise charge

### Requirement: Apple Pay is offered only when it is set up

The system SHALL offer Apple Pay only when it is on, the merchant ID, the merchant identity
certificate, and the private key are set, and the server can send a client certificate. While Apple
Pay is on, the system SHALL reject a save when the private key does not match the certificate.

#### Scenario: Setup is incomplete

- **WHEN** Apple Pay is on and the certificate is empty
- **THEN** the form does not offer Apple Pay

#### Scenario: Key does not match

- **WHEN** Apple Pay is on and the merchant saves a private key of another certificate
- **THEN** the save fails with a validation message

#### Scenario: Apple Pay is off

- **WHEN** Apple Pay is off and the stored key does not match the certificate
- **THEN** the other settings save

### Requirement: Apple Pay merchant validation

The system SHALL provide an endpoint that gets a merchant session from Apple with the merchant
identity certificate and returns it to the payment form. It SHALL call only an `https` address on an
Apple Pay gateway host. It SHALL NOT keep a copy of the private key on disk after the request, and
SHALL NOT write the certificate or the key to a log or a response.

#### Scenario: Valid request

- **WHEN** the form sends a validation address on an Apple Pay gateway host
- **THEN** the endpoint returns the merchant session from Apple

#### Scenario: Other host

- **WHEN** the validation address is not an Apple Pay gateway host
- **THEN** no request is sent and the endpoint returns an error

#### Scenario: Apple refuses

- **WHEN** the request to Apple fails
- **THEN** the endpoint returns an error
- **AND** the temporary certificate files are deleted
