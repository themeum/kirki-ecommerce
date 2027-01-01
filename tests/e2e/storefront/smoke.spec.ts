import {
  buildSimpleProductPayload,
  ensureGuestCheckoutEnabled,
} from '../helpers/storefront-data';
import { expect, test } from '../helpers/storefront-fixtures';

test.describe('Storefront route smoke and access guards', () => {
  test('built-in storefront pages render cleanly and Account redirects guests to login', async ({
    page,
    adminApi,
    storefront,
    uniqueId,
  }) => {
    await ensureGuestCheckoutEnabled(adminApi);

    await storefront.gotoShop();
    await expect(page.locator('.kecom-products-page')).toBeVisible();

    const config = await storefront.getConfig();
    expect((config as { is_logged_in?: boolean }).is_logged_in).toBe(false);

    await storefront.gotoCart();
    await expect(page.getByRole('heading', { name: 'Your cart is empty' })).toBeVisible();

    const urls = await storefront.getUrls();
    await page.goto(`${urls.account}/`, { waitUntil: 'domcontentloaded' });
    await expect(page).toHaveURL(/wp-login\.php/);

    const product = await adminApi.createProduct(
      buildSimpleProductPayload(`E2E Smoke Product ${uniqueId}`, '19.00'),
    );

    await storefront.gotoProduct(product.slug);
    await expect(page.getByRole('heading', { name: product.title })).toBeVisible();

    const addResponsePromise = page.waitForResponse(
      (response) =>
        response.url().includes('/cart/items') && response.request().method() === 'POST',
    );
    await page.getByRole('button', { name: 'Add to Cart' }).click();
    const addResponse = await addResponsePromise;
    expect(addResponse.ok()).toBe(true);

    await storefront.gotoCheckout();
    await expect(page.locator('.kecom-checkout-page')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Place Order' })).toBeVisible();
  });
});
