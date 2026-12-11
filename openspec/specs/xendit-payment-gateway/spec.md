# xendit-payment-gateway Specification

## Purpose

Lets a Kirki eCommerce store take online payments through a Xendit account on the Xendit hosted
payment page, and refund them from the store admin.

## Requirements

### Requirement: Merchant configures the Xendit secret key and country
The Xendit gateway SHALL register as an online payment provider with the id `xendit` and SHALL offer
a secret key field and an account country field (Indonesia, Philippines, Vietnam, Thailand,
Singapore, Malaysia). The country SHALL fix the one currency that the gateway accepts: IDR, PHP, VND,
THB, SGD or MYR. With no country saved, the gateway SHALL not restrict the currency. Partial saves
SHALL work.

#### Scenario: Provider is registered
- **WHEN** the Xendit add-on is active
- **THEN** the store lists an online payment method with the id `xendit`

#### Scenario: Currency follows the country
- **WHEN** the saved country is the Philippines
- **THEN** the gateway accepts PHP only, and a checkout in another currency fails before any call to Xendit

#### Scenario: Secret key or country is missing
- **WHEN** a payment starts and no secret key or no country is saved
- **THEN** the payment fails with an error before any call to Xendit

### Requirement: Payment starts on the Xendit hosted page
When an order is placed, the gateway SHALL create a Xendit payment session in hosted page mode for
the order total and currency, with a new attempt reference, and SHALL send the shopper to the page
URL that Xendit returns. The gateway SHALL send that page URL to the shopper only when it starts with
`https://`.

#### Scenario: Session created
- **WHEN** the shopper places an order with the gateway
- **THEN** Xendit receives a session with the order total, the currency, the account country, the attempt reference and the shopper details, and the shopper is redirected to the Xendit page

#### Scenario: Xendit refuses or gives no page
- **WHEN** Xendit refuses the session or returns no `https://` page URL
- **THEN** the payment fails, the reason is logged, and the order is not marked paid

#### Scenario: Attempt is stored
- **WHEN** the session is created
- **THEN** the order stores the attempt reference, the session id, and the amount and currency that were sent, and no secret

### Requirement: An order is paid only after Xendit confirms it
The gateway SHALL mark an order paid only after the Xendit API reports the stored session of the
attempt as `COMPLETED`. The browser return and the webhook SHALL only trigger that check. The check
SHALL hold the order, and not mark it paid, when the reported amount or currency differs from the
order.

#### Scenario: Confirmed payment
- **WHEN** the return or a webhook triggers a check and Xendit reports the session `COMPLETED` for the order amount and currency
- **THEN** the order is marked paid once, and the Xendit payment id is stored as the transaction id

#### Scenario: Forged return or webhook
- **WHEN** a return or webhook names an attempt that is not the stored one, or Xendit reports the session as not completed
- **THEN** the order is not marked paid

#### Scenario: Amount or currency differs
- **WHEN** Xendit reports a completed session whose amount or currency differs from the order
- **THEN** the order is put on hold once, a critical log names both values, and the shopper sees the success page

#### Scenario: Repeated confirmation
- **WHEN** two checks confirm the same session at the same time or one after the other
- **THEN** the order is settled once

#### Scenario: Order was cancelled before the payment
- **WHEN** Xendit reports a completed session for an order that was cancelled
- **THEN** the order is not marked paid and a critical log tells the merchant to refund it in Xendit

#### Scenario: Xendit gives no clear answer
- **WHEN** the check cannot reach Xendit or gets an unclear answer during the return
- **THEN** the shopper sees the success page, and a critical log tells the merchant to check the order

### Requirement: Return and webhook share one URL
The gateway SHALL accept the Xendit webhook and the shopper return on the store webhook URL. A
return SHALL always end in a redirect to the store success page, the store failed page, or the home
page. A webhook with an unknown event or an unknown attempt SHALL be acknowledged with no Xendit call.

#### Scenario: Paid return
- **WHEN** the shopper returns after paying and Xendit reports the session `COMPLETED`
- **THEN** the shopper is redirected to the success page

#### Scenario: Cancel return
- **WHEN** the shopper returns from the cancel link while the session is still open
- **THEN** the order does not change and the shopper is redirected to the failed page

#### Scenario: Unknown attempt
- **WHEN** a return or webhook names an attempt that matches no order
- **THEN** no call to Xendit is made, and the shopper goes to the home page (return) or Xendit gets a success answer (webhook)

#### Scenario: Webhook the gateway does not handle
- **WHEN** Xendit sends an event other than the session and refund events
- **THEN** the gateway answers success and changes nothing

#### Scenario: Xendit cannot be read during a webhook
- **WHEN** a webhook triggers a check and the Xendit API gives no clear answer
- **THEN** the gateway answers with a client error, so Xendit sends the webhook again

### Requirement: Expired sessions fail the payment
When Xendit reports the session of the stored attempt as `EXPIRED` and the order is not settled, the
gateway SHALL mark the payment failed once. A paid order SHALL NOT be failed by an expiry.

#### Scenario: Expiry webhook
- **WHEN** the `payment_session.expired` webhook arrives and Xendit reports the session `EXPIRED`
- **THEN** the order payment is marked failed once

#### Scenario: Expiry on a paid order
- **WHEN** an expiry message arrives for an order that is already paid
- **THEN** the order stays paid

### Requirement: Admin can refund a Xendit payment
The gateway SHALL send a full or partial admin refund to Xendit for the stored Xendit payment, with a
reference that stays the same when the same refund is sent again. The refund SHALL stay pending until
the Xendit refund webhook, after the gateway reads the refund from Xendit, reports it `SUCCEEDED`
(completed) or `FAILED` (cancelled).

#### Scenario: Refund accepted
- **WHEN** the admin refunds part or all of a paid order and Xendit accepts the refund
- **THEN** the refund stays pending and stores the Xendit refund id

#### Scenario: Refund refused
- **WHEN** Xendit refuses the refund (for example the channel does not allow a partial refund)
- **THEN** the admin sees the Xendit message and no refund is created

#### Scenario: No clear answer
- **WHEN** Xendit gives no clear answer to the refund request
- **THEN** the admin sees a message to check the Xendit dashboard before trying again

#### Scenario: Refund webhook
- **WHEN** a refund webhook arrives for a pending refund and Xendit reports the refund `SUCCEEDED`
- **THEN** the refund is completed once

#### Scenario: Refund failed
- **WHEN** a refund webhook arrives and Xendit reports the refund `FAILED`
- **THEN** the refund is cancelled and a warning is logged

#### Scenario: Order has no Xendit payment id
- **WHEN** the admin refunds an order that has no stored Xendit payment id
- **THEN** the refund is refused before any call to Xendit

### Requirement: Secrets do not reach logs, errors or the storefront
No log entry, error message or storefront output SHALL contain the secret key, the Authorization
header, or a card number.

#### Scenario: Error from Xendit
- **WHEN** a call to Xendit fails
- **THEN** the message holds the Xendit message or code only, with no key and no header

### Requirement: Add-on ships with its logo
The add-on SHALL include `assets/logo.svg`, the official Xendit mark, with no script, no event
attribute and no external reference.

#### Scenario: Build without the logo
- **WHEN** the gateway is built without `assets/logo.svg`
- **THEN** the build stops
