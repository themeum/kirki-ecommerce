import { expect, test } from '../helpers/fixtures';

test.describe('Merchant products lifecycle', () => {
  test('creates, edits, persists across reload, and deletes a product', async ({
    page,
    dashboard,
    wpApi,
    uniqueId,
  }) => {
    const initialTitle = `E2E Product ${uniqueId}`;
    const updatedTitle = `E2E Product Updated ${uniqueId}`;

    await dashboard.goto('/products/create');

    const titleInput = page.getByPlaceholder('e.g. Yellow T-Shirt');
    await expect(page.getByText('New Product')).toBeVisible();
    await titleInput.fill(initialTitle);
    await page.getByLabel('Price').fill('49.99');

    await page.getByRole('button', { name: 'Create' }).click();

    await expect.poll(() => dashboard.getHashPath()).toMatch(/^\/products\/\d+$/);
    const createdPath = await dashboard.getHashPath();
    const productId = Number(createdPath.split('/').pop());
    expect(productId).toBeGreaterThan(0);

    wpApi.registerCleanup(`delete product ${productId}`, async () => {
      await wpApi.deleteProduct(productId);
    });

    await expect(page.getByText('Edit Product')).toBeVisible();
    await expect(titleInput).toHaveValue(initialTitle);

    await titleInput.fill(updatedTitle);
    const updateResponsePromise = page.waitForResponse(
      (response) =>
        response.url().includes(`/products/${productId}`) &&
        response.request().method() === 'PUT' &&
        response.ok(),
    );
    await page.getByRole('button', { name: 'Save' }).click();
    await updateResponsePromise;

    await dashboard.reload();
    await expect(page.getByText('Edit Product')).toBeVisible();
    await expect(titleInput).toHaveValue(updatedTitle);

    await dashboard.goto('/products');
    await expect(page.getByText(updatedTitle)).toBeVisible();

    await wpApi.deleteProduct(productId);
    await dashboard.reload();
    await expect(page.getByText(updatedTitle)).toHaveCount(0);
  });
});
