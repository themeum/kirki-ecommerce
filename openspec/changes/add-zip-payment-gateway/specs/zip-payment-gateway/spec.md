## Purpose

Defines how a store takes and refunds Zip payments in every country that the gateway supports, so
that an order becomes paid only when Zip itself reports an approved payment that matches the order.

## ADDED Requirements

### Requirement: Merchant configures Zip credentials

The system SHALL provide an online payment provider with the id `zip`. Its settings SHALL be the Zip
account type (the Zip Merchant API, or Zip US), a sandbox switch, and the credentials of the selected
account type: an API key for the Merchant API, and a merchant id and a secret key for Zip US. The
system SHALL store every credential with every character unchanged.

#### Scenario: Provider is registered

- **WHEN** the Zip plugin is active
- **THEN** the store's provider registry resolves the id `zip`
- **AND** the provider reports `is_offline` as `false`

#### Scenario: Credentials of the account type are missing

- **WHEN** a customer starts a payment and a credential that the selected account type needs is empty
- **THEN** the payment does not start
- **AND** the customer sees an error, a log entry records the reason, and no call goes to Zip

#### Scenario: Credentials of the other account type are not needed

- **WHEN** the account type is the Merchant API and only the API key is saved
- **THEN** the payment starts without a merchant id or a secret key

#### Scenario: Sandbox and live are separate

- **WHEN** the sandbox switch is on
- **THEN** every call goes to the Zip sandbox host of the selected account type

#### Scenario: Partial save

- **WHEN** the merchant saves only the sandbox switch
- **THEN** the save succeeds and the credentials keep their values

#### Scenario: Unknown account type

- **WHEN** a save names an account type that the plugin does not know
- **THEN** the save is refused with a validation error

### Requirement: Defaults keep a store on the sandbox and the Merchant API

A store that never saved the account type SHALL use the Merchant API. A missing sandbox value SHALL mean
sandbox, and no live call SHALL happen before the merchant turns the switch off.

#### Scenario: Account type never saved

- **WHEN** a store has saved only an API key
- **THEN** the payment uses the Merchant API

#### Scenario: Sandbox never saved

- **WHEN** the sandbox value was never saved
- **THEN** every call goes to the sandbox host

### Requirement: Credentials do not reach logs, errors or the storefront

The system SHALL NOT write an API key, a secret key, an `Authorization` header or a computed
signature to a log entry, an order note, an error message, or the storefront.

#### Scenario: An API call fails

- **WHEN** a Zip API call fails with any HTTP status or a connection error
- **THEN** the log entry and the error message do not hold a credential or a signature

### Requirement: Accepted currencies are those that Zip supports

For the Merchant API, the provider SHALL declare the currencies that Zip accepts with a whole-cent
amount: AED, AUD, CAD, CZK, GBP, MXN, NZD, PHP, PLN, SAR, USD and ZAR. It SHALL NOT declare a currency
with three decimals (BHD, KWD, OMR), because Zip rounds every amount to two decimals and the customer
would pay another total. For Zip US, the provider SHALL declare USD only. The currency of the order SHALL
decide the Zip region of the Merchant API.

#### Scenario: Supported currency

- **WHEN** the account type is the Merchant API and an order is in NZD
- **THEN** the checkout page lists Zip for it

#### Scenario: Unsupported currency

- **WHEN** an order is in KWD or JPY
- **THEN** the checkout page does not list Zip for it
- **AND** a payment that is started anyway does not call Zip

#### Scenario: Zip US takes USD only

- **WHEN** the account type is Zip US and an order is in AUD
- **THEN** the checkout page does not list Zip for it

#### Scenario: Account not set up for the currency

- **WHEN** Zip refuses to create a checkout because the account is not set up for the currency
- **THEN** the customer sees an error that names the currency, and a log entry records Zip's answer

### Requirement: Same payment rules in every region

The system SHALL use the same payment rules for every currency. The currency SHALL decide only which
Zip region receives the checkout.

#### Scenario: Same settlement rules

- **WHEN** an AUD order and a NZD order each receive a matching approved payment
- **THEN** each order becomes paid, with the Zip transaction id stored, by the same checks
- **AND** an amount or currency mismatch holds either order in the same way

