import { startPageCoverage, stopAndCollectPageCoverage } from '../helpers/coverage';
import { e2eEnv } from '../helpers/env';
import { expect, test } from '../helpers/fixtures';
import { StorefrontHelper } from '../helpers/storefront';
import {
  buildSimpleProductPayload,
  toCheckoutSettingsPayload,
} from '../helpers/storefront-data';
import { snapshotWpOptions } from '../helpers/wp-cli';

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

  test('removes bundled PayPal with saved settings, shows empty state when no methods remain, and re-adds PayPal with settings intact', async ({
    page,
    dashboard,
    wpApi,
    uniqueId,
  }) => {
    test.setTimeout(120_000);

    const restorePaymentOptions = snapshotWpOptions(['kirki_ecommerce_payment']);
    wpApi.registerCleanup('restore payment settings option', async () => {
      restorePaymentOptions();
    });

    // Clear any pre-existing offline methods so removing PayPal reaches the true empty state
    const existingOffline = await wpApi.get<Array<{ id: string }>>('/offline-payments');
    for (const method of existingOffline ?? []) {
      await wpApi.deleteOfflinePayment(method.id);
    }

    const clientIdValue = `e2e-client-${uniqueId}`;
    const clientSecretValue = `e2e-secret-${uniqueId}`;
    const webhookIdValue = `e2e-wh-${uniqueId}`;

    await dashboard.goto('/settings/payments');
    const paypalRowText = page.getByText('PayPal', { exact: true }).first();
    await expect(paypalRowText).toBeVisible({ timeout: 15_000 });

    // 1. Edit PayPal: verify Webhook URL alert is shown (has_webhook: true) and save settings
    await paypalRowText.hover();
    await page.getByRole('button', { name: 'Edit PayPal' }).click();
    const editDialog = page.getByRole('dialog');
    await expect(editDialog).toBeVisible();
    await expect(editDialog.getByText('Webhook URL:', { exact: false })).toBeVisible();

    await editDialog.getByPlaceholder('Enter your client ID').fill(clientIdValue);
    await editDialog.getByPlaceholder('Enter your client secret').fill(clientSecretValue);
    await editDialog.getByPlaceholder('Enter your webhook ID').fill(webhookIdValue);

    const savePaypalRes = page.waitForResponse(
      (response) =>
        response.url().includes('/online-payments/paypal') &&
        response.request().method() === 'PUT' &&
        response.ok(),
    );
    await editDialog.getByRole('button', { name: 'Save', exact: true }).click();
    await savePaypalRes;
    await expect(editDialog).toBeHidden();

    // 2. Remove bundled PayPal via UI confirmation dialog
    await paypalRowText.hover();
    await page.getByRole('button', { name: 'Delete PayPal' }).click();
    const removeDialog = page.getByRole('dialog');
    await expect(removeDialog).toBeVisible();
    await expect(removeDialog.getByText('Remove payment gateway?')).toBeVisible();

    const uninstallRes = page.waitForResponse(
      (response) =>
        response.url().includes('/online-payments/paypal') &&
        response.request().method() === 'DELETE' &&
        response.ok(),
    );
    await removeDialog.getByRole('button', { name: 'Remove', exact: true }).click();
    await uninstallRes;
    await expect(removeDialog).toBeHidden();

    // 3. Verify empty state card appears and persists across reload
    const emptyMessage = page.getByText(
      'No payment methods yet. Add one so customers can pay at checkout.',
    );
    await expect(emptyMessage).toBeVisible({ timeout: 15_000 });

    await dashboard.reload();
    await expect(emptyMessage).toBeVisible({ timeout: 15_000 });

    // 4. Re-add PayPal locally from the Add popover without remote download
    await page.getByRole('button', { name: 'Add', exact: true }).click();
    const addPopover = page.getByLabel('Add a payment method');
    await expect(addPopover).toBeVisible();
    await addPopover.getByPlaceholder('Search...').fill('PayPal');

    const paypalOptionRow = addPopover.locator('div', { hasText: /^PayPal/ }).first();
    await expect(paypalOptionRow).toBeVisible({ timeout: 15_000 });
    await paypalOptionRow.hover();

    const installPaypalRes = page.waitForResponse(
      (response) =>
        response.url().includes('/online-payments/install') &&
        response.request().method() === 'POST' &&
        response.ok(),
    );
    await addPopover.getByRole('button', { name: 'Add', exact: true }).first().click();
    await installPaypalRes;

    await expect(emptyMessage).toHaveCount(0);
    await expect(page.getByText('PayPal', { exact: true }).first()).toBeVisible({
      timeout: 15_000,
    });

    // 5. Re-open Edit PayPal and confirm saved credentials survived remove -> re-add
    await page.getByText('PayPal', { exact: true }).first().hover();
    await page.getByRole('button', { name: 'Edit PayPal' }).click();
    const reopenedDialog = page.getByRole('dialog');
    await expect(reopenedDialog).toBeVisible();
    await expect(reopenedDialog.getByPlaceholder('Enter your client ID')).toHaveValue(clientIdValue);
    await expect(reopenedDialog.getByPlaceholder('Enter your webhook ID')).toHaveValue(
      webhookIdValue,
    );
    await reopenedDialog.getByRole('button', { name: 'Cancel', exact: true }).click();
    await expect(reopenedDialog).toBeHidden();
  });

  test('hides webhook URL when has_webhook is false and renders inline Update now button only for updatable gateways', async ({
    page,
    dashboard,
  }) => {
    const installablePattern = '**/online-payments/installable*';
    const paypalDetailPattern = '**/online-payments/paypal*';

    let mode: 'update-available' | 'update-blocked' = 'update-available';

    await page.route(installablePattern, async (route) => {
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          success: true,
          data: [
            {
              id: 'paypal',
              name: 'PayPal',
              description: 'PayPal',
              version: '2.0.0',
              installed_version: '1.0.0',
              is_installed: true,
              update_available: mode === 'update-available',
              update_blocked_reason:
                mode === 'update-blocked' ? 'Requires PHP 8.2 or newer.' : null,
            },
          ],
        }),
      });
    });

    await page.route(paypalDetailPattern, async (route) => {
      if (route.request().method() !== 'GET') {
        await route.continue();
        return;
      }

      const realResponse = await route.fetch();
      const json = (await realResponse.json()) as {
        success?: boolean;
        data?: Record<string, unknown>;
      };

      await route.fulfill({
        response: realResponse,
        json: {
          ...json,
          data: {
            ...(json.data ?? {}),
            has_webhook: false,
          },
        },
      });
    });

    try {
      await dashboard.goto('/settings/payments');
      const paypalRow = page.getByText('PayPal', { exact: true }).first();
      await expect(paypalRow).toBeVisible({ timeout: 15_000 });

      // 1. Inline "Update now" button renders when update_available is true
      const updateButton = page.getByRole('button', { name: 'Update PayPal' });
      await expect(updateButton).toBeVisible();
      await expect(updateButton).toHaveText(/Update now/);

      // 2. Edit dialog hides Webhook URL alert when has_webhook is false
      await paypalRow.hover();
      await page.getByRole('button', { name: 'Edit PayPal' }).click();
      const editDialog = page.getByRole('dialog');
      await expect(editDialog).toBeVisible();
      await expect(editDialog.getByPlaceholder('Enter your client ID')).toBeVisible();
      await expect(editDialog.getByText('Webhook URL:', { exact: false })).toHaveCount(0);
      await editDialog.getByRole('button', { name: 'Cancel', exact: true }).click();
      await expect(editDialog).toBeHidden();

      // 3. Blocked updates must NOT show the inline "Update now" button
      mode = 'update-blocked';
      await dashboard.reload();
      await expect(page.getByText('PayPal', { exact: true }).first()).toBeVisible({
        timeout: 15_000,
      });
      await expect(page.getByRole('button', { name: 'Update PayPal' })).toHaveCount(0);
    } finally {
      await page.unroute(installablePattern);
      await page.unroute(paypalDetailPattern);
    }
  });
});
