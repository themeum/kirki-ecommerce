## MODIFIED Requirements

### Requirement: Merchant configures Afterpay credentials, region and environment

The system SHALL provide an online payment provider with the id `afterpay`. Its settings SHALL be the
Region (Australia, New Zealand, Canada or United States), Merchant ID, Secret Key, and a Sandbox Mode
flag. The Region SHALL NOT offer the United Kingdom. There SHALL be no default Region. A missing
Sandbox Mode value SHALL be treated as enabled, so that no live call occurs before the merchant turns
it off.

#### Scenario: Provider is registered

- **WHEN** the Afterpay plugin is active
- **THEN** the store's provider registry resolves the id `afterpay`
- **AND** the provider reports `is_offline` as `false`

#### Scenario: United Kingdom is not a Region

- **WHEN** the merchant saves the Afterpay settings with the Region `GB`
- **THEN** the save fails with a validation error that names the Region field
- **AND** the previously saved settings do not change

#### Scenario: Sandbox Mode has no saved value

- **WHEN** a request is built and the Sandbox Mode setting has no saved value
- **THEN** the request goes to the Afterpay sandbox host

#### Scenario: United States uses the same hosts

- **WHEN** the Region is United States
- **THEN** requests go to the same Afterpay sandbox or live host as every other Region
- **AND** the request uses the same authentication as every other Region

#### Scenario: Credentials are missing

- **WHEN** a customer starts a payment and the Merchant ID or the Secret Key is empty
- **THEN** the payment does not start, no call goes to Afterpay, and the reason is logged

#### Scenario: Clearpay plugin is active at the same time

- **WHEN** the Afterpay plugin and the Clearpay plugin are both active
- **THEN** each provider reads and saves only its own settings
- **AND** a customer return to one provider changes no order that the other provider started

### Requirement: Region sets the currency and the brand name

The system SHALL accept only the currency of the selected Region: AUD for Australia, NZD for New
Zealand, CAD for Canada, and USD for the United States. When no Region is selected, the system SHALL
accept AUD, NZD, CAD and USD. The system SHALL NOT accept GBP. The provider title that the shopper
sees SHALL be "Cash App Afterpay" for the United States, and "Afterpay" for Australia, New Zealand,
Canada, and when no Region is selected. The provider SHALL NOT show the name or the logo of Clearpay.

#### Scenario: UK region

- **WHEN** the saved Region value is `GB`
- **THEN** the provider acts as if no Region is selected
- **AND** the supported currencies do not include `GBP`
- **AND** the provider title is "Afterpay"

#### Scenario: US region

- **WHEN** the Region is United States
- **THEN** the supported currencies are exactly `USD`
- **AND** the provider title is "Cash App Afterpay"

#### Scenario: Australia region

- **WHEN** the Region is Australia
- **THEN** the supported currencies are exactly `AUD`
- **AND** the provider title is "Afterpay"

#### Scenario: No Region selected

- **WHEN** no Region is saved
- **THEN** the supported currencies are `AUD`, `NZD`, `CAD` and `USD`
- **AND** the provider title is "Afterpay"

#### Scenario: Order in another currency

- **WHEN** a customer starts a payment for an order whose currency is not the Region currency
- **THEN** the payment does not start and no call goes to Afterpay

#### Scenario: GBP order with no Region

- **WHEN** no Region is saved and a customer starts a payment for a GBP order
- **THEN** the payment does not start and no call goes to Afterpay

### Requirement: Admin refunds go to Afterpay once

When an admin refunds an Afterpay order, the system SHALL send a refund for the refund amount in the
order currency to Afterpay, for full and partial refunds. A repeat of the same refund after an unclear
answer SHALL use the same request identifier, so Afterpay does not refund twice. A refund that
Afterpay refuses or does not confirm SHALL stop the local refund with a clear error. A refund that
Afterpay accepts SHALL stay pending until a refund check finds it in the payment's refund list, and
SHALL then be completed.

#### Scenario: Partial refund

- **WHEN** the admin refunds 10.00 of a 50.00 AUD Afterpay order
- **THEN** Afterpay receives a refund of `"10.00"` AUD for the Afterpay order ID
- **AND** the local refund stays pending until the refund check completes it

#### Scenario: Amount above the remaining amount

- **WHEN** Afterpay answers the refund with `invalid_amount`
- **THEN** the local refund is not created and the admin sees Afterpay's message

#### Scenario: Unclear refund result

- **WHEN** the refund call times out
- **THEN** the local refund is not created and the admin sees a message that a repeat does not refund
  twice

#### Scenario: Order has no Afterpay payment

- **WHEN** the order has no Afterpay transaction ID
- **THEN** no refund call goes to Afterpay
