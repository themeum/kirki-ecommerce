# braintree-payment-gateway Specification

## Purpose

Defines how a store takes and refunds Braintree payments with every live Braintree method that the
merchant's account and the shopper's browser allow, so that an order becomes paid only when
Braintree confirms a matching captured or settled transaction.

## Requirements

### Requirement: Merchant configures Braintree credentials and environment

The system SHALL provide an online payment provider with the id `braintree`. Its settings SHALL be
the Public Key, the Private Key, an optional Google merchant ID and a Sandbox Mode flag. A missing
Sandbox Mode value SHALL be treated as enabled, so that no live call occurs before the merchant turns
it off. The Private Key SHALL NOT appear in any log entry, error message or storefront output.

#### Scenario: Provider is registered

- **WHEN** the Braintree plugin is active
- **THEN** the store's provider registry resolves the id `braintree`
- **AND** the provider reports `is_offline` as `false`

#### Scenario: Credentials are missing

- **WHEN** a customer starts a payment and a credential setting is empty
- **THEN** the payment does not start, no call goes to Braintree, and the reason is logged

#### Scenario: Sandbox Mode has no saved value

- **WHEN** a request is built and the Sandbox Mode setting has no saved value
- **THEN** the request goes to the Braintree sandbox environment

#### Scenario: Partial settings save

- **WHEN** the merchant saves only some of the settings
- **THEN** the save succeeds and the other saved values do not change

### Requirement: Accepted currencies come from the Braintree merchant accounts

The system SHALL declare as accepted the currencies of the active merchant accounts on the
Braintree account, and SHALL keep the list for 12 hours. When the lookup fails, the system SHALL
declare no restriction and SHALL try again after 5 minutes. Each payment SHALL use the active
merchant account of the order currency, and the default merchant account when it has that currency.

#### Scenario: Accounts in two currencies

- **WHEN** the Braintree account has active merchant accounts in USD and EUR
- **THEN** the provider accepts USD and EUR, and a EUR order uses the EUR merchant account

#### Scenario: Lookup fails

- **WHEN** Braintree does not answer the merchant account lookup
- **THEN** the provider declares no currency restriction
- **AND** the next lookup happens after 5 minutes

#### Scenario: No merchant account for the order currency

- **WHEN** a customer starts a payment in a currency that no active merchant account has
- **THEN** the payment does not start, and the reason is logged

### Requirement: The payment dialog shows only the methods that can work

When an order is placed with Braintree, the system SHALL show a payment dialog with the order amount
and each supported method that the Braintree account has turned on and that works for the shopper:
cards, PayPal, Pay Later, Venmo, Apple Pay, Google Pay, the supported local payment methods and ACH
Direct Debit. A method SHALL be hidden when its browser support, order currency or customer country
does not allow it. The system SHALL have no merchant setting per method.

#### Scenario: Account with cards and PayPal

- **WHEN** the Braintree account has cards and PayPal turned on and nothing else
- **THEN** the dialog shows the card fields and the PayPal button only

#### Scenario: Apple Pay outside Safari

- **WHEN** the account has Apple Pay turned on and the shopper's browser cannot make Apple Pay
  payments
- **THEN** the dialog does not show Apple Pay

#### Scenario: Local method for another country

- **WHEN** the order currency is EUR and the billing country is the Netherlands
- **THEN** the dialog offers iDEAL and does not offer BLIK or Bancontact

#### Scenario: ACH for a non-USD order

- **WHEN** the order currency is not USD
- **THEN** the dialog does not offer ACH Direct Debit or Venmo

#### Scenario: Google Pay in live mode without a Google merchant ID

- **WHEN** Sandbox Mode is off and the Google merchant ID setting is empty
- **THEN** the dialog does not offer Google Pay

#### Scenario: No method is available

- **WHEN** no method can work for the shopper
- **THEN** the dialog says so and offers only cancel

### Requirement: Payment details stay with Braintree

Card numbers, security codes and bank account numbers SHALL be entered only in Braintree-hosted
fields, Braintree, PayPal, Apple or Google sheets and pop-ups, or the Braintree bank account
component, and SHALL NOT be stored by the store. The store SHALL receive only a one-time payment
method token and device data. Storefront output SHALL contain customer and store data only as
escaped data.

#### Scenario: Card payment

- **WHEN** a customer pays with a card
- **THEN** the store server receives a payment token and no card number or security code

