## Purpose

Defines how a store takes and refunds Mercado Pago payments through Checkout Pro, so that an order
becomes paid only when the Mercado Pago Payments API reports an approved payment that matches the
order.

## ADDED Requirements

### Requirement: Merchant configures Mercado Pago credentials and account country

The system SHALL provide an online payment provider with the id `mercado-pago`. Its settings SHALL
be the Access Token, the account country (Argentina, Brazil, Chile, Colombia, Mexico, Peru or
Uruguay), and an optional webhook secret. The system SHALL store the Access Token and the webhook
secret with every character unchanged. The Access Token alone SHALL select test or live mode.

#### Scenario: Provider is registered

- **WHEN** the Mercado Pago plugin is active
- **THEN** the store's provider registry resolves the id `mercado-pago`
- **AND** the provider reports `is_offline` as `false`

#### Scenario: Access Token or country is missing

- **WHEN** a customer starts a payment and the Access Token or the account country is empty
- **THEN** the payment does not start
- **AND** the customer sees an error, a log entry records the reason, and no call goes to Mercado Pago

#### Scenario: Partial save

- **WHEN** the merchant saves only the webhook secret
- **THEN** the save succeeds and the other settings keep their values

### Requirement: Credentials do not reach logs, errors or the storefront

The system SHALL NOT write the Access Token, the webhook secret, an `Authorization` header, or a
computed signature to a log entry, an order note, an error message, or the storefront.

#### Scenario: An API call fails

- **WHEN** a Mercado Pago API call fails with any HTTP status or a connection error
- **THEN** the log entry and the error message do not hold the Access Token or the `Authorization`
  header

### Requirement: Accepted currency follows the account country

The provider SHALL declare exactly one currency, from the account country: ARS for Argentina, BRL
for Brazil, CLP for Chile, COP for Colombia, MXN for Mexico, PEN for Peru, UYU for Uruguay. With no
country saved, it SHALL declare no currency restriction.

#### Scenario: Brazilian account

- **WHEN** the account country is Brazil
- **THEN** the provider accepts BRL and no other currency
- **AND** the checkout page does not list Mercado Pago for a USD order

#### Scenario: Account country does not match the account

- **WHEN** Mercado Pago creates the preference for a site other than the saved country
- **THEN** the customer is not redirected
- **AND** the customer sees an error, and a log entry names the saved country and the account site

### Requirement: Starting a payment redirects the customer to Mercado Pago

The system SHALL create a Checkout Pro preference with one item for the order total, the order
currency, a new attempt reference as `external_reference`, the return URLs, the webhook URL, and the
payer's name and email. It SHALL store the attempt reference, the preference id, the amount and the
currency on the order, and SHALL redirect the customer to the returned HTTPS `init_point`.

#### Scenario: Payment starts

- **WHEN** a customer pays for an order of 150.00 BRL with Mercado Pago
- **THEN** Mercado Pago receives a preference with one item of quantity 1, unit price `150.00`, and
  currency `BRL`
- **AND** the order stores the attempt reference, the preference id, the amount, and the currency
- **AND** the customer is redirected to the `init_point`

#### Scenario: Mercado Pago rejects the preference

- **WHEN** the preference request is rejected, or the response has no HTTPS `init_point`
- **THEN** the customer sees a payment error that holds the Mercado Pago reason
- **AND** a log entry records the reason, and the order is not marked as paid

#### Scenario: Payer fields fall back

- **WHEN** the order has no billing name or email
- **THEN** the preference uses the shipping values, then the customer values

### Requirement: Each payment attempt has its own reference

Each preference SHALL use a new attempt reference of at most 64 characters, made only of letters,
digits and hyphens, that holds the order id and a random part. A reference that does not equal the
one stored on its order SHALL match no order.

#### Scenario: Two payments for one order

- **WHEN** two preferences are created for one order
- **THEN** their attempt references differ, and each holds the order id

#### Scenario: Stale reference

- **WHEN** a return or a webhook names a reference that is not the one stored on its order
- **THEN** no order changes

### Requirement: Amounts use the currency scale that Mercado Pago accepts

The system SHALL send amounts with two decimals for ARS, BRL, MXN, PEN and UYU, and with no decimals
for CLP and COP. When a COP or CLP total has a fraction, the payment SHALL NOT start, and the system
SHALL NOT round the amount that the customer pays.

#### Scenario: Chilean order

- **WHEN** a customer pays for an order of 15000 CLP
- **THEN** the unit price is `15000`

#### Scenario: COP total with a fraction

