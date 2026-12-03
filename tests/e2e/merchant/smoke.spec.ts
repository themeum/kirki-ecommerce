import { expect, test } from '../helpers/fixtures';

const MERCHANT_ROUTES = [
  '/',
  '/products',
  '/variants/bulk',
  '/inventory',
  '/coupons',
  '/orders',
  '/analytics',
  '/collections',
  '/tags',
  '/categories',
  '/brands',
  '/customers',
  '/customers/groups',
  '/settings/general',
  '/settings/products',
  '/settings/payments',
  '/settings/shipping',
  '/settings/currency',
  '/settings/tax',
  '/settings/email',
  '/settings/checkout',
  '/settings/essentials',
  '/settings/advanced',
  '/settings/legal',
] as const;

test.describe('Merchant dashboard route smoke', () => {
  test('all top-level routes render cleanly without runtime errors', async ({ page, dashboard }) => {
    await dashboard.goto('/');
    const config = await dashboard.getConfig();

    expect(
      config.is_onboarded,
      'Store is not onboarded yet. Run onboarding.spec.ts first or complete store onboarding.',
    ).toBe(true);

    for (const route of MERCHANT_ROUTES) {
      await test.step(`load ${route}`, async () => {
        await dashboard.goto(route);

        await expect(page.locator('[data-not-found="true"]')).toHaveCount(0);

        const currentPath = await dashboard.getHashPath();
        expect(currentPath.startsWith('/onboarding')).toBe(false);

        await expect(page.locator('#kirki-ecommerce-root')).not.toBeEmpty();
        dashboard.assertNoRuntimeErrors();
      });
    }
  });
});
