## Purpose
Gives each active category, brand and collection a public storefront page that shows its products, without any setup by the merchant.

## ADDED Requirements

### Requirement: Listing page addresses
Each active category, brand and collection SHALL have a public page at `/categories/{slug}`, `/brands/{slug}` or `/collections/{slug}`. The page MUST be available without a WordPress page, a setting or a rewrite flush. The prefixes are fixed.

#### Scenario: New category
- **WHEN** a merchant creates the active category "Denim" with the slug `denim`
- **THEN** `/categories/denim` immediately shows the page of this category

#### Scenario: Brand and collection
- **WHEN** a visitor opens `/brands/arden` or `/collections/winter-sale`, and these items are active
- **THEN** the page of that brand or collection is shown

#### Scenario: Prefix without a slug
- **WHEN** a visitor opens `/categories`
- **THEN** the plugin does not answer the request, and WordPress handles it as before

### Requirement: Unknown and inactive items
A listing address whose item does not exist or is not active SHALL give the normal WordPress not-found response with HTTP status 404.

#### Scenario: Unknown slug
- **WHEN** a visitor opens `/categories/does-not-exist`
- **THEN** the response status is 404

#### Scenario: Inactive brand
- **WHEN** the brand "Arden" is not active and a visitor opens `/brands/arden`
- **THEN** the response status is 404

### Requirement: Existing content keeps its address
A listing or contextual product address MUST NOT hide content that WordPress already shows at the same address. When a published page, a published post of a public post type, or a term of a public taxonomy resolves at the address, that content SHALL be shown.

#### Scenario: Existing page
- **WHEN** a published WordPress page has the address `/brands/arden` and the store has an active brand with the slug `arden`
- **THEN** a visitor of `/brands/arden` sees the WordPress page

#### Scenario: Page is a draft
- **WHEN** the WordPress page at `/brands/arden` is a draft
- **THEN** a visitor of `/brands/arden` sees the brand page

#### Scenario: Blog category base
- **WHEN** the site uses `categories` as its WordPress category base and has the blog category `news`
- **THEN** `/categories/news` still shows the blog category, and `/categories/denim` shows the store category when no blog category `denim` exists

#### Scenario: Shop page uses the same prefix
- **WHEN** the Shop page of the store has the slug `brands`
- **THEN** `/brands/{product-slug}` still shows the product

### Requirement: Listing page content
A listing page SHALL show the name, the description and the image of the item (category image, brand logo or collection banner) above the products. An empty field MUST NOT leave an empty element. Below it, the page SHALL show the published products of the listing with the same cards, page size, default order, search, sort and pagination as the Shop page. Search, sort and pagination MUST stay inside the listing.

#### Scenario: All fields filled
- **WHEN** a collection has a title, a description and a banner
- **THEN** its page shows all three above the product grid

#### Scenario: No description and no image
- **WHEN** a brand has only a name
- **THEN** its page shows the name and no empty description or image element

#### Scenario: Search inside a listing
- **WHEN** a shopper searches for "jacket" on `/brands/arden`
- **THEN** only products of the brand Arden that match "jacket" are shown

#### Scenario: Draft product
- **WHEN** a product in the listing is a draft
- **THEN** the page does not show it

#### Scenario: Empty listing
- **WHEN** a listing has no published product
- **THEN** the page shows its header and the message for an empty product list, with status 200

### Requirement: Category pages include lower categories
A category page SHALL show the products assigned to the category and to all active categories below it, at any depth, each product once. It SHALL also link to its direct, active child categories. An inactive category and the categories below it MUST NOT add products or links.

#### Scenario: Product in a child category
- **WHEN** a product is assigned only to "Denim", a child of "Clothing"
- **THEN** `/categories/clothing` shows the product and a link to `/categories/denim`

#### Scenario: Product in parent and child
- **WHEN** a product is assigned to both "Clothing" and "Denim"
- **THEN** `/categories/clothing` shows the product once

#### Scenario: No child categories
- **WHEN** a category has no active child category
- **THEN** its page shows no child category links

### Requirement: Listing page breadcrumb
A listing page SHALL show a breadcrumb with Home and the item name. A category page SHALL also show its active parent categories, from the top level down.

#### Scenario: Child category
- **WHEN** a visitor opens the page of "Denim", a child of "Clothing"
- **THEN** the breadcrumb is Home > Clothing > Denim, and Clothing links to its page

### Requirement: Product list API for a listing
`GET /shop/products` SHALL accept `listing` (`categories`, `brands` or `collections`) together with `listing_slug`, and then return only the products of that listing. Without these parameters, the response MUST be the same as before.

#### Scenario: Listing request
- **WHEN** a client requests `listing=brands&listing_slug=arden`
- **THEN** the response has only published products of the brand Arden, and each product address names this listing

#### Scenario: No listing parameters
- **WHEN** a client sends the request without `listing`
- **THEN** the response has the same products, fields and product addresses as before this change

#### Scenario: Unknown listing type
- **WHEN** a client sends `listing=tags`
- **THEN** the response is a validation error with status 422

#### Scenario: Unknown listing item
- **WHEN** a client sends `listing=brands` with a slug that no active brand has
- **THEN** the response status is 404

### Requirement: Themes can replace the listing page
A theme or plugin SHALL be able to replace the listing page through the same template override filter that the Shop page uses.

#### Scenario: Override
- **WHEN** site code returns its own template for a brand listing page through the filter
- **THEN** the visitor sees that template