- **WHEN** a customer pays for an order of 12500.50 COP
- **THEN** no preference is created
- **AND** the customer sees an error that says Mercado Pago accepts whole pesos only

### Requirement: A browser return ends with a redirect to a store page

The system SHALL accept a GET to each return URL with no nonce, session or cookie, and SHALL end it
with an HTTP 303 redirect to a store page. It SHALL identify a browser return by a query argument in
the return URL. Any error in this path SHALL be logged and SHALL still end in a redirect.

#### Scenario: Approved return

- **WHEN** a return names a payment that the Payments API reports as approved and matching the order
- **THEN** the order is marked as paid
- **AND** the customer receives a 303 redirect to the checkout success page

#### Scenario: Pending return

- **WHEN** a return names a payment that the Payments API reports as `pending`, `in_process` or
  `authorized`
- **THEN** the order does not change
- **AND** the customer receives a 303 redirect to the checkout success page

#### Scenario: Unknown reference on return

- **WHEN** a return has an `external_reference` that matches no order
- **THEN** no call goes to Mercado Pago
- **AND** the customer receives a 303 redirect to the home page

#### Scenario: Payments API has no clear result

- **WHEN** the Payments API times out or answers with a server error during a return
- **THEN** the order does not change, and a log entry records the event at critical level
- **AND** the customer receives a 303 redirect to the checkout success page

### Requirement: Only the Payments API can confirm a payment

The system SHALL mark an order paid only when the Payments API reports the payment `approved`, the
payment's `external_reference` equals the stored attempt reference, and its `transaction_amount` and
`currency_id` equal the order total and currency. The system SHALL NOT use status, amount or currency
values from a return or a webhook for this decision.

#### Scenario: Payment matches

- **WHEN** the Payments API reports `approved` with `transaction_amount` 150.00 and `currency_id`
  `BRL` for an order of 150.00 BRL
- **THEN** the order is marked as paid
- **AND** the payment id becomes the order transaction id

#### Scenario: Return says approved but the API does not

- **WHEN** a return has `status=approved` and the Payments API reports the payment `rejected`
- **THEN** the order is not marked as paid

#### Scenario: Payment in review

- **WHEN** the Payments API reports `in_process` with `status_detail` `pending_review_manual`
- **THEN** the order is not marked as paid

### Requirement: Settlement happens once under the order lock

The system SHALL decide a settlement under the order lock after it reads the order again. A settled
order (paid, refunding or refunded) SHALL NOT change; a second approved payment on it SHALL be logged
at critical level. A cancelled order SHALL NOT be marked paid, and a log entry SHALL say to refund the
payment in Mercado Pago.

#### Scenario: Two confirmations at the same time

- **WHEN** a return and a webhook confirm the same payment at the same time
- **THEN** the order is marked paid once, and the paid events fire once

#### Scenario: Second payment on a paid order

- **WHEN** an approved payment with another payment id arrives for a paid order
- **THEN** the order does not change
- **AND** a log entry at critical level says to check for a double payment

#### Scenario: Payment for a cancelled order

- **WHEN** an approved payment arrives for an order that is cancelled
- **THEN** the order is not marked paid
- **AND** a log entry at critical level says to refund the payment in Mercado Pago

### Requirement: A payment that does not match the order is held

When an approved payment's amount or currency differs from the order, the system SHALL put the order
on hold, SHALL log the expected and received values at critical level, and SHALL send the customer to
the checkout success page, because the money has moved.

#### Scenario: Amount differs

- **WHEN** the Payments API reports an approved payment of 100.00 BRL for an order of 150.00 BRL
- **THEN** the order is on hold and not marked paid
- **AND** the customer receives a 303 redirect to the checkout success page

### Requirement: The payment fee is recorded

When an approved payment reports fees that the merchant pays, the system SHALL record their sum as the
order's payment provider fee.

#### Scenario: Mercado Pago fee

- **WHEN** a settled payment has a `mercadopago_fee` of 7.50 with `fee_payer` `collector`
- **THEN** the order's payment provider fee is 7.50 in the order currency

### Requirement: A failure is confirmed with the Payments API

A failure return SHALL change the order only when the Payments API reports no approved and no open
payment for the attempt reference. A rejected payment reported by a webhook SHALL NOT fail the order,
because the customer can try again on the Mercado Pago page.

#### Scenario: Confirmed failure

- **WHEN** a failure return names a rejected payment, and no other payment for the attempt is approved
  or open
- **THEN** the order payment is marked as failed
- **AND** the customer receives a 303 redirect to the checkout failed page

#### Scenario: Forged failure on a paid order

- **WHEN** a failure return names an order that is already paid
- **THEN** the order stays paid

