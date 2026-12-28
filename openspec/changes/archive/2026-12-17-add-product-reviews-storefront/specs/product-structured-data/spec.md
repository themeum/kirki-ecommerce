## ADDED Requirements

### Requirement: Rating in the structured data
The JSON-LD SHALL include `aggregateRating` with `ratingValue`, `reviewCount`, `bestRating` 5 and `worstRating` 1 when reviews are on and the product has at least one published review. The numbers MUST be the same as those on the page.

#### Scenario: Product with published reviews
- **WHEN** a product has 12 published reviews with an average of 4.3
- **THEN** `aggregateRating` has `ratingValue` 4.3 and `reviewCount` 12

#### Scenario: No published review
- **WHEN** a product has only pending reviews, or none
- **THEN** the JSON-LD has no `aggregateRating` key

#### Scenario: Reviews are off
- **WHEN** the merchant turns reviews off
- **THEN** the JSON-LD has no `aggregateRating` key

## MODIFIED Requirements

### Requirement: No invented data
The JSON-LD SHALL NOT include single `review` items. The rating MUST come only from published reviews. The JSON-LD MUST NOT include any value that is not shown to or set by the merchant, except the fixed `itemCondition` `NewCondition`.

#### Scenario: Reviews
- **WHEN** any product page is printed
- **THEN** the JSON-LD has no `review` key, and `aggregateRating` only as the rating requirement defines

### Requirement: Fixed field set from product data
The JSON-LD SHALL print the same field set for every product: Product `name`, `description`, `image`, `sku`, `gtin`, `category`, `brand`, `aggregateRating` and `offers`, as the other requirements define. Each value SHALL come from the product data, its variants, brand, categories, published reviews, the resolved SEO values, or the site name. A field with no data MUST be left out, not printed as empty. No store setting or per-product setting SHALL change which fields are printed, except that turning reviews off removes `aggregateRating`; site code changes the output only through the structured data filter.

#### Scenario: All data present
- **WHEN** a product has a title, description, image, a default variant with an SKU and a 13 digit barcode, a brand with a logo, a category, and one visible variant with a price
- **THEN** the JSON-LD has `name`, `description`, `image`, `sku`, `gtin`, `category`, `brand.name`, `brand.logo` and an `Offer`

#### Scenario: Field without data
- **WHEN** a product has no image and no category
- **THEN** the JSON-LD has no `image` key and no `category` key
