# global-payments-payment-gateway Specification

## Purpose

Defines how a store takes and refunds Global Payments payments, through the hosted payment page or card fields
in checkout, so that an order becomes paid only when Global Payments confirms a
matching transaction.

## Requirements

### Requirement: Merchant configures Global Payments

The system SHALL provide an online payment provider with the id `global-payments`. Its settings
SHALL be the App ID, App Key, account country, and Sandbox Mode. The system SHALL treat a missing Sandbox Mode value as
enabled. The system SHALL store the App Key unchanged.

#### Scenario: Credentials are missing

- **WHEN** a customer starts a payment and the App ID or App Key is empty
- **THEN** the payment does not start
- **AND** no call goes to Global Payments

#### Scenario: Sandbox Mode has no saved value

- **WHEN** a call to Global Payments occurs and Sandbox Mode has no saved value
- **THEN** the call goes to the sandbox host

### Requirement: The plugin picks the payment account

The system SHALL take the account name of the payment page from the accounts of the app. It SHALL
use `transaction_processing_hpp` when the app has that account, else `transaction_processing`.

#### Scenario: The app has a separate payment page account

- **WHEN** a payment starts and the app lists `transaction_processing_hpp`
- **THEN** the payment page uses that account

### Requirement: Only supported countries can be the account country

The account country SHALL offer only the countries that Global Payments accepts, which the design
lists. The system SHALL refuse to save any other country. A saved country that is not supported
SHALL be treated as empty.

#### Scenario: The account country list

- **WHEN** the merchant opens the account country list
- **THEN** it shows the supported countries only, and Bangladesh is not one of them

#### Scenario: A saved country that is not supported

- **WHEN** the saved account country is not supported and a customer places an order
- **THEN** the system uses the hosted page with the customer's country

### Requirement: Secrets stay on the server

The system SHALL NOT write the App Key or a server access token to a log, an order note, an
error message, or a page.

#### Scenario: A request to Global Payments fails

- **WHEN** a call returns an error or no answer
- **THEN** the log entry and the error hold no App Key and no access token

### Requirement: Only tested currencies are accepted

The system SHALL declare as supported only the currencies that the design lists, SHALL send the
order amount in minor units, and SHALL show the Global Payments message when the account refuses a
currency.

#### Scenario: A currency that is not listed

- **WHEN** the customer pays in SGD or JPY
- **THEN** checkout does not offer Global Payments

#### Scenario: The account refuses the currency

- **WHEN** Global Payments rejects the payment request for the currency
- **THEN** the payment does not start and the reason is logged

### Requirement: Hosted payment page

The system SHALL create a payment page for the order total with a
reference that is unique for each attempt, and SHALL send the customer to it. The page SHALL offer cards only.

#### Scenario: The page is created

- **WHEN** a customer places an order
- **THEN** the customer is redirected to an HTTPS Global Payments page
- **AND** the order stores the attempt reference, amount, and currency

#### Scenario: The customer cancels

- **WHEN** the customer returns through the cancel link
- **THEN** the order does not change and the customer sees the failed page

### Requirement: An order is paid only after confirmation

The system SHALL mark an order paid only when Global Payments reports a captured or funded
transaction whose reference, amount, and currency match the order. The report SHALL be a
transaction query or a hosted page result with a valid signature. The system SHALL settle one
payment one time.

#### Scenario: Matching transaction

- **WHEN** the query reports a captured transaction that matches
- **THEN** the order is paid and stores the transaction id

#### Scenario: Amount or currency differs

- **WHEN** the query reports another amount or currency
- **THEN** the order is put on hold and a critical log entry is written

#### Scenario: Signed hosted result

- **WHEN** the hosted page result has a valid signature and reports a matching captured transaction
- **THEN** the order is paid without a transaction query

#### Scenario: Forged result

- **WHEN** a result arrives with a wrong signature or an unknown reference
- **THEN** the message alone does not change any order

#### Scenario: Repeated result

- **WHEN** the same payment is reported again by the return or the status message
- **THEN** the order does not change again

#### Scenario: Cancelled order

