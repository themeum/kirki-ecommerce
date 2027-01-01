# afterpay-payment-gateway Specification

## Purpose

Defines how a store takes and refunds Afterpay (Australia, New Zealand, Canada) and Cash App
Afterpay (United States) payments through the Afterpay hosted checkout, so that an order becomes
paid only when Afterpay confirms an approved, captured payment that matches the order. Clearpay
(United Kingdom) is a separate add-on, defined in `clearpay-payment-gateway`.
## Requirements
### Requirement: Merchant configures Afterpay credentials, region and environment

The system SHALL provide an online payment provider with the id `afterpay`. Its settings SHALL be the
Region (Australia, New Zealand, Canada or United States), Merchant ID, Secret Key, and a Sandbox Mode
flag. The Region SHALL NOT offer the United Kingdom. There SHALL be no default Region. A missing
Sandbox Mode value SHALL be treated as enabled, so that no live call occurs before the merchant turns
it off.

#### Scenario: Provider is registered

- **WHEN** the Afterpay plugin is active
- **THEN** the store's provider registry resolves the id `afterpay`
- **AND** the provider reports `is_offline` as `false`

#### Scenario: United Kingdom is not a Region

- **WHEN** the merchant saves the Afterpay settings with the Region `GB`
- **THEN** the save fails with a validation error that names the Region field
- **AND** the previously saved settings do not change

#### Scenario: Sandbox Mode has no saved value

- **WHEN** a request is built and the Sandbox Mode setting has no saved value
- **THEN** the request goes to the Afterpay sandbox host

#### Scenario: United States uses the same hosts

- **WHEN** the Region is United States
- **THEN** requests go to the same Afterpay sandbox or live host as every other Region
- **AND** the request uses the same authentication as every other Region

#### Scenario: Credentials are missing

- **WHEN** a customer starts a payment and the Merchant ID or the Secret Key is empty
- **THEN** the payment does not start, no call goes to Afterpay, and the reason is logged

#### Scenario: Clearpay plugin is active at the same time

- **WHEN** the Afterpay plugin and the Clearpay plugin are both active
- **THEN** each provider reads and saves only its own settings
- **AND** a customer return to one provider changes no order that the other provider started

### Requirement: Region sets the currency and the brand name

The system SHALL accept only the currency of the selected Region: AUD for Australia, NZD for New
Zealand, CAD for Canada, and USD for the United States. When no Region is selected, the system SHALL
accept AUD, NZD, CAD and USD. The system SHALL NOT accept GBP. The provider title that the shopper
sees SHALL be "Cash App Afterpay" for the United States, and "Afterpay" for Australia, New Zealand,
Canada, and when no Region is selected. The provider SHALL NOT show the name or the logo of Clearpay.

#### Scenario: UK region

- **WHEN** the saved Region value is `GB`
- **THEN** the provider acts as if no Region is selected
- **AND** the supported currencies do not include `GBP`
- **AND** the provider title is "Afterpay"

#### Scenario: US region

- **WHEN** the Region is United States
- **THEN** the supported currencies are exactly `USD`
- **AND** the provider title is "Cash App Afterpay"

#### Scenario: Australia region

- **WHEN** the Region is Australia
- **THEN** the supported currencies are exactly `AUD`
- **AND** the provider title is "Afterpay"

#### Scenario: No Region selected

- **WHEN** no Region is saved
- **THEN** the supported currencies are `AUD`, `NZD`, `CAD` and `USD`
- **AND** the provider title is "Afterpay"

#### Scenario: Order in another currency

- **WHEN** a customer starts a payment for an order whose currency is not the Region currency
- **THEN** the payment does not start and no call goes to Afterpay

#### Scenario: GBP order with no Region

- **WHEN** no Region is saved and a customer starts a payment for a GBP order
- **THEN** the payment does not start and no call goes to Afterpay

### Requirement: Credentials are checked when the settings are saved

When the merchant saves the settings with a Merchant ID and a Secret Key, the system SHALL ask
Afterpay for the merchant configuration in the selected environment. The save SHALL fail with a
validation error when Afterpay rejects the credentials, or when the merchant account currency is not
the Region currency. When Afterpay gives no clear answer, the save SHALL succeed and the problem SHALL
be logged.

#### Scenario: Wrong Secret Key

- **WHEN** the merchant saves a Secret Key that Afterpay rejects with HTTP 401
- **THEN** the save fails with a validation error that names the Secret Key field
- **AND** the previously saved settings do not change

#### Scenario: Account currency differs from the Region

- **WHEN** the merchant selects Canada and the account's configuration is in AUD
- **THEN** the save fails with a validation error that names the Region field

#### Scenario: Afterpay does not answer

- **WHEN** the configuration call times out during a save
- **THEN** the settings are saved and a warning is logged

### Requirement: Secrets do not reach logs, errors or the storefront

The system SHALL NOT write the Secret Key or an authorization header to a log entry, an order note,
an error message, the order payment metadata, or any storefront output.

#### Scenario: A request fails

- **WHEN** an Afterpay request fails with any outcome
- **THEN** the log entry and the error message hold no Secret Key and no authorization header

### Requirement: Order total is within the merchant's limits

