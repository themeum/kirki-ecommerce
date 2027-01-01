import { startPageCoverage, stopAndCollectPageCoverage } from '../helpers/coverage';
import { e2eEnv } from '../helpers/env';
import { expect, test } from '../helpers/fixtures';
import { StorefrontHelper } from '../helpers/storefront';
import {
  buildSimpleProductPayload,
  ensureGuestCheckoutEnabled,
  fillCheckoutShippingDetails,
  type GeneralSettingsSnapshot,
  resolveStoreDestination,
  toGeneralSettingsPayload,
} from '../helpers/storefront-data';

type CountryEntry = { code: string; name: string };
type CountriesResponse = CountryEntry[] | { results?: CountryEntry[] };

test.describe('Merchant tax settings and live storefront checkout calculation', () => {
  test('enables taxes, configures regional rate in UI, persists across reload, and verifies calculated tax on Storefront Checkout', async ({
    browser,
    page,
    dashboard,
    wpApi,
    uniqueId,
  }) => {
    test.setTimeout(120_000);

    await ensureGuestCheckoutEnabled(wpApi);
    await wpApi.snapshotSettings<GeneralSettingsSnapshot>('general', toGeneralSettingsPayload);
    const taxSnapshot = await wpApi.snapshotSettings<Record<string, unknown>>('tax');

    const destination = await resolveStoreDestination(wpApi);
    const countriesRes = await wpApi.get<CountriesResponse>('/countries', { limit: -1 });
    const countries = Array.isArray(countriesRes) ? countriesRes : (countriesRes.results ?? []);
    const countryName =
      countries.find((c) => c.code === destination.country)?.name ?? destination.country;

    // Start from clean tax settings (restored via snapshot in teardown)
    await wpApi.updateSettings('tax', {
      ...taxSnapshot,
      is_tax_inclusive_price: false,
      is_enabled_display_inclusive_taxed_price: false,
      is_shipping_tax_enabled: false,
      tax_regions: [],
      tax_services: [],
      tax_ids: [],
    });

    // Enable tax calculation via General Settings UI if currently turned off
    await dashboard.goto('/settings/general');
    const taxSwitch = page.locator('[data-search-id="general.calculate-tax"]').getByRole('switch');
    await expect(taxSwitch).toBeVisible();
    if ((await taxSwitch.getAttribute('aria-checked')) !== 'true') {
      await taxSwitch.click();
      const saveGeneralRes = page.waitForResponse(
        (response) =>
          response.url().includes('/settings') &&
          response.request().method() === 'PUT' &&
          response.ok(),
      );
      await page.getByRole('button', { name: 'Save', exact: true }).click();
      await saveGeneralRes;
    }

    await dashboard.goto('/settings/tax');
    await expect(page.getByText('Tax', { exact: true }).first()).toBeVisible();
    await expect(page.getByText('Tax calculation is turned off')).toHaveCount(0);

    // Add a tax region for the store's country
    await page.getByRole('button', { name: 'Add', exact: true }).first().click();
    const regionDialog = page.getByRole('dialog');
    await expect(regionDialog).toBeVisible();

    const searchInput = regionDialog.getByPlaceholder(/Search/i);
    if (await searchInput.isVisible({ timeout: 2_000 }).catch(() => false)) {
      await searchInput.fill(countryName);
    }

    const countryCheckbox = regionDialog.locator(`#regions-dialog-country-${destination.country}`);
    await expect(countryCheckbox).toBeVisible({ timeout: 15_000 });
    await countryCheckbox.click();

    const addRegionRes = page.waitForResponse(
      (response) =>
        response.url().includes('/settings') &&
        response.request().method() === 'PUT' &&
        response.ok(),
    );
    await regionDialog.getByRole('button', { name: 'Done', exact: true }).click();
    await addRegionRes;
    await expect(regionDialog).toBeHidden();
    await expect(page.getByText(countryName)).toBeVisible();

    // Configure central 10% product tax rate on the region page
    await dashboard.goto(`/settings/tax/region/${destination.country}`);
    const rateInput = page.locator('input[name="central_product_tax"]');
    await expect(rateInput).toBeVisible({ timeout: 15_000 });
    await rateInput.fill('10');

    const saveTaxRateRes = page.waitForResponse(
      (response) =>
        response.url().includes('/settings') &&
        response.request().method() === 'PUT' &&
        response.ok(),
    );
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await saveTaxRateRes;

    await dashboard.reload();
    await expect(page.locator('input[name="central_product_tax"]')).toHaveValue('10');

    // Seed a taxable $100 product and verify 10% ($10.00) tax appears live on Storefront Checkout
    const basePayload = buildSimpleProductPayload(`E2E Taxable Product ${uniqueId}`, '100.00');
    const variants = (basePayload.variants as Array<Record<string, unknown>>).map((v) => ({
      ...v,
      charge_taxes: true,
    }));
    const product = await wpApi.createProduct({ ...basePayload, variants });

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

      await storefront.gotoCheckout();
      await expect(guestPage.locator('.kecom-checkout-page')).toBeVisible();

      await fillCheckoutShippingDetails(guestPage, destination, {
        firstName: 'Alex',
        lastName: 'Buyer',
        addressLine1: '100 Main Blvd',
        phone: '+15552003000',
      });

      const checkoutSummary = guestPage.locator('.kecom-checkout-summary, .kecom-order-summary').first();
      await expect(checkoutSummary.getByText(/Tax/i).first()).toBeVisible({ timeout: 15_000 });
      await expect(checkoutSummary.getByText(/10\.00/).first()).toBeVisible({ timeout: 15_000 });
      storefront.assertNoRuntimeErrors();
    } finally {
      await stopAndCollectPageCoverage(guestPage, guestCoverage);
      storefront.dispose();
      await guestContext.close();
    }
  });
});
