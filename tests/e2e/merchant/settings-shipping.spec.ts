import { startPageCoverage, stopAndCollectPageCoverage } from '../helpers/coverage';
import { e2eEnv } from '../helpers/env';
import { expect, test } from '../helpers/fixtures';
import { StorefrontHelper } from '../helpers/storefront';
import {
  buildSimpleProductPayload,
  ensureGuestCheckoutEnabled,
  fillCheckoutShippingDetails,
  resolveStoreDestination,
} from '../helpers/storefront-data';

type CountryEntry = { code: string; name: string };
type CountriesResponse = CountryEntry[] | { results?: CountryEntry[] };

test.describe('Merchant shipping settings and live storefront checkout rates', () => {
  test('creates a shipping zone and flat rate method in UI, persists across reload, and reflects live on Storefront Checkout', async ({
    browser,
    page,
    dashboard,
    wpApi,
    uniqueId,
  }) => {
    test.setTimeout(120_000);

    await ensureGuestCheckoutEnabled(wpApi);
    await wpApi.snapshotSettings('shipping');

    const destination = await resolveStoreDestination(wpApi);
    const countriesRes = await wpApi.get<CountriesResponse>('/countries', { limit: -1 });
    const countries = Array.isArray(countriesRes) ? countriesRes : (countriesRes.results ?? []);
    const countryName =
      countries.find((c) => c.code === destination.country)?.name ?? destination.country;

    // Clear zones temporarily (restored via snapshotSettings in teardown) so store country is selectable
    await wpApi.updateSettings('shipping', { shipping_zones: [] });

    const zoneTitle = `E2E Shipping Zone ${uniqueId.slice(-5)}`;
    const methodName = `E2E Flat Rate ${uniqueId.slice(-5)}`;

    await dashboard.goto('/settings/shipping');
    await expect(page.getByText('Shipping Zones')).toBeVisible();

    const zonesCard = page.locator('[data-search-id="shipping.zones"]');
    await zonesCard.getByRole('button', { name: 'Add', exact: true }).click();

    const regionDialog = page.getByRole('dialog');
    await expect(regionDialog).toBeVisible();
    await regionDialog.getByLabel('Title').fill(zoneTitle);
    const regionSearch = regionDialog.getByPlaceholder(/Search/i);
    if (await regionSearch.isVisible({ timeout: 2_000 }).catch(() => false)) {
      await regionSearch.fill(countryName);
    }

    const countryCheckbox = regionDialog.locator(`#regions-dialog-country-${destination.country}`);
    if ((await countryCheckbox.count()) > 0) {
      await countryCheckbox.click();
    } else {
      await regionDialog.getByText(countryName, { exact: true }).first().click();
    }

    const saveZoneRes = page.waitForResponse(
      (response) =>
        response.url().includes('/settings') &&
        response.request().method() === 'PUT' &&
        response.ok(),
    );
    await regionDialog.getByRole('button', { name: 'Done', exact: true }).click();
    await saveZoneRes;
    await expect(regionDialog).toBeHidden();

    // Creating a zone navigates directly to Set Zone Details (#/settings/shipping/zone/:id)
    await expect(page.getByText('Set Zone Details')).toBeVisible({ timeout: 15_000 });
    await expect(page.getByLabel('Title')).toHaveValue(zoneTitle);

    await page.getByRole('button', { name: 'Add', exact: true }).first().click();
    const methodDialog = page.getByRole('dialog');
    await expect(methodDialog).toBeVisible();
    await methodDialog.getByLabel('Name').fill(methodName);
    await methodDialog.getByLabel('Rate').fill('14.50');

    const saveMethodRes = page.waitForResponse(
      (response) =>
        response.url().includes('/settings') &&
        response.request().method() === 'PUT' &&
        response.ok(),
    );
    await methodDialog.getByRole('button', { name: 'Save', exact: true }).click();
    await saveMethodRes;
    await expect(methodDialog).toBeHidden();
    await expect(page.getByText(methodName)).toBeVisible();

    // Navigate back to #/settings/shipping, expand the zone accordion, and enable the method
    await dashboard.goto('/settings/shipping');
    const zoneAccordionTrigger = page.getByRole('button', { name: new RegExp(zoneTitle) }).first();
    await expect(zoneAccordionTrigger).toBeVisible();
    await zoneAccordionTrigger.click();
    await expect(page.getByText(methodName)).toBeVisible();

    const methodListItem = page.getByRole('listitem').filter({ hasText: methodName }).first();
    await methodListItem.hover();
    const methodSwitch = methodListItem.getByRole('switch').first();
    if ((await methodSwitch.getAttribute('aria-checked')) !== 'true') {
      const enableRes = page.waitForResponse(
        (response) =>
          response.url().includes('/settings') &&
          response.request().method() === 'PUT' &&
          response.ok(),
      );
      await methodSwitch.click();
      await enableRes;
    }

    await dashboard.reload();
    const reloadedZoneTrigger = page.getByRole('button', { name: new RegExp(zoneTitle) }).first();
    await expect(reloadedZoneTrigger).toBeVisible();
    await reloadedZoneTrigger.click();
    await expect(page.getByText(methodName)).toBeVisible();

    // Verify live on Storefront Checkout
    const product = await wpApi.createProduct(
      buildSimpleProductPayload(`E2E Shipping Product ${uniqueId}`, '40.00'),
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

      await storefront.gotoCheckout();
      await expect(guestPage.locator('.kecom-checkout-page')).toBeVisible();

      await fillCheckoutShippingDetails(guestPage, destination, {
        firstName: 'Ship',
        lastName: 'Tester',
        addressLine1: '100 Shipping Rd',
        phone: '+15551002000',
      });

      await expect(guestPage.getByText(methodName)).toBeVisible({ timeout: 15_000 });
      await expect(guestPage.getByText(/14\.50/).first()).toBeVisible();

      const shippingRadio = guestPage.locator('input[name="shipping_method"]').first();
      if (!(await shippingRadio.isChecked())) {
        const selectShipRes = guestPage.waitForResponse(
          (response) => /\/cart(\?|$)/.test(response.url()) && response.request().method() === 'PUT',
          { timeout: 15_000 },
        );
        await shippingRadio.check();
        await selectShipRes;
      }

      await expect(guestPage.getByText(/54\.50/).first()).toBeVisible({ timeout: 15_000 });
      storefront.assertNoRuntimeErrors();
    } finally {
      await stopAndCollectPageCoverage(guestPage, guestCoverage);
      storefront.dispose();
      await guestContext.close();
    }
  });
});
