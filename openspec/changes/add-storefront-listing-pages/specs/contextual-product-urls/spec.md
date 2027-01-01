## Purpose
Lets a product address name the category, brand or collection that the shopper came from, while the product keeps one permanent address.

## ADDED Requirements

### Requirement: Contextual product address
A published product SHALL also be available at `/{prefix}/{listing-slug}/products/{product-slug}`, when it is in that listing. A category listing includes the products of the active categories below it. The page MUST show the same product page as the permanent address, except for the breadcrumb.

#### Scenario: Assigned category
- **WHEN** a product is in the category "Denim" and a visitor opens `/categories/denim/products/straight-jeans`
- **THEN** the product page is shown

#### Scenario: Parent category
- **WHEN** a product is only in "Denim", a child of "Clothing", and a visitor opens `/categories/clothing/products/straight-jeans`
- **THEN** the product page is shown

#### Scenario: Theme override of the product page
- **WHEN** site code already replaces the product page through the template override filter
- **THEN** the same replacement is used on a contextual address

### Requirement: Redirect when the product is not in the listing
When the product is published but the listing does not exist, is not active or does not contain the product, the contextual address SHALL redirect with status 301 to the permanent address and keep the query string. When no published product has the slug, the response status SHALL be 404.

#### Scenario: Product left the collection
- **WHEN** a product is no longer in "Winter Sale" and a visitor opens `/collections/winter-sale/products/straight-jeans?variant_id=7`
- **THEN** the response is a 301 redirect to `/shop/straight-jeans?variant_id=7`

#### Scenario: Unknown listing
- **WHEN** a visitor opens `/categories/old-name/products/straight-jeans` and no active category has the slug `old-name`
- **THEN** the response is a 301 redirect to the permanent address

#### Scenario: Unknown product
- **WHEN** a visitor opens `/categories/denim/products/does-not-exist`
- **THEN** the response status is 404

### Requirement: Where contextual addresses are used
Product links on a listing page SHALL use the contextual address of that listing, also after search, sort and pagination. A category page SHALL use its own slug, also for a product that comes from a lower category. All other product links, such as the Shop page, wishlist, cart and emails, SHALL use the permanent address.

#### Scenario: Product from a child category
- **WHEN** a shopper opens a product of "Denim" from the page `/categories/clothing`
- **THEN** the address is `/categories/clothing/products/{product-slug}`

#### Scenario: Shop page
- **WHEN** a shopper opens a product from the Shop page
- **THEN** the address is `/{shop-page-slug}/{product-slug}`

### Requirement: Product breadcrumb
On a contextual address, the breadcrumb SHALL be Home, the listing in the address, and the product. On the permanent address, it SHALL be Home, the deepest active category that is assigned to the product, and the product. When several assigned categories have the same depth, the first one SHALL be used. A product without an active category SHALL show Home, Shop and the product. The listing or category MUST link to its page.

#### Scenario: Opened from a brand
- **WHEN** a visitor opens `/brands/arden/products/straight-jeans`
- **THEN** the breadcrumb is Home > Arden > Straight Jeans

#### Scenario: Opened from the parent category
- **WHEN** a visitor opens `/categories/clothing/products/straight-jeans`
- **THEN** the breadcrumb is Home > Clothing > Straight Jeans

#### Scenario: Permanent address
- **WHEN** a product is assigned to "Clothing" and to its child "Denim", and a visitor opens `/shop/straight-jeans`
- **THEN** the breadcrumb is Home > Denim > Straight Jeans

#### Scenario: No category
- **WHEN** a product has no category and a visitor opens its permanent address
- **THEN** the breadcrumb is Home > Shop > product