### Requirement: Payment starts on the Zip page

The system SHALL start a payment only for an enabled provider, a supported currency and a saved API key.
It SHALL create the Zip checkout with an attempt reference that is new for each attempt, and send the
customer to the Zip page over HTTPS.

#### Scenario: Payment starts

- **WHEN** a customer places an order and pays with Zip
- **THEN** the customer goes to the Zip page
- **AND** the order holds the attempt reference, the amount and the currency that were sent

#### Scenario: Second attempt

- **WHEN** the customer starts a second payment for the same order
- **THEN** the new attempt has a new reference
- **AND** a return for the first attempt does not match the order

#### Scenario: Zip refuses the checkout

- **WHEN** Zip answers with a final error, for example an invalid email or an unsupported billing country
- **THEN** the customer sees Zip's message and a log entry records the reason

#### Scenario: Zip fails with no clear answer

- **WHEN** Zip answers a checkout request with a server error or no answer
- **THEN** the payment does not start, the customer sees an error, and no order data changes

### Requirement: Payment data sent to Zip and kept on the order

The system SHALL send the order total at two decimals, and the customer's name, email, phone and
billing address, with the billing, then shipping, then customer fallback. For the Merchant API it
SHALL cut each text value to Zip's limit. For every account type it SHALL send a country only as a
two-letter code. It SHALL store the attempt reference, the Zip session id (when Zip gives one before
the return), the amount and the currency on the order, and SHALL NOT store a secret.

#### Scenario: Billing address is empty

- **WHEN** the order has no billing address but has a shipping address
- **THEN** the shipping address fills the Zip address fields

#### Scenario: Long name

- **WHEN** a customer name is longer than the Merchant API allows
- **THEN** it is cut to the limit and the payment still starts

#### Scenario: Order data after the start

- **WHEN** a payment has started
- **THEN** the order holds the amount and currency that were sent, and no credential

### Requirement: Order is paid only after Zip confirms it

The system SHALL treat a browser return and a notification as hints. It SHALL mark an order paid only
after Zip's own API reports a checkout that is approved and a charge that is captured, whose reference equals the stored
attempt reference, and whose amount and currency equal the order. It SHALL make every Zip call before
it takes the order lock, and SHALL then read the order again under the lock.

#### Scenario: Matching approved payment

- **WHEN** Zip reports an approved payment for the stored attempt with the order's amount and currency
- **THEN** the order becomes paid and the Zip transaction id is stored on it

#### Scenario: Forged return

- **WHEN** a return names an attempt that does not match the stored one, or no order
- **THEN** no call goes to Zip and the order does not change
- **AND** the customer goes to the store home page or the failed page

#### Scenario: Amount differs

- **WHEN** Zip reports an amount or currency that differs from the order
- **THEN** the order is not paid, it goes on hold once, and a critical log entry names the expected and received values

#### Scenario: Zip needs a final charge step

- **WHEN** a Zip API requires the store to charge an approved checkout
- **THEN** the store calls the charge only after the approved amount equals the order, so no money moves for a mismatch

#### Scenario: Repeated confirmation

- **WHEN** the return, a notification and a scheduled check confirm the same payment
- **THEN** the order is settled once

#### Scenario: Second payment on a settled order

- **WHEN** Zip reports a different payment for an order that is already paid, refunding or refunded
- **THEN** the order does not change and a critical log entry asks for a check for a double payment

#### Scenario: Cancelled order

- **WHEN** Zip reports an approved payment for an order that the store cancelled
- **THEN** the order does not become paid and a critical log entry asks the merchant to refund it in Zip

#### Scenario: Signed amount

- **WHEN** Zip's status answer has no amount
- **THEN** the amount and the currency come from the signed return or callback
- **AND** an unsigned or wrongly signed message never settles an order

### Requirement: Return and notification never fail a real payment

The system SHALL change an order to failed only after Zip's own API reports a final failure for the
attempt, and never from an unconfirmed return or notification. A result that Zip cannot give SHALL
send the customer to the success page, with a critical log entry, because money may have moved.

#### Scenario: Forged failure on a paid order

- **WHEN** a failure return arrives for an order that is already paid
- **THEN** the order stays paid

#### Scenario: Declined by Zip