#### Scenario: Customer leaves without paying

- **WHEN** a failure return has no payment id
- **THEN** the order does not change, and no call goes to Mercado Pago
- **AND** the customer receives a 303 redirect to the checkout failed page

### Requirement: Webhooks are hints confirmed with the Payments API

The system SHALL accept a POST to the webhook URL. For a `payment` notification it SHALL fetch the
payment from the Payments API and use the confirmation rules. When a webhook secret is saved, it SHALL
verify the `x-signature` header and log a failed check. It SHALL acknowledge every event that it does
not handle.

#### Scenario: Payment notification confirms a payment

- **WHEN** a `payment` notification names a payment that the Payments API reports as approved and
  matching the order
- **THEN** the order is marked as paid, and the response is a success response

#### Scenario: Notification for a payment of another integration

- **WHEN** a `payment` notification names a payment whose `external_reference` matches no order
- **THEN** no order changes, and the response is a success response

#### Scenario: Event the store does not handle

- **WHEN** a notification has a type other than `payment`, or uses the legacy `topic` format
- **THEN** no order changes, and the response is a success response

#### Scenario: Signature does not match

- **WHEN** a webhook secret is saved and the `x-signature` value does not match
- **THEN** a log entry records a warning
- **AND** the Payments API answer decides the outcome

#### Scenario: Payments API has no clear result

- **WHEN** a `payment` notification is processed and the Payments API has no clear result
- **THEN** the order does not change, and the response is a client error, so that Mercado Pago sends
  it again

### Requirement: Scheduled checks find a lost payment

When a payment starts, the system SHALL schedule checks that search the Payments API by the attempt
reference, at 5 minutes, 15 minutes, 1 hour, 6 hours, 24 hours, 48 hours and 76 hours after the
start. A check SHALL settle an approved matching payment, and SHALL stop when the order is settled or
the attempt is not the stored one.

#### Scenario: Return and webhook are lost

- **WHEN** the customer pays, and neither the return nor a webhook reaches the store
- **THEN** a scheduled check finds the approved payment and marks the order paid

#### Scenario: Order is already paid

- **WHEN** a scheduled check runs for a paid order
- **THEN** no call goes to Mercado Pago, and no further check is scheduled

#### Scenario: Last check finds nothing

- **WHEN** the last scheduled check finds no approved payment
- **THEN** the order does not change, and a log entry records a warning

#### Scenario: Queue is not available

- **WHEN** the first check cannot be scheduled
- **THEN** the payment still starts, and a log entry records the error

### Requirement: Offline payment methods expire within the check window

The system SHALL set the preference to expire 24 hours after it is created, and SHALL set offline
payment methods (for example boleto and OXXO) to expire 72 hours after the payment starts.

#### Scenario: Boleto is not paid

- **WHEN** a customer gets a boleto and does not pay it
- **THEN** Mercado Pago expires the boleto 72 hours after the payment started, before the last check

### Requirement: Refunds are sent to Mercado Pago and completed by a check

The system SHALL send an admin refund of the full or a partial amount to the Mercado Pago Refunds API
for the order's payment id. An accepted refund SHALL stay pending, and a scheduled check SHALL
complete it when Mercado Pago reports it approved, or cancel it when Mercado Pago reports it rejected
or cancelled.

#### Scenario: Partial refund

- **WHEN** the merchant refunds 50.00 BRL of a paid 150.00 BRL order
- **THEN** Mercado Pago receives a refund of `50.00` for the payment id
- **AND** the refund stays pending until a check completes it

#### Scenario: Mercado Pago rejects the refund

- **WHEN** the Refunds API rejects the refund, for example because the payment is more than 180 days
  old
- **THEN** the merchant sees the Mercado Pago reason, and no refund row is kept

#### Scenario: Order has no payment id

- **WHEN** the merchant refunds an order with no transaction id
- **THEN** no call goes to Mercado Pago, and the merchant sees an error

### Requirement: A repeated refund does not refund twice

The system SHALL send each refund with an idempotency key made from the order, the number of earlier
refunds, the amount, and the current UTC hour. When the Refunds API has no clear result, the merchant
SHALL see a message that a repeat in the same hour does not refund twice.

#### Scenario: Refund has no clear result

- **WHEN** the Refunds API times out
- **THEN** no refund row is kept
- **AND** the merchant sees that Mercado Pago did not confirm the refund, and that a repeat in the same
  hour does not refund twice

#### Scenario: Repeat after a timeout

- **WHEN** the merchant repeats the same refund in the same UTC hour
- **THEN** Mercado Pago receives the same idempotency key
