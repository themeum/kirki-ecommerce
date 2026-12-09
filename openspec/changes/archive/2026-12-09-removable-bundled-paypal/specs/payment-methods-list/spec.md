## MODIFIED Requirements

### Requirement: Each provider is one row in a single stacked list

The Payment methods card SHALL show every registered provider as one row of a single stacked
list, in the order returned by the combined listing. Each row SHALL show the provider's icon and
name at the left.

Rows SHALL keep the standard stacked-list divider between them. A hovered row SHALL show a
highlighted background and SHALL NOT show an extra top or bottom border.

When the list has no rows, the card SHALL show, below its header, an inner card with the payment
icon and the text "No payment methods yet. Add one so customers can pay at checkout." The header
"Add" button SHALL stay the only action. The empty state SHALL show at once when the last row is
deleted or removed, before the server responds.

#### Scenario: Listing providers

- **WHEN** the Payments settings page loads with three registered providers
- **THEN** the card shows one stacked list with three rows in the returned order
- **AND** a divider line shows between the rows

#### Scenario: Hovering a row

- **WHEN** the pointer moves over a row
- **THEN** that row shows a highlighted background and no extra border
- **AND** the layout of the other rows does not move

#### Scenario: No method listed

- **WHEN** the Payments settings page loads with no registered providers
- **THEN** the card shows the empty state text below its header
- **AND** the card shows no stacked list

#### Scenario: Last method removed

- **WHEN** an administrator confirms the removal of the only row in the list
- **THEN** the empty state replaces the list

### Requirement: Row actions keep their existing behaviour

The switch SHALL enable or disable the provider through its per-kind endpoint. The edit button
SHALL open the offline edit dialog for an offline provider and the online settings dialog for an
online provider. The delete button SHALL ask for confirmation and then delete an offline provider
or remove an online provider.

Every row, the PayPal row included, SHALL show the delete button.

The confirmation for an online provider SHALL have the title "Remove payment gateway?", the
confirm text "Remove", and the description "Customers will no longer be able to pay with this
gateway at checkout. Its settings are saved, so you can add it back at any time with the Add
button." It SHALL NOT mention plugins.

#### Scenario: Deleting an offline provider

- **WHEN** an administrator clicks delete on an offline provider row and confirms
- **THEN** the provider is deleted and its row is removed

#### Scenario: PayPal row

- **WHEN** the PayPal row shows its actions
- **THEN** it shows the delete button, the edit button and the switch

#### Scenario: Removing PayPal

- **WHEN** an administrator clicks delete on the PayPal row and confirms
- **THEN** the PayPal row is removed from the list
- **AND** the "Add a payment method" popover shows PayPal with "Add"

#### Scenario: Online remove confirmation text

- **WHEN** an administrator clicks delete on any online provider row
- **THEN** the confirmation shows the generic online text
- **AND** the text does not contain the word "plugin"

#### Scenario: Toggling a provider

- **WHEN** an administrator turns off the switch on an enabled provider row
- **THEN** the provider is disabled through its per-kind endpoint
