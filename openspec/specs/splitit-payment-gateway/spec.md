# splitit-payment-gateway Specification

## Purpose

Defines how a store takes and refunds Splitit instalment payments through the Splitit hosted page,
so that an order becomes paid only when the Splitit API reports an authorized plan that matches the
order.

## Requirements

### Requirement: Merchant configures Splitit credentials

The system SHALL provide an online payment provider with the id `splitit`. Its settings SHALL be a
Sandbox Mode switch, the API client ID, the API client secret, and the terminal API key. The system
SHALL store the client secret and the API key with every character unchanged. A missing Sandbox Mode
value SHALL mean sandbox.

#### Scenario: Provider is registered

- **WHEN** the Splitit plugin is active
- **THEN** the store's provider registry resolves the id `splitit`
- **AND** the provider reports `is_offline` as `false`

#### Scenario: A credential is missing

- **WHEN** a customer starts a payment and the client ID, the client secret or the API key is empty
- **THEN** the payment does not start
- **AND** the customer sees an error, a log entry records the reason, and no call goes to Splitit

#### Scenario: Partial save

- **WHEN** the merchant saves only the Sandbox Mode switch
- **THEN** the save succeeds and the other settings keep their values

#### Scenario: Sandbox is the default

- **WHEN** the Sandbox Mode value was never saved
- **THEN** every call goes to the Splitit sandbox hosts and none goes to the live hosts

### Requirement: Credentials do not reach logs, errors or the storefront

The system SHALL NOT write the client secret, the API key, an access token, an `Authorization`
header, or a request body with shopper data to a log entry, an order note, an error message, or the
storefront.

#### Scenario: An API call fails

- **WHEN** a Splitit API call or token call fails with any HTTP status or a connection error
- **THEN** the log entry and the error message do not hold the client secret, the API key, the
  access token, or the `Authorization` header

### Requirement: Access token is reused until it expires

The system SHALL get an access token with the OAuth 2 client-credentials grant, reuse it until shortly
before its stated lifetime ends, and keep tokens of the sandbox and live environments apart.

#### Scenario: Two payments in a short time

- **WHEN** two payments start within the token lifetime
- **THEN** only one token request goes to Splitit

#### Scenario: Token request is refused

- **WHEN** Splitit refuses the credentials
- **THEN** the payment does not start and the error tells the merchant to check the client ID and secret

### Requirement: Payment starts on the Splitit hosted page

The system SHALL start a payment by creating a Splitit payment-link plan for the order total at the
order currency's own scale, with automatic capture, and SHALL send the customer to the returned
checkout URL. The plan SHALL carry a merchant order reference that is new for every attempt, the
return URLs for success, failure and cancel, and the shopper's last name and email. The system
SHALL send no card data. The system SHALL require the checkout URL to start with `https://`.

#### Scenario: Payment starts

- **WHEN** a customer places an order with Splitit as the payment method
- **THEN** the system creates one plan and the customer is redirected to the checkout URL
- **AND** the order stores the attempt reference, the plan number, and the amount and currency that
  were sent

#### Scenario: Zero-decimal and three-decimal currencies

- **WHEN** the order currency has 0 or 3 decimal places
- **THEN** the amount sent has that many decimal places

#### Scenario: Second attempt

- **WHEN** the customer places a second order attempt for the same order
- **THEN** the new attempt has a new merchant order reference
- **AND** a return that carries the first attempt's reference does not settle the order

#### Scenario: Splitit refuses the plan

- **WHEN** Splitit answers the create call with an error
- **THEN** the payment does not start, the customer sees an error, and a log entry holds Splitit's message

#### Scenario: Create result is unknown

- **WHEN** the create call times out or gets a non-JSON or 5xx answer
- **THEN** the payment does not start, the customer sees an error, and a log entry records the reason

### Requirement: Order is paid only after Splitit confirms the plan

