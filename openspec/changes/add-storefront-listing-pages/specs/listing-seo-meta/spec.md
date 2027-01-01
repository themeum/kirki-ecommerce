## Purpose
Defines the search and social head output of category, brand and collection pages, so that search engines index them correctly and shared links look right.

## ADDED Requirements

### Requirement: Listing title and description
The document title of a listing page SHALL be the item name followed by the site name. The meta description SHALL be the item description as plain text. A collection SHALL use its SEO title and SEO description first when they are set. An empty description MUST NOT print a tag.

#### Scenario: Category
- **WHEN** a visitor opens the page of the category "Denim"
- **THEN** the document title has "Denim" and the site name, and the meta description is the category description without HTML

#### Scenario: Collection with SEO fields
- **WHEN** a collection has an SEO title and an SEO description
- **THEN** the document title and the meta description use them

### Requirement: Listing canonical link
A listing page SHALL print exactly one canonical link to its own address. It MUST leave out search, sort and tracking parameters. On page 2 and later, it SHALL keep the page number.

#### Scenario: Sorted list
- **WHEN** a visitor opens `/categories/denim?sort_by=low_to_high`
- **THEN** the canonical link is the address of `/categories/denim`

#### Scenario: Second page
- **WHEN** a visitor opens `/categories/denim?current_page=2&utm_source=mail`
- **THEN** the canonical link is `/categories/denim?current_page=2`

### Requirement: Listing social tags
A listing page SHALL print Open Graph and Twitter Card tags with its title, description and address. It SHALL use the item image when one is set. The Open Graph type MUST be `website`.

#### Scenario: Brand with a logo
- **WHEN** a brand has a logo
- **THEN** `og:image` is the logo and `og:url` is the address of the brand page

### Requirement: Listing robots directive
A listing without any published product SHALL have a `noindex` directive. A search inside a listing that finds nothing MUST NOT add it when the listing has products. A listing with products MUST NOT get `noindex` from this plugin.

#### Scenario: Empty listing
- **WHEN** a category and the categories below it have no published product
- **THEN** the robots directive of the category page has `noindex`

#### Scenario: Listing with products
- **WHEN** a listing has a published product
- **THEN** the plugin adds no `noindex`

### Requirement: Listing head output can be turned off
The existing switch that turns off the SEO head output of the product page SHALL also turn off the output of this capability, except the document title.

#### Scenario: SEO plugin in use
- **WHEN** site code turns off the SEO head output
- **THEN** a listing page prints no description, canonical, social or robots output from this plugin
