import { expect, test } from '../helpers/fixtures';
import {
  buildSimpleProductPayload,
  resolveStoreDestination,
  seedManualOrder,
} from '../helpers/storefront-data';
import { snapshotWpOptions, wpCliEval } from '../helpers/wp-cli';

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

  test('renders product-level fallback thumbnail in Home Restock soon card for low-stock variants without variant media', async ({
    page,
    dashboard,
    wpApi,
    uniqueId,
  }) => {
    const restoreSetupChecklist = snapshotWpOptions(['kirki_ecommerce_setup_checklist']);
    wpApi.registerCleanup('restore setup checklist option', async () => {
      restoreSetupChecklist();
    });

    const uploadedImage = await wpApi.uploadTestImage(`e2e-low-stock-${uniqueId}.png`);
    const productTitle = `E2E Low Stock Thumb ${uniqueId}`;

    await wpApi.createProduct({
      title: productTitle,
      status: 'published',
      has_variants: false,
      media: [uploadedImage.id],
      variants: [
        {
          name: '',
          base_price: '29.00',
          in_stock: true,
          is_visible: true,
          is_physical_product: true,
          is_default: true,
          charge_taxes: false,
          allow_back_order: false,
          track_inventory: true,
          available_quantity: 1,
          low_stock_threshold: 5,
          committed_quantity: 0,
          media: null,
          attribute_values: [],
        },
      ],
    });

    const checklist = await wpApi.get<{ steps?: SetupChecklistStep[] }>('/setup-checklist');
    for (const step of checklist.steps ?? []) {
      if (!step.is_completed && (step.id === 'shipping' || step.id === 'tax')) {
        await wpApi.post(`/setup-checklist/${step.id}/complete`, {});
      }
    }

    const attentionResponsePromise = page.waitForResponse(
      (response) =>
        response.url().includes('/dashboard/attention') && response.request().method() === 'GET',
      { timeout: 15_000 },
    );

    await dashboard.goto('/');
    await dashboard.reload();

    const attentionResponse = await attentionResponsePromise;
    expect(attentionResponse.ok()).toBe(true);

    const attentionPayload = (await attentionResponse.json()) as {
      data?: {
        low_stock?: {
          items?: Array<{
            product_name?: string;
            image?: string | { url?: string } | null;
          }>;
        };
      };
    };

    const lowStockEntry = attentionPayload.data?.low_stock?.items?.find(
      (item) => item.product_name === productTitle,
    );
    expect(
      lowStockEntry,
      `Low-stock attention payload must include "${productTitle}"`,
    ).toBeDefined();
    expect(
      lowStockEntry?.image,
      'Low-stock item must fall back to parent product media using uppercase ->ID',
    ).toBeTruthy();

    // Enable the Restock soon section via Customize home if hidden by default
    const restockSection = page.getByTestId('home-section-restock_soon');
    let enabledRestockForTest = false;
    if ((await restockSection.count()) === 0) {
      await page.getByRole('button', { name: 'Customize home' }).click();
      const customizeDialog = page.getByRole('dialog', { name: 'Customize home' });
      await expect(customizeDialog).toBeVisible();
      await customizeDialog.getByRole('checkbox', { name: 'Restock soon' }).click();
      await page.keyboard.press('Escape');
      enabledRestockForTest = true;
    }

    try {
      await expect(restockSection).toBeVisible({ timeout: 15_000 });
      await expect(restockSection.getByText(productTitle, { exact: true }).first()).toBeVisible({
        timeout: 15_000,
      });

      const thumbnail = restockSection.locator(`img[alt="${productTitle}"]`).first();
      await expect(thumbnail).toBeVisible({ timeout: 15_000 });
      const imgSrc = await thumbnail.getAttribute('src');
      expect(imgSrc).toBeTruthy();
      await expect
        .poll(async () =>
          thumbnail.evaluate((img: HTMLImageElement) => img.complete && img.naturalWidth > 0),
        )
        .toBe(true);
    } finally {
      if (enabledRestockForTest) {
        await page.getByRole('button', { name: 'Customize home' }).click();
        const customizeDialog = page.getByRole('dialog', { name: 'Customize home' });
        await expect(customizeDialog).toBeVisible();
        await customizeDialog.getByRole('checkbox', { name: 'Restock soon' }).click();
        await page.keyboard.press('Escape');
      }
    }
  });

  test('formats negative currency amounts with minus sign before the currency symbol on Analytics', async ({
    page,
    dashboard,
    wpApi,
    uniqueId,
  }) => {
    const destination = await resolveStoreDestination(wpApi);

    const product = await wpApi.createProduct(
      buildSimpleProductPayload(`E2E Neg Currency ${uniqueId}`, '30.00'),
    );
    const productDetail = await wpApi.get<{ variants?: Array<{ id: number }> }>(
      `/products/${product.id}`,
    );
    const variantId = productDetail.variants?.[0]?.id;
    expect(variantId).toBeGreaterThan(0);

    const customer = await wpApi.createCustomer({
      first_name: 'Neg',
      last_name: `Formatter-${uniqueId.slice(-4)}`,
      email: `neg-currency-${uniqueId}@example.com`,
      phone: '+15558009000',
      accepts_marketing: false,
      create_wordpress_user: false,
      addresses: [],
      tags: [],
    });

    const offlinePayment = await wpApi.createOfflinePayment({
      name: `E2E Neg COD ${uniqueId.slice(-4)}`,
    });

    const order = await seedManualOrder(wpApi, {
      productId: product.id,
      variantId: variantId!,
      customerId: customer.id,
      firstName: 'Neg',
      lastName: `Formatter-${uniqueId.slice(-4)}`,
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

    const refundedOrder = await wpApi.post<{ refunds?: Array<{ id: number }> }>(
      `/orders/${order.id}/refunds`,
      {
        invoiced_amount: 30,
        reason: `E2E negative currency check ${uniqueId}`,
      },
    );
    const refundId = refundedOrder.refunds?.[0]?.id;
    expect(refundId).toBeGreaterThan(0);

    await wpApi.put(`/orders/${order.id}/refunds/${refundId}`, {
      invoiced_amount: 30,
      status: 'completed',
    });

    // Isolate the refund onto an otherwise-empty historical date so net_sales is strictly negative (-$30.00)
    wpCliEval(
      `global $wpdb; ` +
        `$wpdb->update($wpdb->prefix . 'kirki_ecommerce_orders', ['created_at' => '2026-01-10 12:00:00', 'paid_at' => '2026-01-10 12:00:00'], ['id' => ${order.id}]); ` +
        `$wpdb->update($wpdb->prefix . 'kirki_ecommerce_refunds', ['created_at' => '2026-01-15 12:00:00', 'updated_at' => '2026-01-15 12:00:00'], ['id' => ${refundId}]);`,
    );

    const breakdownResponsePromise = page.waitForResponse(
      (response) =>
        response.url().includes('/analytics/metrics/total_sales_breakdown') &&
        response.request().method() === 'GET',
      { timeout: 15_000 },
    );

    await dashboard.goto('/analytics?range=custom&from=2026-01-15&to=2026-01-15&compare=none');

    const breakdownResponse = await breakdownResponsePromise;
    expect(breakdownResponse.ok()).toBe(true);

    const breakdownJson = (await breakdownResponse.json()) as {
      data?: {
        data?: {
          rows?: Array<{
            key?: string;
            current_money_object?: { display?: string; short_display?: string };
          }>;
        };
      };
    };

    const netSalesRowData = breakdownJson.data?.data?.rows?.find((row) => row.key === 'net_sales');
    const netSalesDisplay = netSalesRowData?.current_money_object?.display ?? '';
    const netSalesShortDisplay = netSalesRowData?.current_money_object?.short_display ?? '';
    expect(
      netSalesDisplay,
      'Negative net_sales display must place minus before currency symbol',
    ).toMatch(/^-[^\d\s]+\d/);
    expect(netSalesDisplay).not.toMatch(/^[^\d\s]+-/);
    expect(
      netSalesShortDisplay,
      'Negative net_sales short_display must place minus before currency symbol',
    ).toMatch(/^-[^\d\s]+\d/);

    const netSalesRow = page.getByTestId('breakdown-row-net_sales');
    await expect(netSalesRow).toBeVisible({ timeout: 15_000 });
    await expect(netSalesRow).toContainText(netSalesDisplay);
  });
});
