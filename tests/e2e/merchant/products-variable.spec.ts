import { expect, test } from '../helpers/fixtures';

type AttributeListItem = {
  id: number;
  name: string;
};

type AttributeListResponse = AttributeListItem[] | { results?: AttributeListItem[] };

type ProductDetailResponse = {
  id: number;
  title: string;
  has_variants: boolean;
  variants: Array<{
    id: number;
    name: string;
    base_price: string | number;
    sku?: string | null;
  }>;
};

test.describe('Merchant variable product authoring', () => {
  test('creates a variable product with options and variants, edits variant price, and persists across reload', async ({
    page,
    dashboard,
    wpApi,
    uniqueId,
  }) => {
    const productTitle = `E2E Variable ${uniqueId}`;
    const attrName = `Edition ${uniqueId.slice(-5)}`;
    const firstOption = `Standard ${uniqueId.slice(-4)}`;
    const secondOption = `Deluxe ${uniqueId.slice(-4)}`;

    await dashboard.goto('/products/create');
    await expect(page.getByText('New Product')).toBeVisible();

    await page.getByPlaceholder('e.g. Yellow T-Shirt').fill(productTitle);
    await page.getByLabel('Price').fill('50.00');

    const variationsCard = page.locator('div', { hasText: /^Variations$/ }).locator('..');
    const addButton = page.getByRole('button', { name: 'Add', exact: true }).last();
    await addButton.scrollIntoViewIfNeeded();
    await addButton.click();

    const addNewInPopover = page.getByRole('button', { name: 'Add new', exact: true });
    if (await addNewInPopover.isVisible({ timeout: 1_500 }).catch(() => false)) {
      await addNewInPopover.click();
    }

    const attrNameInput = page.getByLabel('Variation name');
    await expect(attrNameInput).toBeVisible();
    await attrNameInput.fill(attrName);

    const valueInput = page.getByPlaceholder('Add item');
    await valueInput.click();
    await valueInput.fill(firstOption);
    await page.getByRole('button', { name: `Add "${firstOption}"` }).click();

    await valueInput.fill(secondOption);
    await page.getByRole('button', { name: `Add "${secondOption}"` }).click();

    const createAttrPromise = page.waitForResponse(
      (response) =>
        response.url().includes('/attributes') &&
        response.request().method() === 'POST' &&
        response.ok(),
    );
    await page.getByRole('button', { name: 'Apply', exact: true }).click();
    await createAttrPromise;

    const attributesRes = await wpApi.get<AttributeListResponse>('/attributes', { limit: -1 });
    const attributes = Array.isArray(attributesRes) ? attributesRes : (attributesRes.results ?? []);
    const createdAttr = attributes.find((entry) => entry.name === attrName);
    if (createdAttr) {
      wpApi.registerCleanup(`delete attribute ${createdAttr.id}`, async () => {
        await wpApi.delete(`/attributes/${createdAttr.id}`);
      });
    }

    await expect(page.getByText(firstOption).first()).toBeVisible();
    await expect(page.getByText(secondOption).first()).toBeVisible();
    expect(variationsCard).toBeDefined();

    await page.getByRole('button', { name: 'Create', exact: true }).click();
    await expect.poll(() => dashboard.getHashPath()).toMatch(/^\/products\/\d+$/);

    const productId = Number((await dashboard.getHashPath()).split('/').pop());
    expect(productId).toBeGreaterThan(0);

    wpApi.registerCleanup(`delete variable product ${productId}`, async () => {
      await wpApi.deleteProduct(productId);
    });

    await expect(page.getByText('Edit Product')).toBeVisible();
    await expect(page.getByText(attrName).first()).toBeVisible();
    await expect(page.getByText(firstOption).first()).toBeVisible();
    await expect(page.getByText(secondOption).first()).toBeVisible();

    const variantRows = page.locator('tbody tr');
    await expect(variantRows).toHaveCount(2, { timeout: 10_000 });

    const secondVariantRow = page.locator('tbody tr', { hasText: secondOption }).first();
    await secondVariantRow.getByRole('button', { name: 'Edit price' }).click();
    const secondPriceInput = secondVariantRow.locator('input[type="number"], input[type="text"]').first();
    await expect(secondPriceInput).toBeVisible();
    await secondPriceInput.fill('75.00');
    await secondPriceInput.press('Enter');

    const updateProductPromise = page.waitForResponse(
      (response) =>
        response.url().includes(`/products/${productId}`) &&
        response.request().method() === 'PUT' &&
        response.ok(),
    );
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await updateProductPromise;

    await dashboard.reload();
    await expect(page.getByText('Edit Product')).toBeVisible();
    await expect(page.getByText(attrName).first()).toBeVisible();
    await expect(page.getByText(firstOption).first()).toBeVisible();
    await expect(page.getByText(secondOption).first()).toBeVisible();

    const persisted = await wpApi.get<ProductDetailResponse>(`/products/${productId}`);
    expect(persisted.has_variants).toBe(true);
    expect(persisted.variants).toHaveLength(2);
    const prices = persisted.variants.map((v) => Number(v.base_price)).sort((a, b) => a - b);
    expect(prices).toEqual([50, 75]);
  });
});
