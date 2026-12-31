## MODIFIED Requirements

### Requirement: Canonical link
The single product page SHALL print exactly one canonical link. Its value MUST be the absolute permanent product URL built from the product slug, without query string or preview parameters. A visit through an address that names a category, brand or collection MUST print the same permanent URL, also in `og:url` and in the structured data.

#### Scenario: Normal visit
- **WHEN** a visitor opens a published product page
- **THEN** the head contains one canonical link equal to the product URL

#### Scenario: Preview or tracking parameters
- **WHEN** the request URL has preview, nonce or tracking query parameters
- **THEN** the canonical link still holds the clean product URL

#### Scenario: Visit from a listing
- **WHEN** a visitor opens `/categories/denim/products/straight-jeans`
- **THEN** the canonical link, `og:url` and the structured data `url` are the address of `/shop/straight-jeans`
