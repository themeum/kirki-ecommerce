import { expect, test } from '../helpers/fixtures';

type AttributeItem = { id: number; name: string; type?: string };
type AttributesResponse = AttributeItem[] | { results?: AttributeItem[] };

test.describe('Merchant remaining settings modules', () => {
  test('verifies Essentials variations, Products defaults, Email notifications, Advanced pages, and Legal consents with snapshot restore', async ({
    page,
    dashboard,
    wpApi,
    uniqueId,
  }) => {
    test.setTimeout(120_000);

    await wpApi.snapshotSettings('product');
    await wpApi.snapshotSettings('email');
    await wpApi.snapshotSettings('legal');

    // 1. Essentials (#/settings/essentials) — create Color & List variations, verify reload, clean up
    await test.step('Essentials variation library (Color and List)', async () => {
      const colorName = `E2E Palette ${uniqueId.slice(-5)}`;
      const listName = `E2E Fabric ${uniqueId.slice(-5)}`;

      await dashboard.goto('/settings/essentials');
      await expect(page.getByText('Essentials', { exact: true }).first()).toBeVisible();

      const createVariation = async (typeLabel: 'Color' | 'List', title: string) => {
        await page.getByRole('button', { name: 'Add', exact: true }).first().click();
        await page.getByRole('menuitem', { name: typeLabel, exact: true }).click();
        const titleInput = page.getByLabel('Title', { exact: true });
        await expect(titleInput).toBeVisible();
        await titleInput.fill(title);

        const createRes = page.waitForResponse(
          (response) =>
            response.url().includes('/attributes') &&
            response.request().method() === 'POST' &&
            response.ok(),
        );
        await page.getByRole('button', { name: /^(Add|Save|Create)$/ }).last().click();
        await createRes;
      };

      await createVariation('Color', colorName);
      await createVariation('List', listName);

      const attrsRes = await wpApi.get<AttributesResponse>('/attributes', { limit: -1 });
      const attrs = Array.isArray(attrsRes) ? attrsRes : (attrsRes.results ?? []);
      const createdColor = attrs.find((a) => a.name === colorName);
      const createdList = attrs.find((a) => a.name === listName);
      expect(createdColor).toBeDefined();
      expect(createdList).toBeDefined();

      wpApi.registerCleanup(`delete color variation ${createdColor!.id}`, async () => {
        await wpApi.delete(`/attributes/${createdColor!.id}`);
      });
      wpApi.registerCleanup(`delete list variation ${createdList!.id}`, async () => {
        await wpApi.delete(`/attributes/${createdList!.id}`);
      });

      await dashboard.reload();
      await expect(page.getByText(colorName)).toBeVisible();
      await expect(page.getByText(listName)).toBeVisible();
    });

    // 2. Products settings (#/settings/products) — update low stock threshold & verify reload persistence
    await test.step('Products settings defaults', async () => {
      await dashboard.goto('/settings/products');
      await expect(page.getByText('Units and Stock Defaults')).toBeVisible();

      const thresholdInput = page.getByLabel('Low stock threshold');
      await expect(thresholdInput).toBeVisible();
      await thresholdInput.fill('7');

      const saveRes = page.waitForResponse(
        (response) =>
          response.url().includes('/settings') &&
          response.request().method() === 'PUT' &&
          response.ok(),
      );
      await page.getByRole('button', { name: 'Save', exact: true }).click();
      await saveRes;

      await dashboard.reload();
      await expect(page.getByLabel('Low stock threshold')).toHaveValue('7');
    });

    // 3. Email settings (#/settings/email) — expand Customer Order accordion, toggle switch, save, and verify reload
    await test.step('Email notification settings', async () => {
      await dashboard.goto('/settings/email');
      await expect(page.getByText('Email', { exact: true }).first()).toBeVisible();

      const customerEmailsCard = page.locator('[data-search-id="email.customer-emails"]');
      await expect(customerEmailsCard).toBeVisible();
      await customerEmailsCard.getByRole('button', { name: 'Order' }).click();

      const firstNotificationRow = customerEmailsCard.getByRole('listitem').first();
      await expect(firstNotificationRow).toBeVisible();
      await firstNotificationRow.hover();

      const firstNotificationSwitch = firstNotificationRow.getByRole('switch');
      await expect(firstNotificationSwitch).toBeVisible();
      const initialChecked = await firstNotificationSwitch.getAttribute('aria-checked');
      const expectedChecked = initialChecked === 'true' ? 'false' : 'true';

      await firstNotificationSwitch.click();
      const saveEmailRes = page.waitForResponse(
        (response) =>
          response.url().includes('/settings') &&
          response.request().method() === 'PUT' &&
          response.ok(),
      );
      await page.getByRole('button', { name: 'Save', exact: true }).click();
      await saveEmailRes;

      await dashboard.reload();
      const reloadedCard = page.locator('[data-search-id="email.customer-emails"]');
      await expect(reloadedCard).toBeVisible();
      await reloadedCard.getByRole('button', { name: 'Order' }).click();
      const reloadedRow = reloadedCard.getByRole('listitem').first();
      await expect(reloadedRow).toBeVisible();
      await reloadedRow.hover();
      await expect(reloadedRow.getByRole('switch')).toHaveAttribute(
        'aria-checked',
        expectedChecked,
      );
    });

    // 4. Advanced settings (#/settings/advanced) — verify storefront pages table renders active mappings
    await test.step('Advanced page mapping verification', async () => {
      await dashboard.goto('/settings/advanced');
      await expect(page.getByText('Advanced', { exact: true }).first()).toBeVisible();
      const pagesCard = page.locator('[data-search-id="advanced.pages"]');
      await expect(pagesCard).toBeVisible();
      await expect(pagesCard.getByText(/Shop/i).first()).toBeVisible();
      await expect(pagesCard.getByText(/Cart/i).first()).toBeVisible();
      await expect(pagesCard.getByText(/Checkout/i).first()).toBeVisible();
      await expect(pagesCard.getByText(/Account/i).first()).toBeVisible();
    });

    // 5. Legal settings (#/settings/legal) — create a consent item, verify reload persistence
    await test.step('Legal consents persistence', async () => {
      const consentTitle = `E2E Privacy Consent ${uniqueId.slice(-5)}`;
      const consentMessage = `I agree to the E2E test policy (${uniqueId.slice(-5)}).`;

      await dashboard.goto('/settings/legal');
      await expect(page.getByText('Legal Consents')).toBeVisible();

      const consentsCard = page.locator('[data-search-id="legal.consents"]');
      await consentsCard.getByRole('button', { name: 'Add', exact: true }).click();

      const dialog = page.getByRole('dialog');
      await expect(dialog).toBeVisible();
      await dialog.getByLabel('Consent Title').fill(consentTitle);
      await dialog.getByLabel('Checkout', { exact: true }).click();
      await dialog.getByLabel('Consent Message').fill(consentMessage);

      const saveLegalRes = page.waitForResponse(
        (response) =>
          response.url().includes('/settings') &&
          response.request().method() === 'PUT' &&
          response.ok(),
      );
      await dialog.getByRole('button', { name: 'Save changes', exact: true }).click();
      await saveLegalRes;
      await expect(dialog).toBeHidden();

      await dashboard.reload();
      await expect(page.getByText(consentTitle)).toBeVisible();
    });
  });
});
