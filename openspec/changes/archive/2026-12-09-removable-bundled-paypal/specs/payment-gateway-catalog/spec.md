## ADDED Requirements

### Requirement: Installable list includes bundled gateways

`GET /online-payments/installable` SHALL return each bundled online gateway
(PayPal) next to the catalog gateways, with its own name, description and local
icon. Its `is_installed` SHALL be false when it is removed and true otherwise.
Its `installed_version` SHALL be null, `update_available` false and
`update_blocked_reason` null. A catalog entry with the same id as a bundled
gateway SHALL be dropped.

When the catalog cannot be loaded, the endpoint SHALL fail as before, and SHALL
NOT return the bundled gateways alone.

#### Scenario: PayPal is listed

- **WHEN** PayPal is not removed and a client requests the installable list
- **THEN** the list contains a `paypal` entry with `is_installed` true and
  `update_available` false
- **AND** the popover shows it as "Added"

#### Scenario: PayPal is removed

- **WHEN** PayPal is removed and a client requests the installable list
- **THEN** the `paypal` entry has `is_installed` false
- **AND** the popover shows it with "Add"

#### Scenario: Catalog unreachable

- **WHEN** the catalog request fails and no cached list exists
- **THEN** the endpoint returns an error and the popover shows the error state
  with retry, with no PayPal row

#### Scenario: Catalog also lists PayPal

- **WHEN** the catalog contains an entry with id `paypal`
- **THEN** the list contains exactly one `paypal` entry, the bundled one

### Requirement: Bundled gateway install does not use the catalog

`POST /online-payments/install` with the id of a removed bundled gateway SHALL
restore that gateway without a catalog lookup and without a download. The URL and
checksum rules for catalog packages SHALL NOT apply to it.

#### Scenario: Re-adding PayPal from the popover

- **WHEN** PayPal is removed and the admin presses "Add" on the PayPal row
- **THEN** PayPal is added to the Payment methods list and the popover closes
- **AND** no request to the catalog server is made