The system SHALL mark an order paid only after it reads the plan from the Splitit API and finds an
authorized plan with a status that means the sale is final, a merchant order reference equal to the
order's stored attempt reference, and an amount and currency equal to the order's. The browser
return and the webhook SHALL NOT mark an order paid on their own data. The system SHALL make every
Splitit call before it locks the order, then re-read the order under the lock.

#### Scenario: Plan matches

- **WHEN** the return or the webhook triggers a check and the plan is authorized and matches
- **THEN** the order is marked paid once, with the plan number as its transaction id

#### Scenario: Amount or currency differs

- **WHEN** the plan's amount or currency differs from the order's
- **THEN** the order is put on hold once, a critical log entry records the expected and received
  values, and the order is not marked paid

#### Scenario: Foreign attempt

- **WHEN** the plan's merchant order reference differs from the order's stored attempt reference
- **THEN** the order does not change and the system logs the mismatch

#### Scenario: Plan not authorized yet

- **WHEN** the plan is not authorized or is still pending approval
- **THEN** the order stays unpaid and does not fail

#### Scenario: Repeat confirmation

- **WHEN** the return and the webhook arrive together or one arrives twice
- **THEN** the order is settled once and the other call finds it already paid

#### Scenario: Order already cancelled

- **WHEN** a plan is confirmed for an order that is already cancelled
- **THEN** the order does not change and a critical log entry tells the merchant to refund the plan in Splitit

#### Scenario: Second payment on a settled order

- **WHEN** a different plan is confirmed for an order that is already paid
- **THEN** the order does not change and a critical log entry tells the merchant to check for a double payment

### Requirement: Customer return

The system SHALL end every browser return with a redirect to the checkout success page or the checkout
failed page of the matching order, or to the store home page when no order matches. The system SHALL
find the order from the return URL's attempt reference and SHALL NOT call Splitit for a reference that
matches no order.

#### Scenario: Success return

- **WHEN** the customer returns to the success URL and the plan is confirmed
- **THEN** the customer lands on the success page

#### Scenario: Success return, plan unknown

- **WHEN** the customer returns to the success URL and the Splitit read gives no clear answer
- **THEN** the customer lands on the success page, and a critical log entry says that money may have moved

#### Scenario: Unknown reference

- **WHEN** a return carries a reference that matches no order
- **THEN** no call goes to Splitit and the customer goes to the store home page

#### Scenario: Provider error during return

- **WHEN** any error occurs while the system handles a return
- **THEN** the error is logged and the customer is still redirected

### Requirement: Failure and cancel never fail a paid order

The system SHALL treat the failure and cancel returns as hints, SHALL read the plan from Splitit
before it changes an order, and SHALL send the customer to the checkout failed page. The system SHALL
fail an order only when Splitit reports a final failed or cancelled plan, and never when the order is
settled.

#### Scenario: Cancel return

- **WHEN** the customer returns to the cancel URL
- **THEN** the customer lands on the failed page and the order is not changed unless Splitit reports a final cancelled plan

#### Scenario: Forged failure on a paid order

- **WHEN** a failure return arrives for an order that is already paid
- **THEN** the order stays paid

#### Scenario: Plan was approved after a failure return

- **WHEN** a failure return arrives and Splitit reports the plan as authorized
- **THEN** the order is settled as in a success

### Requirement: Webhook is a hint

The system SHALL accept a Splitit webhook as a request to read the named plan from the Splitit API.
The system SHALL answer 2xx for a webhook that it handled or ignored on purpose, and a 4xx answer
only when a retry can help. The system SHALL show the webhook URL to the merchant.

#### Scenario: Plan-created event

- **WHEN** a plan-created webhook names a plan whose order is unpaid
- **THEN** the system confirms the plan with the API and settles the order as in a return

#### Scenario: Unknown plan

- **WHEN** a webhook names a plan that matches no order
- **THEN** no settlement happens and the system answers 2xx

#### Scenario: Forged webhook

