PHP tests run with `bash kirki-ecommerce-test unit|integration [--filter=Name]`. New PHP code uses the next release version in `@since`; 1.1.0 is already on `origin/main`.

## 1. Framework: a route can decline a request (repository `themeum/framework`)

- [x] 1.1 Check with the user how to handle the uncommitted 3.5.0 work in the framework repository. Do not change, commit or stash it. (Decision of 30 December 2026: the user adds `Route::when()` in the framework project from a prompt and ships it in 3.5.0, together with the nested transactions. Tasks 1.2 to 1.5 are done there, by the user.)
- [x] 1.2 Write failing tests in `tests/Unit/Routing/SiteRouterTest.php`: a false condition leaves `$wp->query_vars` unchanged; the next matching route is then used; a true condition works as a route without a condition; the condition gets the path parameters and the `WP` object; with `ROUTING_REWRITE_RULES`, a false condition gives a 404.
- [x] 1.3 Add `Route::when(callable $condition)` with a getter, and use it in `SiteRouter` (design decision 1).
- [x] 1.4 Document it in `docs/routing-examples.md` and `CHANGELOG.md`.
- [x] 1.5 Stop. The user reviews, merges and tags framework 3.5.0.
- [x] 1.6 In the plugin, raise the `themeum/framework` constraint in `composer.json` to that release and update only this package in `composer.lock`. Check that `vendor/libraries/framework/src/Route.php` has `when()`.
- [x] 1.7 Verify: the framework tests pass; the full plugin unit and integration suites pass with the new framework; `npm run typecheck && npm test` in `resources/app/` passes. (30 December 2026: `DeveloperCatalogSeederTest::test_products_of_every_set_get_brand_collections_and_drafts` and the "never saved" case of `OmiseTest::test_a_new_store_starts_with_the_default_methods` fail locally. They fail in the same way with framework 3.4.1. All other tests pass.)

## 2. Listing service and addresses

- [x] 2.1 Add the `ListingTypes` constants and `ListingService` (design decision 4).
- [x] 2.2 Add `Url::get_listing_url()` and `Url::get_listing_product_url()`.
- [x] 2.3 Register the routes with their condition in `routes/site.php`, after the shop routes (design decisions 2 and 3).
- [x] 2.4 Integration tests: product filter for each type; three category levels; inactive item in the middle; parent loop in the data; product in parent and child; each scenario of "Existing content keeps its address" and "Unknown and inactive items"; `/categories` alone is declined.
- [x] 2.5 Verify: the tests above pass; phpcs passes; `npm run typecheck && npm test` in `resources/app/` passes.

## 3. Listing pages

- [x] 3.1 Add the listing action to the site `SiteController`, with the override names of design decision 7.
- [x] 3.2 Add `listing` and `listing_slug` to a new `ShopProductsRequest` for the API only (so that `?listing=` on the Shop page stays ignored) and to the API action, with status 422 and 404 as in the spec.
- [x] 3.3 Add `site/shop/listing.php` with the header, the child category links and the breadcrumb. Add the optional inputs to `parts/meta.php` and `parts/empty.php`.
- [x] 3.4 Pass the listing to `shop()` in `resources/site/ts/components/shop.ts`, and add the header and child link styles.
- [x] 3.5 Integration tests: header with full and empty fields; escaped HTML; child links; product addresses on the page and in `format=html`; page 2; empty listing; override; the response without `listing` is the same as before. Vitest tests: the list request with and without a listing.
- [x] 3.6 Verify: the tests above and `ShopPerPageApiTest` pass; `npm run typecheck`, `npm run lint` and `npm test` in `resources/site/` pass; `npm run typecheck && npm test` in `resources/app/` passes.

## 4. Contextual product page and breadcrumb

- [x] 4.1 Add the contextual product action with the 301 redirect (design decision 5).
- [x] 4.2 Add `slug` and `is_active` to the categories in `ProductResource`. Move the deepest category lookup to a shared helper, and use it in `ProductJsonLd` and the breadcrumb (design decision 11).
- [x] 4.3 Use the listing or the deepest category in the breadcrumb of `shop/single.php`.
- [x] 4.4 Integration tests: each scenario of `contextual-product-urls`; `Route::is('shop.single')` is true on a contextual address; canonical link, `og:url` and structured data `url` are the permanent address; the structured data `category` is unchanged.
- [x] 4.5 Verify: the tests above, `ProductHeadMetaTest` and `ReviewStorefrontPagesTest` pass; `npm run typecheck && npm test` in `resources/app/` passes.

## 5. Listing SEO

