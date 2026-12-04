import { expect, test } from '../helpers/fixtures';

type GeneralSettingsSnapshot = {
  store_name?: string | null;
  store_email?: string | null;
  store_logo?: { id?: number | null } | number | null;
  store_phone?: string | null;
  store_tax_id?: string | null;
  store_address?: {
    address_line_1?: string | null;
    address_line_2?: string | null;
    city?: string | null;
    state?: string | null;
    postal_code?: string | null;
    country?: string | null;
  } | null;
  selling_location_type?: string | null;
  selling_countries?: string[] | null;
  order_number?: {
    prefix?: string | null;
    suffix?: string | null;
  } | null;
  invoice_number?: {
    prefix?: string | null;
    sequence?: string | null;
    suffix?: string | null;
    apply_year_prefix?: boolean | null;
    reset_sequence_every_year?: boolean | null;
  } | null;
  is_tax_calculation_enabled?: boolean | null;
};

const toGeneralSettingsPayload = (settings: GeneralSettingsSnapshot): Record<string, unknown> => {
  const logoId =
    settings.store_logo && typeof settings.store_logo === 'object'
      ? (settings.store_logo.id ?? null)
      : (settings.store_logo ?? null);

  return {
    store_name: settings.store_name || null,
    store_email: settings.store_email || null,
    store_logo: logoId,
    store_phone: settings.store_phone || null,
    store_tax_id: settings.store_tax_id || null,
    store_address: {
      address_line_1: settings.store_address?.address_line_1 || null,
      address_line_2: settings.store_address?.address_line_2 || null,
      city: settings.store_address?.city || null,
      state: settings.store_address?.state || null,
      postal_code: settings.store_address?.postal_code || null,
      country: settings.store_address?.country || null,
    },
    selling_location_type: settings.selling_location_type || null,
    selling_countries: settings.selling_countries ?? [],
    order_number: {
      prefix: settings.order_number?.prefix ?? '',
      suffix: settings.order_number?.suffix ?? '',
    },
    invoice_number: {
      prefix: settings.invoice_number?.prefix ?? '',
      sequence: settings.invoice_number?.sequence ?? '000001',
      suffix: settings.invoice_number?.suffix ?? '',
      apply_year_prefix: Boolean(settings.invoice_number?.apply_year_prefix),
      reset_sequence_every_year: Boolean(settings.invoice_number?.apply_year_prefix)
        ? Boolean(settings.invoice_number?.reset_sequence_every_year)
        : false,
    },
    is_tax_calculation_enabled: settings.is_tax_calculation_enabled ?? true,
  };
};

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
