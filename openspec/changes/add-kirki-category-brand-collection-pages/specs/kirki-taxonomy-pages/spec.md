# Spec Delta

## Purpose

Defines the category, brand and collection storefront pages that a designer builds in the Kirki Builder: their page types, URLs, 404 rule, SEO, editor preview and product listing.

## ADDED Requirements

### Requirement: Page types
The module SHALL add three page types to Pages > Ecommerce: Category, Brand and Collection. They SHALL be direct entries of that menu, next to Cart, and not entries of Products. Each SHALL be a `kirki_template` with a `single` condition on `kirki_ecommerce_categories`, `kirki_ecommerce_brands` and `kirki_ecommerce_store_collections`.

#### Scenario: Create a category page
- **WHEN** a designer creates a Category page in Pages > Ecommerce
- **THEN** the page is a template with the condition `kirki_ecommerce_categories` / `single` and a starter template

#### Scenario: Page type menu
- **WHEN** a designer opens Pages > Ecommerce
- **THEN** it shows Products, Category, Brand, Collection and Cart, and Products holds Storefront and Details

### Requirement: Storefront URLs
The module SHALL serve `/categories/{slug}`, `/brands/{slug}` and `/collections/{slug}`, without a change to the plugin. Each URL SHALL show the published template of its type with the item that has that slug.

#### Scenario: Open a category
- **WHEN** a visitor opens `/categories/man` and a category with the slug `man` exists
- **THEN** the page shows the Category template with that category

#### Scenario: Unknown or inactive item
- **WHEN** a visitor opens `/brands/nothing` and no active brand has that slug
- **THEN** the site answers 404

#### Scenario: Slug used by a page
- **WHEN** a published WordPress page has the slug `brands`
- **THEN** the module does not take `/brands/{slug}` and WordPress answers as before

#### Scenario: No template
- **WHEN** no published template exists for the type
- **THEN** the module does not take the URL and the site answers 404

### Requirement: Item data on the page
The page SHALL pass its item as render options with the item type, so a Products collection with relation "Inherit" lists the products of that item. For a category the list SHALL hold the products of that category only, not those of its child categories, for a brand the products of that brand, and for a store collection the products of that collection.

#### Scenario: Products of a category
- **WHEN** a Category template holds a Products collection with relation "Inherit" and a visitor opens a category that has a child category with products
- **THEN** the list shows only the products assigned to the category itself

#### Scenario: Category filter
- **WHEN** the Category starter template is used
- **THEN** its category filter lists every category that has products

#### Scenario: Products of a brand
- **WHEN** a Brand template holds a Products collection with relation "Inherit" and a visitor opens `/brands/nike`
- **THEN** the list shows only published products of the brand Nike

### Requirement: Items without products
An item with no published products SHALL still show its page. Each Products collection on the page SHALL show its own empty state.

#### Scenario: Empty category
- **WHEN** a visitor opens `/categories/man` and the category has no published products
- **THEN** the page shows the Category template, and its Products collection shows the empty state of that collection, not a 404

### Requirement: SEO
The page SHALL take its SEO title and description from the item through the template's SEO settings. A template with no SEO title SHALL use the item's own title.

#### Scenario: Collection SEO
- **WHEN** a store collection has an SEO title
- **THEN** the page title of `/collections/mans-collection` is that SEO title

### Requirement: Editor preview
The editor SHALL show the item selector of the page's collection and SHALL preview the page with the picked item, else the first item. The preview URL of a page SHALL be the storefront URL of its first item. For a category, the first item SHALL be the first category of the item selector.

#### Scenario: Category selector
- **WHEN** a designer opens the item selector of the Category template
- **THEN** it lists every active category that has a published product of its own
- **AND** a child shows its parent's name when the parent is listed too (for example "Man / Jacket")
- **AND** a parent category with products only in its sub categories is not listed, and its name is not shown before its children

#### Scenario: Default category preview
- **WHEN** the first top-level category has no products of its own and no category is picked
- **THEN** the preview uses the first category that has a published product, not the empty one

#### Scenario: Category filter stays separate
- **WHEN** a parent category has products only in its sub categories
- **THEN** the shop's category filter still shows the parent with its sub categories

#### Scenario: Pick a brand to preview
- **WHEN** a designer picks the brand Nike in the item selector of the Brand template
- **THEN** the canvas shows the template with the data of Nike

### Requirement: No stored-data change
The change SHALL NOT add an option, a setting, a table, a column or a rewrite rule, and SHALL NOT change the plugin outside `kirki/`. The URL prefixes SHALL be fixed.

#### Scenario: Fresh install
- **WHEN** a store updates to the version with this change
- **THEN** no migration runs and the existing pages and templates stay as they are
