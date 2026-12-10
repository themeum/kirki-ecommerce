## MODIFIED Requirements

### Requirement: Payment addons register through a single provider hook

The system SHALL expose one extension point through which a plugin can
contribute additional payment providers: the WordPress filter
`kirki_ecommerce_payment_providers`. A contributed provider SHALL be an
instance of the payment provider base type, and SHALL be registered under the
provider id it reports.

The filter name `kirki_ecommerce_all_payment_gateways` SHALL NOT be honored.

A bundled online provider (PayPal) SHALL be registered unless its id is in the
`removed_providers` list of the `payment` settings option. A missing or invalid
`removed_providers` value SHALL be read as an empty list.

#### Scenario: An addon contributes a provider

- **WHEN** an active plugin appends a payment provider instance to the
  `kirki_ecommerce_payment_providers` filter
- **THEN** that provider is present in the store's provider registry and is
  resolvable by its id

#### Scenario: An addon uses the retired hook name

- **WHEN** a plugin appends a provider to `kirki_ecommerce_all_payment_gateways`
- **THEN** that provider is not registered, because the retired filter is no
  longer applied

#### Scenario: Bundled providers are registered without an addon

- **WHEN** the store boots with no payment addon plugins active and no
  `removed_providers` value
- **THEN** the bundled PayPal provider and every configured offline provider
  are present in the registry

#### Scenario: Removed bundled provider is not registered

- **WHEN** the store boots and `removed_providers` contains `paypal`
- **THEN** the PayPal provider is not in the registry
- **AND** it is not listed by `GET /online-payments` or `GET /payment-methods`
- **AND** it is not offered at checkout
- **AND** a webhook sent to the `paypal` provider id is not dispatched

## ADDED Requirements

### Requirement: Bundled online providers are removed and restored without plugin changes

`DELETE /online-payments/{id}` for a registered bundled provider SHALL add the
id to `removed_providers` and SHALL report success. It SHALL NOT deactivate or
delete any plugin, and SHALL NOT change the provider's own saved settings.

`POST /online-payments/install` for a removed bundled provider SHALL take the id
out of `removed_providers`, SHALL NOT download anything, and SHALL return the
provider. The provider SHALL come back with the settings and the enabled state it
had before removal.

#### Scenario: Removing PayPal

- **WHEN** an administrator sends `DELETE /online-payments/paypal`
- **THEN** the response reports success
- **AND** `removed_providers` contains `paypal`
- **AND** PayPal's saved client ID, secret, mode and enabled flag are unchanged

#### Scenario: Adding PayPal again

- **WHEN** PayPal is removed and an administrator sends
  `POST /online-payments/install` with `id` `paypal`
- **THEN** the response returns the PayPal provider
- **AND** `removed_providers` does not contain `paypal`
- **AND** PayPal has the credentials and enabled state it had before removal
- **AND** no package is downloaded

#### Scenario: Removing PayPal twice

- **WHEN** PayPal is removed and an administrator sends
  `DELETE /online-payments/paypal`
- **THEN** the request fails with a not-found response

#### Scenario: Adding PayPal when it is listed

- **WHEN** PayPal is not removed and an administrator sends
  `POST /online-payments/install` with `id` `paypal`
- **THEN** the request fails with a conflict response, as for any installed
  gateway

#### Scenario: Other gateways keep plugin removal

- **WHEN** an administrator sends `DELETE /online-payments/{id}` for a gateway
  that comes from its own plugin
- **THEN** the plugin is deactivated and deleted, as before
- **AND** `removed_providers` is unchanged
