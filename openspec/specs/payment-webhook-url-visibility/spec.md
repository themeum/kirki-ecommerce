# payment-webhook-url-visibility Specification

## Purpose

Shows the webhook URL in payment method settings only for the gateways where the merchant can use it.

## Requirements

### Requirement: A provider declares whether it has a webhook
The online payment detail response SHALL include a boolean `has_webhook` field. The value SHALL be
`true` unless the provider declares that it has no webhook. The response SHALL keep the
`webhook_url` field for every provider.

#### Scenario: A provider declares nothing
- **WHEN** an admin requests the details of a provider that does not declare a webhook status
- **THEN** `has_webhook` is `true`

#### Scenario: A provider has no webhook
- **WHEN** an admin requests the details of Afterpay, Clearpay, bKash, eWAY or SSLCommerz
- **THEN** `has_webhook` is `false`
- **AND** `webhook_url` is still in the response

### Requirement: Settings hide the webhook URL of a provider without a webhook
The payment method edit dialog SHALL hide the webhook URL block, label included, when
`has_webhook` is `false`. It SHALL show the block when `has_webhook` is `true` or absent.

#### Scenario: Provider with a webhook
- **WHEN** an admin edits a payment method whose `has_webhook` is `true`
- **THEN** the dialog shows the webhook URL

#### Scenario: Provider without a webhook
- **WHEN** an admin edits a payment method whose `has_webhook` is `false`
- **THEN** the dialog shows no webhook URL and no webhook URL label

#### Scenario: Response without the field
- **WHEN** the response has no `has_webhook` field
- **THEN** the dialog shows the webhook URL

### Requirement: Hiding the URL does not disable the endpoint
The system SHALL accept requests at the webhook URL of a provider whose `has_webhook` is `false`,
the same as before.

#### Scenario: Customer returns from the gateway
- **WHEN** a gateway without a webhook sends the customer back to its webhook URL
- **THEN** the system handles the return and confirms the payment as before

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
