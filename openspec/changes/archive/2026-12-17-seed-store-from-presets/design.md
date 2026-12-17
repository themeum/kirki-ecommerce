## Context

See proposal.md for the motivation.

- `App\Setup\ProductSeeder::run($catalog, $definitions)` already creates the categories, tags, products and images of one industry for **Load sample data**. It finds everything by slug or SKU, so it can run once per industry in the same store.
- `PresetRepository` reads `presets.json` and `<industry>/products.json`, and uses local files when `wp kirki presets:cache` kept them.
- The preset data now has 16 sets, 80 products, 226 variants, 352 images, 115 distinct categories, and 38 distinct attributes with 299 distinct values. 41 values are repeated: `color`, `size`, `material`, `finish`, `scent` and `pack-size` are defined in more than one industry.
- `kirki_ecommerce_attribute_values` has a unique key on `(attribute_id, value)`. `kirki_ecommerce_reviews` has unique keys on `(product_id, user_id)` and `(product_id, author_email)`.
- `SeedCommand` starts one database transaction around all seeders (see the correction in decision 6).
- `database/seeders/` is development-only (`plugin-packaging` spec).

## Goals / Non-Goals

**Goals:**

- Use the import code that merchants use, so the seeder also tests it.
- Less seeder code. Most of `ProductSeeder` and about two thirds of `SeedCatalog` are deleted.

**Non-Goals:**

- No change to the behaviour of **Load sample data** or of store setup.
- No change to the preset data in the bucket. The product titles keep their ` · With variants` endings.
- No fix inside `vendor/libraries/framework/src/`.
- No WordPress users for the review authors. The seeded customers have none, so `user_id` is `NULL`.

## Decisions

### 1. The developer ProductSeeder calls the sample data ProductSeeder

`Database\Seeders\ProductSeeder::run()`:

1. Gets the set names from `array_keys(PresetRepository::get_industries())`.
2. Reads every set with `get_products($set)` before it creates anything.
3. Throws when a file is `null`, or when the returned `set` is not the requested one. `get_products()` falls back to `other` for a missing industry file. That is correct for a merchant, but here it would hide a broken bucket.
4. Runs `App\Setup\ProductSeeder` once per set, with `[]` as the attribute definitions, because AttributeSeeder has already created every value.
5. Sets the brand, the collections and the two drafts (decision 3).

`CategorySeeder` and `TagSeeder` are deleted, because the import creates both.

**Correction during implementation:** a test that creates products must delete them itself, because the product action commits the transaction of the test. `DeveloperCatalogSeederTest` does this in `setUp()` and `tearDown()`.

*Alternative:* call `SampleDataImporter::import()` in a loop. It reads the industry from the store settings and adds the starter coupon, so it does not fit.

### 2. AttributeSeeder merges all definitions

`SampleDataImporter::merge_attributes()` already merges definitions by slug. It becomes `public`, and AttributeSeeder calls it with the common list and all industry lists. It keeps repeated values, so AttributeSeeder removes them with `array_column($values, null, 'value')` before `create_many()`. Without this, the unique key stops the seeding.

`AttributePresets::apply()` cannot do this job. It skips an attribute whose slug exists, so only the first industry's values would be created.

### 3. Brands and collections come from the product data

- **Brands:** `SeedCatalog::get_brands()` becomes 16 invented brands, each with the `set` it belongs to. After a set is imported, its products (found by slug, which is unique across all sets) get the brand.
- **Collections:** New Arrivals = ribbon text `New Arrival`. Best Sellers = ribbon text `Hot`. Sale = a variant with a `sale_price`. This needs no hand-made product list.
- **Drafts:** `bath-salts` and `playing-cards`. No coupon, cart or sample order uses them.

### 4. Coupons, carts and the sample order use slugs and SKUs

| Data | Now | New |
|---|---|---|
| `WINTER20`, `WELCOME10`, `VIP25` | All products | No change, but the `WINTER20` title no longer names outerwear. |
| `WARMSHIP`, `KIDS10`, `AUTOB2G1` | Category slugs of the old tree | Same codes. `WARMSHIP`: `shirts`, `knitwear`. `KIDS10`: `baby-clothing`, `bibs`, `soft-toys`. `AUTOB2G1`: `bags`, `belts`, `necklaces`, `bracelets`. The `WARMSHIP` title no longer names outerwear. |
| `DENIM15` | Products 3, 16 | `AUDIO15`: `wireless-headphones`, `bluetooth-speaker` |
| `KICKS50` | Products 9–11, 20–22 | `HOME50`: `oak-side-table`, `dining-chair` |
| Carts | Variants 1 and 2 of product 1 | The first two variants of `linen-shirt` |
| Sample order | Variants 1 and 7 | `SMP-FSH-CTB` and `SMP-FSH-WS` (simple products, stock 30) |