#### Scenario: Storefront output is escaped

- **WHEN** the store name, a customer name or an address holds HTML or script characters
- **THEN** the payment dialog output contains them only as escaped data

### Requirement: Cards use 3D Secure when the account has it

When the Braintree account has 3D Secure turned on, the dialog SHALL verify a card with 3D Secure for
the order amount before it sends the token. Google Pay cards that are not network tokens SHALL get
the same verification when Braintree supports it. The liability shift result SHALL be stored on the
order.

#### Scenario: 3D Secure on

- **WHEN** the account has 3D Secure on and the customer passes the challenge
- **THEN** the token is sent and the order stores that the liability shifted

#### Scenario: 3D Secure off

- **WHEN** the account has 3D Secure off
- **THEN** the card is tokenized and charged without 3D Secure

### Requirement: Errors in the dialog allow another try

A field, card, 3D Secure, wallet or bank pop-up error, or a pop-up that the customer closes, SHALL be
shown in the dialog, SHALL send nothing to the store, and SHALL let the customer try again or choose
another method without a new order. A cancel action SHALL take the customer to the failed checkout
page and SHALL NOT change the order.

#### Scenario: 3D Secure challenge fails

- **WHEN** the customer fails the 3D Secure challenge
- **THEN** the dialog shows an error, no charge is sent, and the customer can use another method

#### Scenario: PayPal window closed

- **WHEN** the customer closes the PayPal window before approving
- **THEN** the dialog stays open and no charge is sent

#### Scenario: Customer cancels

- **WHEN** the customer selects cancel in the dialog
- **THEN** the customer goes to the failed checkout page and the order stays unpaid

### Requirement: The store charges the order amount once per payment attempt

The system SHALL charge the payment token on the server with immediate capture, for the order total
and currency recorded when the payment started, with the merchant account of the order currency and
the payment attempt reference stored on the order. The system SHALL allow at most one charge per
payment attempt, whatever the method, also when the same token or a second token is sent again.

#### Scenario: Valid charge post

- **WHEN** the dialog posts a token with the stored attempt reference of an unpaid order
- **THEN** the store sends one charge to Braintree for the recorded amount and currency

#### Scenario: Double submit

- **WHEN** the same attempt is posted twice
- **THEN** Braintree creates at most one transaction for the attempt

#### Scenario: Local payment charged by the dialog and the webhook

- **WHEN** the dialog and a `local_payment_completed` webhook both try to charge the same attempt
- **THEN** Braintree creates at most one transaction, and the order is paid once

### Requirement: Only a valid charge request reaches Braintree

The system SHALL accept a charge only when its attempt reference equals the stored reference of an
order that uses Braintree, and its method is a supported method; otherwise the system SHALL make no
gateway call. The system SHALL NOT charge an order that is already paid, cancelled or failed, or
whose total or currency changed after the payment started.

#### Scenario: Foreign or stale attempt reference

- **WHEN** a charge post holds an attempt reference that is not stored on a Braintree order
- **THEN** no call goes to Braintree and the customer is redirected to the home page

#### Scenario: Paid order is posted again

- **WHEN** a charge post arrives for an order that is already paid
- **THEN** no call goes to Braintree and the customer goes to the success page

#### Scenario: Order total changed after the payment started

- **WHEN** the order total differs from the amount recorded when the payment started
- **THEN** no charge is sent, the order is put on hold, and the difference is logged

### Requirement: ACH payments use the Braintree mandate and an instant bank check

For ACH Direct Debit, the dialog SHALL show the exact Braintree mandate text with the store name
before the customer authorizes the debit. The system SHALL charge the bank account only after an
instant network check verifies it, and SHALL store the mandate acceptance time with the charge. A
failed or unsupported network check SHALL leave the order unpaid and send the customer to the failed
page.

#### Scenario: Verified bank account

- **WHEN** the network check verifies the customer's bank account
- **THEN** the store charges the account and the customer goes to the success page

#### Scenario: Network check fails

- **WHEN** the network check cannot verify the bank account
- **THEN** no charge is sent, the order stays unpaid, and the customer goes to the failed page

### Requirement: An order is paid only after Braintree confirms a matching transaction

The system SHALL mark an order paid only when Braintree reports a transaction for the attempt whose
amount and currency match the order and whose status is captured, or settled for a bank debit. The
system SHALL decide under the order lock, SHALL settle a payment at most once, and SHALL store the
Braintree transaction id as the order transaction id. The system SHALL store no card number,
security code, bank account number, payment token or device data.

