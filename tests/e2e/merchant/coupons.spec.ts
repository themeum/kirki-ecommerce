import { expect, test } from '../helpers/fixtures';

test.describe('Merchant coupons lifecycle', () => {
  test('creates, edits, persists across reload, and deletes a coupon', async ({
    page,
    dashboard,
    wpApi,
    uniqueId,
  }) => {
    const initialTitle = `E2E Coupon ${uniqueId}`;
    const updatedTitle = `E2E Coupon Updated ${uniqueId}`;
    const couponCode = `E2E${uniqueId.replace(/[^a-zA-Z0-9]/g, '').slice(-8).toUpperCase()}`;

    await dashboard.goto('/coupons/create');

    await expect(page.getByText('New Coupon')).toBeVisible();
    await page.getByLabel('Title').fill(initialTitle);
    await page.getByPlaceholder('e.g. ABC123').fill(couponCode);

    await page.getByRole('combobox', { name: 'Discount', exact: true }).click();
    await page.getByRole('option', { name: 'Percentage' }).click();
    await page.getByLabel('Value', { exact: true }).fill('15');

    const startDateTrigger = page.getByRole('combobox', { name: 'Start date' });
    await startDateTrigger.click();
    await page.locator('[role="gridcell"] button:not([disabled])').first().click();

    await page.getByRole('button', { name: 'Create' }).click();

    await expect.poll(() => dashboard.getHashPath()).toMatch(/^\/coupons\/\d+$/);
    const createdPath = await dashboard.getHashPath();
    const couponId = Number(createdPath.split('/').pop());
    expect(couponId).toBeGreaterThan(0);

    wpApi.registerCleanup(`delete coupon ${couponId}`, async () => {
      await wpApi.deleteCoupon(couponId);
    });

    await expect(page.getByText('Edit Coupon')).toBeVisible();
    await expect(page.getByLabel('Title')).toHaveValue(initialTitle);

    await page.getByLabel('Title').fill(updatedTitle);
    const updateResponsePromise = page.waitForResponse(
      (response) =>
        response.url().includes(`/coupons/${couponId}`) &&
        response.request().method() === 'PUT' &&
        response.ok(),
    );
    await page.getByRole('button', { name: 'Save' }).click();
    await updateResponsePromise;

    await dashboard.reload();
    await expect(page.getByText('Edit Coupon')).toBeVisible();
    await expect(page.getByLabel('Title')).toHaveValue(updatedTitle);

    await dashboard.goto('/coupons');
    await expect(page.getByText(couponCode)).toBeVisible();

    await wpApi.deleteCoupon(couponId);
    await dashboard.reload();
    await expect(page.getByText(couponCode)).toHaveCount(0);
  });
});
