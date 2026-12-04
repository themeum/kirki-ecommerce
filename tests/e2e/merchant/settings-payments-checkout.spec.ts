import { startPageCoverage, stopAndCollectPageCoverage } from '../helpers/coverage';
import { e2eEnv } from '../helpers/env';
import { expect, test } from '../helpers/fixtures';
import { StorefrontHelper } from '../helpers/storefront';
import {
  buildSimpleProductPayload,
  toCheckoutSettingsPayload,
} from '../helpers/storefront-data';

test.describe('Merchant payment and checkout settings', () => {
  test('manages offline payment method edit/toggle/delete and enforces guest checkout setting on Storefront', async ({
    browser,
    page,
    dashboard,
    wpApi,
    uniqueId,
  }) => {
    test.setTimeout(120_000);

    await wpApi.snapshotSettings('checkout', toCheckoutSettingsPayload);

    // 1. Offline payment edit, toggle, reload persistence, and UI delete in #/settings/payments
    const initialName = `E2E Offline Pay ${uniqueId.slice(-5)}`;
    const updatedName = `E2E Offline Updated ${uniqueId.slice(-5)}`;
    const payment = await wpApi.createOfflinePayment({
      name: initialName,
      is_enabled: true,
      instructions: 'Initial offline instructions.',
    });

    await dashboard.goto('/settings/payments');
    const initialRowText = page.getByText(initialName, { exact: true });
    await expect(initialRowText).toBeVisible({ timeout: 15_000 });

    // Hover row to reveal hover-gated ActionGroup controls, then toggle off
    await initialRowText.hover();
    const toggleOffRes = page.waitForResponse(
      (response) =>
        response.url().includes(`/offline-payments/${payment.id}`) &&
        response.request().method() === 'PATCH' &&
        response.ok(),
    );
    await page.getByRole('switch', { name: `Enable ${initialName}` }).click();
    await toggleOffRes;

    // Edit offline payment method name
    await initialRowText.hover();
    await page.getByRole('button', { name: `Edit ${initialName}` }).click();
    const editDialog = page.getByRole('dialog');
    await expect(editDialog).toBeVisible();
    await editDialog.getByLabel('Method Name').fill(updatedName);
    const updatePayRes = page.waitForResponse(
      (response) =>
        response.url().includes(`/offline-payments/${payment.id}`) &&
        response.request().method() === 'PUT' &&
        response.ok(),
    );
    await editDialog.getByRole('button', { name: 'Save', exact: true }).click();
    await updatePayRes;
    await expect(editDialog).toBeHidden();

    await dashboard.reload();
    const updatedRowText = page.getByText(updatedName, { exact: true });
    await expect(updatedRowText).toBeVisible();
    await updatedRowText.hover();
    await expect(page.getByRole('switch', { name: `Enable ${updatedName}` })).toHaveAttribute(
      'aria-checked',
      'false',
    );

    // Delete via UI confirmation dialog
    await updatedRowText.hover();
    await page.getByRole('button', { name: `Delete ${updatedName}` }).click();

    const confirmDialog = page.getByRole('dialog');
    await expect(confirmDialog).toBeVisible();
    const deletePayRes = page.waitForResponse(
      (response) =>
        response.url().includes(`/offline-payments/${payment.id}`) &&
        response.request().method() === 'DELETE' &&
        response.ok(),
    );
    await confirmDialog.getByRole('button', { name: /Delete/i }).click();
    await deletePayRes;
    await expect(page.getByText(updatedName)).toHaveCount(0);

    // 2. Disable Guest Checkout in #/settings/checkout and verify Storefront enforces login
    await dashboard.goto('/settings/checkout');
    const guestCard = page.locator('[data-search-id="checkout.guest-checkout"]');
    const guestSwitch = guestCard.getByRole('switch');
    await expect(guestSwitch).toBeVisible();

    if ((await guestSwitch.getAttribute('aria-checked')) === 'true') {
      await guestSwitch.click();
      const saveCheckoutRes = page.waitForResponse(
        (response) =>
          response.url().includes('/settings') &&
          response.request().method() === 'PUT' &&
          response.ok(),
      );
      await page.getByRole('button', { name: 'Save', exact: true }).click();
      await saveCheckoutRes;
    }

    await dashboard.reload();
    await expect(
      page.locator('[data-search-id="checkout.guest-checkout"]').getByRole('switch'),
    ).toHaveAttribute('aria-checked', 'false');

    const product = await wpApi.createProduct(
      buildSimpleProductPayload(`E2E Guest Guard ${uniqueId}`, '25.00'),
    );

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
      const addRes = guestPage.waitForResponse(
        (response) =>
          response.url().includes('/cart/items') && response.request().method() === 'POST',
      );
      await guestPage.getByRole('button', { name: 'Add to Cart' }).click();
      expect((await addRes).ok()).toBe(true);

      const urls = await storefront.getUrls();
      await guestPage.goto(`${urls.checkout}/`, { waitUntil: 'domcontentloaded' });

      // When guest checkout is disabled, unauthenticated shopper cannot submit guest checkout
      await expect(guestPage.locator('#contact-email')).toHaveCount(0);
      await expect(guestPage.getByRole('button', { name: 'Place Order' })).toHaveCount(0);
    } finally {
      await stopAndCollectPageCoverage(guestPage, guestCoverage);
      storefront.dispose();
      await guestContext.close();
    }
  });
});