Before a checkout starts, the system SHALL compare the order total with the merchant's minimum and
maximum amount from Afterpay. An order outside the limits (inclusive) SHALL NOT start a checkout, and
the reason SHALL be logged. When the limits cannot be read, the system SHALL let Afterpay decide when
the checkout is created.

#### Scenario: Total above the maximum

- **WHEN** the merchant maximum is 2000.00 AUD and the order total is 2500.00 AUD
- **THEN** no checkout is created and the reason is logged

#### Scenario: Limits unavailable

- **WHEN** the configuration call fails while a payment starts
- **THEN** the checkout is still requested from Afterpay

### Requirement: Payment starts on the Afterpay hosted page

When a customer places an order with Afterpay, the system SHALL create an Afterpay checkout with the
order total and currency, the order UUID as the merchant reference, the customer email, and confirm
and cancel URLs on the store, and SHALL send the customer to the `https` checkout URL that Afterpay
returns. The system SHALL store the checkout token, amount and currency on the order before the
redirect. No card or instalment data SHALL pass through the store.

#### Scenario: Checkout created

- **WHEN** Afterpay creates the checkout
- **THEN** the payment action is a redirect to Afterpay's checkout URL
- **AND** the order stores the checkout token, the amount and the currency

#### Scenario: Afterpay refuses the checkout

- **WHEN** Afterpay answers the create request with an error
- **THEN** the payment does not start, the Afterpay error code is logged, and the order stays unpaid

#### Scenario: Checkout URL is not https

- **WHEN** Afterpay returns a checkout URL that does not start with `https://`
- **THEN** the payment does not start

### Requirement: Order becomes paid only after a verified capture

The system SHALL mark an order paid only when a server call to Afterpay reports the payment
`APPROVED` for the checkout token that is stored on the order, and the payment amount and currency
equal the order total and currency. The `status` query value of a customer return SHALL NOT be proof
of payment. A return whose token does not equal the stored token SHALL make no Afterpay call and
SHALL change no order.

#### Scenario: Approved capture

- **WHEN** the customer returns with the stored token and Afterpay answers the capture with `APPROVED`
  for the order amount and currency
- **THEN** the order is marked paid, the Afterpay order ID is stored as the transaction ID, and the
  customer goes to the checkout success page

#### Scenario: Forged or stale token

- **WHEN** a return arrives with a token that does not equal the token stored on the order
- **THEN** no call goes to Afterpay, the order does not change, and a warning is logged

#### Scenario: Amount mismatch

- **WHEN** Afterpay reports an approved payment whose amount or currency differs from the order
- **THEN** the order is not marked paid, it is put on hold, a critical log entry holds the expected
  and received values, and the customer goes to the checkout success page

#### Scenario: Repeat return

- **WHEN** the customer loads the confirm URL again after the order is paid
- **THEN** the order does not change and the customer goes to the checkout success page

#### Scenario: Two confirmations at the same time

- **WHEN** the customer return and the scheduled check confirm the same payment at the same time
- **THEN** the order is marked paid once

#### Scenario: Capture on a cancelled order

- **WHEN** Afterpay approves a capture for an order that the store cancelled
- **THEN** the order is not marked paid and a critical log entry asks the merchant to refund it in the
  Afterpay Business Hub

### Requirement: Declined, cancelled and expired checkouts never become paid

The system SHALL mark the payment failed only when a server answer from Afterpay is final: a capture
answered `DECLINED`, or a token that Afterpay reports invalid or expired. A return to the cancel URL
SHALL change no order. Every customer return SHALL end in a redirect to the store.

#### Scenario: Declined capture

- **WHEN** Afterpay answers the capture with `DECLINED`
- **THEN** the order payment is marked failed and the customer goes to the checkout failed page

#### Scenario: Customer cancels

- **WHEN** the customer returns to the cancel URL
- **THEN** the order does not change and the customer goes to the checkout failed page

#### Scenario: Unclear capture result

- **WHEN** the capture call times out or Afterpay answers with HTTP 5xx
- **THEN** the order is not marked paid or failed, a scheduled check is queued, a critical log entry
  is written, and the customer goes to the checkout success page

#### Scenario: Unknown order

- **WHEN** a return names no order of this store
- **THEN** no call goes to Afterpay and the customer goes to the home page

### Requirement: Unclear payments are checked later

After an unclear capture result, the system SHALL check the payment with Afterpay at increasing
delays, and SHALL settle or fail the order from the server answer. Checks SHALL stop when the order is
settled, when the stored token changed, or after the last check, which logs a warning. A queue error
SHALL NOT stop the customer flow.

#### Scenario: Late approval

- **WHEN** a scheduled check finds an approved payment for the stored token
- **THEN** the order is settled by the same rules as a customer return

#### Scenario: Order already settled

- **WHEN** a scheduled check runs for an order that is already paid
- **THEN** no call goes to Afterpay

### Requirement: Admin refunds go to Afterpay once

When an admin refunds an Afterpay order, the system SHALL send a refund for the refund amount in the
order currency to Afterpay, for full and partial refunds. A repeat of the same refund after an unclear
answer SHALL use the same request identifier, so Afterpay does not refund twice. A refund that
Afterpay refuses or does not confirm SHALL stop the local refund with a clear error. A refund that
Afterpay accepts SHALL stay pending until a refund check finds it in the payment's refund list, and
SHALL then be completed.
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

