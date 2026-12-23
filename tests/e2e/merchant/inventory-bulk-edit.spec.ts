import { startPageCoverage, stopAndCollectPageCoverage } from '../helpers/coverage';
import { e2eEnv } from '../helpers/env';
import { expect, test } from '../helpers/fixtures';
import { StorefrontHelper } from '../helpers/storefront';
import { buildSimpleProductPayload } from '../helpers/storefront-data';

type ProductDetail = {
  id: number;
  slug: string;
  variants: Array<{
    id: number;
    base_price: string | number;
    sku?: string | null;
    track_inventory?: boolean;
    available_quantity?: number;
    allow_back_order?: boolean;
  }>;
};

test.describe('Merchant inventory and bulk edit', () => {
  test('adjusts inventory stock to zero, blocks storefront Add to Cart, and updates variant fields via Bulk Edit', async ({
    browser,
    page,
    dashboard,
    wpApi,
    uniqueId,
  }) => {
    test.setTimeout(120_000);

    const productTitle = `E2E Inventory Product ${uniqueId}`;
    const product = await wpApi.createProduct({
      ...buildSimpleProductPayload(productTitle, '32.00'),
      variants: [
        {
          name: '',
          base_price: '32.00',
          in_stock: true,
          is_visible: true,
          is_physical_product: true,
          is_default: true,
          charge_taxes: false,
          allow_back_order: false,
          track_inventory: true,
          available_quantity: 12,
          committed_quantity: 0,
          attribute_values: [],
        },
      ],
    });

    const detail = await wpApi.get<ProductDetail>(`/products/${product.id}`);
    const variantId = detail.variants[0]?.id;
    expect(variantId).toBeGreaterThan(0);

    // 1. Open /inventory, locate seeded product, navigate to /inventory/:variantId, set Available to 0
    await dashboard.goto('/inventory');
    const searchInput = page.getByPlaceholder('Search');
    if (await searchInput.isVisible({ timeout: 2_000 }).catch(() => false)) {
      await searchInput.fill(productTitle);
    }

    const row = page.locator('tbody tr', { hasText: productTitle }).first();
    await expect(row).toBeVisible({ timeout: 15_000 });
    await expect(row.getByText('12', { exact: true })).toBeVisible();

    await dashboard.goto(`/inventory/${variantId}`);
    await expect(page.getByText(productTitle).first()).toBeVisible();

    const availableInput = page.getByLabel('Available', { exact: true });
    await expect(availableInput).toHaveValue('12');
    await availableInput.fill('0');

    const saveInventoryRes = page.waitForResponse(
      (response) =>
        response.url().includes(`/variants/${variantId}`) &&
        response.request().method() === 'PUT' &&
        response.ok(),
    );
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await saveInventoryRes;

    await dashboard.reload();
    await expect(page.getByLabel('Available', { exact: true })).toHaveValue('0');

    const afterZeroDetail = await wpApi.get<ProductDetail>(`/products/${product.id}`);
    expect(Number(afterZeroDetail.variants[0].available_quantity)).toBe(0);
    expect(Boolean(afterZeroDetail.variants[0].allow_back_order)).toBe(false);

    // 2. Verify live Storefront Single Product page reflects Out of Stock & blocks Add to Cart
    const guestContext = await browser.newContext({
      baseURL: e2eEnv.wpUrl,
      viewport: { width: 1440, height: 900 },
      storageState: { cookies: [], origins: [] },
    });
    const guestPage = await guestContext.newPage();
    const guestCoverage = await startPageCoverage(guestPage);
    const storefront = new StorefrontHelper(guestPage, wpApi);

    try {
      await storefront.gotoProduct(product.slug);
      await expect(guestPage.getByRole('heading', { name: productTitle })).toBeVisible();
      await expect(guestPage.getByText(/Out of Stock/i).first()).toBeVisible();

      const addToCartBtn = guestPage.getByRole('button', { name: /Add to Cart/i });
      if ((await addToCartBtn.count()) > 0) {
        await expect(addToCartBtn.first()).toBeDisabled();
      }
      storefront.assertNoRuntimeErrors();
    } finally {
      await stopAndCollectPageCoverage(guestPage, guestCoverage);
      storefront.dispose();
      await guestContext.close();
    }

    // 3. Edit variant price and SKU in Bulk Edit (/variants/bulk?ids=:variantId) and verify reload & REST
    const newSku = `E2E-BLK-${uniqueId.slice(-5).toUpperCase()}`;

    await dashboard.goto(`/variants/bulk?ids=${variantId}`);
    const bulkRow = page.locator('tbody tr').first();
    await expect(bulkRow).toBeVisible({ timeout: 15_000 });
    await expect(bulkRow).toContainText(productTitle);

    const priceCell = bulkRow.getByRole('cell').nth(1);
    await priceCell.click();
    await priceCell.click();
    const priceInput = priceCell.getByRole('spinbutton');
    await priceInput.fill('64.50');

    const skuCell = bulkRow.getByRole('cell').nth(7);
    await skuCell.click();
    await skuCell.click();
    const skuInput = skuCell.getByRole('textbox');
    await skuInput.fill(newSku);
    await skuInput.press('Tab');

    const bulkSaveRes = page.waitForResponse(
      (response) =>
        response.url().includes('/variants/bulk') &&
        response.request().method() === 'PUT' &&
        response.ok(),
    );
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await bulkSaveRes;

    await dashboard.reload();
    const reloadedRow = page.locator('tbody tr').first();
    await expect(reloadedRow).toContainText(productTitle);
    await expect(reloadedRow.getByRole('cell').nth(1).getByRole('spinbutton')).toHaveValue(/64\.5/);
    await expect(reloadedRow.getByRole('cell').nth(7).getByRole('textbox')).toHaveValue(newSku);

    const afterBulkDetail = await wpApi.get<ProductDetail>(`/products/${product.id}`);
    expect(Number(afterBulkDetail.variants[0].base_price)).toBe(64.5);
    expect(afterBulkDetail.variants[0].sku).toBe(newSku);
  });
});
