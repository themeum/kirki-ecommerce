# payment-webhook-handler Specification

## Purpose

Defines which payment provider method handles a webhook request, so that new and released gateways both work.

## Requirements

### Requirement: Webhook requests go to handle_webhook
The system SHALL pass a webhook request to the provider's `handle_webhook()` method. The result
SHALL set the response as before: success for `true`, and a failure status for `false`.

#### Scenario: Provider with the new method
- **WHEN** a webhook arrives for a provider that implements `handle_webhook()`
- **THEN** the system runs that method and answers with its result
- **AND** no deprecation notice is raised

#### Scenario: Provider with no handler
- **WHEN** a webhook arrives for a provider that implements neither method
- **THEN** the system answers with success
- **AND** no deprecation notice is raised

### Requirement: Gateways that implement only the deprecated method keep working
The system SHALL run the `webhook()` method of a provider that does not implement
`handle_webhook()`, and SHALL raise a deprecation notice that names `handle_webhook()`.

#### Scenario: Released gateway on the new core
- **WHEN** a webhook arrives for a provider that implements only `webhook()`
- **THEN** the system runs `webhook()` and answers with its result

#### Scenario: Legacy method calls its parent
- **WHEN** a provider's `webhook()` calls the base `webhook()`
- **THEN** the base method returns `true` without calling the provider again

### Requirement: The deprecated method still reaches the handler
A call to `webhook()` on a provider that implements `handle_webhook()` SHALL return the result of
`handle_webhook()`.

#### Scenario: Third-party code calls the old method
- **WHEN** code calls `webhook()` on a provider that implements only `handle_webhook()`
- **THEN** it gets the result of `handle_webhook()`

### Requirement: Updated bundled gateways work on Kirki eCommerce 1.0.4
Each bundled gateway plugin that moves its code to `handle_webhook()` SHALL also handle a webhook
that arrives through `webhook()`.

#### Scenario: Updated gateway on the old core
- **WHEN** Kirki eCommerce 1.0.4 receives a webhook for an updated gateway
- **THEN** the gateway processes it the same as before the update