- **WHEN** a webhook names a real plan but its body claims a paid state
- **THEN** the system ignores the claim and acts only on what the API reports

#### Scenario: Event that the add-on does not use

- **WHEN** a webhook has another event type
- **THEN** the system answers 2xx and changes nothing

#### Scenario: API gives no clear answer

- **WHEN** the API read for a webhook times out or fails
- **THEN** the system answers 4xx so that Splitit may retry, and logs the reason

### Requirement: Admin refunds go to Splitit

The system SHALL send each full or partial admin refund to the Splitit refund API for the order's
plan, with the amount at the currency's scale and a deterministic reference, so that a repeat of the
same refund is not made twice. The system SHALL keep the refund pending until Splitit reports it as
done. The system SHALL refuse a refund when the order has no plan number.

#### Scenario: Full refund

- **WHEN** an admin refunds the full order
- **THEN** one refund request for the full amount goes to Splitit and the refund stays pending

#### Scenario: Partial refunds

- **WHEN** an admin makes two partial refunds in turn
- **THEN** each refund has its own reference and its own request

#### Scenario: Repeat after an unknown result

- **WHEN** a refund request times out and the admin tries the same refund again
- **THEN** the second request carries the same reference as the first

#### Scenario: Splitit rejects the refund

- **WHEN** Splitit answers the refund request with an error
- **THEN** the refund is not created and the admin sees Splitit's message

#### Scenario: Result unknown

- **WHEN** the refund request gives no clear answer
- **THEN** the admin sees a message to check the Splitit dashboard before they try again

#### Scenario: Refund webhook completes the refund

- **WHEN** a refund-completed webhook arrives for a pending refund and the API reports the refund as done
- **THEN** the refund is completed once

#### Scenario: Refund webhook for a done or missing refund

- **WHEN** a refund-completed webhook arrives for a refund that is already complete or that has no pending row
- **THEN** no call changes the refund and the system answers 2xx

#### Scenario: Refund failed at Splitit

- **WHEN** the API reports that the refund failed
- **THEN** the refund is not completed and a log entry tells the merchant to check the dashboard

### Requirement: Accepted currencies come from Splitit

The system SHALL NOT restrict currencies in the store, because Splitit publishes no fixed list that
holds for every merchant account. When Splitit refuses a currency, the system SHALL show Splitit's
message and start no payment.

#### Scenario: Currency not enabled on the account

- **WHEN** the order currency is not enabled for the merchant's Splitit terminal
- **THEN** the create call fails, the customer sees an error, and a log entry holds Splitit's message

### Requirement: Changes made in Splitit reach the order
The add-on SHALL read the plan from the Splitit API for a plan-canceled, plan-deleted, refund-succeeded, refund-failed or dispute event, and SHALL act only on what the API shows. A canceled or deleted plan SHALL fail an unpaid order and put a paid order on hold. A dispute that is open, pending, under review or lost SHALL put a paid order on hold, and the add-on SHALL NOT refund or cancel the order. A refund-succeeded or refund-failed event, which carries no refund ID, SHALL complete or cancel the pending refunds of the order that the plan lists.

#### Scenario: Plan canceled in Splitit after payment
- **WHEN** a plan-canceled event arrives for a paid order and the API reports the plan as canceled
- **THEN** the order goes on hold and a critical log entry is written

#### Scenario: Plan still active
- **WHEN** a plan-canceled event arrives and the API reports the plan as active
- **THEN** the order does not change

#### Scenario: Dispute opened
- **WHEN** a dispute webhook with status Open arrives for a paid order
- **THEN** the order goes on hold, a critical log entry is written, and no refund is made

#### Scenario: Refund failed event
- **WHEN** a refund-failed event arrives and the plan lists the pending refund as failed
- **THEN** the pending refund row is cancelled

#### Scenario: Unclear API result
- **WHEN** the API gives no clear result while one of these events is handled
- **THEN** the webhook answers false so that Splitit sends it again
