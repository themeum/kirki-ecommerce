import {
  buildSimpleProductPayload,
  ensureGuestCheckoutEnabled,
} from '../helpers/storefront-data';
import { expect, test } from '../helpers/storefront-fixtures';

type CountryWithStates = {
  code: string;
  states?: Array<{ id: string | number; code?: string; name: string }>;
};

test.describe('Storefront known bugs (SQA expected-fail regressions)', () => {
  test('rapidly selecting shipping country then state keeps state shipping methods when earlier PUT /cart resolves late', async ({
    page,
    adminApi,
    storefront,
    uniqueId,
  }) => {
    test.fail(
      true,
      'Bug in resources/site/ts/components/checkout.ts: onShippingCountryChange and onShippingStateChange race PUT /cart without aborting or sequence-guarding stale responses.',
    );

    await ensureGuestCheckoutEnabled(adminApi);
    await adminApi.snapshotSettings('shipping');

    const countriesRes = await adminApi.get<CountryWithStates[] | { results?: CountryWithStates[] }>(
      '/countries',
      { limit: -1 },
    );
    const countries = Array.isArray(countriesRes) ? countriesRes : (countriesRes.results ?? []);
    const targetCountry = countries.find((c) => c.code === 'US' && (c.states?.length ?? 0) > 1);
    expect(targetCountry, 'US country with states must exist in /countries').toBeDefined();

    const targetState = targetCountry!.states![0];
    const targetStateId = String(targetState.id);
    const methodName = `E2E State Race Rate ${uniqueId.slice(-4)}`;

    await adminApi.updateSettings('shipping', {
      shipping_zones: [
        {
          id: `e2e-race-zone-${uniqueId}`,
          title: `E2E Race Zone ${uniqueId}`,
          is_enabled: true,
          regions: [
            {
              country: 'US',
              states: [Number(targetState.id) || targetStateId],
            },
          ],
          shipping_methods: [
            {
              id: `e2e-race-method-${uniqueId}`,
              type: 'flat_rate',
              name: methodName,
              is_enabled: true,
              base_amount: '9.00',
              is_taxable: false,
            },
          ],
          shipping_carriers: [],
        },
      ],
    });

    const product = await adminApi.createProduct(
      buildSimpleProductPayload(`E2E Race Bug ${uniqueId}`, '29.00'),
    );

    await storefront.gotoProduct(product.slug);
    const addResponsePromise = page.waitForResponse(
      (response) =>
        response.url().includes('/cart/items') && response.request().method() === 'POST',
    );
    await page.getByRole('button', { name: 'Add to Cart' }).click();
    expect((await addResponsePromise).ok()).toBe(true);

    await storefront.gotoCheckout();
    await expect(page.locator('.kecom-checkout-page')).toBeVisible();

    const countrySelect = page.locator('#shipping-country');
    const stateSelect = page.locator('#shipping-state');

    const initialReset = page.waitForResponse(
      (response) => /\/cart(\?|$)/.test(response.url()) && response.request().method() === 'PUT',
      { timeout: 15_000 },
    );
    await countrySelect.selectOption('GB');
    await initialReset;

    let delayedStaleRequest = false;
    let markStaleIntercepted: () => void = () => {};
    const staleIntercepted = new Promise<void>((resolve) => {
      markStaleIntercepted = resolve;
    });
    let releaseStaleRequest: () => void = () => {};
    const staleGate = new Promise<void>((resolve) => {
      releaseStaleRequest = resolve;
    });

    await page.route((url) => /\/cart(\?|$)/.test(url.toString()), async (route) => {
      if (route.request().method() !== 'PUT') {
        await route.continue();
        return;
      }

      const rawBody = route.request().postData() ?? '';
      let parsed: { shipping_address?: { country?: string; state?: string } } | null = null;
      try {
        parsed = JSON.parse(rawBody) as {
          shipping_address?: { country?: string; state?: string };
        };
      } catch {
        parsed = null;
      }

      if (
        !delayedStaleRequest &&
        parsed?.shipping_address?.country === 'US' &&
        !parsed?.shipping_address?.state
      ) {
        delayedStaleRequest = true;
        const response = await route.fetch();
        markStaleIntercepted();
        await staleGate;
        await route.fulfill({ response });
        return;
      }

      await route.continue();
    });

    try {
      await countrySelect.selectOption('US');
      await staleIntercepted;

      await expect
        .poll(async () => stateSelect.locator(`option[value="${targetStateId}"]`).count(), {
          timeout: 10_000,
        })
        .toBeGreaterThan(0);

      const stateUpdateResponse = page.waitForResponse(
        (response) => /\/cart(\?|$)/.test(response.url()) && response.request().method() === 'PUT',
        { timeout: 15_000 },
      );
      await stateSelect.selectOption(targetStateId);
      await stateUpdateResponse;

      await expect(page.getByText(methodName)).toBeVisible({ timeout: 10_000 });
      expect(delayedStaleRequest).toBe(true);

      const lateCountryResponse = page.waitForResponse(
        (response) => /\/cart(\?|$)/.test(response.url()) && response.request().method() === 'PUT',
        { timeout: 15_000 },
      );
      releaseStaleRequest();
      await lateCountryResponse;
      await page.waitForTimeout(250);

      await expect(
        page.getByText(methodName),
        'A late response from the earlier country-change PUT /cart must not overwrite shipping methods loaded for the selected state.',
      ).toBeVisible({ timeout: 2_000 });
    } finally {
      releaseStaleRequest();
      await page.unrouteAll({ behavior: 'ignoreErrors' });
    }
  });
});
