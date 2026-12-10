## Purpose

Lets a Kirki eCommerce store take online payments through a Revolut Business merchant account on the
Revolut hosted checkout page, and refund them from the store admin.

## ADDED Requirements

### Requirement: Merchant configures the Revolut secret key and mode
The Revolut gateway SHALL register as an online payment provider with the id `revolut` and SHALL
offer a secret key field and a Sandbox Mode switch. A missing Sandbox Mode value SHALL mean sandbox.
Partial saves SHALL work.

#### Scenario: Provider is registered
- **WHEN** the Revolut add-on is active
- **THEN** the store lists an online payment method with the id `revolut`

#### Scenario: Sandbox Mode never saved
- **WHEN** the gateway calls Revolut and no Sandbox Mode value was saved
- **THEN** the call goes to the Revolut sandbox host, not the live host

#### Scenario: Secret key is missing
- **WHEN** a payment starts and no secret key is saved
- **THEN** the payment fails with an error before any call to Revolut

### Requirement: Saving the settings registers the webhook
When the merchant saves a secret key and leaves the Webhook Secret empty, the gateway SHALL register
the store webhook URL with Revolut for that key and mode, and SHALL store the signing secret it
gets. It SHALL register again only when the key, the mode or the webhook URL changes.

#### Scenario: First save
- **WHEN** the merchant saves a valid secret key
- **THEN** Revolut has one webhook for the store URL, and the gateway stores its signing secret

#### Scenario: Save with the same key
- **WHEN** the merchant saves again with the same key, mode and store URL
- **THEN** no webhook call is made and the stored signing secret stays

#### Scenario: Revolut refuses the key
- **WHEN** Revolut refuses the webhook registration or gives no clear answer
- **THEN** the settings are not saved and the admin sees the reason

#### Scenario: Webhook fields in the request
- **WHEN** a settings request contains webhook id or signing secret values
- **THEN** the gateway ignores them and keeps its own stored values

### Requirement: Merchant can create the webhook by hand
The gateway SHALL offer an optional Webhook Secret field. When the merchant enters the signing secret
of a webhook created in Revolut Business, the gateway SHALL register no webhook, and SHALL check
webhook signatures with that secret. Clearing the field SHALL bring back the automatic registration.

#### Scenario: Manual webhook secret
- **WHEN** the merchant saves a secret key and a Webhook Secret
- **THEN** no webhook call is made, and webhook signatures are checked with the entered secret

#### Scenario: Manual secret cleared
- **WHEN** the merchant clears the Webhook Secret and saves
- **THEN** the gateway registers the store webhook with Revolut

### Requirement: Secrets do not reach logs, errors or the storefront
No log entry, error message or storefront output SHALL contain the secret key, the signing secret,
a webhook signature, or a card number.

#### Scenario: An API call fails
- **WHEN** a Revolut call fails or is refused
- **THEN** the logged and shown messages contain Revolut's message only, without the key, headers or URL

### Requirement: Accepted currencies are declared
The gateway SHALL declare the currencies that Revolut accepts and SHALL refuse to start a payment in
any other currency, before any call to Revolut.

#### Scenario: Unsupported currency
- **WHEN** an order in a currency that the gateway does not declare starts a payment
- **THEN** the payment fails with an error and no Revolut order is created

### Requirement: Starting a payment redirects the customer to Revolut
Starting a payment SHALL create a Revolut order for the order total in minor units and the order
currency, with a new attempt reference, and SHALL redirect the customer to the Revolut hosted
checkout page. Every failure to start SHALL be logged.

#### Scenario: Payment starts
- **WHEN** a customer places an order with Revolut
- **THEN** the customer is redirected to an HTTPS Revolut checkout page for the exact order total and currency

#### Scenario: Zero-decimal currency
- **WHEN** an order in JPY for 1500 yen starts a payment
- **THEN** the Revolut order amount is 1500

#### Scenario: Revolut refuses the order
- **WHEN** Revolut refuses to create the order
- **THEN** the payment fails with Revolut's message and the reason is logged

### Requirement: Order details are sent only when they add up
The gateway SHALL send product and shipping lines only when their totals add up to the order total;
otherwise it SHALL send one line for the order total. It SHALL send the shipping address only when
it is complete.

#### Scenario: Lines add up
- **WHEN** the product lines plus shipping equal the order total
- **THEN** Revolut gets one line per product and one shipping line

#### Scenario: Lines do not add up
- **WHEN** an order-level tax or coupon makes the lines differ from the order total
- **THEN** Revolut gets one line for the order total

### Requirement: Each payment attempt has its own reference
Each payment start SHALL use a new reference that only the latest attempt of the order matches. A
return or webhook with a reference that does not match the latest attempt SHALL change nothing and
SHALL cause no Revolut call.

#### Scenario: Stale reference
- **WHEN** a return or webhook names the reference of an older attempt or another store
- **THEN** no order changes and no Revolut call is made

### Requirement: Only the Revolut API can confirm a payment
An order SHALL be marked paid only when the Revolut API reports the attempt's Revolut order as
completed, with an amount and currency equal to the order's. A return or a webhook alone SHALL never
mark an order paid.

#### Scenario: Payment matches
- **WHEN** the Revolut API reports the attempt's order completed with the order total and currency
- **THEN** the order is marked paid, and its transaction id is the Revolut order id

#### Scenario: Payment still processing
- **WHEN** the Revolut API reports the order pending, processing or authorised
- **THEN** the order does not change and the customer sees the success page

### Requirement: Settlement happens once under the order lock
Settlement SHALL run under the order lock and SHALL mark an order paid at most once. A completed
Revolut order for an order that is already settled or cancelled SHALL NOT change the order and
SHALL log a critical entry when money may need a refund.

