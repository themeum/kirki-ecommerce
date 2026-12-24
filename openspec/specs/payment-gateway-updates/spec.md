# payment-gateway-updates Specification

## Purpose
Lets a store find and install new versions of its payment gateway plugins,
which are not in the wp.org directory, through the WordPress update screens
and the Payments settings, with the same package check as a first install.
## Requirements
### Requirement: Gateway updates are found from the catalog

The system SHALL treat a gateway as having an update when all of these are
true: a plugin is installed at `<slug>/<slug>.php` for a catalog entry's
`slug`, and the catalog `version` is greater than the installed plugin's
`Version` header, compared as version strings. The system SHALL NOT offer an
update when the catalog version is equal to or lower than the installed one.
When the old gateway of that slug (see `payment-gateway-slug-migration`) is
installed, whether or not `<slug>/<slug>.php` is also installed, the system SHALL
treat the gateway as having an update to the catalog version, whatever the
installed version is. Such an update is a move. Only plugins that match a
catalog `slug` or its old slug SHALL be affected.

#### Scenario: Newer version in the catalog

- **WHEN** `kirki-ecommerce-payfast/kirki-ecommerce-payfast.php` has `Version: 1.0.1`
  and the catalog entry with slug `kirki-ecommerce-payfast` has `version` `1.0.2`
- **THEN** the system reports an update to `1.0.2` for that gateway

#### Scenario: Same or older version in the catalog

- **WHEN** the installed version is `1.0.1` and the catalog version is
  `1.0.1` or `1.0.0`
- **THEN** the system reports no update for that gateway

#### Scenario: Old slug installed

- **WHEN** `kirki-stripe/kirki-stripe.php` has `Version: 1.0.0`, the catalog
  entry with slug `kirki-ecommerce-stripe` has `version` `1.0.0`, and
  `kirki-ecommerce-stripe` is not installed
- **THEN** the system reports an update for that gateway

#### Scenario: Plugin that is not in the catalog

- **WHEN** an installed plugin has no catalog entry with its folder name as
  `slug` and is not an old gateway
- **THEN** the system does not change the update data of that plugin

#### Scenario: Catalog cannot be loaded

- **WHEN** the catalog request fails and no cached copy exists
- **THEN** the system reports no gateway updates and the WordPress update
  check continues without an error

### Requirement: Updates respect the gateway requirements

The system SHALL compare the catalog `requires_kirki_ecommerce`, `requires_wp` and
`requires_php` values with the running kirki-ecommerce, WordPress and PHP
versions. An empty or missing value SHALL mean no requirement. When a
requirement is not met, the update SHALL be blocked: the system SHALL NOT add
it to the WordPress update list, SHALL NOT install it, and SHALL report the
first requirement that is not met.

#### Scenario: Core too old

- **WHEN** an update has `requires_kirki_ecommerce` `1.1.0` and kirki-ecommerce is
  `1.0.0`
- **THEN** the update is blocked with the reason "This update needs Kirki eCommerce 1.1.0 or newer (you have 1.0.0). Update Kirki eCommerce first, then update this gateway."
  and it does not show in the WordPress update list

#### Scenario: All requirements met

- **WHEN** the running versions meet all three values
- **THEN** the update is offered

#### Scenario: No requirements given

- **WHEN** the catalog entry has no `requires_*` values
- **THEN** the update is offered

### Requirement: Updates show in the WordPress update screens

For each update that is offered, the system SHALL add an entry to the
WordPress plugin update data, with the plugin basename, slug, new version,
the catalog `download_url` as the package, and the `requires_wp` and
`requires_php` values. Thus the update SHALL show on the Plugins page and on
Dashboard > Updates, and WordPress auto-updates SHALL work for the gateway.
When a gateway has no update, the system SHALL list it as having no update, so
that WordPress shows the auto-update control for it. The system SHALL NOT add
an old-slug gateway to the WordPress plugin update data, so that the
WordPress updater and auto-updates never install the new slug over it.

#### Scenario: Update on the Plugins page

- **WHEN** an admin opens the Plugins page and an update to `1.0.2` is offered
  for `kirki-ecommerce-payfast`
- **THEN** the page shows the "new version available" notice with an
  "update now" link for that plugin

#### Scenario: Auto-update enabled

- **WHEN** auto-updates are on for the gateway plugin and WordPress runs its
  scheduled update
- **THEN** WordPress installs the catalog version through the package check

#### Scenario: Blocked update

- **WHEN** the update is blocked by a requirement
- **THEN** the Plugins page shows no update notice for that plugin

#### Scenario: Old-slug gateway on the Plugins page

- **WHEN** `kirki-stripe` is installed and an admin opens the Plugins page
- **THEN** the page shows no update notice for `kirki-stripe`, and WordPress
  auto-updates do not change it

### Requirement: Gateway details popup

The system SHALL answer the WordPress plugin information request for a
catalog gateway slug with the name, version, requirements, description,
download link and changelog. The changelog SHALL come from the gateway's
`meta.json` on the catalog server. When `meta.json` cannot be loaded or has
no changelog, the popup SHALL still show the other values. Requests for slugs
that are not in the catalog SHALL be left to WordPress.

#### Scenario: View details

- **WHEN** an admin clicks "View version 1.0.1 details" for a gateway
- **THEN** the popup shows the gateway name, version 1.0.1, its requirements,
  its description and a Changelog section

#### Scenario: meta.json missing

- **WHEN** the gateway's `meta.json` request fails
- **THEN** the popup shows the values from the catalog and no changelog

#### Scenario: Other plugin

- **WHEN** WordPress requests information for a slug that is not in the
  catalog
- **THEN** the system does not change the response

