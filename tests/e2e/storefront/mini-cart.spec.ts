import { buildSimpleProductPayload } from '../helpers/storefront-data';
import { expect, test } from '../helpers/storefront-fixtures';

test.describe('Storefront [kecom_mini_cart] shortcode', () => {
  test('syncs badge count with live cart add/update/remove for logged-in customer and navigates to Cart and Checkout', async ({
    adminApi,
    customerSession,
    uniqueId,
  }) => {
    const { page, storefront } = customerSession;
    const productTitle = `E2E MiniCart Product ${uniqueId}`;
    const product = await adminApi.createProduct(buildSimpleProductPayload(productTitle, '30.00'));

    const miniCartPage = await adminApi.createWpPage({
      title: `E2E Mini Cart ${uniqueId}`,
      content: '[kecom_mini_cart]',
    });

    // 1. Empty cart renders badge count 0
    await storefront.gotoUrl(miniCartPage.link);
    const miniCartLink = page.locator('.kecom-mini-cart');
    await expect(miniCartLink).toBeVisible();
    await expect(miniCartLink.locator('.kecom-mini-cart-count')).toHaveText('0');

    // 2. Add seeded product to cart and verify badge updates to 1
    await storefront.gotoProduct(product.slug);
    const addRes = page.waitForResponse(
      (response) =>
        response.url().includes('/cart/items') && response.request().method() === 'POST',
    );
    await page.getByRole('button', { name: 'Add to Cart' }).click();
    expect((await addRes).ok()).toBe(true);
    await expect(page.getByRole('link', { name: 'View Cart' }).first()).toBeVisible({
      timeout: 10_000,
    });

    await storefront.gotoUrl(miniCartPage.link);
    await expect(page.locator('.kecom-mini-cart .kecom-mini-cart-count')).toHaveText('1');

    // 3. Click mini-cart link to navigate directly to Cart and update quantity to 2
    const urls = await storefront.getUrls();
    await Promise.all([
      page.waitForURL((url) => url.href.startsWith(urls.cart), { waitUntil: 'domcontentloaded' }),
      page.locator('.kecom-mini-cart').click(),
    ]);
    await storefront.waitForReady();
    await expect(page.locator('.kecom-cart-page')).toBeVisible();
    await expect(page.getByText(productTitle).first()).toBeVisible();

    const updateQtyRes = page.waitForResponse(
      (response) =>
        response.url().includes('/cart/items/') && response.request().method() === 'PUT',
    );
    await page.getByRole('button', { name: 'Increase' }).first().click();
    expect((await updateQtyRes).ok()).toBe(true);

    // 4. Return to mini-cart page and verify badge count synced to 2
    await storefront.gotoUrl(miniCartPage.link);
    await expect(page.locator('.kecom-mini-cart .kecom-mini-cart-count')).toHaveText('2');

    // 5. Navigate via mini-cart to Cart -> Checkout
    await Promise.all([
      page.waitForURL((url) => url.href.startsWith(urls.cart), { waitUntil: 'domcontentloaded' }),
      page.locator('.kecom-mini-cart').click(),
    ]);
    await storefront.waitForReady();

    await Promise.all([
      page.waitForURL((url) => url.href.startsWith(urls.checkout), {
        waitUntil: 'domcontentloaded',
      }),
      page.getByRole('link', { name: /Proceed to Checkout|Checkout/i }).first().click(),
    ]);
    await storefront.waitForReady();
    await expect(page.locator('.kecom-checkout-page')).toBeVisible();

    // 6. Remove item from Cart and confirm mini-cart badge returns to 0
    await storefront.gotoCart();
    const removeRes = page.waitForResponse(
      (response) =>
        response.url().includes('/cart/items/') && response.request().method() === 'DELETE',
    );
    await page.getByRole('button', { name: /Remove/i }).first().click();
    expect((await removeRes).ok()).toBe(true);

    await storefront.gotoUrl(miniCartPage.link);
    await expect(page.locator('.kecom-mini-cart .kecom-mini-cart-count')).toHaveText('0');
  });

  test('renders live guest cart count on regular WordPress pages via [kecom_mini_cart]', async ({
    page,
    adminApi,
    storefront,
    uniqueId,
  }) => {
    test.fail(
      true,
      'Bug in app/Services/CartService.php:492 (get_cookie_cart_token): calls request()->cookie() instead of Superglobals::cookie(), so on non-framework-routed WordPress pages [kecom_mini_cart] always renders 0 for guest shoppers.',
    );

    const product = await adminApi.createProduct(
      buildSimpleProductPayload(`E2E Guest MiniCart ${uniqueId}`, '25.00'),
    );
    const miniCartPage = await adminApi.createWpPage({
      title: `E2E Guest Mini Cart ${uniqueId}`,
      content: '[kecom_mini_cart]',
    });

    await storefront.gotoProduct(product.slug);
    const addRes = page.waitForResponse(
      (response) =>
        response.url().includes('/cart/items') && response.request().method() === 'POST',
    );
    await page.getByRole('button', { name: 'Add to Cart' }).click();
    expect((await addRes).ok()).toBe(true);
    await expect(page.getByRole('link', { name: 'View Cart' }).first()).toBeVisible({
      timeout: 10_000,
    });

    await storefront.gotoUrl(miniCartPage.link);
    await expect(
      page.locator('.kecom-mini-cart .kecom-mini-cart-count'),
      '[kecom_mini_cart] must display the guest cart item count on regular WordPress pages.',
    ).toHaveText('1', { timeout: 3_000 });
  });
});
