# Tasks

Conventions for every task: do not edit anything outside `kirki/` (the plugin is not changed for this change). Read `.claude/rules/kirki-module.md` and `kirki/docs/ecommerce-module.md` first. Module PHP follows `phpcs.xml.dist` (PSR-12, `protected`, `static::`, `[]`, `defined('ABSPATH') || exit;`). Module JS follows Kirki's style. Only `kirki/core/Resource/*Resource.php` calls plugin code. Do not edit `../kirki`, `app/`, `routes/`, `resources/views/` or `vendor/libraries/framework/src/`. Do not run module build commands; the developer builds. Do not add a setting or change stored data; stop and ask if that seems needed.

"Verify checks" means: `php -l` on each changed PHP file, `php -d auto_prepend_file=bootstrap/abspath.php vendor/bin/phpcs <changed paths>` (0 errors), an esbuild syntax check on each changed JS file, and a check by the developer of the listed pages after a build.

## 0. Decide

- [x] 0.1 Both open questions of `design.md` are settled: a category page lists only its own category's products (changed from "with child categories"), and an item with no products shows its page with the collection's empty state. The category filter, which lists the categories that have products, stays on the Category starter.
- [x] 0.2 Run `git fetch origin main dev` and confirm the plugin on `origin/main` has no route for `/categories`, `/brands` or `/collections`. (None in `routes/site.php`.)

## 1. Module URLs

- [x] 1.1 Add `ItemPageUrls::intercept_request()` (new `kirki/core/ItemPageUrls.php`) on `parse_request` (priority 5, registered in `KirkiCore`): match `^(categories|brands|collections)/{slug}$`, leave the request alone when a published page has the prefix as slug, when no published template exists for the type, or when no active item has the slug; otherwise set the query vars `kirki_ecommerce_item_page` and `kirki_ecommerce_p_slug` and turn off `redirect_canonical`. (Checked with curl and a temporary template, since deleted: `/categories/training` 200 with the item title as page title, also with a trailing slash; unknown slug, brand without data and a type without a template: 404.)
- [x] 1.2 Keep the URL part removable: prefixes and `url()` in `ItemPageUrls`, three blocks marked `MODULE URLS begin/end`, and commented `PLUGIN URLS` lines (`view`, `url`) in `ITEM_PAGES` for the day the plugin ships its pages; the switch steps are in the `ItemPageUrls` header. The plugin is not changed: no route, controller, view or `Url` helper. (Checked: `git status` shows no file outside `kirki/` and `openspec/`.)
- [x] 1.3 Run the verify checks for this group. (`php -l` and phpcs: 0 errors. The shop, cart and product details pages still answer; product details checked 200.)

## 2. Module data

- [x] 2.1 Add a column argument to `find($value, $column = 'id')` of `CategoryResource`, `BrandResource` and `StoreCollectionResource` (active items only, no separate slug method) and `find_item($id, $column = 'id')` to the three collection sources. Verify one slug of each. (Checked: `find_item("nike","slug")`, `gym-collection`, `training`; for each type the id and the slug give the same item, and a missing or inactive item gives null.)
- [x] 2.2 In `ProductCollection::items()`, add the category and brand parents (`category_ids` with the category's own id, `brand_ids`) next to the store collection parent. Verify with the editor preview and a page: a Products collection with relation "Inherit" lists only the item's products, and the product details related products stay as before. (Checked with `wp eval`: category 2 lists its own 2 products, category 1 (no own products) lists 0, an unknown category or brand lists 0, a store collection 3, a product parent unchanged.)
- [x] 2.3 Verify a category, a brand and a collection with no products: the page shows (no 404) and the Products collection shows its empty state. (Checked with a temporary starter-based template, since deleted: a filter that matches nothing gives 200 and "No products found"; the data layer gives 0 items for an unknown category or brand, never a 404.)
- [x] 2.4 Run the verify checks for this group.

## 3. Module rendering and editor

- [x] 3.1 In `TemplateInclude`, add the `ITEM_PAGES` table, replace `product_details_options()` with one `item_options()` helper driven by it, and give `find_template()` a collection type argument (product details as default). Verify the product details page is unchanged. (Product details page checked unchanged: `/shop-diz/stripe-casual-jacket` 200 with the product title.)
- [x] 3.2 Make `condition_items`, `seo_post_data` and `preview_url` handle the three condition types. Verify the item selector and the SEO sample of each template. (The Category selector lists every category with a published product of its own, a child as "Parent / Child" when the parent is listed too (`CategoryResource::with_products()`), because the category collection lists top-level categories only. Its first category is the default preview, see `first_item()`.) (Checked with `wp eval`: item lists, SEO sample data and preview URLs of the product, category and collection types.)
- [x] 3.3 Use the item's title as the page title when the template has no SEO title (`default_document_title`).
- [x] 3.4 Run the verify checks for this group.

## 4. Page types and starter templates

- [x] 4.1 Add Category, Brand and Collection to `kirki/src/main.js`, directly in Pages > Ecommerce next to Cart (`kirkiType: 'template'`, conditions, `seoSettings`, starter template entry).
- [x] 4.2 Make one starter template per type (header with title, description and image, a Products collection with relation "Inherit", filters, sort and pagination). Developer provides the thumbnails. Bump `kirki/assets/presets/index.json` if a library preset changes. (Made from the Storefront package: `assets/pages/products/{category,brand,collection}/standard/package.zip` with the Storefront thumbnail copied; the item's name and description are bound to the item, the collection has Inherit on. No library preset changed, so no `index.json` bump. Rendered with a temporary template: `/collections/gym-collection` lists its 3 products; the category page lists only the category's own products, the h1 shows the item name. `git add -f` is needed for the zips: `*.zip` is in `.gitignore`.)
- [x] 4.3 Run the verify checks for this group.

## 5. Docs and final check

- [x] 5.1 Update `kirki/docs/ecommerce-module.md` (store pages, the three types, "Inherit" for category and brand), `kirki/docs/kirki-core.md` section 8 and `kirki/README.md`. Add a "Where this differs" note: no nested category URLs, fixed prefixes.
- [x] 5.2 Add a "Backward compatibility" note to the final report: nothing outside `kirki/` changes; no released route, hook or option changes.
- [ ] 5.3 Merge `kirki/fixCollectionIssues` (pagination of "Inherit" lists, image URLs) and solve the `find()` conflicts as in `design.md`. Verify page 2 of an "Inherit" product list on a category page, and a category image.
- [ ] 5.4 Developer check after a build: the three page types show next to Cart; create each page type, preview an item, open the three URLs, a 404 slug and a slug clash (pretty permalinks on).

## Follow-ups (not in this change)

- Checkout, Order success, Order failed, Order tracking and the account pages as Kirki templates.
- Open Graph title, description and image for the three page types, as Product details has.