#### Scenario: Captured card or wallet transaction

- **WHEN** the charge answer is a captured transaction for the order amount and currency
- **THEN** the order is paid, its transaction id is the Braintree transaction id, and the customer
  goes to the success page

#### Scenario: PayPal fee

- **WHEN** a captured PayPal transaction reports a transaction fee in the order currency
- **THEN** the fee is stored as the order's payment provider fee

#### Scenario: Second confirmation of a paid order

- **WHEN** a check confirms a transaction for an order that is already paid
- **THEN** the order does not change, and a different transaction id is logged as a possible double
  payment

#### Scenario: Order was cancelled before the transaction was confirmed

- **WHEN** a captured transaction is confirmed for a cancelled order
- **THEN** the order is not paid, and a critical entry asks the merchant to refund it in Braintree

#### Scenario: Concurrent confirmations

- **WHEN** the charge answer, a webhook and a scheduled check confirm the same transaction at the
  same time
- **THEN** the order is paid once

### Requirement: Bank debits stay unpaid until they settle

An ACH order SHALL stay unpaid while its transaction is not settled, and the customer SHALL see the
success page. The order SHALL become paid only when a webhook-led check or a scheduled check finds
the transaction settled. A bank return reported after the order became paid SHALL put the order on
hold and SHALL be logged as critical.

#### Scenario: ACH charge accepted

- **WHEN** the ACH charge answer has the status `SETTLEMENT_PENDING`
- **THEN** the order stays unpaid and the customer goes to the success page

#### Scenario: ACH settles

- **WHEN** a `transaction_settled` webhook arrives and Braintree reports the transaction settled
- **THEN** the order is paid

#### Scenario: ACH returned after the order was paid

- **WHEN** Braintree reports `SETTLEMENT_DECLINED` for a transaction of a paid order
- **THEN** the order is put on hold and a critical entry is logged

### Requirement: Unusual captured transactions put the order on hold

A captured transaction with a different amount or currency SHALL put the order on hold and SHALL NOT
mark it paid. A captured transaction under fraud review SHALL be marked paid and put on hold.

#### Scenario: Amount mismatch

- **WHEN** a captured transaction for the attempt has a different amount or currency
- **THEN** the order is put on hold, not paid, and the expected and received values are logged

#### Scenario: Fraud review

- **WHEN** the captured transaction has the risk decision `REVIEW`
- **THEN** the order is paid and then put on hold, and a warning is logged

### Requirement: Declines fail the order, request errors do not

The system SHALL mark an order failed only when Braintree reports a transaction for the attempt in a
final failure status, or a local payment that was reversed or expired with no captured transaction,
and only when the order is not already paid. A request error that created no transaction SHALL
leave the order unpaid and send the customer to the failed checkout page.

#### Scenario: Processor decline

- **WHEN** the charge answer is a transaction with status `PROCESSOR_DECLINED`
- **THEN** the order is marked failed, the decline message is stored, and the customer goes to the
  failed page

#### Scenario: Validation error

- **WHEN** Braintree rejects the charge request with a validation error and no transaction exists
  for the attempt
- **THEN** the order stays unpaid, a warning is logged, and the customer goes to the failed page

#### Scenario: Local payment expires

- **WHEN** a `local_payment_expired` webhook arrives and no captured transaction exists for the
  attempt
- **THEN** the unpaid order is marked failed

### Requirement: An unclear charge result sends the customer to the success page

When the charge result is unclear (timeout, connection error, server error), the system SHALL send
the customer to the success checkout page, log a critical entry, and leave the decision to the
scheduled checks.

#### Scenario: Charge times out

- **WHEN** the charge call times out
- **THEN** the customer goes to the success page, the order stays unpaid, and a critical entry is
  logged

### Requirement: Local payments are linked to the order before the bank opens

For a local payment method, the system SHALL record the Braintree payment id on the order before the
bank page opens, and SHALL accept it only for the stored attempt of an unpaid Braintree order. A
`local_payment_completed` webhook SHALL let the store charge the payment when the customer does not
come back. A customer who comes back through the fallback URL SHALL go to the success page.

#### Scenario: Customer closes the browser at the bank

