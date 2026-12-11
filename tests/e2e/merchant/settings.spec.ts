import { expect, test } from '../helpers/fixtures';
import {
  type GeneralSettingsSnapshot,
  toGeneralSettingsPayload,
} from '../helpers/storefront-data';

test.describe('Merchant settings persistence', () => {
  test('saves General settings, verifies persistence across reload, and restores original settings', async ({
    page,
    dashboard,
    wpApi,
    uniqueId,
  }) => {
    await wpApi.snapshotSettings<GeneralSettingsSnapshot>('general', toGeneralSettingsPayload);

    const updatedStoreName = `E2E Store ${uniqueId}`;

    await dashboard.goto('/settings/general');

    const storeNameInput = page.getByLabel('Store Name', { exact: true });
    await expect(storeNameInput).toBeVisible();

    await storeNameInput.fill(updatedStoreName);

    const saveButton = page.getByRole('button', { name: 'Save' });
    await expect(saveButton).toBeVisible();

    const updateResponsePromise = page.waitForResponse(
      (response) =>
        response.url().includes('/settings') &&
        response.request().method() === 'PUT' &&
        response.ok(),
    );
    await saveButton.click();
    await updateResponsePromise;

    await dashboard.reload();
    await expect(page.getByLabel('Store Name', { exact: true })).toHaveValue(updatedStoreName);
  });
});