#### Scenario: Two confirmations at the same time
- **WHEN** the return and the webhook confirm the same payment at the same time
- **THEN** the order is marked paid once and one paid event fires

#### Scenario: Payment for a cancelled order
- **WHEN** a completed Revolut order belongs to an order that the store cancelled
- **THEN** the order stays cancelled and a critical log says to refund it in Revolut Business

### Requirement: A payment that does not match the order is held
A completed Revolut order whose amount or currency differs from the order SHALL put the order on
hold with a critical log of both values, and SHALL NOT mark it paid.

#### Scenario: Amount differs
- **WHEN** the completed Revolut order amount differs from the order total
- **THEN** the order is on hold, not paid, and the customer sees the success page

### Requirement: The payment fee is recorded
When the completed payment reports fees in the order currency, the gateway SHALL record their sum as
the payment provider fee.

#### Scenario: Acquiring fee
- **WHEN** the completed payment reports an acquiring fee in the order currency
- **THEN** the order's payment provider fee equals that amount

### Requirement: The customer return ends on a store page
A customer return SHALL confirm the payment with the Revolut API and SHALL always end in a redirect:
to the success page when the payment is paid, held, still processing or unclear, to the failed page
when it failed, and to the home page when no order matches.

#### Scenario: Return after payment
- **WHEN** the customer returns from Revolut after a completed payment
- **THEN** the order is paid and the customer is redirected to the success page

#### Scenario: Revolut API has no clear answer
- **WHEN** the Revolut API times out during a return
- **THEN** the order does not change, a critical entry is logged, and the customer sees the success page

### Requirement: A failure is final only when Revolut fails the order
A declined payment on the Revolut page SHALL NOT change the order, because the customer can try
again. Each Revolut order SHALL expire 12 hours after creation. When the Revolut API reports the
order failed or cancelled, the store SHALL mark the payment failed, unless the order is settled.

#### Scenario: Declined card, then success
- **WHEN** the customer's first card is declined and a second card succeeds on the same page
- **THEN** the order is marked paid and was never marked failed

#### Scenario: Abandoned checkout expires
- **WHEN** the customer leaves the Revolut page and the Revolut order expires
- **THEN** a webhook or a scheduled check marks the payment failed

#### Scenario: Failure for a paid order
- **WHEN** the Revolut API reports an older attempt failed for an order that is already paid
- **THEN** the order stays paid

### Requirement: Webhooks are hints confirmed with the Revolut API
The gateway SHALL accept Revolut webhooks, SHALL verify the signature with the stored signing
secret, and SHALL use each order event only to run the same confirmation with the Revolut API.
Events it does not handle SHALL be acknowledged.

#### Scenario: Completed event
- **WHEN** a signed order completed event arrives for the latest attempt
- **THEN** the gateway reads the order from the Revolut API and settles it

#### Scenario: Signature does not match
- **WHEN** a webhook arrives with a wrong signature
- **THEN** a warning is logged, and only the Revolut API answer can change the order

#### Scenario: Event the store does not handle
- **WHEN** a webhook for a refund order or another event type arrives
- **THEN** the gateway answers success and changes nothing

#### Scenario: Revolut API has no clear answer
- **WHEN** the Revolut API times out while a webhook is handled
- **THEN** the gateway answers with an error so that Revolut can send it again

### Requirement: Scheduled checks find a lost payment
After a payment starts, the gateway SHALL schedule checks at 5 minutes, 15 minutes, 1 hour, 6 hours
and 24 hours. Each check SHALL confirm the latest attempt with the Revolut API, and SHALL stop when
the order is settled or the attempt is not the latest.

#### Scenario: Return and webhook are lost
- **WHEN** the customer pays, closes the tab, and no webhook arrives
- **THEN** a scheduled check marks the order paid

#### Scenario: Older attempt was paid
- **WHEN** a check runs for an older attempt whose Revolut order is completed
- **THEN** the check changes no order and logs a critical entry to refund it

#### Scenario: Queue is not available
- **WHEN** the check cannot be scheduled
- **THEN** the error is logged and the customer is still redirected to Revolut

### Requirement: Refunds are sent to Revolut and completed by a check
An admin refund SHALL send the refund amount in the order currency to Revolut for the paid Revolut
order. An accepted refund SHALL stay pending until a scheduled refund check reads it completed. A
refused or declined refund SHALL stop the admin refund with the reason.

#### Scenario: Partial refund
- **WHEN** the admin refunds part of a paid order and Revolut accepts it
- **THEN** the refund is pending, and a later check marks it completed when Revolut completes it

#### Scenario: Revolut declines the refund
- **WHEN** Revolut declines the refund
- **THEN** the admin refund fails with the reason and no refund row stays

#### Scenario: Order has no Revolut order id
- **WHEN** the admin refunds an order with no Revolut transaction id
- **THEN** the refund fails before any call to Revolut

#### Scenario: Refund fails later
- **WHEN** a refund check reads the refund order failed
- **THEN** the refund is cancelled and a warning is logged

### Requirement: A repeated refund does not refund twice
A repeated refund request for the same order, earlier refund count and amount within the same UTC
hour SHALL use the same idempotency key, so Revolut refunds once.

#### Scenario: Repeat after a timeout
- **WHEN** a refund times out and the admin repeats it in the same hour
- **THEN** Revolut gets the same idempotency key and refunds the money once

#### Scenario: Refund has no clear result
- **WHEN** Revolut gives no clear answer to a refund
- **THEN** the admin refund fails with a message to check Revolut Business before trying again
