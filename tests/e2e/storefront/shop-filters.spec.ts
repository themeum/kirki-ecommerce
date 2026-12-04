import { buildSimpleProductPayload } from '../helpers/storefront-data';
import { expect, test } from '../helpers/storefront-fixtures';

test.describe('Storefront shop filters, sorting, and pagination', () => {
  test('sorts by price and navigates 12-per-page Shop pagination across seeded products', async ({
    page,
    adminApi,
    storefront,
    uniqueId,
  }) => {
    test.setTimeout(120_000);

    const cheapestTitle = `E2E Sort Cheapest ${uniqueId}`;
    const priciestTitle = `E2E Sort Priciest ${uniqueId}`;

    await adminApi.createProduct(buildSimpleProductPayload(cheapestTitle, '15.00'));
    await adminApi.createProduct(buildSimpleProductPayload(priciestTitle, '95.00'));

    // Seed 11 additional products (13 total matching uniqueId) to trigger 12-per-page pagination
    for (let i = 1; i <= 11; i += 1) {
      await adminApi.createProduct(
        buildSimpleProductPayload(
          `E2E Paged Item ${String(i).padStart(2, '0')} ${uniqueId}`,
          `${20 + i}.00`,
        ),
      );
    }

    await storefront.gotoShop({ search: uniqueId });

    const sortSelect = page.getByLabel('Sort by:');
    await sortSelect.selectOption('low_to_high');
    await expect(page).toHaveURL(/sort_by=low_to_high/);
    await expect(page.locator('.kecom-product-card-title').first()).toHaveText(cheapestTitle);

    await page.getByLabel('Sort by:').selectOption('high_to_low');
    await expect(page).toHaveURL(/sort_by=high_to_low/);
    await expect(page.locator('.kecom-product-card-title').first()).toHaveText(priciestTitle);

    // Page 1 shows 12 items; clicking page 2 shows the 13th item (cheapest under high_to_low)
    await expect(page.locator('.kecom-product-card-title')).toHaveCount(12);
    const paginationContainer = page.locator('.kecom-pagination-container');
    await expect(paginationContainer).toBeVisible();

    const page2Trigger = paginationContainer.getByRole('link', { name: '2', exact: true });
    await expect(page2Trigger).toBeVisible();
    await page2Trigger.click();

    await expect(page.locator('.kecom-product-card-title')).toHaveCount(1, { timeout: 15_000 });
    await expect(page.locator('.kecom-product-card-title').first()).toHaveText(cheapestTitle);
  });

  test('filters Shop results by category_ids[] and brand_ids[] query parameters', async ({
    page,
    adminApi,
    storefront,
    uniqueId,
  }) => {
    test.fail(
      true,
      'Bug in app/Http/Requests/Site/ShopPageFilterRequest.php: filters() comments out category_ids, brand_ids, attribute_value_ids, min_price, and max_price, so $request->sanitized() strips all category/brand/price filters on Shop.',
    );

    const category = await adminApi.createCategory({
      name: `E2E Filter Cat ${uniqueId.slice(-5)}`,
    });
    const brand = await adminApi.createBrand({
      name: `E2E Filter Brand ${uniqueId.slice(-5)}`,
    });

    const catProductTitle = `E2E Cat Match ${uniqueId}`;
    const brandProductTitle = `E2E Brand Match ${uniqueId}`;

    await adminApi.createProduct({
      ...buildSimpleProductPayload(catProductTitle, '15.00'),
      categories: [category.id],
    });

    await adminApi.createProduct({
      ...buildSimpleProductPayload(brandProductTitle, '95.00'),
      brand_id: brand.id,
    });

    const urls = await storefront.getUrls();

    await storefront.gotoUrl(`${urls.shop}/?search=${uniqueId}&category_ids[]=${category.id}`);
    await expect(page.locator('.kecom-product-card-title', { hasText: catProductTitle })).toBeVisible();
    await expect(
      page.locator('.kecom-product-card-title', { hasText: brandProductTitle }),
      'Filtering Shop by category_ids[] must exclude products outside that category.',
    ).toHaveCount(0, { timeout: 3_000 });

    await storefront.gotoUrl(`${urls.shop}/?search=${uniqueId}&brand_ids[]=${brand.id}`);
    await expect(
      page.locator('.kecom-product-card-title', { hasText: brandProductTitle }),
    ).toBeVisible();
    await expect(
      page.locator('.kecom-product-card-title', { hasText: catProductTitle }),
      'Filtering Shop by brand_ids[] must exclude products from other brands.',
    ).toHaveCount(0, { timeout: 3_000 });
  });
});