The category slugs are the leaf categories that the products name. The bucket files do not put a product in its parent category. `WINTER20` keeps its code because the Bruno requests use it. The weights in `OrderSeeder::get_coupons()` change with the codes.

### 5. ReviewSeeder writes rows directly

It runs last, after OrderSeeder and RefundSeeder. Like the order history, it builds rows and inserts them in chunks with explicit IDs and its own fixed `mt_srand()` seed. `ReviewService::create()` is not used: it takes the status from the settings and the date from the clock, and it fires the review hooks.

- **Plan:** every eighth published product gets no review until ten products (the two drafts included) have none. `wireless-headphones` gets 60. Each other product gets 2 to 8.
- **Buyers:** for each product, read its order items whose order has `fulfillment_status = delivered` and a delivery in the last 12 months. Shuffle them, keep one item for each email, and take the number needed. The review date is 1 to 21 days after the delivery, and never after now. Items from all five years would make most reviews old, and the newest items only would put all reviews in one week.
- **Invented authors:** all spam, and enough published reviews to make 15% in total. They use numbered `example.com` addresses, so the unique key on the email holds.
- **Status:** spam and hidden are chosen first, because they need their own text. Pending is then chosen at random from the newest 20% of the rest.
- **Text:** `SeedCatalog::get_review_texts()` holds about 60 texts, grouped as `5`, `4`, `3`, `2`, `1`, `spam` and `hidden`. `{product}` is replaced by the title without the part after ` · `. Each text is used once per product, except on the product with 60 reviews.
- **Replies:** 35% of the published reviews, one each, 1 to 3 days after the review and never after now. The author is the first administrator. The text comes from a small list for high and low ratings.

Titles and texts are plain strings in the data file, in the way of the other `SeedCatalog` lists.

### 6. A failure throws, and the framework must show it

The seeders throw an exception that names the set or the product. They do not call `WP_CLI::error()`.

**Framework problem (found during planning, to be fixed in `themeum/framework`):** `SeedCommand::seed()` handles a failure in the wrong way.

1. An inner `catch (Exception)` is there for an app that has no `DatabaseSeederContract`. It also catches every seeder exception, and then runs the seeders of the folder again, one by one.
2. The outer `catch` rolls back and writes to the log only. The method then continues to `DB::commit()` and prints "Seeder run successfully".
3. `--class` is read only in that inner `catch`, so it has no effect when a `DatabaseSeeder` is registered.

The fix for the framework: run only the named classes when `--class` is given, or else the registered `DatabaseSeeder`, or else the discovered seeders. On a `Throwable`, roll back, log, and call `$this->cli_error($exception->getMessage())`. Print the success line only after a commit.

Until that fix, a products or presets file that cannot be read still leaves no rows, because of the rollback. But the terminal shows a success line, and the real message is in the plugin log.

**Correction during implementation:** the plan said that `SeedCommand` runs all seeders in one database transaction, so every failure is rolled back. That is wrong. The framework has no nested transactions, and `CreateProductAction` starts its own one, which commits everything before it. A failure before the first product (a file that cannot be read) leaves no rows; this was checked with the real command code in the test database. A failure after that, such as a coupon product that is gone, leaves the rows that were already made. Run `migrate:fresh --seed` again after the fix. The spec requires the clean result only for files that cannot be read, so it does not change.

## Risks / Trade-offs

- [The terminal shows success after a failed seeding] → Decision 6. The README tells developers to check the log until the framework is fixed.
- [The first seeding downloads 352 images and makes their thumbnails, so it is slow] → `MediaImporter` finds them by source URL on the next run. `migrate:fresh` drops only plugin tables, so the media library stays.
- [A rollback removes the attachment rows but not the image files in the uploads folder] → Development sites only. The next run downloads the images again.
- [The bucket changes and a coupon product is gone] → The seeder stops and names the product. It does not make a coupon with no products.
- [The sample data seeder logs a failed product and continues] → The coupon, cart and order lookups stop the run when a product that they need is missing. Any other failed product is only in the log.

## Migration Plan

Nothing to deploy. Developers run `composer dump-autoload` after they pull the change, because classes are removed and added, and then `wp kirki migrate:fresh --seed`.
