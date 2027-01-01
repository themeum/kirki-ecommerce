## MODIFIED Requirements

### Requirement: One installable zip is built per gateway

The build command SHALL create, for every `kirki-ecommerce-*` gateway folder in
`payments/` that it builds, a folder `gateways/<slug>/` that contains
`<slug>-<version>.zip`, `logo.svg`, and `meta.json`. The zip name SHALL
include the plugin version, so that each version has its own URL and an
uploaded zip never changes. The zip SHALL contain a single top-level folder
named `<slug>` so that WordPress installs it as a plugin. The gateway `id`
SHALL be the slug without the `kirki-ecommerce-` prefix. Without `--full`,
the command SHALL build only the gateways that the incremental rule selects.
With `--full`, it SHALL build all gateways.

#### Scenario: Building all gateways

- **WHEN** the maintainer runs the build command with `--full`
- **THEN** each gateway folder produces `gateways/<slug>/<slug>-<version>.zip`,
  `logo.svg`, and `meta.json`

#### Scenario: Versioned zip name

- **WHEN** `kirki-ecommerce-payfast` has `Version: 1.0.2`
- **THEN** its zip is `gateways/kirki-ecommerce-payfast/kirki-ecommerce-payfast-1.0.2.zip`
  and its catalog `download_url` ends with
  `/kirki-ecommerce-payfast/kirki-ecommerce-payfast-1.0.2.zip`

#### Scenario: Gateway id

- **WHEN** the gateway folder is `kirki-ecommerce-stripe`
- **THEN** its catalog `id` is `stripe`

#### Scenario: A new gateway is added

- **WHEN** a new `payments/kirki-ecommerce-<name>/` folder exists and the command runs
- **THEN** it is built without any edit to a hand-kept list

## ADDED Requirements

### Requirement: Catalog name has no brand prefix

The catalog and `meta.json` `name` SHALL be the plugin `Plugin Name` header
without a leading "Kirki eCommerce" or "Kirki" word, ignoring case.

#### Scenario: New plugin name

- **WHEN** the header is `Plugin Name: Kirki eCommerce Stripe`
- **THEN** the catalog `name` is `Stripe`

#### Scenario: Name without a prefix

- **WHEN** the header is `Plugin Name: PayFast`
- **THEN** the catalog `name` is `PayFast`
