## 1. Attributes and products from the presets

- [x] 1.1 Make `SampleDataImporter::merge_attributes()` public. No change in behaviour.
- [x] 1.2 Rewrite `AttributeSeeder`: merge the common and all industry attributes, remove repeated values, create each attribute with its values. Throw when the presets are empty. Delete `SeedCatalog::get_attributes()`.
- [x] 1.3 Change `SeedCatalog::get_brands()` to 16 invented brands with a `set` key, and `CollectionSeeder` to New Arrivals, Best Sellers and Sale. Update `BrandSeeder`.
- [x] 1.4 Rewrite `ProductSeeder`: read all sets first, throw on a missing file or on the `other` fallback, import each set, then assign the brand, the collections and the two drafts.
- [x] 1.5 Delete `CategorySeeder`, `TagSeeder`, and `SeedCatalog::get_products()`, `get_categories()`, `get_tags()`, `get_brand_name()` and `get_category_label()`. Remove them from `DatabaseSeeder`. Confirm with `git grep` that nothing uses them.
- [x] 1.6 Add an integration test with the `ServesPresetData` trait and two small sets: one merged attribute with no repeated value, products with brand and collections, and an exception that names the set when its file is missing.
- [x] 1.7 Verify: the new test, the sample data and preset tests, phpcs on the changed files, and `npm run typecheck && npm test` in `resources/app/`.

## 2. Coupons, carts and orders

- [x] 2.1 Change the coupon data to the codes, titles, product slugs and category slugs of design decision 4. `CouponSeeder` finds the products by slug and throws when one is missing.
- [x] 2.2 `CartSeeder`: use the first two variants of `linen-shirt`.
- [x] 2.3 `OrderSeeder`: find the two sample order variants by SKU, take the titles in the note from them, and update the coupon weights. Update the customer notes that name denim, sneakers or dresses.
- [x] 2.4 Verify: `git grep` finds no `DENIM15`, `KICKS50` or fixed product ID in `database/seeders/`; phpcs on the changed files; and `npm run typecheck && npm test` in `resources/app/`.

## 3. Reviews

- [x] 3.1 Add `SeedCatalog::get_review_texts()` and `get_review_replies()`: about 60 texts by rating, plus spam and hidden, with the edge cases of the spec.
- [x] 3.2 Add `ReviewSeeder` as in design decision 5, and add it last in `DatabaseSeeder`.
- [x] 3.3 Add an integration test with a few products and delivered orders. It checks: each status and rating is present, a verified review points to a delivered item of its product with the same email, spam has no order, no author repeats on a product, and no date is in the future.
- [x] 3.4 Verify: the new test, `--filter=Review`, phpcs on the changed files, and `npm run typecheck && npm test` in `resources/app/`.

## 4. Full run and docs

- [x] 4.1 Ask the user before this step, because it drops all plugin tables of the local Docker store: run `wpcli kirki migrate:fresh --seed`. Check the counts in the database: 80 products (2 drafts), 38 attributes, 299 values, 115 categories, 16 brands, 3 collections, about 400 reviews with the planned mix, and no error in the plugin log.
- [x] 4.2 Run the seeding again and check that the number of attachments does not change.
- [x] 4.3 Update the Database section of `README.md`: the seeder reads the preset bucket, how to seed offline with `presets:cache`, and that a failure is only in the log until the framework fix. Correct the `--class` example. Add one line to `docs/preset-data.md` that `db:seed` uses this data.
- [x] 4.4 Verify: `openspec validate seed-store-from-presets --strict`, the full PHP integration suite, and `npm run typecheck && npm test` in `resources/app/`.
