# Proposal

## Why

Kirki eCommerce will get category, brand and collection pages on the storefront ("coming soon" in the plugin). Store designers must be able to build and style these pages in the Kirki Builder, as they do for the product page. The module already has the data sources for them (`kirki_ecommerce_categories`, `kirki_ecommerce_brands`, `kirki_ecommerce_store_collections`), but it has no page type, no URL and no template for one category, brand or collection.

## What Changes

- Three new store page types in Pages > Ecommerce, directly in the menu next to Cart (not under Products): Category, Brand and Collection. Each is a `kirki_template` with a `single` condition, like Product details. The editor gets the item selector (the category, brand or collection to preview) and SEO from the item's fields.
- Three storefront URLs, handled by the module: `/categories/{slug}`, `/brands/{slug}` and `/collections/{slug}`. An unknown slug, or a type without a published template, gives the normal WordPress 404. The module leaves the URL alone when a WordPress page uses the same slug.
- The module answers each URL on `parse_request`, renders the Kirki template on `template_include`, and passes the item as render options so a Products collection set to "Inherit" lists the products of that item.
- `ProductCollection` lists the products of a category or a brand parent (today it handles a product parent and a store collection parent only).
- One starter template per page type. Thumbnails come from the developer.
- Docs for the three pages.
- Out of scope: Checkout, Order success, Order failed, Order tracking and the account pages as Kirki templates (follow-up changes). No new setting, no editable URL prefix, no nested category URLs (`/categories/man/shirts`).

## Capabilities

### New Capabilities
- `kirki-taxonomy-pages`: the category, brand and collection template pages, their URLs, 404 rule, SEO, editor preview and product listing.

### Modified Capabilities
<!-- None in openspec/specs. The module has no main specs yet. -->

## Impact

- **Plugin (outside `kirki/`):** no change. The plugin is not edited; its category, brand and collection pages are "coming soon" and the module serves these URLs itself.
- **Module PHP (`kirki/core/`):** `TemplateInclude` (URL handling on `parse_request`, `ITEM_PAGES` table, shared options helper, `find_template()` by condition type, condition items, SEO data, preview URL) and one hook in `KirkiCore`, `ProductCollection` (category and brand parents), and a lookup by slug in the three collection sources (`find_item($id, $column)`) and their Resources (`find($value, $column)`), as in `ProductCollection` and `ProductResource`. `CategoryResource::with_products()` gives the list of the Category item selector.
- **Module JS (`kirki/src/main.js`):** three page types with conditions and `seoSettings`.
- **Kirki (separate plugin):** the new page types save no `openGraph` settings, and `Preview::getSeoMetaTags()` printed a warning for that. The fix is in Kirki's `includes/Frontend/Preview/Preview.php` and ships with Kirki.
- **Presets:** three starter templates. A version bump in `kirki/assets/presets/index.json` if a library preset changes.
- **Database and stored data:** no change. No new option, setting or meta key beyond what Kirki stores for any template.
- **Backward compatibility:** `kirki/` is not on `origin/main`, and nothing outside `kirki/` changes. Stop and ask first if a task needs a new setting, a stored-data change, or a change outside `kirki/`.
