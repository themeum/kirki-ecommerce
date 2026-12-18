# payhere-payment-gateway Specification

## Purpose

Lets a Kirki eCommerce store take online payments through a PayHere account on the PayHere hosted
payment page, and refund card payments in full through the PayHere Refund API.

## Requirements

### Requirement: Merchant configures the PayHere credentials and mode
The PayHere gateway SHALL register as an online payment provider with the id `payhere` and SHALL
offer a Merchant ID field, a Merchant Secret field, an App ID field, an App Secret field and a
Sandbox Mode switch. The Merchant ID and Merchant Secret SHALL be required to take a payment. The App
ID and App Secret SHALL be required only to refund. A missing Sandbox Mode value SHALL mean sandbox.
Partial saves SHALL work. The gateway SHALL accept only the currencies LKR, USD, EUR, GBP and AUD.

#### Scenario: Provider is registered
- **WHEN** the PayHere add-on is active
- **THEN** the store lists an online payment method with the id `payhere` that supports only LKR, USD, EUR, GBP and AUD

#### Scenario: Sandbox Mode never saved
- **WHEN** the gateway starts a payment and no Sandbox Mode value was saved
- **THEN** the form is sent to the PayHere sandbox host, not the live host

#### Scenario: Payment credentials are missing
- **WHEN** a payment starts and the Merchant ID or the Merchant Secret is not saved
- **THEN** the payment fails with an error before any form is built

#### Scenario: Order currency is not supported
- **WHEN** a payment starts for an order in another currency
- **THEN** the payment fails with an error before any form is built

#### Scenario: The merchant has no web address for PayHere to call
- **WHEN** the merchant opens the PayHere settings
- **THEN** the dialog shows no webhook URL, because the store sends the notification URL with each payment

### Requirement: Secrets do not reach logs, errors or the storefront
No log entry, error message, order metadata or storefront output SHALL contain the Merchant Secret,
the App Secret, an access token, or the text that was hashed to sign a request.

#### Scenario: PayHere refuses the App credentials
- **WHEN** PayHere answers an authentication error
- **THEN** the error that the merchant sees and the log entry contain the PayHere message and no secret or token

#### Scenario: Storefront markup
- **WHEN** the gateway returns the payment form
- **THEN** the markup holds the signed `hash` and no Merchant Secret

### Requirement: A payment starts as a signed PayHere form
When the shopper places an order, the gateway SHALL return one HTML form that posts to the PayHere
checkout page (live or sandbox) with the Merchant ID, a new attempt id as the PayHere order id, the
order total at two decimals, the order currency, the customer details, the return URLs, the
notification URL and a `hash` that is built on the server. It SHALL store the attempt id, the amount
and the currency with the order before the shopper leaves the store.

#### Scenario: Form is built
- **WHEN** a shopper places an LKR order of Rs. 1,050.50
- **THEN** the form posts the amount `1050.50`, the currency `LKR` and a `hash` that matches the PayHere formula for these values

#### Scenario: Two attempts for one order
- **WHEN** the shopper starts a payment for the same order a second time
- **THEN** the form holds a new attempt id and the stored attempt id is replaced

#### Scenario: Customer details are missing
- **WHEN** the order has no billing value for a customer field
- **THEN** the gateway uses the shipping or customer value for that field

#### Scenario: Customer values hold quotes or markup
- **WHEN** a customer value holds quotes, angle brackets or other markup characters
- **THEN** the form is still valid HTML and the hash is built from the exact values that the form posts

#### Scenario: Form has no secret
- **WHEN** the form is rendered
- **THEN** it holds exactly one form element, no Merchant Secret, and no script that holds an order value

#### Scenario: Customer values hold emojis or script
- **WHEN** a customer name, address, city or item text holds an emoji or a script tag
- **THEN** the form posts the value without them

#### Scenario: Live form host
- **WHEN** Sandbox Mode is off
- **THEN** the form posts to the PayHere live host with `www`

### Requirement: The payment form carries the store origin as Referer
PayHere refuses a payment whose browser request has no `Referer` header, while the store serves its checkout page
with a no-referrer policy. The gateway SHALL make the browser send the store's origin, and only the origin, with
the form post, without a change to the store's checkout response headers.

#### Scenario: Referrer policy
- **WHEN** the payment form is rendered
- **THEN** the markup sets the referrer policy to `origin` before the form is posted

#### Scenario: Order link is not leaked
- **WHEN** the form is posted
- **THEN** the request carries the store origin and not the checkout page path or the order UUID

### Requirement: Orders are found from the attempt id
The payment notification names the order only by the PayHere order id. The gateway SHALL find the
order from the attempt id that it stored, SHALL require that the order's stored attempt id equals the
one in the message, and SHALL change nothing when no order matches.

