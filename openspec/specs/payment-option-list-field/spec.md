# payment-option-list-field Specification

## Purpose

Lets a payment gateway offer a long list of options that the merchant adds and removes in the settings dialog, where an option can have its own settings.

## Requirements

### Requirement: A gateway declares an option list
The payment settings form SHALL support the field type `option_list`. Each option SHALL have a value and a label, and MAY have a group and its own fields. The form SHALL take all labels, groups, and fields from the gateway.

#### Scenario: Gateway declares the field
- **WHEN** a gateway declares an `option_list` field and the merchant opens its settings
- **THEN** the form shows the field label, the number of added options, the total number of options, and an add button

#### Scenario: No option is added
- **WHEN** the saved value is empty or absent
- **THEN** the form shows no option row and tells the merchant how to add one

### Requirement: Merchant adds and removes options
The add button SHALL open a menu of all options under their group headings, with a mark on each added option. A choice in the menu SHALL add the option, or remove it when it is added already, and the menu SHALL stay open. Each added option SHALL show as a row with a remove button. The menu and the buttons SHALL work with the keyboard and SHALL have accessible names.

#### Scenario: Add an option
- **WHEN** the merchant chooses an option that is not added
- **THEN** a row for it shows, and the menu marks it as added

#### Scenario: Remove an option
- **WHEN** the merchant uses the remove button of a row, or chooses the added option in the menu
- **THEN** the row goes away and the option is no longer in the value

#### Scenario: Collapse the list
- **WHEN** the merchant collapses the list
- **THEN** the rows are hidden and the count still shows

### Requirement: Long lists have a search
The menu SHALL show a search field when the list has more than 10 options. The search SHALL match the option label.

#### Scenario: Search
- **WHEN** the merchant types text in the search field
- **THEN** the menu shows only the options with a matching label and their groups

#### Scenario: No match
- **WHEN** no label matches
- **THEN** the menu says that there is no match

#### Scenario: Short list
- **WHEN** the list has 10 options or fewer
- **THEN** the menu has no search field

### Requirement: An option can have its own fields
The row of an added option with fields SHALL open and close to show them. The fields SHALL be the same types as other settings fields. Their values SHALL be saved under their own names, not inside the list value. The values SHALL be kept when the option is removed.

#### Scenario: Open an option
- **WHEN** the merchant opens the row of an option that has fields
- **THEN** the fields of that option show under it

#### Scenario: Option without fields
- **WHEN** an added option has no fields
- **THEN** its row has no open control

#### Scenario: Option is removed and added again
- **WHEN** the merchant removes an option, saves, and adds it later
- **THEN** its fields hold the saved values

### Requirement: The form shows which options need setup
An added option SHALL show "Needs setup" while one of its required fields is empty, and the list header SHALL show how many options need setup. This status SHALL NOT block a save.

#### Scenario: Required field is empty
- **WHEN** the merchant adds an option that has an empty required field
- **THEN** its row opens and shows "Needs setup"

#### Scenario: Setup is complete
- **WHEN** the merchant fills all required fields of the option
- **THEN** the "Needs setup" status goes away before any save

#### Scenario: Server rejects an option field
- **WHEN** a save fails with an error on a field of an added option whose row or list is closed
- **THEN** the list and the row open and the error shows on that field

### Requirement: The value is a list of option values
The form SHALL save the field as a list of the values of the added options.

#### Scenario: Save
- **WHEN** the merchant adds two options and saves
- **THEN** the request holds a list with those two values under the field name