- **WHEN** the customer pays at the bank and never comes back, and the webhook arrives
- **THEN** the store charges the payment and the order is paid

#### Scenario: Payment id for a foreign attempt

- **WHEN** a payment id is posted with an attempt reference that is not stored on an unpaid
  Braintree order
- **THEN** the payment id is not recorded and the request gets a client error

### Requirement: Webhooks are verified before they change any order

The system SHALL verify each Braintree webhook signature with the Private Key before it reads the
payload, and SHALL reject a webhook with a bad signature or an unreadable payload with a client
error and no order change. A verified webhook SHALL only start an API read of the transaction; the
order changes only from that read. Kinds that need no action SHALL be acknowledged. A POST that is
neither a webhook nor a store request SHALL be acknowledged and SHALL change nothing.

#### Scenario: Forged webhook

- **WHEN** a request carries a `bt_payload` that names an existing order and a wrong `bt_signature`
- **THEN** the request gets a client error and the order does not change

#### Scenario: Check webhook

- **WHEN** Braintree sends a `check` webhook with a valid signature
- **THEN** the response is a success and no order changes

#### Scenario: Unknown result during a webhook

- **WHEN** a verified webhook arrives and the API read gives no clear answer
- **THEN** the response is a client error, so Braintree sends the webhook again

### Requirement: Scheduled checks resolve lost or unclear results

The system SHALL schedule a payment check before each charge call and when a local payment starts:
5 minutes to 24 hours after the start for instant methods, and 1 hour to 7 days for ACH and local
methods. A check SHALL search Braintree by the attempt reference and apply the same confirmation
rules. It SHALL stop when the order is paid or failed or has a newer attempt, and SHALL NOT fail an
order when it finds no transaction.

#### Scenario: Late success

- **WHEN** the charge call timed out and a later check finds a captured matching transaction
- **THEN** the order is paid

#### Scenario: Settled order

- **WHEN** a check runs for an order that is already paid
- **THEN** no call goes to Braintree and no further check is scheduled

#### Scenario: Last check

- **WHEN** the last check finds no final result
- **THEN** a warning asks the merchant to check the payment in the Braintree Control Panel

### Requirement: Refunds go to Braintree and are not repeated

The system SHALL send each admin refund to Braintree for the refund amount in the order currency.
A full refund with no earlier refund SHALL reverse the transaction (void before settlement, refund
after). A partial refund SHALL require a settled transaction; otherwise the system SHALL reject it
with a message that names the reason. A refund that Braintree rejects SHALL stop the local refund
with the Braintree message. A repeated refund request after an unclear result SHALL NOT refund twice.

#### Scenario: Full refund before settlement

- **WHEN** the merchant refunds the full amount of a transaction that is not yet settled
- **THEN** Braintree voids the transaction, the refund stays pending, and a refund check completes it

#### Scenario: Partial refund of a settled transaction

- **WHEN** the merchant refunds part of a settled transaction
- **THEN** Braintree creates a refund for that amount, its id is stored on the refund, and the
  refund stays pending

#### Scenario: Partial refund before settlement

- **WHEN** the merchant refunds part of a transaction that is not yet settled
- **THEN** the refund is not created and the message says to refund the full amount or try later

#### Scenario: Unclear refund result

- **WHEN** the refund call times out and the transaction shows no refund with the same reference
- **THEN** the local refund is not created, and the message asks the merchant to check the Braintree
  Control Panel before trying again

#### Scenario: Missing transaction id

- **WHEN** the merchant refunds an order that has no Braintree transaction id
- **THEN** the refund is not created and no call goes to Braintree

### Requirement: Accepted refunds complete only after Braintree confirms them

An accepted refund SHALL stay pending until a scheduled refund check finds it settling or settled
(or the payment voided) and completes it. A refund that Braintree later fails SHALL be cancelled and
logged.

#### Scenario: Refund settles

- **WHEN** a refund check finds the refund settling or settled
- **THEN** the refund is completed

#### Scenario: Refund fails later

- **WHEN** a refund check finds the refund in a failure status
- **THEN** the refund is cancelled and a warning is logged

### Requirement: Browser returns always end in a redirect

Every charge post and every local payment fallback return SHALL end in a redirect, also when an
internal error occurs, and the error SHALL be logged.

#### Scenario: Internal error during a charge post

- **WHEN** an unexpected error occurs while a charge post is handled
- **THEN** the error is logged and the customer is redirected