#### Scenario: Unknown attempt id
- **WHEN** a notification names an order id that no order holds
- **THEN** no order changes and a warning is logged

#### Scenario: Older attempt of the same order
- **WHEN** the shopper placed a second attempt and a signed notification reports payment for the first attempt
- **THEN** no order changes and a critical log entry tells the merchant to check the PayHere dashboard and refund it if the order is paid

### Requirement: A notification is trusted only with a valid signature
The gateway SHALL accept a payment notification only when its `md5sig` equals the signature that the
gateway computes from the posted merchant id, order id, amount, currency and status code and the
Merchant Secret, compared in constant time on the values exactly as posted, and when the posted
merchant id equals the configured Merchant ID. A notification that fails this check SHALL change no
order.

#### Scenario: Valid signature
- **WHEN** a notification arrives whose `md5sig` matches
- **THEN** the gateway reads its status code

#### Scenario: Bad signature
- **WHEN** a notification arrives with a wrong or missing `md5sig`
- **THEN** no order changes, a warning is logged and the gateway answers with an error

#### Scenario: Another merchant's notification
- **WHEN** a notification is signed correctly but names another Merchant ID
- **THEN** no order changes

#### Scenario: Amount is hashed as posted
- **WHEN** PayHere posts the amount `1050.00` and the signature covers that exact text
- **THEN** the signature check uses `1050.00` and does not reformat it

### Requirement: An order is paid only from a verified success notification
The gateway SHALL mark an order paid only from a notification with a valid signature and the success
status code, whose attempt id equals the stored one, whose amount equals the order total and whose
currency equals the order currency. The settlement SHALL run under the order lock and SHALL be safe
to repeat.

#### Scenario: Success notification matches
- **WHEN** a valid success notification matches the order
- **THEN** the order is marked paid once and the PayHere payment id is saved as the transaction id

#### Scenario: Notification sent twice
- **WHEN** two valid success notifications for the same attempt arrive at the same time
- **THEN** the order is settled once

#### Scenario: Amount differs
- **WHEN** a valid success notification reports another amount than the order total
- **THEN** the order is put on hold once and a critical log entry names both amounts

#### Scenario: Currency differs
- **WHEN** a valid success notification reports another currency than the order currency
- **THEN** the order is put on hold once and a critical log entry names both currencies

#### Scenario: Order already paid
- **WHEN** a valid success notification arrives for an order that is already paid with another PayHere payment id
- **THEN** the order does not change and a critical log entry tells the merchant to check for a double payment

#### Scenario: Order was cancelled
- **WHEN** a valid success notification arrives for a cancelled order
- **THEN** the order does not change and a critical log entry tells the merchant to refund it in PayHere

#### Scenario: Metadata is merged
- **WHEN** an order is settled
- **THEN** the saved gateway metadata keeps the attempt data from the start of the payment and adds the payment id, amount, currency, status code and method

### Requirement: Other statuses never pay an order
The gateway SHALL treat a verified notification with the pending, cancelled or charged-back status
as follows. Pending and cancelled SHALL change no order. A charged-back notification SHALL change no
order and SHALL write a critical log entry. A verified failed notification SHALL mark the order failed
only when the order is not paid, and a later success notification for the same attempt SHALL still
settle it.

#### Scenario: Pending payment
- **WHEN** a valid notification reports the pending status
- **THEN** the order stays unpaid and the gateway answers success

#### Scenario: Cancelled by the shopper
- **WHEN** a valid notification reports the cancelled status
- **THEN** the order stays unpaid and the gateway answers success

#### Scenario: Failed payment
- **WHEN** a valid notification reports the failed status for an unpaid order
- **THEN** the order is marked failed once

#### Scenario: Failed notification on a paid order
- **WHEN** a valid failed notification arrives for an order that is already paid
- **THEN** the order stays paid

#### Scenario: Failed try, then a good one
- **WHEN** a failed notification is followed by a valid success notification for the same attempt
- **THEN** the order ends paid

#### Scenario: Chargeback
- **WHEN** a valid notification reports a chargeback on a paid order
- **THEN** the order does not change and a critical log entry tells the merchant to check the PayHere dashboard

### Requirement: The notification is acknowledged correctly
The gateway SHALL answer a notification that it handled or ignored on purpose with success, and SHALL
answer with an error only when the signature is wrong or the result cannot be recorded, so that a retry
can help.

#### Scenario: Handled notification
- **WHEN** a notification settles an order, reports a pending or cancelled status, or names an unknown order
- **THEN** the gateway answers success

#### Scenario: Settlement cannot be recorded
- **WHEN** the database refuses the settlement
- **THEN** the order is not left half paid and the gateway answers with an error

