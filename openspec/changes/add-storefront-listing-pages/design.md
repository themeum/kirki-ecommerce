## Context

See proposal.md for the motivation and scope. These facts shape the approach. They were read in the code on 30 December 2026.

- `routes/site.php` uses `Route::ROUTING_PARSE_REQUEST`. `SiteRouter::intercept_parse_request()` replaces the WordPress query as soon as a path pattern matches, and stops at the first match. A validator from `Route::where()` runs later and can only give a 404.
- `shop.single` is checked by name in `ProductSeo`, `ReplaceSiteTitle`, `PageInlineScript`, `CustomizeAdminBar`, and in `Template::override('shop.single')`. Third-party code can do the same.
- `ProductListFilterDTO` already has `category_ids`, `brand_id` and `collection_id`, and `ProductService::apply_filters()` uses them. `ShopPageFilterRequest` drops them from public requests.
- Slugs are unique in each table, and all three tables have `is_active`. The admin has no control for `is_active`, so in practice almost all items are active.
- `ProductJsonLd::category_path()` already finds the deepest assigned category by `level`.
- The project locks `themeum/framework` 3.4.1. The user ships `Route::when()` in 3.5.0, together with the nested transactions that are already in progress there.
- The WordPress findings below come from the WordPress 7.2 source. The plugin supports WordPress 6.8 and later.

## Goals / Non-Goals

**Goals:**
- One code path for the three listing types. They differ only in data: model, name field, image field, product filter.
- Existing code that checks for the product page works on contextual addresses without changes.
- No change to a request that is not for a listing address.

**Non-Goals:**
- No general archive or taxonomy system, and no registration of our data as WordPress taxonomies.
- No filter on the listing page other than what the Shop page has now.

## Decisions

### 1. Framework: `Route::when(callable $condition)`

`intercept_parse_request()` calls the condition after the pattern matches and before it changes `$wp->query_vars`. It passes the path parameters and the `WP` object. When the result is false, the loop continues with the next route. When no route accepts, WordPress keeps the query that it already parsed.

```php
Route::get('brands/{listing_slug}', [...])->when(fn(array $params, $wp) => ...);
```

With `ROUTING_REWRITE_RULES`, WordPress has already dropped its own match, so a decline is not possible. There, a false condition gives a 404, the same as a failed validator. The docblock and `docs/routing-examples.md` say this.

Alternatives: a native `parse_request` hook in the plugin (a workaround, which the project rules forbid); an exception from the controller (too late, because the WordPress query is already replaced).

### 2. Routes

For each type, `routes/site.php` registers two routes **after** the shop routes, so the product addresses of a store whose Shop page has the slug `brands` keep working:

| Name | Path |
|---|---|
| `listing.{type}` | `{type}/{listing_slug}` |
| `listing.{type}.product` | `{type}/{listing_slug}/products/{slug}` |

`{type}` is `categories`, `brands` or `collections`, held in a new `ListingTypes` constants class. The product parameter keeps the name `slug`, as in `shop.single`, so an existing override reads it in the same way.

The condition of both routes declines when existing WordPress content resolves (decision 3). It also declines when the listing page has no active item, or when the product address has no published product. WordPress then gives its own 404 with the theme's 404 template, so we need no new not-found view.

### 3. What counts as existing content

`$wp->query_vars` holds what WordPress matched. The condition runs a small `WP_Query` with these variables, limited to published content. It declines when the query finds a post, or when it resolves to a term or a post type archive (WordPress shows these also when they are empty).

The real query is used instead of own checks for pages, terms and post types, because it follows each permalink structure. With `/%category%/%postname%/`, for example, own checks would decline `/brands/arden` when only the blog category `brands` exists.

There is no existing content when WordPress found nothing (`error`), or when all query variables are empty. The second case is a site without pretty permalinks, or an old rewrite rule of a removed plugin that still matches `/brands/...`. The framework has no wrapper for these lookups, so native functions are correct here.

### 4. `ListingService`

One service holds the logic for the three types:

- find an active item by type and slug,
- give the product filter: `brand_id`, `collection_id`, or `category_ids` with the category and all active categories below it,
- tell if a product is in the listing,
- give the direct children and the active parents of a category,
- turn an item into one array for the views: type, ID, name, description, image, address, SEO title and SEO description.

The categories below an item come from one query for `id` and `parent_id` of active categories, and then a walk in PHP. MySQL recursive queries are not available on all supported hosts. The walk remembers visited IDs, so a wrong parent loop in the data cannot hang the page.

`ProductService::shop_page_data()` stays the only product query. The controller adds the listing filter on the server, so a request cannot inject its own `category_ids`.

### 5. The contextual product page is `shop.single`

The contextual action redirects with `Url::redirect($url, $query, 301)` when the product is not in the listing. Otherwise it calls `Route::set_current_route('shop.single', ...)`, passes the listing to the view data for the breadcrumb, and returns the result of the same product action. SEO, inline scripts, the admin bar and theme overrides then work with no change. `ProductSeo` already builds its URL from the product slug, so the canonical link is correct.

Alternative: check three more route names in each place. This is more code, and third-party checks would fail.

### 6. Product addresses on listing pages

`ShopProductResource` does not change. The site and the API controller replace `product_url` in the ready list with `Url::get_listing_product_url($type, $listing_slug, $product_slug)`. A listing page passes `listing` and `listing_slug` to the `shop()` component, which adds them to the list request. With no argument, `shop()` works as now.

### 7. Views

A new `site/shop/listing.php` reuses the breadcrumb, meta, list and pagination parts and keeps the class `kecom-products-page`, which the add-to-cart script needs. Two shared parts get an optional input with today's behaviour as the default:

