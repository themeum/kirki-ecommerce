## Why

The developer seeder makes 32 fashion products with real brand names and drawn placeholder images, and no product reviews. The preset bucket on S3 already holds 80 products with real photos for every industry, and the new Reviews page and storefront review API have no data to show.

## What Changes

- `db:seed` creates its attributes, categories, tags and products from the preset bucket, for all 15 industries and the `other` set, with the product images. It replaces the hard-coded products, attributes, categories and tags.
- Every preset attribute is created with all its values. An attribute that several industries define is created once, with the values of all of them.
- The 18 real brands become 16 invented brands, one for each industry set. The 7 fashion collections become New Arrivals, Best Sellers and Sale, filled from the product data. Two products are drafts.
- A new review seeder creates about 400 reviews in every status, with varied ratings and text, and store replies. Most come from buyers in the seeded delivered orders.
- Coupons, carts and the sample order find their products by SKU or slug. They no longer use fixed IDs. The fashion coupons `DENIM15` and `KICKS50` become `AUDIO15` and `HOME50`.
- When the bucket cannot be read, the seeder stops and no seed data stays in the database.

No change to the admin app, the storefront, the REST API or the database schema.

## Capabilities

### New Capabilities

- `developer-seed-data`: what the developer seeding command puts in a development store: the catalog from the preset bucket, the data that depends on it, and the product reviews.

### Modified Capabilities

None. `onboarding-seed-data` covers store setup and the merchant's **Load sample data** action, and both stay the same. `plugin-packaging` already keeps the developer seeders out of the release.

## Impact

- **Code:** `database/seeders/` (`AttributeSeeder`, `ProductSeeder`, `BrandSeeder`, `CollectionSeeder`, `CouponSeeder`, `CartSeeder`, `OrderSeeder`, `DatabaseSeeder`, `SeedCatalog`; new `ReviewSeeder`; `CategorySeeder` and `TagSeeder` are removed). `app/Services/SampleDataImporter.php`: one method becomes public.
- **Network:** the developer seeder needs the preset URL. The first run downloads 352 images. Later runs on the same site use the images again.
- **Released stores:** none. The release zip does not contain `database/seeders/`.
- **Framework:** `SeedCommand` hides a failed seeder. The fix belongs to `themeum/framework`. See design.md, decision 6.
