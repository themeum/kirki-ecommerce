import { startPageCoverage, stopAndCollectPageCoverage } from '../helpers/coverage';
import { e2eEnv } from '../helpers/env';
import { expect, test } from '../helpers/fixtures';
import { StorefrontHelper } from '../helpers/storefront';
import { buildSimpleProductPayload } from '../helpers/storefront-data';

type CurrencyEntry = {
  id: number;
  code: string;
  symbol?: string;
  exchange_rate?: number | string;
  is_base?: boolean;
};

type CurrenciesResponse = CurrencyEntry[] | { results?: CurrencyEntry[] };

test.describe('Merchant multi-currency settings and storefront currency switcher', () => {
  test('adds a secondary currency with exchange rate in UI and verifies converted prices via [kecom_currency_switcher]', async ({
    browser,
    page,
    dashboard,
    wpApi,
    uniqueId,
  }) => {
    test.fail(
      true,
      'Bug in resources/app/features/settings/multi-currency/: add-currency-dialog.tsx nests <h6> inside DialogTitle <h2> and available-currency-list.tsx renders list children without unique key prop, emitting React console errors.',
    );
    test.setTimeout(120_000);

    await wpApi.snapshotSettings('currency');

    const initialCurrenciesRes = await wpApi.get<CurrenciesResponse>('/currencies', { limit: -1 });
    const initialCurrencies = Array.isArray(initialCurrenciesRes)
      ? initialCurrenciesRes
      : (initialCurrenciesRes.results ?? []);
    const existingCodes = new Set(initialCurrencies.map((c) => c.code));

    const targetCode = !existingCodes.has('EUR')
      ? 'EUR'
      : !existingCodes.has('GBP')
        ? 'GBP'
        : 'CAD';

    await dashboard.goto('/settings/currency');
    await expect(page.getByText('Currency Management')).toBeVisible();

    const managementCard = page.locator('[data-search-id="currency.management"]');
    await managementCard.locator('button').first().click();

    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();
    await dialog.getByPlaceholder(/Search/i).fill(targetCode);
    await dialog.getByRole('checkbox', { name: new RegExp(`\\b${targetCode}\\b`) }).first().click();
    await dialog.getByRole('button', { name: 'Next', exact: true }).click();

    const rateInput = dialog.getByLabel(`Exchange rate for ${targetCode}`);
    await expect(rateInput).toBeVisible();
    await rateInput.fill('2');

    const createCurrencyRes = page.waitForResponse(
      (response) =>
        response.url().includes('/currencies') &&
        response.request().method() === 'POST' &&
        response.ok(),
    );
    await dialog.getByRole('button', { name: 'Save', exact: true }).click();
    await createCurrencyRes;
    await expect(dialog).toBeHidden();

    // If the floating bar Save button appears for currency settings, click it too
    const floatingSave = page.getByRole('button', { name: 'Save', exact: true });
    if (await floatingSave.isVisible({ timeout: 1_500 }).catch(() => false)) {
      await floatingSave.click();
    }

    const afterCurrenciesRes = await wpApi.get<CurrenciesResponse>('/currencies', { limit: -1 });
    const afterCurrencies = Array.isArray(afterCurrenciesRes)
      ? afterCurrenciesRes
      : (afterCurrenciesRes.results ?? []);
    const createdCurrency = afterCurrencies.find((c) => c.code === targetCode);
    expect(createdCurrency, `Currency ${targetCode} must exist after saving`).toBeDefined();
    expect(Number(createdCurrency!.exchange_rate)).toBe(2);

    wpApi.registerCleanup(`delete currency ${createdCurrency!.id}`, async () => {
      await wpApi.delete(`/currencies/${createdCurrency!.id}`);
    });

    await dashboard.reload();
    await expect(page.getByText(targetCode).first()).toBeVisible();

    // Seed product ($50 base) and ephemeral shortcode page with [kecom_currency_switcher]
    const product = await wpApi.createProduct(
      buildSimpleProductPayload(`E2E MultiCurrency Product ${uniqueId}`, '50.00'),
    );

    const switcherPage = await wpApi.createWpPage({
      title: `E2E Currency Switcher ${uniqueId}`,
      content: '[kecom_currency_switcher]',
    });

    const guestContext = await browser.newContext({
      baseURL: e2eEnv.wpUrl,
      viewport: { width: 1440, height: 900 },
      storageState: { cookies: [], origins: [] },
    });
    const guestPage = await guestContext.newPage();
    const guestCoverage = await startPageCoverage(guestPage);
    const storefront = new StorefrontHelper(guestPage, wpApi);

    try {
      await storefront.gotoUrl(switcherPage.link);
      const switcher = guestPage.locator('.kecom-currency-switcher');
      await expect(switcher).toBeVisible({ timeout: 15_000 });

      await switcher.locator('.kecom-dropdown-trigger').click();
      const targetOption = switcher.locator('.kecom-dropdown-item', { hasText: targetCode }).first();
      await expect(targetOption).toBeVisible();

      const reloadPromise = guestPage.waitForEvent('load', { timeout: 15_000 });
      await targetOption.click();
      await reloadPromise;
      await storefront.waitForReady();

      await expect(guestPage.locator('.kecom-currency-switcher .kecom-dropdown-label')).toHaveText(
        targetCode,
      );

      // Navigate to the seeded product ($50 * rate 2 = 100) and verify converted price
      await storefront.gotoProduct(product.slug);
      await expect(guestPage.getByText(/100\.00|100/).first()).toBeVisible();
      storefront.assertNoRuntimeErrors();
    } finally {
      await stopAndCollectPageCoverage(guestPage, guestCoverage);
      storefront.dispose();
      await guestContext.close();
    }

    dashboard.assertNoRuntimeErrors();
  });
});
