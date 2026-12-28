## ADDED Requirements

### Requirement: Sandbox Mode and the webhook URL are the last section
The payment method edit dialog SHALL show, after all other settings, a separator, the Sandbox Mode switch, and then the webhook URL, in this order. The section SHALL have no box around it. The separator SHALL stay inside the padding of the dialog. A gateway without a Sandbox Mode setting SHALL have the separator directly before the webhook URL.

#### Scenario: Gateway with both
- **WHEN** an admin edits a payment method that has a Sandbox Mode setting and a webhook
- **THEN** the dialog ends with the separator, the Sandbox Mode switch, and the webhook URL

#### Scenario: Gateway without Sandbox Mode
- **WHEN** an admin edits a payment method that has a webhook and no Sandbox Mode setting
- **THEN** the separator is directly before the webhook URL

#### Scenario: Gateway with neither
- **WHEN** an admin edits a payment method that has no Sandbox Mode setting and no webhook
- **THEN** the dialog shows no separator

### Requirement: Admin copies the webhook URL
The dialog SHALL show the "Webhook URL" label and the URL together on a light gray background, not as an alert, with a copy button that has an accessible name. After a successful copy, the button icon SHALL change to a check in the success color, and SHALL change back to the copy icon after a short delay. No success message SHALL show.

#### Scenario: Copy works
- **WHEN** the admin clicks the copy button
- **THEN** the clipboard holds the full webhook URL
- **AND** the icon is a success check, and later the copy icon again

#### Scenario: Copy fails
- **WHEN** the browser refuses the copy
- **THEN** an error message shows and the icon does not change

#### Scenario: Long URL
- **WHEN** the URL is wider than the dialog
- **THEN** the URL does not push the copy button out of the dialog
