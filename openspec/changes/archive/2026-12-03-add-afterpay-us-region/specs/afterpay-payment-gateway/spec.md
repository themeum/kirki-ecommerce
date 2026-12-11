## MODIFIED Requirements

### Requirement: Merchant configures Afterpay credentials, region and environment

The system SHALL provide an online payment provider with the id `afterpay`. Its settings SHALL be the
Region (Australia, New Zealand, Canada, United Kingdom or United States), Merchant ID, Secret Key, and
a Sandbox Mode flag. There SHALL be no default Region. A missing Sandbox Mode value SHALL
be treated as enabled, so that no live call occurs before the merchant turns it off.

#### Scenario: Provider is registered

- **WHEN** the Afterpay plugin is active
- **THEN** the store's provider registry resolves the id `afterpay`
- **AND** the provider reports `is_offline` as `false`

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

### Requirement: Region sets the currency and the brand name

The system SHALL accept only the currency of the selected Region: AUD for Australia, NZD for New
Zealand, CAD for Canada, GBP for the United Kingdom, and USD for the United States. When no Region is
selected, the system SHALL accept all five currencies. The provider title that the shopper sees SHALL
be "Clearpay" for the United Kingdom, "Cash App Afterpay" for the United States, "Afterpay" for
Australia, New Zealand and Canada, and "Afterpay / Clearpay" when no Region is selected.

#### Scenario: UK region

- **WHEN** the Region is United Kingdom
- **THEN** the supported currencies are exactly `GBP`
- **AND** the provider title is "Clearpay"

#### Scenario: US region

- **WHEN** the Region is United States
- **THEN** the supported currencies are exactly `USD`
- **AND** the provider title is "Cash App Afterpay"

#### Scenario: No Region selected

- **WHEN** no Region is saved
- **THEN** the supported currencies are `AUD`, `NZD`, `CAD`, `GBP` and `USD`
- **AND** the provider title is "Afterpay / Clearpay"

#### Scenario: Order in another currency

- **WHEN** a customer starts a payment for an order whose currency is not the Region currency
- **THEN** the payment does not start and no call goes to Afterpay
