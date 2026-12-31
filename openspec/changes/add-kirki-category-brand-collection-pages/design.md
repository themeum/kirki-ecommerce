# Design

## Context

See `proposal.md` for the motivation and `specs/` for the behaviour.

What exists today (read from the code):

- **Page types.** `kirki/src/main.js` registers Storefront and Cart as utility pages and Product details as a template with `conditions: [{ type: 'kirki_ecommerce_products', where: 'single', visibility: 'show' }]` and `seoSettings`.
- **Rendering.** `TemplateInclude::may_be_change_template()` runs on `template_include` (9990). `VIEWS` maps a plugin view path to a utility page type (`''` for the product details template). `product_details_options()` finds the template with `find_template()`, finds the product by slug (`ProductCollection::find_item($slug, 'slug')`), sets the query var `kirki_ecommerce_product` for SEO and returns render options with `itemType`, so a Products collection with relation "Inherit" gets the product as parent.
- **Editor support.** `condition_items`, `seo_post_data` and `preview_url` are filters keyed on `is_product_details()`.
- **Sources.** `CategoryCollection` (`kirki_ecommerce_categories`, item type `kirki_ecommerce_category`), `BrandCollection` and `StoreCollectionCollection` (item type `kirki_ecommerce_store_collection`) have `find_item($id)` by id only. Their Resources return `slug`, `seo_title` (collections) and the other fields.
- **Inherit today.** `ProductCollection::items()` handles a product parent (related products, `related_filters()`) and a store collection parent (`collection_id`). It does not handle a category or a brand parent.
- **Plugin routes.** `routes/site.php` registers the shop, cart, checkout, order tracking and account routes through `Route::site()` with the `parse_request` method (`ROUTING_PARSE_REQUEST`): a hit replaces `$wp->query_vars` with `kirki_ecommerce_route` and `kirki_ecommerce_p_{param}`. `Url::get_product_url()` uses `Route::site_url('shop.single', ...)`. There are no routes or views for categories, brands or collections. The plugin must not be edited for this change.

## Goals / Non-Goals

**Goals:**
- A designer builds the category, brand and collection page like the product page, with the item selector, SEO and "Inherit" product lists.
- The module serves the URLs, and nothing outside `kirki/` changes.

**Non-Goals:**
- Editing the plugin, editable URL prefixes, nested category URLs, archive index pages (`/categories`), the other missing template pages, and any stored-data change.

## Decisions

### 1. Templates, not utility pages
Each page shows one item, so it is a `kirki_template` with a `single` condition on the item's collection type, as Product details is. This gives the editor's item selector and the SEO preview. Utility pages show no item, which is why Storefront and Cart stay utility pages.

### 2. The module owns the URLs, in one removable part
The plugin cannot be changed, and it has no routes for these pages yet. The module answers the three URLs itself, the way the plugin's router does for its own routes. All of that code is in `kirki/core/ItemPageUrls.php` (the `parse_request` hook, the URL prefixes, the preview URL), plus three small blocks marked `MODULE URLS begin/end` (`KirkiCore`, `TemplateInclude::may_be_change_template()` and `::item_url()`). The plugin's side is prepared as commented `PLUGIN URLS` lines (`view`, `url`) in `TemplateInclude::ITEM_PAGES`. Switching to the plugin's own pages is: comment the `MODULE URLS` blocks, uncomment the `PLUGIN URLS` lines, delete `ItemPageUrls.php` (the steps are in its header). How it works: on `parse_request` (priority 5) it matches the request path against `^(categories|brands|collections)/{slug}$`, and on a hit replaces the query vars with `kirki_ecommerce_item_page` (the condition type) and `kirki_ecommerce_p_slug`, and turns off `redirect_canonical`. `template_include` (9990) then renders the template. No WordPress rewrite rule is added, so there is nothing to flush and no stored data. The prefixes are fixed strings in `ITEM_PAGES`. Item page URLs for the editor preview are built with `home_url()`. Alternatives considered: plugin routes and views (rejected: the plugin is not to be edited), rewrite rules (rejected: need a flush and a stored flag).
Limit: this needs pretty permalinks, as the plugin's own routes do.

### 3. Leave the URL alone when the module has nothing to show
The module only takes the request when all three are true: no published WordPress page has the slug of the prefix, a published template exists for the type, and an active item has the slug. In every other case it does nothing and WordPress answers as before (its 404). So an unknown or inactive slug, and a store without a template, give a 404, and a page named `brands` keeps working. There is no fallback view.