- `parts/meta.php`: the description. It now prints `get_the_excerpt()`, which would be a random blog post on these routes.
- `parts/empty.php`: the address of **Clear all filters**.

`Template::override()` gets the names `listing.categories`, `listing.brands` and `listing.collections`.

### 8. Classic menus: a custom link with a connection

The boxes print normal WordPress custom links (`menu-item-type` = `custom`) with the listing address. On `wp_update_nav_menu_item`, the plugin compares the saved address with the listing addresses. On a match, it stores `_kirki_ecommerce_listing` (`brands:12`) on the menu item. With no match, it deletes the meta. On `wp_get_nav_menu_items`, all items with the meta get their current address in one query for each type. When the item is gone or inactive, the site leaves the menu item out, and the menu editor marks it as `_invalid`.

A listing link that a merchant pastes by hand gets the same connection when the menu is saved.

Alternative: an own menu item type. WordPress does not support this in `wp_ajax_add_menu_item()`: for an unknown type it reads an undefined object, which gives PHP warnings.

`shortcut:` each box lists all active items in one scrolling list. Add search and pages when a store has too many items for this.

### 9. Navigation block: three own blocks

`kirki-ecommerce/product-category-link`, `kirki-ecommerce/product-brand-link` and `kirki-ecommerce/product-collection-link` are dynamic blocks with `parent: ['core/navigation', 'core/navigation-submenu']` and the attributes `id` and `label`. The block name gives the type, so no type is saved. The titles are **Category Link**, **Brand Link** and **Collection Link**. WordPress has its own "Category Link" for blog categories in the same list; the **Kirki eCommerce** group, the icon and the description show which one is ours. The technical names have "product". They are saved in the content, so they cannot change after the release.

An abstract `ListingLinkBlock` holds the registration and the output. Three small classes give only the block name, type, title and description. Each block has its own SVG icon, set in the editor script, because PHP accepts only a Dashicon name. In the editor script, one function makes the `edit` component for a type; it also gets the texts of that type. The editor permits a block in a parent when the block names that parent, although the Navigation block has a fixed list of permitted blocks. The `label` attribute must have `role: 'content'`: WordPress 7.2 handles a template part (such as the header) as a section and permits only blocks with a content attribute in it. Checked by running the editor code of WordPress 6.8 and 7.2 in Node. PHP prints the `<li>` with the core navigation classes and the current address. `BlockRegister` adds the block category **Kirki eCommerce**, and the three link blocks and the Mini Cart block are in it. All four blocks use one editor script, `assets/js/blocks.js`. The Mini Cart block had only `autoRegister`: WordPress 6.8 did not show it, and WordPress 7.2 did not accept it in a header template part. It now has an editor script and `supports.contentRole`. The Navigation block has a fixed list of permitted blocks, so the filter `blocks.registerBlockType` adds the Mini Cart to it, and `block_core_navigation_listable_blocks` prints it as a list item.

Each link block searches only its own admin endpoint: `/categories`, `/brands` or `/collections`. It uses the `wp.*` globals and no JSX. Vite cannot put it in `site.js`, so `resources/site` gets a second build config, and the build and package scripts must include the new file.

Rejected alternatives:
- **One "Store Link" block with a type field.** This was the first version (never released). The name did not tell what the block links to, and the merchant had to select the type first.
- **A variation of the core Navigation Link block.** With the kind `taxonomy`, WordPress 7.2 binds the address to `core/term-data`. Our ID is not a term ID, so the link would break or point to an unrelated term.
- **A block without a script (`autoRegister`), as the Mini Cart block was before this change.** It has no searchable selector, and WordPress 6.8 does not show such a block in the editor.

### 10. SEO

A `ListingSeo` class gives the same array keys that `AddWpHeadMeta` prints for a product. `AddWpHeadMeta`, `AddProductRobots` and `ReplaceSiteTitle` ask it when the route is a listing. Product-only tags (price, structured data) are left out, and `og:type` comes from the data. It uses `ProductSeo::is_enabled()`, so one switch controls both. `noindex` uses the total of the listing without search.

### 11. Breadcrumb category

The part of `ProductJsonLd::category_path()` that finds the deepest category moves to a shared helper. The breadcrumb passes only active categories to it. The structured data output does not change. The categories in `ProductResource` get `slug` and `is_active`.

## Risks / Trade-offs

- [The new framework version also contains the nested transaction change of 3.5.0, which changes what an outer rollback removes] → Update the framework as its own step, and run the full PHP test suite before other work starts.
- [The update makes all active categories, brands and collections public] → This is the feature. The changelog and the user guide must say it.
- [The link blocks use editor behaviour that was checked only by running the editor code of WordPress 6.8 and 7.2 in Node] → Task 6.1 is the user's own check in the editor.
- [A store whose Shop page slug is `categories`, `brands` or `collections` gets no listing pages for that type] → Existing product addresses are more important. The docs say how to change the Shop page slug.
- [Content of a plugin that answers requests without WordPress query variables can still be hidden] → The docs name this limit. No known case.
- [The condition runs the item lookup, and the controller runs it again] → Two small indexed queries, only on listing addresses.
- [A slug change breaks old links from outside the site] → Accepted for this version. A later change adds redirects. Menu links are not affected.
- [The user sees no visual check by the implementer] → Project rules forbid browser tests. The last task lists what the user must look at.

## Migration Plan

1. Release the framework with `Route::when()`, then raise the minimum version in the plugin.
2. Release the plugin. There is no migration, no rewrite flush and no setting.
3. Rollback: install the previous version. The listing addresses then give a 404. Classic menu items keep their last saved address, and the unused meta has no effect. The link blocks show nothing.