### Requirement: Every gateway package download is verified

When WordPress downloads a package whose URL equals the `download_url` of a
catalog entry, the system SHALL download the file itself, compare its SHA-256
with the catalog `sha256`, and give the verified file to WordPress. On a
failed download or a hash mismatch the system SHALL delete the file and the
install or update SHALL fail with an error. This SHALL apply to the dialog,
the Plugins page, Dashboard > Updates and auto-updates. Downloads of other
packages SHALL be left to WordPress.

#### Scenario: Update from the Plugins page

- **WHEN** an admin clicks "update now" for a gateway and the downloaded zip
  matches the catalog `sha256`
- **THEN** WordPress installs that verified file

#### Scenario: Hash mismatch

- **WHEN** the downloaded zip hash differs from the catalog `sha256`
- **THEN** the file is deleted, WordPress shows an integrity error, and the
  installed gateway is not changed

#### Scenario: Other plugin update

- **WHEN** WordPress downloads a package that is not a catalog `download_url`
- **THEN** the system does not change the download

### Requirement: Update one gateway from Payments settings

`POST /online-payments/update` SHALL accept a gateway id and no URL. The
backend SHALL drop the cached catalog, read the entry again, and install the
catalog version over the installed plugin. When the installed plugin is an
old-slug gateway, the backend SHALL move it as the
`payment-gateway-slug-migration` capability describes, in place of an update
in place. The gateway SHALL stay active, its saved settings SHALL stay, and
the response SHALL return the provider with the new version. After a move,
the new plugin is active from the next request, so the response SHALL return
the provider as the request found it.

#### Scenario: Successful update

- **WHEN** an admin updates an installed gateway that has an offered update
- **THEN** the plugin has the catalog version, it is active, its settings are
  the same as before, and the response returns the provider

#### Scenario: Old-slug gateway

- **WHEN** an admin presses "Update" for Stripe and `kirki-stripe` is installed
  and active
- **THEN** `kirki-ecommerce-stripe` is installed and active, `kirki-stripe/`
  no longer exists, and the settings are the same as before

#### Scenario: Move fails

- **WHEN** the move of an old-slug gateway fails
- **THEN** the request fails with the error message, and the old gateway stays
  installed with the same active state

#### Scenario: Gateway not installed

- **WHEN** the id is not an installed online provider
- **THEN** the request fails with a not-found error and nothing is downloaded

#### Scenario: No update

- **WHEN** the installed version is equal to or greater than the catalog
  version and the gateway is not an old-slug gateway
- **THEN** the request fails with a conflict error and nothing is downloaded

#### Scenario: Blocked update

- **WHEN** the update is blocked by a requirement
- **THEN** the request fails with the requirement reason and nothing is
  downloaded

#### Scenario: Client sends a URL

- **WHEN** a request includes a `download_url` field
- **THEN** the field is ignored and the catalog URL is used

### Requirement: Payments settings show gateway updates

The available-gateways dialog SHALL show an "Update Available" badge, in place
of the "Added" badge, for each installed gateway with an offered update, and a
small secondary "Update" button on the right of that row. Pressing it SHALL call
the update endpoint. During the request the "Update" button SHALL show a spinner
at its center in place of its label and SHALL keep its size and position, and the
other "Add" and "Update" buttons SHALL be disabled until the request ends. After
success the row SHALL show only "Added", and the payment lists SHALL refresh. On
failure the system SHALL show the error message. For a blocked update the dialog
SHALL show the "Update Available" badge and, in place of the button, an info icon
whose tooltip shows the reason. Each installed gateway row in the Payments list
SHALL show a small secondary "Update now" button next to the gateway name when
an update is offered, and no badge. Pressing it SHALL call the update endpoint
directly, without opening the dialog. During the request that button SHALL show
a spinner at its center and keep its size and position. After success the
payment lists SHALL refresh, and on failure the system SHALL show the error
message. A blocked update SHALL show no button and no badge in the Payments
list. The dialog shows the reason.

#### Scenario: Update button

- **WHEN** the dialog lists an installed gateway with an offered update
- **THEN** the row shows the "Update Available" badge and an "Update" button, and no "Added" badge

#### Scenario: Update in progress

- **WHEN** the admin presses "Update"
- **THEN** the "Update" button shows a spinner at its center and keeps its size and position

#### Scenario: Update succeeds

- **WHEN** the admin presses "Update" and the request succeeds
- **THEN** the button goes away, the row shows "Added", and the lists refresh

#### Scenario: Update fails

- **WHEN** the request fails
- **THEN** the error message shows and the "Update" button shows again

#### Scenario: Requirement not met

- **WHEN** the update is blocked by `requires_kirki_ecommerce`
- **THEN** the row shows "Update Available" and an info icon whose tooltip shows
  the reason, which names the required version and what to do, and no "Update" button

#### Scenario: Update button on the installed list

- **WHEN** an installed gateway has an offered update
- **THEN** its row in the Payments list shows an "Update now" button next to the
  gateway name, and pressing the button updates the gateway without opening the dialog

#### Scenario: Update from the installed list in progress

- **WHEN** the admin presses "Update now" in a Payments list row
- **THEN** that button shows a spinner at its center and keeps its size and position,
  and after success the lists refresh

#### Scenario: Old-slug gateway from the installed list

- **WHEN** `kirki-stripe` is installed and active and the admin presses "Update now" in its
  Payments list row
- **THEN** the system moves it to `kirki-ecommerce-stripe`, as the
  `payment-gateway-slug-migration` capability describes

#### Scenario: Blocked update on the installed list

- **WHEN** an installed gateway has a newer version, but a requirement blocks the update
- **THEN** its row in the Payments list shows no "Update now" button and no badge