### 4. One shared options helper in the module
`product_details_options()` and the three new methods differ only in the condition type, the collection and the query var. Move the shared steps (find template by condition type, find the item by slug, set the SEO query var, build options with `itemType`) into one `item_options()` helper. `find_template()` takes the collection type and keeps product details as its default so existing calls do not change. `ITEM_PAGES` maps each condition type to its collection class and its URL prefix (or, for a product, the plugin's view).

### 5. Find an item by slug
The three collection sources get `find_item($id, $column = 'id')` like `ProductCollection`. Their Resources have one lookup, `find($value, string $column = 'id')`, like `ProductResource::find()`; there is no separate method for the slug. It queries the plugin's model with the product count. For categories, the slug is unique in the plugin's rules; a duplicate slug returns the first match. Only active items are found, by id and by slug (an inactive brand, collection or category gives a 404).

### 6. Inherit for category and brand parents
In `ProductCollection::items()`, a parent of type `kirki_ecommerce_category` adds `category_ids` of that category only (its own products, not those of its child categories), and `kirki_ecommerce_brand` adds `brand_ids`, as the store collection parent adds `collection_id`. A visitor filter on the same key narrows the list and never widens it. To move to another category, the visitor uses the category filter on the page: it lists the categories that have products (the frontend filter already leaves out options without products, children counted), and the starter Category template keeps that filter.

### 7. Editor
The Category selector does not use the category collection (it lists top-level categories only): `condition_items` asks `CategoryResource::with_products()` for every active category that has a published product of its own, as a flat list. A child shows as "Parent / Child" when the parent is listed too; the path stops at the first parent that is not listed, so a child of a parent without products shows its own name only. The path is used in the selector only: the page title and SEO use the category's own title. The shop's category filter does not use this method: `FilterCategoryItems` builds its tree from `CategoryResource::all()`.
`condition_items`, `seo_post_data` and `preview_url` take the condition type. Item selector lists come from each collection's `items()`. The SEO sample uses the item picked in the editor, else the first one. The preview URL is the page of the first item. Both take the first item from `TemplateInclude::first_item()`: the first category of `with_products()`, so the preview is not an empty page, else the first item of the collection.

### 8. Page types and SEO
`main.js` adds three entries, next to Products and Cart in Pages > Ecommerce, with `kirkiType: 'template'`, `conditions` and `seoSettings`, using the item fields `seo_title`, `seo_description` (collections) and the title and description (categories and brands, which have no SEO fields: use the title and the description). One starter template per type, in the same package format as Product details.

### 9. Items with no products
A category, brand or collection with no published products is a valid page, not a 404. The page renders its template, and each Products collection on it shows its own empty state, the one the designer built for that collection (as on the shop page with no results). The module adds no empty-state code of its own and does not hide the collection. A 404 is only for an unknown or inactive item.

## Risks / Trade-offs

- Branch `kirki/fixCollectionIssues` holds two fixes these pages need: `TemplateInclude::page_context()`, without which an "Inherit" product list loses its item after the first page, and the category image and brand logo as URLs instead of attachment ids. Until it is merged, both problems show on these pages. Pagination also needs the Kirki version with the `kirki_current_page_context` filter.
- The merge has conflicts in `find()` of the three Resources: keep `find($value, $column)` of this change, and the image and logo lines of the other branch.
- The page types set no Open Graph fields, so a shared link has no `og:title`, `og:description` or `og:image`.
- With Inherit on the category, picking another category in the filter narrows the list to products that are in both, which is often empty. The page does not turn the filter into links.
- A slug clash with an existing page is solved by the page winning, so the store owner must rename the page to use the route.
- The plugin will ship its own category, brand and collection pages. The module's URLs and the plugin's may then clash: the module must be changed or switched off at that time. The URL code is in `ItemPageUrls` and the marked blocks only, so it is easy to switch off.
- The URLs need pretty permalinks.
- Browser checks need a build by the developer.

## Migration Plan

New hook, page types and URL handling only, all inside `kirki/`. No data migration. No rewrite rules, so nothing to flush.

## Open Questions

- (Settled) A category page lists only the products of its own category. The category filter, which lists every category that has products, is the way to other categories.
- (Settled) An item with no products shows the page. The Products collection on it shows its own empty state (decision 9).