- **WHEN** a payment succeeds for an order that was cancelled
- **THEN** the order stays cancelled and a critical log entry asks for a refund

#### Scenario: Pending payment

- **WHEN** the transaction is still pending
- **THEN** the customer sees the success page and a later status message can pay the order

### Requirement: One declined card does not fail a hosted page order

The system SHALL fail a hosted page order only from a failure return, and only when no paid and
no open transaction exists for the attempt.

#### Scenario: A second try succeeded

- **WHEN** a failure arrives and a search finds a captured transaction
- **THEN** the order is paid

#### Scenario: A signed decline while the search lags

- **WHEN** a signed `DECLINED` result arrives, the search still shows that transaction as open, and
  no other transaction is paid or open
- **THEN** the order fails and the customer sees the failed page

### Requirement: Card fields in checkout

When the account country is in Asia Pacific, the system SHALL collect the card in Global Payments fields in
checkout, SHALL give the browser only a single-use tokenization token, and SHALL take the charge
amount from the order.

#### Scenario: An Asia Pacific account

- **WHEN** a customer places an order and the account country is in Asia Pacific
- **THEN** a card dialog opens and the card data does not reach the store server

#### Scenario: Another account country

- **WHEN** a customer places an order and the account country is elsewhere or empty
- **THEN** the customer is redirected to the hosted payment page

#### Scenario: A repeated charge request

- **WHEN** the charge step runs again for the same attempt
- **THEN** the card is charged one time only

### Requirement: 3-D Secure before the charge

The system SHALL check 3-D Secure enrollment and SHALL authenticate an enrolled card before the
charge.

#### Scenario: Authentication fails

- **WHEN** an enrolled card does not pass authentication
- **THEN** the card is not charged and the payment fails

#### Scenario: The card is not enrolled

- **WHEN** the card is not enrolled in 3-D Secure
- **THEN** the card is charged without authentication

### Requirement: Refunds

The system SHALL send full and partial refunds to Global Payments, SHALL keep an accepted refund
pending, and SHALL complete it from a scheduled check. A rejected refund SHALL leave no refund
record. A repeat of the same refund request SHALL NOT refund twice.

#### Scenario: Refund accepted

- **WHEN** Global Payments accepts a refund
- **THEN** the refund stays pending until the check reads a successful refund transaction

#### Scenario: Refund rejected

- **WHEN** Global Payments rejects a refund
- **THEN** the merchant sees the reason and the refund record is removed

#### Scenario: Refund result unknown

- **WHEN** the refund call gives no clear answer
- **THEN** the merchant is told to check the Global Payments dashboard before a new try

### Requirement: The system checks a payment that stays unpaid
The system SHALL schedule a payment check for each payment attempt. A check SHALL search the
transactions by the reference of the attempt, SHALL settle a paid one, and SHALL never fail an
order.

#### Scenario: The payment is final after the customer returns
- **WHEN** the order is unpaid at the check and Global Payments reports a captured transaction
- **THEN** the order becomes paid and no later check is scheduled

### Requirement: A refused currency is a failed payment

When Global Payments answers a charge with the detailed error code `50024` (currency card
combination not allowed), the system SHALL treat the charge as refused, also when the HTTP status is
5xx. It SHALL mark the payment as failed and send the customer to the failed page. Every other 5xx
answer SHALL stay an unknown result.

#### Scenario: The currency is refused

- **WHEN** a card charge is answered with HTTP 502 and the detailed error code `50024`
- **THEN** the payment is marked as failed and the customer sees the failed page

#### Scenario: Another server error

- **WHEN** a card charge is answered with HTTP 502 and another error code
- **THEN** the system searches for the payment and does not mark the order as failed from this answer

### Requirement: A payment that cannot start goes to the failed page

When the system cannot start a payment, it SHALL send the customer to the checkout failed page,
SHALL leave the order unpaid, and SHALL write the reason that Global Payments gave to the store log.

#### Scenario: The currency is not allowed

- **WHEN** Global Payments answers the payment page request with "Currency SGD not allowed"
- **THEN** the customer sees the failed page, the order stays unpaid, and the log holds that reason