- [x] 5.1 Add `ListingSeo` and use it in `AddWpHeadMeta`, `AddProductRobots` and `ReplaceSiteTitle` (design decision 10).
- [x] 5.2 Integration tests: each scenario of `listing-seo-meta`.
- [x] 5.3 Verify: the tests above and `ProductHeadMetaTest` pass; `npm run typecheck && npm test` in `resources/app/` passes.

## 6. Menus

- [ ] 6.1 The user adds the three link blocks to a Navigation block and to a submenu, on WordPress 6.8 and on the latest version. Do this after task 6.13.
- [x] 6.2 Add the three boxes to **Appearance > Menus**, and the save and setup hooks for menu items (design decision 8).
- [x] 6.3 Integration tests: each scenario of "Classic menu boxes" and "Classic menu links follow the item", with `wp_update_nav_menu_item()` and `wp_get_nav_menu_items()`; also a pasted listing address.
- [x] 6.4 Complete the block: attributes, PHP output, and the editor script with type, search, selection and label. Show a clear message when the search request is refused.
- [x] 6.5 Add the second Vite config for the editor script. Include the file in the build, package and translation scripts.
- [x] 6.6 Integration tests: block output for an active, inactive, deleted and missing item; own label; escaped label.
- [x] 6.7 Verify: the tests above pass; `npm run typecheck`, `npm run lint` and `npm test` in `resources/site/` pass; the package has the editor script; `npm run typecheck && npm test` in `resources/app/` passes.
- [x] 6.8 Add the block category **Kirki eCommerce** and put the Store Link and Mini Cart blocks in it. Verify: an integration test, and the editor code of WordPress 6.8 and 7.2.
- [x] 6.9 Make the Mini Cart block available in the editor of WordPress 6.8 and in header template parts of WordPress 7.2, and inside the Navigation block. Verify: an integration test, and the editor code of both versions.

Tasks 6.4 to 6.8 built one **Store Link** block. Decision of 31 December 2026: three blocks replace it (design decision 9).

- [x] 6.10 Change `StoreLinkBlockTest.php` to `ListingLinkBlocksTest.php` and `store-link.test.ts` to `listing-link.test.ts`, for the three blocks: registration, parents, no `listing` attribute, group, output of each type, slug change, own and escaped label, nothing to show, and the editor texts of each type. `kirki-ecommerce/store-link` is not registered. The tests fail first.
- [x] 6.11 Replace `StoreLinkBlock` with the abstract `ListingLinkBlock` and the classes `ProductCategoryLinkBlock`, `ProductBrandLinkBlock` and `ProductCollectionLinkBlock`. Register them in `BlockRegister`.
- [x] 6.12 Change `store-link.ts` to `listing-link.ts`: one function that makes the `edit` component for a type, no **Type** field, and the type name on the search field. Register the three blocks in `index.ts`, and remove `storeLinkIcon` from `icons.ts`. Keep the Mini Cart icon.
- [x] 6.13 Update `docs/storefront-listing-pages.md` and the user guide. Verify: the tests of 6.10 pass; the PHP unit and integration suites and phpcs pass; the build, `npm run typecheck`, `npm run lint` and `npm test` in `resources/site/` pass; the editor code of WordPress 6.8 and 7.2 accepts the three blocks in a header menu and in a submenu; no "Store Link" text is left outside this change; `npm run typecheck && npm test` in `resources/app/` passes; `openspec validate add-storefront-listing-pages --strict` passes.

## 7. Admin lists

- [x] 7.1 Add `url` (null when not active) to `CategoryResource`, `BrandResource`, `CollectionListResource` and `CollectionResource`, and to the three catalog schemas in `resources/app/`.
- [x] 7.2 Add **View page** and **Copy link** to the row actions of the three tables, only when `url` is set.
- [x] 7.3 Tests: `url` for an active and an inactive item in the three API tests; the catalog schemas with and without `url`.
- [x] 7.4 Verify: the tests above pass; `npm run lint` and `npm run typecheck && npm test` in `resources/app/` pass.

## 8. Documentation and final checks

- [x] 8.1 Write `docs/storefront-listing-pages.md` with the structure that the project rules ask for: addresses, page content, conflicts, menus for classic and block themes, override names, API parameters, limits, and "Where this differs from WooCommerce and Shopify".
- [x] 8.2 Update `docs/seo-and-social-meta.md` (contextual addresses and listing pages), the user guide, and `docs/ecommerce/Site/shop-products.yml`.
- [x] 8.3 Run the full PHP unit and integration suites, phpcs on the changed files, and all checks of `resources/site/`.
- [x] 8.4 Give the user a list for the visual check: the three listing pages on mobile and desktop, a classic theme menu, a block theme navigation, the breadcrumb, and the admin row actions. Write the backward compatibility note.
- [x] 8.5 Verify: `npm run typecheck && npm test` in `resources/app/` passes; `openspec validate add-storefront-listing-pages --strict` passes.
