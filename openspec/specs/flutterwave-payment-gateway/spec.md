# flutterwave-payment-gateway Specification

## Purpose

Lets a Kirki eCommerce store take online payments through a Flutterwave merchant account on the
Flutterwave hosted payment page, and refund them from the store admin.

## Requirements

### Requirement: Merchant configures the Flutterwave keys
The gateway SHALL register as an online payment provider with the id `flutterwave` and SHALL offer a
Secret Key field and a Secret Hash field. The secret key alone selects test or live mode. Partial
saves SHALL work.

#### Scenario: Provider is registered
- **WHEN** the Flutterwave add-on is active
- **THEN** the store lists an online payment method with the id `flutterwave` and shows its webhook URL

#### Scenario: Secret key is missing
- **WHEN** a payment starts and no secret key is saved
- **THEN** the payment fails with an error before any call to Flutterwave

### Requirement: Placing an order opens the Flutterwave payment page
The gateway SHALL create a hosted payment for the order total in the order currency, with a
reference that is unique for each attempt, and SHALL redirect the shopper to it.

#### Scenario: Payment starts
- **WHEN** a shopper places an order with Flutterwave
- **THEN** the shopper goes to the Flutterwave payment page for the exact order total and currency

#### Scenario: Flutterwave refuses the payment
- **WHEN** Flutterwave refuses the request or gives no secure payment page URL
- **THEN** the reason is logged and the payment does not start

### Requirement: The return confirms the payment at once
When the shopper returns from Flutterwave, the gateway SHALL read the transaction from the
Flutterwave API and SHALL NOT trust the status in the return URL.

#### Scenario: Successful payment
- **WHEN** the shopper returns and Flutterwave reports the attempt's transaction as successful with the order amount and currency
- **THEN** the order is paid and the shopper sees the success page

#### Scenario: Forged success return
- **WHEN** the return URL says successful but Flutterwave does not report a successful transaction
- **THEN** the order is not paid

#### Scenario: Amount or currency differs
- **WHEN** Flutterwave reports a successful transaction with another amount or currency
- **THEN** the order is put on hold and a critical log entry is written

#### Scenario: Failed payment
- **WHEN** the shopper returns and Flutterwave reports the transaction as failed
- **THEN** the order payment is marked failed and the shopper sees the failed page

#### Scenario: Cancel with no transaction
- **WHEN** the shopper cancels and Flutterwave has no transaction for the reference
- **THEN** the order does not change and the shopper sees the failed page

#### Scenario: No clear answer
- **WHEN** Flutterwave gives no clear answer on the return
- **THEN** the order does not change, a critical log entry is written, and the shopper sees the success page

#### Scenario: Unknown reference
- **WHEN** a return names a reference that no order stores
- **THEN** no call to Flutterwave is made and the shopper goes to the home page

### Requirement: The webhook confirms the payment
The gateway SHALL accept a webhook only when its secret hash equals the saved Secret Hash, and
SHALL then read the transaction from the Flutterwave API before the order changes. A failed charge
webhook SHALL NOT fail the order, because the shopper can try again on the payment page.

#### Scenario: Successful charge webhook
- **WHEN** a webhook with the correct secret hash reports a charge and the API confirms it
- **THEN** the order is paid, even if the shopper never returned

#### Scenario: Wrong or missing secret hash
- **WHEN** the secret hash is wrong or missing, or no Secret Hash is saved
- **THEN** the webhook is rejected and nothing changes

#### Scenario: API gives no clear answer
- **WHEN** the transaction cannot be read because Flutterwave gives no clear answer
- **THEN** the webhook is rejected so that Flutterwave sends it again

#### Scenario: Failed charge webhook
- **WHEN** a webhook reports a failed charge
- **THEN** the webhook is acknowledged and the order does not change

#### Scenario: Return and webhook together
- **WHEN** the return and the webhook confirm the same payment
- **THEN** the order is paid once

### Requirement: Merchant can refund a Flutterwave payment
The gateway SHALL send full and partial refunds to Flutterwave. An accepted refund SHALL stay
pending until a Flutterwave refund webhook with the correct secret hash reports its result.

#### Scenario: Refund accepted
- **WHEN** an admin refunds a paid Flutterwave order and Flutterwave accepts it
- **THEN** a pending refund is recorded with the Flutterwave refund id

#### Scenario: Refund refused or unclear
- **WHEN** Flutterwave refuses the refund or gives no clear answer
- **THEN** no refund is recorded and the admin sees the reason, with a note to check the Flutterwave dashboard when the result is unclear

#### Scenario: Refund webhook completes the refund
- **WHEN** the refund webhook reports the pending refund as completed
- **THEN** the refund is completed once

### Requirement: No scheduled checks
The gateway SHALL NOT schedule background checks of payments or refunds.

#### Scenario: Payment and refund
- **WHEN** a payment starts or a refund is accepted
- **THEN** nothing is added to the queue

### Requirement: Secrets do not reach logs, errors or the storefront
No log entry, error message or storefront output SHALL contain the secret key, the secret hash, or
a card number.

#### Scenario: API error
- **WHEN** a Flutterwave call fails
- **THEN** the error and the log hold no secret key and no secret hash
