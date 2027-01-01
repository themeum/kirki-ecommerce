# payment-methods-list Specification

## Purpose

Defines the admin Payment methods list on the Payments settings page: how each row shows a
provider, which actions a row offers and when they are visible, and how an administrator drags
rows to change the provider order.
## Requirements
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

### Requirement: Row actions are icon controls revealed on interaction

Each row SHALL offer, at the right, a delete icon button, an edit icon button, and an
enable/disable switch, in that order. The row SHALL NOT offer a "more actions" (three-dots) menu.

The actions SHALL be visible when the row is hovered, when a control in the row has keyboard
focus, and at all times on devices that cannot hover. Otherwise the actions SHALL be hidden
without changing the row's size.

The delete and edit buttons SHALL each have an accessible name that includes the action.

#### Scenario: Actions on hover

- **WHEN** the pointer moves over a row
- **THEN** the delete, edit and switch controls show at the right of that row

#### Scenario: Actions with keyboard focus

- **WHEN** a keyboard user moves focus to a control inside a row
- **THEN** that row's actions show

#### Scenario: Actions on a touch device

- **WHEN** the page renders on a device that cannot hover
- **THEN** every row shows its actions without interaction

#### Scenario: No three-dots menu

- **WHEN** any row renders
- **THEN** it contains no "more actions" dropdown trigger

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

### Requirement: A drag handle replaces the icon on interaction

When a row's actions are visible, the row SHALL show a drag handle in place of the provider's
icon, at the same position and size. When the actions are hidden, the row SHALL show the
provider's icon. The drag handle SHALL be a focusable control with an accessible name.

#### Scenario: Handle on hover

- **WHEN** the pointer moves over a row
- **THEN** the provider's icon is replaced by the drag handle
- **AND** the provider name does not move

#### Scenario: Icon when idle

- **WHEN** no pointer, focus or touch-device condition applies to a row
- **THEN** the row shows the provider's icon and no drag handle

### Requirement: Rows are reordered by dragging the handle

An administrator SHALL be able to change the provider order by dragging a row's handle. Only the
handle SHALL start a drag; a click on the handle without movement, or on any other part of the
row, SHALL NOT start one. The drag SHALL move only along the vertical axis and stay within the
list.

A keyboard user SHALL be able to reorder: with focus on the handle, a key press picks up the row,
arrow keys move it, a key press drops it, and Escape cancels.

While a row is dragged, an overlay with rounded corners SHALL follow the pointer and show the
row's handle and name, without action controls. The original row SHALL stay in place at reduced
opacity as the drop placeholder.

#### Scenario: Dragging a row to a new position

- **WHEN** an administrator drags the third row's handle above the first row and drops it
- **THEN** the dragged row becomes the first row
- **AND** the new order shows at once, before the server responds

#### Scenario: Overlay during a drag

- **WHEN** an administrator drags a row
- **THEN** a rounded overlay that shows the row's handle and name follows the pointer
- **AND** the original row stays in place at reduced opacity

#### Scenario: Reordering with the keyboard

- **WHEN** a keyboard user focuses a row's handle, picks the row up, presses the down arrow once,
  and drops it
- **THEN** the row moves one position down

#### Scenario: Cancelling a drag

- **WHEN** an administrator presses Escape during a drag, or drops the row at its original position
- **THEN** the order does not change
- **AND** no save request is sent

#### Scenario: Clicking a row

- **WHEN** an administrator clicks the row name or the handle without moving the pointer
- **THEN** no drag starts

### Requirement: Each drop saves the new order

Each drop that changes the order SHALL send the full new order of provider IDs to the server at
once. On success, no message SHALL show. On failure, the list SHALL return to the order it
had before the drop, and an error message SHALL show.

#### Scenario: Save succeeds

- **WHEN** an administrator drops a row at a new position and the server accepts the order
- **THEN** no success message shows
- **AND** the list keeps the new order after a page reload

#### Scenario: Save fails

- **WHEN** an administrator drops a row at a new position and the server rejects the order
- **THEN** the list returns to the previous order
- **AND** an error message shows

### Requirement: Header Add opens the payment method dialog

The "Add" button in the header of the Payment methods card SHALL open the
"Add a payment method" dialog directly. It SHALL NOT open a menu, and the card
SHALL NOT offer a blank form to create a new manual method. Existing manual
methods, preset or custom, SHALL stay editable through the edit button, where the
admin can change the name, the instructions and the icon.

#### Scenario: Press Add

- **WHEN** the admin presses "Add" in the Payment methods card
- **THEN** the "Add a payment method" dialog opens and no menu shows

#### Scenario: Edit a preset method

- **WHEN** the admin presses edit on the "Cash on delivery" row
- **THEN** the manual method dialog opens with its name, instructions and icon, and saving keeps its id

#### Scenario: Custom method stays

- **WHEN** a store has a custom manual method from before this change
- **THEN** the method shows in the list and can be edited and deleted

### Requirement: Manual preset icon fallback

A manual method whose id is a manual preset id and that has no uploaded icon SHALL
show the preset's icon: `bank_transfer` a bank building, `cheque` a receipt,
`cod` a banknote. An uploaded icon SHALL always show in place of the
fallback. A manual method with another id and no icon SHALL show the generic
manual icon.

#### Scenario: Preset with no icon

- **WHEN** the list shows the offline method `cod` with no icon
- **THEN** the row shows the banknote icon

#### Scenario: Preset with an uploaded icon

- **WHEN** the admin uploads an icon for the offline method `cod`
- **THEN** the row shows the uploaded icon

#### Scenario: Custom method with no icon

- **WHEN** the list shows a custom offline method with no icon
- **THEN** the row shows the generic manual icon
