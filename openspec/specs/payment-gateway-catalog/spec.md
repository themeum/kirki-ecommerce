# payment-gateway-catalog Specification

## Purpose
Defines how the plugin reads the list of installable payment gateways from a
remote server and installs one safely, so that a change of the server base URL
is the only step needed to switch servers.
## Requirements
### Requirement: Catalog comes from one configurable base URL

The system SHALL read the installable gateway list from `{base}/payments`,
where `{base}` is defined in exactly one place in the code. The response SHALL
be cached for a short time. All other URLs used by the feature SHALL be
derived from the catalog response or from `{base}`. Each catalog entry SHALL
carry `slug`, and MAY carry `requires_kirki_ecommerce`, `requires_wp` and
`requires_php`. An entry whose `slug` is missing or is not a safe plugin
folder name SHALL be dropped. A `requires_*` value that is not a version
string SHALL be read as empty.

#### Scenario: Listing installable gateways

- **WHEN** a client requests the installable online providers
- **THEN** the backend returns each remote gateway with `id`, `name`,
  `description`, `version`, `icon`, `is_installed`, `installed_version`,
  `update_available` and `update_blocked_reason`

#### Scenario: Gateway not installed

- **WHEN** a gateway is not installed
- **THEN** `installed_version` is null, `update_available` is false and
  `update_blocked_reason` is null

#### Scenario: Catalog is a static object

- **WHEN** the store requests `{base}/payments`
- **THEN** the response is a JSON object stored in the S3 bucket, with no
  server code between the store and the bucket

#### Scenario: Switching servers

- **WHEN** the base URL value changes
- **THEN** the list, logos, downloads and details come from the new server
  with no other code change

#### Scenario: Remote server unreachable

- **WHEN** the catalog request fails and no cached list exists
- **THEN** the endpoint returns an error and the dialog shows an error state
  with a retry action

#### Scenario: Entry without slug

- **WHEN** a catalog entry has no `slug`, or a `slug` with characters other
  than lowercase letters, digits and hyphens
- **THEN** the entry is dropped from the list

### Requirement: Install uses only a gateway id

`POST /online-payments/install` SHALL accept a gateway id and no URL. The
backend SHALL resolve the `download_url` from the catalog.

#### Scenario: Client sends a URL

- **WHEN** a request includes a `download_url` field
- **THEN** the field is ignored and the catalog URL is used

#### Scenario: Unknown id

- **WHEN** the id is not in the catalog
- **THEN** the request fails with a not-found error and nothing is installed

#### Scenario: Already installed

- **WHEN** the gateway is already installed
- **THEN** the request fails and nothing is downloaded

### Requirement: Downloads are restricted and verified

The system SHALL install or update a package only if its `download_url`
starts with the base URL and uses HTTPS (HTTP is allowed only for local
development hosts). It SHALL compare the SHA-256 of the downloaded zip with
the catalog `sha256` and SHALL NOT install on a mismatch. This SHALL apply to
first installs and to updates from every path.

#### Scenario: URL outside the base URL

- **WHEN** the catalog `download_url` is on a different host than the base URL
- **THEN** the install or update fails and nothing is installed

#### Scenario: Checksum mismatch

- **WHEN** the downloaded zip hash differs from `sha256`
- **THEN** the install or update fails, the file is deleted, and nothing is
  installed

### Requirement: Installed gateways are activated

After a verified download the system SHALL install the plugin and activate it
through the framework `Extension` API, and the new provider SHALL be
registered in the same request.

#### Scenario: Successful install

- **WHEN** a verified install finishes
- **THEN** the plugin is active, the provider is returned in the response, and
  the dialog shows "Added"

### Requirement: Dialog reflects catalog state

The dialog SHALL show a loading state, an error state with retry, and an empty
state, and SHALL show the remote logo for each gateway.

#### Scenario: Install in progress

- **WHEN** the user presses "Add"
- **THEN** that button is disabled until the request ends, and other rows stay
  usable

### Requirement: Installable list includes bundled gateways

`GET /online-payments/installable` SHALL return each bundled online gateway
(PayPal) next to the catalog gateways, with its own name, description and local
icon. Its `is_installed` SHALL be false when it is removed and true otherwise.
Its `installed_version` SHALL be null, `update_available` false and
`update_blocked_reason` null. A catalog entry with the same id as a bundled
gateway SHALL be dropped.

When the catalog cannot be loaded, the endpoint SHALL fail as before, and SHALL
NOT return the bundled gateways alone.

#### Scenario: PayPal is listed

- **WHEN** PayPal is not removed and a client requests the installable list
- **THEN** the list contains a `paypal` entry with `is_installed` true and
  `update_available` false
- **AND** the popover shows it as "Added"

#### Scenario: PayPal is removed

- **WHEN** PayPal is removed and a client requests the installable list
- **THEN** the `paypal` entry has `is_installed` false
- **AND** the popover shows it with "Add"

#### Scenario: Catalog unreachable

- **WHEN** the catalog request fails and no cached list exists
- **THEN** the endpoint returns an error and the popover shows the error state
  with retry, with no PayPal row

#### Scenario: Catalog also lists PayPal

- **WHEN** the catalog contains an entry with id `paypal`
- **THEN** the list contains exactly one `paypal` entry, the bundled one

### Requirement: Bundled gateway install does not use the catalog

`POST /online-payments/install` with the id of a removed bundled gateway SHALL
restore that gateway without a catalog lookup and without a download. The URL and
checksum rules for catalog packages SHALL NOT apply to it.

#### Scenario: Re-adding PayPal from the popover

- **WHEN** PayPal is removed and the admin presses "Add" on the PayPal row
- **THEN** PayPal is added to the Payment methods list and the popover closes
- **AND** no request to the catalog server is made
