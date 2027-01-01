import { expect, test } from '../helpers/fixtures';

type GeneralSettingsCountry = {
  store_address?: {
    country?: string | null;
    state?: string | null;
    city?: string | null;
    postal_code?: string | null;
  } | null;
};

type CountryEntry = {
  code: string;
  states?: Array<{ id: string | number; code?: string; name: string }>;
};

type CountriesResponse = CountryEntry[] | { results?: CountryEntry[] };

test.describe('Merchant orders workflow', () => {
  test('creates a manual order from seeded product and customer and verifies detail after reload', async ({
    page,
    dashboard,
    wpApi,
    uniqueId,
  }) => {
    const productTitle = `E2E Order Item ${uniqueId}`;
    const customerFirst = 'Grace';
    const customerLast = `Hopper-${uniqueId}`;
    const customerEmail = `order-${uniqueId}@example.com`;

    const generalSettings = await wpApi.getSettings<GeneralSettingsCountry>('general');
    const storeCountry = generalSettings.store_address?.country || 'US';
    const countriesResponse = await wpApi.get<CountriesResponse>('/countries', { limit: -1 });
    const countries = Array.isArray(countriesResponse)
      ? countriesResponse
      : (countriesResponse.results ?? []);
    const countryData = countries.find((entry) => entry.code === storeCountry);
    const firstState = countryData?.states?.[0];
    const storeState =
      generalSettings.store_address?.state ||
      firstState?.code ||
      (firstState ? String(firstState.id) : undefined);

    await wpApi.createProduct({
      title: productTitle,
      status: 'published',
      has_variants: false,
      variants: [
        {
          name: '',
          base_price: '25.00',
          in_stock: true,
          is_visible: true,
          is_physical_product: true,
          is_default: true,
          charge_taxes: false,
          allow_back_order: false,
          track_inventory: false,
          available_quantity: 10,
          committed_quantity: 0,
          attribute_values: [],
        },
      ],
    });

    await wpApi.createCustomer({
      first_name: customerFirst,
      last_name: customerLast,
      email: customerEmail,
      phone: '+15559876543',
      accepts_marketing: false,
      create_wordpress_user: false,
      addresses: [
        {
          first_name: customerFirst,
          last_name: customerLast,
          email: customerEmail,
          phone: '+15559876543',
          country: storeCountry,
          ...(storeState ? { state: storeState } : {}),
          address_line1: '100 Main Street',
          city: generalSettings.store_address?.city || 'Dhaka',
          postal_code: generalSettings.store_address?.postal_code || '1200',
          is_default_shipping: true,
          is_default_billing: true,
          type: 'home',
        },
      ],
      tags: [],
    });

    await dashboard.goto('/orders/create');
    await expect(page.getByText('New order')).toBeVisible();

    await page.getByRole('button', { name: 'Add products' }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();
    await dialog.getByPlaceholder('Search..').fill(productTitle);

    const productRow = dialog.locator('tr', { hasText: productTitle }).first();
    await expect(productRow).toBeVisible({ timeout: 15_000 });
    await productRow.getByRole('checkbox').first().click();
    await dialog.getByRole('button', { name: 'Done' }).click();

    await expect(page.getByText(productTitle).first()).toBeVisible();

    const customerSearch = page.getByPlaceholder('Search or add a customer');
    await customerSearch.click();
    await customerSearch.fill(customerEmail);
    const customerOption = page.getByRole('option', { name: new RegExp(customerEmail, 'i') });
    await expect(customerOption).toBeVisible({ timeout: 15_000 });
    await customerOption.click();

    const editShippingButton = page.getByRole('button', { name: 'Edit Shipping' });
    await expect(editShippingButton).toBeVisible();
    await editShippingButton.click();

    const shippingSelect = page.getByRole('combobox', { name: 'Choose your delivery method' });
    await expect(shippingSelect).toBeEnabled({ timeout: 15_000 });
    await shippingSelect.click();
    await page.getByRole('option').first().click();
    await page.getByRole('button', { name: 'Confirm' }).click();

    const createOrderButton = page.getByRole('button', { name: 'Create Order' });
    await expect(createOrderButton).toBeEnabled({ timeout: 15_000 });
    await createOrderButton.click();

    await expect.poll(() => dashboard.getHashPath()).toMatch(/^\/orders\/\d+$/);
    const createdPath = await dashboard.getHashPath();
    const orderId = Number(createdPath.split('/').pop());
    expect(orderId).toBeGreaterThan(0);

    wpApi.registerCleanup(`delete order ${orderId}`, async () => {
      await wpApi.deleteOrder(orderId);
    });

    await expect(page.getByText(productTitle).first()).toBeVisible();
    await expect(page.getByText(customerEmail).first()).toBeVisible();

    await dashboard.reload();
    await expect(page.getByText(productTitle).first()).toBeVisible();
    await expect(page.getByText(customerEmail).first()).toBeVisible();
  });
});