- **WHEN** the customer returns with a declined result, or Zip reports the order as declined or abandoned
- **THEN** the customer goes to the failed page
- **AND** the order does not become paid

#### Scenario: Customer leaves the Zip page

- **WHEN** the customer returns through the cancel address
- **THEN** the customer goes to the failed page and the order does not change

#### Scenario: Checkout expired

- **WHEN** Zip reports that the checkout of the stored attempt has expired and the order is not settled
- **THEN** the order becomes failed once

#### Scenario: Zip does not answer

- **WHEN** Zip gives no clear answer to a status call
- **THEN** the customer goes to the success page, a critical log entry is written, and the order does not change

### Requirement: Notifications are verified

Where a Zip API sends a notification, the system SHALL accept it only when its signature is valid, and
SHALL change an order only after Zip's own status answer confirms it. A notification that is valid but
needs no action (a refund, a void or a capture) SHALL be answered with success. A notification that
fails because Zip gave no clear answer SHALL be answered so that Zip sends it again. The Merchant API
sends no notification, so a request to the notification address SHALL change nothing for it.

#### Scenario: Valid authorization callback

- **WHEN** Zip posts a signed callback for an approved authorization of a stored attempt
- **THEN** the order is settled by the same checks as a return

#### Scenario: Bad signature

- **WHEN** a notification has a missing or wrong signature
- **THEN** it changes nothing and a warning is logged

#### Scenario: Notification for another operation

- **WHEN** Zip sends a notification for a refund, a void or a capture
- **THEN** the system answers success and changes nothing

#### Scenario: Zip does not confirm

- **WHEN** a valid callback arrives and Zip's status call gives no clear answer
- **THEN** the system answers so that Zip sends the callback again

#### Scenario: Merchant API request

- **WHEN** a POST arrives at the notification address and the account type is the Merchant API
- **THEN** the system answers success and no order changes

### Requirement: Lost returns are recovered by a scheduled check

For a Zip API that sends no notification, the system SHALL check the payment by schedule after an
attempt starts, until the order is settled, the attempt is replaced, or the checks end. A check SHALL
settle an approved checkout by the same rules as a return. After the last check, the system SHALL log a
warning. For a Zip API that sends a notification, the system SHALL NOT schedule payment checks.

#### Scenario: Return is lost

- **WHEN** the customer approves the payment but the browser never returns, and the account type is the Merchant API
- **THEN** a later scheduled check settles the order

#### Scenario: API with a notification

- **WHEN** the account type is Zip US
- **THEN** no payment check is scheduled

#### Scenario: Newer attempt

- **WHEN** a check runs for an attempt that is not the stored one
- **THEN** it stops and makes no Zip call
- **AND** the older checkout is never charged, so no money moves for it

#### Scenario: Queue error

- **WHEN** the queue cannot accept a check
- **THEN** the payment still starts, and a log entry records the error

### Requirement: Admin refunds go to Zip

The system SHALL send a full or partial refund to Zip with a reference that is the same for a repeat of
the same refund, so that a repeat after an unclear answer does not refund twice. It SHALL refuse a
refund for an order that has no Zip transaction id. It SHALL keep the refund pending until Zip's final
answer is recorded, and SHALL NOT complete it inside the refund call.

#### Scenario: Partial refund

- **WHEN** the merchant refunds part of a Zip order
- **THEN** Zip receives the refund amount at the currency's scale and the refund row stays pending until it is finished

#### Scenario: Zip refuses the refund

- **WHEN** Zip answers a refund with a final error
- **THEN** the refund is not created and the merchant sees Zip's message

#### Scenario: Unclear answer

- **WHEN** Zip gives no clear answer to a refund
- **THEN** the refund is not created, and the message tells the merchant to check Zip before a repeat

#### Scenario: Repeated finish

- **WHEN** two events finish the same refund
- **THEN** the refund is completed once

### Requirement: No setup in the Zip dashboard

The system SHALL send the return URL with each checkout, so the merchant sets no URL in Zip, and SHALL NOT
show a webhook URL in the admin dialog. The API key field SHALL say where to find the key.

#### Scenario: No webhook setup

- **WHEN** the merchant opens the Zip settings
- **THEN** no webhook URL is shown
