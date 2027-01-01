import {
  buildOrderCouponPayload,
  buildSimpleProductPayload,
  ensureGuestCheckoutEnabled,
} from '../helpers/storefront-data';
import { expect, test } from '../helpers/storefront-fixtures';

test.describe('Storefront cart mutations and coupon application', () => {
  test('updates cart quantity across reload, applies and removes a coupon, and empties cart', async ({
    page,
    adminApi,
    storefront,
    uniqueId,
  }) => {
    await ensureGuestCheckoutEnabled(adminApi);

    const productTitle = `E2E Cart Item ${uniqueId}`;
    const couponCode = `SAVE${uniqueId.replace(/[^a-z0-9]/gi, '').slice(-6).toUpperCase()}`;

    const product = await adminApi.createProduct(buildSimpleProductPayload(productTitle, '20.00'));
    await adminApi.createCoupon(buildOrderCouponPayload(`E2E Coupon ${uniqueId}`, couponCode, 5));

    await storefront.gotoProduct(product.slug);
    await expect(page.getByRole('heading', { name: productTitle })).toBeVisible();

    const addResponsePromise = page.waitForResponse(
      (response) =>
        response.url().includes('/cart/items') && response.request().method() === 'POST',
    );
    await page.getByRole('button', { name: 'Add to Cart' }).click();
    expect((await addResponsePromise).ok()).toBe(true);

    await storefront.gotoCart();
    await expect(page.getByText(productTitle).first()).toBeVisible();

    const qtyInput = page.getByRole('spinbutton', { name: 'Quantity' });
    await expect(qtyInput).toHaveValue('1');

    const incResponsePromise = page.waitForResponse(
      (response) =>
        response.url().includes('/cart/items/') && response.request().method() === 'PUT',
    );
    await page.getByRole('button', { name: 'Increase' }).click();
    expect((await incResponsePromise).ok()).toBe(true);
    await expect(qtyInput).toHaveValue('2');
    await expect(page.locator('.kecom-cart-summary-total-value')).toContainText('40');

    await storefront.reload();
    await expect(page.getByRole('spinbutton', { name: 'Quantity' })).toHaveValue('2');
    await expect(page.locator('.kecom-cart-summary-total-value')).toContainText('40');

    const decResponsePromise = page.waitForResponse(
      (response) =>
        response.url().includes('/cart/items/') && response.request().method() === 'PUT',
    );
    await page.getByRole('button', { name: 'Decrease' }).click();
    expect((await decResponsePromise).ok()).toBe(true);
    await expect(page.getByRole('spinbutton', { name: 'Quantity' })).toHaveValue('1');
    await expect(page.locator('.kecom-cart-summary-total-value')).toContainText('20');

    const urls = await storefront.getUrls();
    await Promise.all([
      page.waitForURL((url) => url.href.startsWith(urls.checkout), { waitUntil: 'domcontentloaded' }),
      page.getByRole('link', { name: 'Proceed to Checkout' }).click(),
    ]);
    await storefront.waitForReady();
    await expect(page.locator('.kecom-checkout-page')).toBeVisible();

    const couponInput = page.getByPlaceholder('Enter your discount code here');
    await expect(couponInput).toBeVisible();
    await couponInput.fill(couponCode);

    const applyCouponResponse = page.waitForResponse(
      (response) =>
        response.url().includes('/cart/coupon') && response.request().method() === 'POST',
    );
    await page.getByRole('button', { name: 'Apply Discount' }).click();
    expect((await applyCouponResponse).ok()).toBe(true);

    const appliedTag = page.locator('.kecom-applied-coupons .kecom-tag', { hasText: couponCode });
    await expect(appliedTag).toBeVisible({ timeout: 10_000 });

    const removeCouponResponse = page.waitForResponse(
      (response) =>
        response.url().includes('/cart/coupon') && response.request().method() === 'DELETE',
    );
    await appliedTag.getByRole('button', { name: 'Remove discount code' }).click();
    expect((await removeCouponResponse).ok()).toBe(true);
    await expect(appliedTag).toBeHidden({ timeout: 10_000 });

    await storefront.gotoCart();
    await expect(page.getByText(productTitle).first()).toBeVisible();

    const removeItemButton = page.locator('button[aria-label="Remove item"]:visible').first();
    await removeItemButton.click();
    await expect(page.getByRole('heading', { name: 'Your cart is empty' })).toBeVisible({
      timeout: 15_000,
    });
  });
});
