import {
  buildSimpleProductPayload,
  seedVariableProduct,
} from '../helpers/storefront-data';
import { expect, test } from '../helpers/storefront-fixtures';

test.describe('Storefront shop, product detail, and variant selection', () => {
  test('searches and sorts products on Shop, selects a variant on Single Product, and adds to cart', async ({
    page,
    adminApi,
    storefront,
    uniqueId,
  }) => {
    const simpleTitle = `E2E Shop Cheap ${uniqueId}`;
    const variableTitle = `E2E Shop Variable ${uniqueId}`;

    await adminApi.createProduct(buildSimpleProductPayload(simpleTitle, '12.00'));

    const seededVariable = await seedVariableProduct(adminApi, uniqueId, {
      title: variableTitle,
      firstPrice: '30.00',
      secondPrice: '45.00',
    });

    await storefront.gotoShop();

    await page.getByRole('button', { name: 'Open search' }).click();
    const searchInput = page.getByPlaceholder('Search products...');
    await expect(searchInput).toBeVisible();
    await searchInput.fill(uniqueId);
    await searchInput.press('Enter');

    await expect(page.locator('.kecom-product-card-title', { hasText: simpleTitle })).toBeVisible({
      timeout: 15_000,
    });
    await expect(page.locator('.kecom-product-card-title', { hasText: variableTitle })).toBeVisible(
      { timeout: 15_000 },
    );

    const sortSelect = page.getByLabel('Sort by:');
    await sortSelect.selectOption('high_to_low');
    await expect(page).toHaveURL(/sort_by=high_to_low/);
    await expect(page.locator('.kecom-product-card-title').first()).toHaveText(variableTitle);

    await Promise.all([
      page.waitForURL(new RegExp(`/${seededVariable.product.slug}/?`), {
        waitUntil: 'domcontentloaded',
      }),
      page.locator('.kecom-product-card-title', { hasText: variableTitle }).click(),
    ]);
    await storefront.waitForReady();
    await expect(page.getByRole('heading', { name: variableTitle })).toBeVisible();

    const priceLocator = page.locator('.kecom-product-price-current');
    await expect(priceLocator).toContainText('30');

    const secondOptionButton = page.getByRole('button', {
      name: `${seededVariable.attributeName}: ${seededVariable.secondOptionLabel}`,
      exact: true,
    });
    await secondOptionButton.click();
    await expect(secondOptionButton).toHaveAttribute('aria-pressed', 'true');
    await expect(priceLocator).toContainText('45');

    const addResponsePromise = page.waitForResponse(
      (response) =>
        response.url().includes('/cart/items') && response.request().method() === 'POST',
    );
    await page.getByRole('button', { name: 'Add to Cart' }).click();
    const addResponse = await addResponsePromise;
    expect(addResponse.ok()).toBe(true);

    const urls = await storefront.getUrls();
    const viewCartLink = page.getByRole('link', { name: 'View Cart' }).first();
    await expect(viewCartLink).toBeVisible({ timeout: 10_000 });
    await Promise.all([
      page.waitForURL((url) => url.href.startsWith(urls.cart), { waitUntil: 'domcontentloaded' }),
      viewCartLink.click(),
    ]);
    await storefront.waitForReady();

    await expect(page.locator('.kecom-cart-page')).toBeVisible();
    await expect(page.getByText(variableTitle).first()).toBeVisible();
    await expect(page.locator('.kecom-cart-summary-total-value')).toContainText('45');
  });
});
