# developer-seed-data Specification

## Purpose

Fills a development store with a realistic catalog, orders and product reviews when a developer runs the database seeding command, so that every admin page and storefront endpoint has data to show.

## Requirements

### Requirement: The catalog comes from the preset location

The developer seeding command SHALL create its categories, tags and products from the products file of every industry in the preset data, the `other` set included. Each product SHALL keep the title, descriptions, ribbon, prices, stock and SKUs of its file, and SHALL have the images that the file names. A category or tag whose slug is in several files SHALL be created once. The command SHALL NOT create any product, category or tag from another source.

#### Scenario: Seed an empty store

- **WHEN** a developer runs the seeding command on a store with no products and the preset location is available
- **THEN** the store has every product of every industry set, each with its variants and images
- **AND** the store has no product that is not in the preset data

#### Scenario: Shared category

- **WHEN** two industry files name a category with the slug `clothing`
- **THEN** the store has one `clothing` category, and the products of both files are in their categories

#### Scenario: One image fails

- **WHEN** one product image cannot be downloaded
- **THEN** its product is created without that image, and the seeding continues

#### Scenario: Seed again on the same site

- **WHEN** a developer drops the plugin tables and seeds again on the same WordPress site
- **THEN** the product images that the media library already has are used again, and not downloaded a second time

### Requirement: Every preset attribute is seeded

The command SHALL create every common attribute and every industry attribute of the preset data, with its type and all its values, also when no product uses them. Attributes with the same slug SHALL be created once, with the values of every definition. A value that several definitions name SHALL be created once. A color value SHALL keep its hex code.

#### Scenario: Attribute in several industries

- **WHEN** the fashion and the jewelry presets both define `size`
- **THEN** the store has one Size attribute with the values of both, and no value is there twice

#### Scenario: Products use the seeded values

- **WHEN** the products are created after the attributes
- **THEN** every variant is linked to the seeded attribute values, and no other attribute or value is created

### Requirement: Seeded products have brands, collections and statuses

The command SHALL create one invented brand for each industry set and give it to the products of that set. It SHALL create the collections New Arrivals, Best Sellers and Sale, and fill them from the product data: the "New Arrival" ribbon, the "Hot" ribbon, and a sale price. Two products SHALL be drafts. All other products SHALL be published. No brand SHALL have the name of a real company.

#### Scenario: Filter by brand

- **WHEN** a developer filters the product list by a seeded brand
- **THEN** the list shows the products of the industry set of that brand

#### Scenario: Sale collection

- **WHEN** a product has a variant with a sale price
- **THEN** the product is in the Sale collection

### Requirement: Dependent data does not use fixed product IDs

Seeded coupons, carts and the sample order SHALL find their products and variants by slug or SKU. Coupons that apply to some products or categories SHALL apply only to products that match the coupon title. The seeding SHALL stop with an error that names the slug or SKU when such a product is missing.

#### Scenario: Product order changes in the bucket

- **WHEN** a products file lists its products in a new order
- **THEN** the seeded carts, coupons and sample order still hold the same products

#### Scenario: Product removed from the bucket

- **WHEN** a coupon names a product that the preset data no longer has
- **THEN** the seeding stops, and the error names the missing product

### Requirement: Product reviews are seeded

The command SHALL create about 400 reviews. One product SHALL have 60 reviews, ten products SHALL have none, and each other product SHALL have 2 to 8. Every run on the same data SHALL give the same mix.

About 80% of the reviews SHALL be published, 10% pending, 6% spam and 4% hidden. The pending reviews SHALL be among the newest. Most ratings SHALL be 4 or 5 stars, and each rating from 1 to 5 SHALL be present. About 35% of the published reviews SHALL have one reply from the store, dated after the review.

#### Scenario: Reviews page has data in every filter

- **WHEN** a developer opens the Reviews page after the seeding
- **THEN** every status filter and every rating filter shows reviews, and the "To publish" and "Need a reply" counts are above zero

#### Scenario: Product without reviews

- **WHEN** a developer opens one of the ten products that have no review
- **THEN** its review count is 0 and it has no average rating

### Requirement: Most seeded reviews come from buyers

About 85% of the reviews SHALL come from a delivered order item of the product. Such a review SHALL have the name and email of the order's customer and a link to the order item, SHALL be marked as verified, and SHALL be dated after the delivery and not in the future. The other reviews, all spam reviews included, SHALL have an invented author, no order and no verified mark. One author SHALL review a product only once.

#### Scenario: Open a buyer's review

- **WHEN** a developer opens a verified seeded review in the admin
- **THEN** it shows the Verified buyer mark and a link to a delivered order that contains the product

#### Scenario: Spam review

- **WHEN** a developer opens a seeded spam review
- **THEN** it has no order link and no verified mark

### Requirement: Review text fits the rating and tests edge cases

The text of a published or pending review SHALL fit its rating, and can name the product. A spam review SHALL have spam text, and a hidden review SHALL have rude or off-topic text. Two reviews of one product SHALL NOT have the same text, except on the product with 60 reviews and reviews with no text. The set SHALL include a review with stars only, a review with no title, a very long review, emoji, and text in Bangla and in Arabic.

#### Scenario: Low rating

- **WHEN** a seeded published review has 1 or 2 stars
- **THEN** its text describes a problem, and is not praise

#### Scenario: Search for right-to-left text

- **WHEN** a developer looks at the seeded reviews
- **THEN** at least one review has Arabic text

### Requirement: A failed seeding leaves no partial data

The command SHALL read the presets and every products file before it creates any product. When one of them cannot be read, the seeding SHALL stop with an error that names the industry set, and no seeded row SHALL stay in the database. The products of the `other` set SHALL NOT replace a products file that is missing for another industry.

#### Scenario: No connection

- **WHEN** the preset location cannot be reached
- **THEN** the seeding stops, the error says which file could not be read, and the store has no seeded products, orders or reviews

#### Scenario: One industry file is missing

- **WHEN** the products file of one industry is not in the bucket
- **THEN** the seeding stops and the error names that industry

#### Scenario: Local preset data

- **WHEN** a developer put the local preset files in the cache and then runs the seeding command with no connection
- **THEN** the products are created from the cached files, without images