### Requirement: Browser return sends the shopper to the right page and changes nothing
PayHere sends no payment state on the browser return. The gateway SHALL answer the return with a
redirect to the order success page for the success return, to the order failed page for the cancel
return, and to the store home page when no order matches. It SHALL NOT change an order from a return,
and SHALL NOT show an error page.

#### Scenario: Success return
- **WHEN** the shopper returns from PayHere with the success marker
- **THEN** the shopper goes to the order success page and the order does not change

#### Scenario: Cancel return
- **WHEN** the shopper returns with the cancel marker
- **THEN** the shopper goes to the order failed page and the order stays unpaid

#### Scenario: Forged return
- **WHEN** someone opens a success return URL for an unpaid order
- **THEN** the order stays unpaid

#### Scenario: Unknown order
- **WHEN** a return names no order
- **THEN** the shopper goes to the store home page

#### Scenario: Unexpected error
- **WHEN** any error happens while the gateway handles the return
- **THEN** the error is logged and the shopper goes to the store home page

### Requirement: Only card payments with a PayHere payment id can be refunded
PayHere refunds card payments only. The gateway SHALL refuse a refund of a wallet payment, of an order that has
no PayHere payment id, and of a store that has no App ID or App Secret saved. It SHALL refuse before it calls
PayHere, SHALL fail the refund with a message that points the merchant to the PayHere dashboard, and SHALL leave
no refund row.

#### Scenario: Wallet payment
- **WHEN** an admin refunds an order that the shopper paid with a wallet
- **THEN** the refund fails with a message that PayHere refunds only card payments and no call is made

#### Scenario: No PayHere payment id
- **WHEN** an admin refunds an order that has no PayHere payment id
- **THEN** the refund fails and no call is made

#### Scenario: App credentials missing
- **WHEN** an admin refunds an order and no App ID or App Secret is saved
- **THEN** the refund fails with a message that asks for the App ID and App Secret, or the PayHere dashboard

### Requirement: A refund is requested through PayHere and stays pending until it is final
For a refund that passes the checks, the gateway SHALL ask PayHere to refund the stored payment id, for the
whole total or for the refund amount, and SHALL keep the refund pending with the PayHere refund reference.
PayHere sends no refund notification, so the gateway SHALL complete the refund only when a later status check
shows that PayHere finished it.

#### Scenario: Full refund accepted
- **WHEN** PayHere accepts a refund of the whole order total
- **THEN** the request names the payment and holds no amount, the refund row holds the PayHere refund reference, stays pending, and a check is scheduled

#### Scenario: Partial refund accepted
- **WHEN** an admin refunds part of an order and PayHere accepts it
- **THEN** the request holds the refund amount as decimal text, the row stays pending, and a check is scheduled

#### Scenario: Refund refused
- **WHEN** PayHere answers that it cannot process the refund
- **THEN** the refund fails with the PayHere message and no refund row remains

#### Scenario: Access denied
- **WHEN** PayHere answers HTTP 401 because the domain or the server IP is not allowed
- **THEN** the refund fails with a message that names the API key domain and the live IP allow-list, and no refund row remains

#### Scenario: Full refund has no clear answer
- **WHEN** the request for a full refund times out or fails with a server error
- **THEN** the gateway asks PayHere for the payment status, treats a payment shown as refund requested, processing or refunded as accepted, and otherwise fails with a message to check the PayHere dashboard before trying again

#### Scenario: Partial refund has no clear answer
- **WHEN** the request for a partial refund times out or fails with a server error
- **THEN** the refund fails with a message to check the PayHere dashboard before trying again, and no refund row remains

#### Scenario: PayHere finishes the refund
- **WHEN** a scheduled check finds the payment in the refunded status
- **THEN** the refund is completed once

#### Scenario: Refund still open
- **WHEN** a scheduled check finds the payment in the refund requested or refund processing status
- **THEN** the refund stays pending and the next check is scheduled

#### Scenario: Last check
- **WHEN** the last scheduled check still finds no final state
- **THEN** a warning tells the merchant to check PayHere, and the refund stays pending

#### Scenario: Access token expired
- **WHEN** PayHere answers that the access token is expired or invalid
- **THEN** the gateway gets a new token and repeats the call once

### Requirement: A payment amount is sent in the scale of its currency
The gateway SHALL send and compare amounts, including a partial refund amount, as decimal text with two
decimals for LKR, USD, EUR, GBP and AUD, built from the order's minor units, and SHALL compare a reported amount
to the order total as whole minor units.

#### Scenario: Whole-number total
- **WHEN** an order total is 1,000 LKR
- **THEN** the form and the hash use `1000.00`

#### Scenario: Reported amount with a different format
- **WHEN** a notification reports `1050.5` for an order of 1,050.50
- **THEN** the amounts are equal as minor units, while the signature still uses the text exactly as posted
