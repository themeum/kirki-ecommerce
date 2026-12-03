import { e2eEnv } from '../helpers/env';
import { expect, test } from '../helpers/fixtures';
import { snapshotWpOptions, wpCliDeleteOption } from '../helpers/wp-cli';

const ONBOARDING_OPTIONS = [
  'kirki_ecommerce_onboarding_completed_at',
  'kirki_ecommerce_general',
  'kirki_ecommerce_currency',
  'kirki_ecommerce_tax',
  'kirki_ecommerce_setup_checklist',
];

test.describe('Merchant onboarding', () => {
  test('redirects onboarded stores away from #/onboarding and runs wizard when un-onboarded or opted in', async ({
    page,
    dashboard,
    uniqueId,
  }) => {
    await dashboard.goto('/');
    const initialConfig = await dashboard.getConfig();

    if (initialConfig.is_onboarded && !e2eEnv.runOnboarding) {
      await dashboard.goto('/onboarding');
      await expect.poll(() => dashboard.getHashPath()).toBe('/');
      return;
    }

    let restoreOptions: (() => void) | null = null;

    if (initialConfig.is_onboarded && e2eEnv.runOnboarding) {
      restoreOptions = snapshotWpOptions(ONBOARDING_OPTIONS);
      wpCliDeleteOption('kirki_ecommerce_onboarding_completed_at');
    }

    try {
      await dashboard.goto('/onboarding');

      await expect(page.getByText("Let's set up your store")).toBeVisible();
      await page.getByLabel('Store name').fill(`E2E Store ${uniqueId}`);
      await page.getByRole('button', { name: 'Continue' }).click();

      await expect(page.getByText('Where do you sell from?')).toBeVisible();
      await page.getByRole('button', { name: 'Continue' }).click();

      await expect(page.getByText('Setup the essentials')).toBeVisible();
      await page.getByText('No, not yet').click();
      await page.getByRole('button', { name: 'Create Store' }).click();

      await expect(page.getByText('Your store is almost ready')).toBeVisible();
      const goToDashboardButton = page.getByRole('button', { name: 'Go to Dashboard' });
      await expect(goToDashboardButton).toBeEnabled({ timeout: 30_000 });
      await goToDashboardButton.click();

      await expect.poll(() => dashboard.getHashPath()).toBe('/');
    } finally {
      if (restoreOptions) {
        restoreOptions();
      }
    }
  });
});
