## ADDED Requirements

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

The system SHALL provide one on/off setting for each of Google Pay, Apple Pay, GrabPay, TrueMoney
(app), ShopeePay (QR), Alipay CN, Alipay HK, GCash, DANA, KakaoPay, Touch 'n Go, Rabbit LINE Pay,
Boost, DuitNow Online Banking/Wallets, DuitNow QR, Malaysia FPX, Maybank QR, Krungsri, Bangkok
Bank, KBank, Krungthai, and SCB mobile banking, Installments, Konbini, Pay-easy, Online Banking
(Japan), PromptPay, PayNow, Atome, Atome QR, PayPay, ShopeePay (app), WeChat Pay, OCBC Digital, and
TrueMoney QR. Every setting SHALL be off by default. The Omise payment form SHALL offer the card and
the turned-on methods that the form supports, and no other.

#### Scenario: No method is turned on

- **WHEN** a customer starts a payment and every method setting is off
- **THEN** the form offers the card only

#### Scenario: Methods are turned on

- **WHEN** GrabPay and Google Pay are on
- **THEN** the form offers the card, GrabPay, and Google Pay

#### Scenario: Google Pay merchant ID

- **WHEN** Google Pay is on and a Google Pay merchant ID is set
- **THEN** the form receives that merchant ID

### Requirement: Wallet settings show only while the wallet is on

The payment settings form SHALL show the Google Pay merchant ID directly under the Google Pay switch,
and the Apple Pay merchant ID, certificate, and private key directly under the Apple Pay switch. It
SHALL show them only while that switch is on. A hidden value SHALL be kept when the merchant saves.

#### Scenario: Switch is off

- **WHEN** the Google Pay switch is off
- **THEN** the form does not show the Google Pay merchant ID

#### Scenario: Switch is turned on

- **WHEN** the merchant turns the Apple Pay switch on
- **THEN** the merchant ID, certificate, and private key fields show under it, before any save

#### Scenario: Switch is turned off again

- **WHEN** the merchant turns a switch off, saves, and turns it on later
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

## MODIFIED Requirements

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
