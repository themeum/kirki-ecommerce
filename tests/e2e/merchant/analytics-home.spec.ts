import { expect, test } from '../helpers/fixtures';
import {
  buildSimpleProductPayload,
  resolveStoreDestination,
  seedManualOrder,
} from '../helpers/storefront-data';
import { snapshotWpOptions } from '../helpers/wp-cli';

type SetupChecklistStep = {
  id: string;
  is_completed: boolean;
  is_preconfigured: boolean;
  has_data: boolean;
};

test.describe('Merchant Home KPIs and Analytics reports', () => {
  test('renders live store metrics on Home and Analytics after seeding a paid completed order', async ({
    page,
    dashboard,
    wpApi,
    uniqueId,
  }) => {
    const restoreSetupChecklist = snapshotWpOptions(['kirki_ecommerce_setup_checklist']);
    wpApi.registerCleanup('restore setup checklist option', async () => {
      restoreSetupChecklist();
    });

    const destination = await resolveStoreDestination(wpApi);

    const product = await wpApi.createProduct(
      buildSimpleProductPayload(`E2E Analytics Product ${uniqueId}`, '85.00'),
    );
    const productDetail = await wpApi.get<{ variants?: Array<{ id: number }> }>(
      `/products/${product.id}`,
    );
    const variantId = productDetail.variants?.[0]?.id;
    expect(variantId).toBeGreaterThan(0);

    const customer = await wpApi.createCustomer({
      first_name: 'Ada',
      last_name: `Analytics-${uniqueId.slice(-4)}`,
      email: `analytics-${uniqueId}@example.com`,
      phone: '+15556667777',
      accepts_marketing: false,
      create_wordpress_user: false,
      addresses: [],
      tags: [],
    });

    const offlinePayment = await wpApi.createOfflinePayment({
      name: `E2E Analytics Pay ${uniqueId.slice(-4)}`,
    });

    const order = await seedManualOrder(wpApi, {
      productId: product.id,
      variantId: variantId!,
      customerId: customer.id,
      firstName: 'Ada',
      lastName: `Analytics-${uniqueId.slice(-4)}`,
      email: customer.email,
      destination,
    });

    await wpApi.patch(`/orders/${order.id}/action`, {
      action: 'mark-as-paid',
      payment_provider: offlinePayment.id,
    });
    await wpApi.patch(`/orders/${order.id}/action`, { action: 'mark-as-processing' });
    await wpApi.patch(`/orders/${order.id}/action`, { action: 'mark-as-shipped' });
    await wpApi.patch(`/orders/${order.id}/action`, { action: 'mark-as-delivered' });

    // Confirm any remaining preconfigured setup steps so Home renders the live KPI dashboard
    const checklist = await wpApi.get<{ steps?: SetupChecklistStep[] }>('/setup-checklist');
    for (const step of checklist.steps ?? []) {
      if (!step.is_completed && (step.id === 'shipping' || step.id === 'tax')) {
        await wpApi.post(`/setup-checklist/${step.id}/complete`, {});
      }
    }

    // 1. Home dashboard (#/) loads /dashboard/overview + KPI metrics and renders live cards
    const overviewResponsePromise = page.waitForResponse(
      (response) =>
        response.url().includes('/dashboard/overview') && response.request().method() === 'GET',
      { timeout: 15_000 },
    );
    const homeKpisResponsePromise = page.waitForResponse(
      (response) =>
        response.url().includes('/analytics/metrics/kpis') && response.request().method() === 'GET',
      { timeout: 15_000 },
    );

    await dashboard.goto('/');
    await dashboard.reload();

    const [overviewResponse, homeKpisResponse] = await Promise.all([
      overviewResponsePromise,
      homeKpisResponsePromise,
    ]);
    expect(overviewResponse.ok()).toBe(true);
    expect(homeKpisResponse.ok()).toBe(true);

    await expect(page.getByTestId('home-section-key_numbers')).toBeVisible({ timeout: 15_000 });
    await expect(page.getByTestId('home-section-recent_orders')).toBeVisible({ timeout: 15_000 });

    // 2. Analytics (#/analytics) loads live metrics endpoints cleanly without runtime errors
    const analyticsMetricResponses: number[] = [];
    const onResponse = (response: { url: () => string; status: () => number }) => {
      if (response.url().includes('/analytics/metrics/')) {
        analyticsMetricResponses.push(response.status());
      }
    };
    page.on('response', onResponse);

    try {
      await dashboard.goto('/analytics');
      await expect(page.getByText('Analytics', { exact: true }).first()).toBeVisible({
        timeout: 15_000,
      });
      await expect
        .poll(() => analyticsMetricResponses.length, { timeout: 15_000 })
        .toBeGreaterThan(0);
      expect(analyticsMetricResponses.every((status) => status >= 200 && status < 300)).toBe(true);
    } finally {
      page.off('response', onResponse);
    }
  });
});
