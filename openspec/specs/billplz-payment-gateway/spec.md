# billplz-payment-gateway Specification

## Purpose

Lets a Kirki eCommerce store take online payments in Malaysian ringgit through a Billplz account on
the Billplz hosted bill page.

## Requirements

### Requirement: Merchant configures the Billplz keys and mode
The Billplz gateway SHALL register as an online payment provider with the id `billplz` and SHALL
offer a Secret Key field, a Collection ID field and a Sandbox Mode switch. A missing Sandbox Mode
value SHALL mean sandbox. Partial saves SHALL work. The gateway SHALL accept only the currency MYR.

#### Scenario: Provider is registered
- **WHEN** the Billplz add-on is active
- **THEN** the store lists an online payment method with the id `billplz` that supports only MYR

#### Scenario: Sandbox Mode never saved
- **WHEN** the gateway calls Billplz and no Sandbox Mode value was saved
- **THEN** the call goes to the Billplz sandbox host, not the live host

#### Scenario: Credentials are missing
- **WHEN** a payment starts and the Secret Key or the Collection ID is not saved
- **THEN** the payment fails with an error before any call to Billplz

#### Scenario: Order currency is not MYR
- **WHEN** a payment starts for an order in another currency
- **THEN** the payment fails with an error before any call to Billplz

### Requirement: Secrets do not reach logs, errors or the storefront
No log entry, error message or storefront output SHALL contain the Secret Key or the
`Authorization` header.

#### Scenario: Billplz refuses the key
- **WHEN** Billplz answers 401
- **THEN** the error that the merchant sees and the log entry contain the Billplz message and no key

### Requirement: A payment starts as a Billplz bill
When the shopper places an order, the gateway SHALL create a Billplz bill in the configured
collection for the order total in sen, with the callback URL and the redirect URL of the store, and
SHALL send the shopper to the HTTPS bill page. It SHALL store the bill id, the amount and the
currency with the order before the shopper leaves the store.

#### Scenario: Bill is created
- **WHEN** a shopper places a MYR order of RM 10.50
- **THEN** one bill with the amount `1050` is created and the shopper is sent to the bill page

#### Scenario: Customer details are missing
- **WHEN** the order has no billing name or email
- **THEN** the gateway uses the shipping or customer values for each field

#### Scenario: Billplz rejects the bill
- **WHEN** Billplz refuses the create request or gives no clear answer
- **THEN** the order is not sent to a payment page, and the reason is logged

#### Scenario: Bill page is not HTTPS
- **WHEN** Billplz answers without a bill `url`, or with a `url` that does not start with `https://`
- **THEN** the payment fails with an error and the shopper is not redirected

### Requirement: Orders are found from the bill id
The callback and the browser return name only the bill id. The gateway SHALL find the order from
the bill id that it stored, and SHALL make no Billplz call when no order has that bill id.

#### Scenario: Unknown bill id
- **WHEN** a callback or a return names a bill id that no order holds
- **THEN** no call is made to Billplz and no order changes

#### Scenario: Older bill of the same order
- **WHEN** the shopper placed a second payment attempt and a callback names the first bill
- **THEN** no order changes and a warning is logged

### Requirement: An order is paid only after a bill query confirms it
The browser return and the callback SHALL be treated as hints. The gateway SHALL ask Billplz for the
bill and SHALL mark the order paid only when the bill is paid, belongs to the configured collection
and has the stored bill id, and its amount and paid amount equal the order total. The settlement
SHALL run under the order lock and SHALL be safe to repeat.

#### Scenario: Paid bill matches
- **WHEN** a hint arrives and the bill query reports a paid bill with the right amount
- **THEN** the order is marked paid once and the bill id is saved as the transaction id

#### Scenario: Callback and return arrive together
- **WHEN** the callback and the browser return confirm the same bill at the same time
- **THEN** the order is settled once

#### Scenario: Forged paid flag
- **WHEN** a request says `paid=true` and the bill query says the bill is due
- **THEN** the order stays unpaid

#### Scenario: Amount differs
- **WHEN** the paid bill has a different amount or paid amount than the order total
- **THEN** the order is put on hold once and a critical log entry names both amounts

#### Scenario: Bill of another collection
- **WHEN** the queried bill belongs to a collection other than the configured one
- **THEN** the order does not change and a critical log entry is written

#### Scenario: Order already paid
- **WHEN** a hint arrives for an order that is already paid
- **THEN** the order does not change

#### Scenario: Order was cancelled
- **WHEN** the bill is paid but the store order is cancelled
- **THEN** the order does not change and a critical log entry tells the merchant to refund it in Billplz

#### Scenario: Bill answer is unclear
- **WHEN** Billplz does not answer the bill query clearly
- **THEN** the order does not change, the shopper goes to the success page and a critical log entry is written

### Requirement: Browser return sends the shopper to the right page
The gateway SHALL answer the browser return with a redirect to the success page when the bill is
paid or the result is unknown, to the failed page when the bill is not paid, and to the store home
page when no order matches. It SHALL not show an error page.

#### Scenario: Paid return
- **WHEN** the shopper returns and the bill is paid
- **THEN** the shopper goes to the order success page

#### Scenario: Unpaid return
- **WHEN** the shopper returns and the bill is still due
- **THEN** the shopper goes to the order failed page and the order stays unpaid

#### Scenario: Unexpected error
- **WHEN** any error happens while the gateway handles the return
- **THEN** the error is logged and the shopper goes to the store home page

### Requirement: A failed payment never fails the order
The shopper can pay again on the bill page, so the gateway SHALL not mark an order failed from a
return or a callback.

#### Scenario: Failed try, then a good one
- **WHEN** a payment fails on the bill page and the shopper then pays successfully
- **THEN** the callback settles the order as paid

#### Scenario: Callback for a due bill
- **WHEN** a callback arrives and the bill query says the bill is due
- **THEN** the callback is acknowledged and the order does not change

### Requirement: The callback is acknowledged correctly
The gateway SHALL answer a callback that it handled or ignored on purpose with success, and SHALL
answer with an error only when the bill query gave no clear result, so that Billplz sends it again.

#### Scenario: Handled callback
- **WHEN** a callback settles an order or names an unknown bill
- **THEN** the gateway answers success

#### Scenario: Unclear bill query
- **WHEN** the bill query times out or fails with a server error
- **THEN** the gateway answers with an error so Billplz retries

### Requirement: Refunds are done in the Billplz dashboard
Billplz has no refund API for bills. An admin refund of a Billplz order SHALL fail with a message
that tells the admin to refund the payment in the Billplz dashboard, and SHALL not create a refund.

#### Scenario: Admin starts a refund
- **WHEN** an admin refunds a paid Billplz order
- **THEN** the refund fails with a message that points to the Billplz dashboard and no refund row remains
