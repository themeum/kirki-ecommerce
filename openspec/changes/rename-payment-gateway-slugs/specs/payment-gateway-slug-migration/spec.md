## Purpose

Moves payment gateway add-ons that a store installed under an old `kirki-<x>` slug to the new `kirki-ecommerce-<x>` slug, without turning the gateway off or losing its settings.

## ADDED Requirements

### Requirement: Old gateway slugs are a fixed list

The system SHALL treat a plugin as an old gateway only when its basename is `<old-slug>/<old-slug>.php` and `<old-slug>` is one of the 16 released slugs: `kirki-authorizenet`, `kirki-bkash`, `kirki-eway`, `kirki-klarna`, `kirki-mollie`, `kirki-payfast`, `kirki-paymongo`, `kirki-paystack`, `kirki-payu`, `kirki-quickpay`, `kirki-razorpay`, `kirki-redsys`, `kirki-square`, `kirki-sslcommerz`, `kirki-stripe` and `kirki-twocheckout`. The new slug of `kirki-<x>` SHALL be `kirki-ecommerce-<x>`. The system SHALL NOT move, change or delete any other plugin.

#### Scenario: Released gateway

- **WHEN** `kirki-stripe/kirki-stripe.php` is installed
- **THEN** the system treats it as an old gateway whose new slug is `kirki-ecommerce-stripe`

#### Scenario: Unrelated plugin with a similar name

- **WHEN** `kirki-pro/kirki-pro.php` is installed
- **THEN** the system does not treat it as an old gateway and does not change it

### Requirement: Moving a gateway keeps its state and settings

To move an old gateway, the system SHALL get the new-slug package from the catalog, check its SHA-256 as for a first install, and install it. When the old plugin was active, the new plugin SHALL be active from the next request, at the same scope (site or network). When the old plugin was not active, the new plugin SHALL stay inactive. After that the system SHALL delete the old plugin folder. The saved gateway settings, the provider ID and the orders SHALL NOT change. The old and the new gateway code SHALL NOT both run in the same request.

#### Scenario: Active gateway

- **WHEN** `kirki-stripe` is active and the system moves it
- **THEN** `kirki-ecommerce-stripe/kirki-ecommerce-stripe.php` is installed and active, `kirki-stripe/` no longer exists, and checkout offers Stripe with the same settings as before

#### Scenario: Inactive gateway

- **WHEN** `kirki-bkash` is installed but not active and the system moves it
- **THEN** `kirki-ecommerce-bkash` is installed and not active, and `kirki-bkash/` no longer exists

#### Scenario: Network-active gateway on multisite

- **WHEN** `kirki-stripe` is network-active and the system moves it
- **THEN** `kirki-ecommerce-stripe` is network-active

#### Scenario: Settings stay

- **WHEN** a gateway is moved
- **THEN** its settings page shows the same saved values as before the move

### Requirement: A failed move keeps the old gateway working

When a step of the move fails (the catalog cannot load, the catalog has no entry for the gateway, the download fails, the checksum does not match, or the plugin files cannot be written), the system SHALL stop the move of that gateway. The old gateway SHALL stay installed with the same active state. A failure for one gateway SHALL NOT stop the move of the other gateways. A gateway that is only partly moved SHALL still count as an old gateway, so a later move can finish it.

#### Scenario: Host needs FTP credentials

- **WHEN** WordPress cannot write the plugin files without credentials
- **THEN** `kirki-stripe` stays installed and active, and checkout still offers Stripe

#### Scenario: Checksum mismatch

- **WHEN** the downloaded package does not match the catalog `sha256`
- **THEN** the package is deleted and the old gateway is not changed

#### Scenario: Old folder could not be deleted

- **WHEN** the new plugin is installed and active but the old folder cannot be deleted
- **THEN** the old plugin is not active, and a later move deletes the old folder

### Requirement: Gateways are moved after the core update

When Kirki eCommerce runs its version-update tasks for version 1.0.3, the system SHALL try once to move every old gateway that is installed. A failure SHALL NOT show an error page and SHALL NOT stop the admin request. The system SHALL NOT try again automatically after this one attempt.

#### Scenario: Core update on a store with old gateways

- **WHEN** a store with `kirki-stripe` (active) and `kirki-bkash` (inactive) updates Kirki eCommerce to 1.0.3 and an admin page loads
- **THEN** both gateways are moved, and `kirki-ecommerce-stripe` is active

#### Scenario: Move fails during the core update

- **WHEN** the move fails during the version-update tasks
- **THEN** the admin page loads as usual, and the old gateway still shows an update on the Payments page

### Requirement: Old orders keep their gateway icon

Orders store the gateway icon URL from the time of checkout. When an order API response returns `payment_provider_icon`, and the stored URL has the path segment `/<old-slug>/` directly after the plugins URL for one of the old slugs, the system SHALL return the URL with `/<new-slug>/` in place of it. The stored order data SHALL NOT change. Other URLs SHALL be returned as stored.

#### Scenario: Order paid with an old gateway

- **WHEN** an order stores the icon `https://shop.test/wp-content/plugins/kirki-stripe/assets/logo.svg`
- **THEN** the admin and storefront order responses return `https://shop.test/wp-content/plugins/kirki-ecommerce-stripe/assets/logo.svg`

#### Scenario: Order paid with a new gateway

- **WHEN** an order stores an icon under `/plugins/kirki-ecommerce-stripe/`
- **THEN** the response returns it as stored

#### Scenario: Built-in gateway icon

- **WHEN** an order stores an icon that is not under an old-slug folder
- **THEN** the response returns it as stored

### Requirement: Admin notice for old gateways

While one or more old gateways are installed, the system SHALL show an admin notice on wp-admin pages to users who can install plugins. The notice SHALL name each old gateway, SHALL say that the gateway needs an update to keep getting updates, SHALL link to the Kirki eCommerce Payments settings page, and SHALL tell the owner to activate an inactive old gateway first, because the Payments settings list only active gateways. The notice SHALL NOT show when no old gateway is installed.

#### Scenario: Old gateway left

- **WHEN** `kirki-stripe` is still installed and an administrator opens wp-admin
- **THEN** a notice names Stripe, links to the Payments settings page, and says to activate an inactive gateway first

#### Scenario: All gateways moved

- **WHEN** no old gateway is installed
- **THEN** no notice shows

#### Scenario: User without the capability

- **WHEN** a user who cannot install plugins opens wp-admin
- **THEN** no notice shows
