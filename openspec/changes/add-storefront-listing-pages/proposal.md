## Why

Merchants organise products into categories, brands and collections, but shoppers cannot open a page for any of them. Merchants need these pages so that they can link them from the site menu, and so that search engines can index them.

## What Changes

- **Automatic listing pages:** each active category, brand and collection has a page at a fixed address: `/categories/{slug}`, `/brands/{slug}`, `/collections/{slug}`. No WordPress page is created, and **Settings > Advanced** does not change.
- **Page content:** the title, description and image of the item, then the same product grid, search, sort and pagination as the Shop page. A category page also shows the products of the categories below it, and links to its direct child categories.
- **Contextual product addresses:** a product opened from a listing page uses `/{listing address}/products/{product-slug}`. The breadcrumb names that listing. When the product is not in the listing, the address redirects (301) to the permanent address.
- **Permanent address:** it stays `/{shop-page-slug}/{product-slug}`, and it is the canonical address on every product page. This replaces `/products/{slug}` in the team PDF of 29 December 2026.
- **Product breadcrumb:** on the permanent address, it changes from Home > Shop > product to Home > category > product, with the deepest assigned category. This is visible on existing stores.
- **Menus:** three boxes in **Appearance > Menus**, the blocks **Product Category Link**, **Product Brand Link** and **Product Collection Link** for the Navigation block, and **View page** and **Copy link** actions in the three admin lists.
- **SEO:** listing pages print a title, description, canonical link and social tags. An empty listing gets `noindex`.
- **Existing content wins:** when a published WordPress page, post or term already uses an address, the update does not hide it.
- **Framework first:** `themeum/framework` gets a way for a site route to decline a request. Today a matched route always takes the request, so the previous point is not possible.

Out of scope: back link and next/previous, redirects from old slugs, sitemap entries, index pages such as `/categories`, prefixes that the merchant can change, a primary category that the merchant selects, and the menu panel of the Customizer.

## Capabilities

### New Capabilities
- `storefront-listing-pages`: the category, brand and collection pages: addresses, content, conflicts with existing content, and the product list API for them.
- `contextual-product-urls`: product addresses that name a listing, their redirect, and the product breadcrumb.
- `listing-menu-links`: how a merchant adds a listing page to a classic menu or a Navigation block, and gets its link in the admin.
- `listing-seo-meta`: the head tags and robots directive of listing pages.

### Modified Capabilities
- `storefront-seo-meta`: the canonical link of the product page also covers a visit through a contextual address.

## Impact

- **Framework (`themeum/framework`, separate repository):** a new route condition in `Route` and `SiteRouter`. It needs a framework release, and then a new minimum version in `composer.json`.
- **PHP:** `routes/site.php`, the site and API `SiteController`, `Url`, product SEO head hooks, a new listing service, menu hooks and three link blocks.
- **Views and storefront assets:** a new listing view, `shop/single.php` (breadcrumb), small optional inputs in the shop parts, `resources/site` (listing styles, the list API address, a new editor script).
- **Admin app:** the category, brand and collection tables and their catalog schemas.
- **API (additions only):** `GET /shop/products` accepts `listing` and `listing_slug`. The category, brand and collection responses get `url`. The categories in the product response get `slug` and `is_active`.
- **Stored data:** no table, column, option or migration. A classic menu item that points to a listing gets one new post meta with the type and ID of that listing, so that the link follows a slug change. Existing menu items are not rewritten by the update.
- **Compatibility:** no released address, setting, hook or response field is removed or changed. Two visible changes on existing stores: the product breadcrumb, and new public pages for active categories, brands and collections.
- **Docs:** new `docs/storefront-listing-pages.md`; updates to `docs/seo-and-social-meta.md`, the user guide and the Bruno requests.
