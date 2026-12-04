import { expect, test } from '../helpers/fixtures';
import {
  buildSimpleProductPayload,
  resolveStoreDestination,
  seedManualOrder,
} from '../helpers/storefront-data';

test.describe('Merchant known bugs (SQA expected-fail regressions)', () => {
  test('deleting a product from Edit Product does not trigger a 404 GET /products/:id', async ({
    page,
    dashboard,
    wpApi,
    uniqueId,
  }) => {
    test.fail(
      true,
      'Bug in resources/app/features/products/services/product.ts: useDeleteProductMutation invalidates productKeys.details() before Edit Product unmounts, triggering a 404 GET /products/:id.',
    );

    const product = await wpApi.createProduct(
      buildSimpleProductPayload(`E2E Delete Bug ${uniqueId}`, '19.00'),
    );

    const notFoundDetailRequests: string[] = [];
    const onResponse = (response: {
      url: () => string;
      status: () => number;
      request: () => { method: () => string };
    }) => {
      if (
        response.request().method() === 'GET' &&
        response.url().includes(`/products/${product.id}`) &&
        response.status() === 404
      ) {
        notFoundDetailRequests.push(`${response.status()} ${response.url()}`);
      }
    };

    page.on('response', onResponse);

    try {
      await dashboard.goto(`/products/${product.id}`);
      await expect(page.getByText('Edit Product')).toBeVisible();

      await page.getByRole('button', { name: 'More options' }).click();
      await page.getByRole('menuitem', { name: 'Delete permanently' }).click();

      const confirmDialog = page.getByRole('dialog');
      await expect(confirmDialog).toBeVisible();
      await confirmDialog.getByRole('button', { name: 'Delete permanently' }).click();

      await expect.poll(() => dashboard.getHashPath()).toBe('/products');
      await page.waitForTimeout(500);

      expect(
        notFoundDetailRequests,
        'Deleting a product from Edit Product must not refetch the deleted product detail and return 404.',
      ).toEqual([]);
      dashboard.assertNoRuntimeErrors();
    } finally {
      page.off('response', onResponse);
    }
  });

  test('Coupon Code label is associated with its input via htmlFor/id and focuses it on click', async ({
    page,
    dashboard,
  }) => {
    test.fail(
      true,
      'Bug in resources/app/features/coupons/components/fields/coupon-code-field.tsx: FieldLabel htmlFor="coupon-code" lacks matching id="coupon-code" on Input.',
    );

    await dashboard.goto('/coupons/create');
    await expect(page.getByText('New Coupon')).toBeVisible();

    const couponCodeInput = page.getByLabel('Coupon Code', { exact: true });
    await expect(couponCodeInput, 'Coupon Code label must programmatically associate with its input').toBeVisible({
      timeout: 3_000,
    });

    await page.locator('label[for="coupon-code"]').click();
    await expect(couponCodeInput).toBeFocused();
  });

  test('Order Details renders cleanly after a refund is recorded on the order', async ({
    page,
    dashboard,
    wpApi,
    uniqueId,
  }) => {
    test.fail(
      true,
      'Bug in OrderResource / OrderSchema: GET /orders/:id fails Zod API response validation ("API response validation failed") and renders "Something went wrong" after POST /orders/:id/refunds records a refund.',
    );

    const product = await wpApi.createProduct(
      buildSimpleProductPayload(`E2E Refund Bug ${uniqueId}`, '40.00'),
    );
    const productDetail = await wpApi.get<{ variants?: Array<{ id: number }> }>(
      `/products/${product.id}`,
    );
    const variantId = productDetail.variants?.[0]?.id;
    expect(variantId).toBeGreaterThan(0);

    const customer = await wpApi.createCustomer({
      first_name: 'Refund',
      last_name: `Tester-${uniqueId.slice(-4)}`,
      email: `refund-${uniqueId}@example.com`,
      phone: '+15551112222',
      accepts_marketing: false,
      create_wordpress_user: false,
      addresses: [],
      tags: [],
    });

    const offlinePayment = await wpApi.createOfflinePayment({
      name: `E2E Refund COD ${uniqueId}`,
    });

    const destination = await resolveStoreDestination(wpApi);
    const order = await seedManualOrder(wpApi, {
      productId: product.id,
      variantId: variantId!,
      customerId: customer.id,
      firstName: 'Refund',
      lastName: `Tester-${uniqueId.slice(-4)}`,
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

    await wpApi.post(`/orders/${order.id}/refunds`, {
      invoiced_amount: 10,
      reason: `E2E refund regression ${uniqueId}`,
    });

    await dashboard.goto(`/orders/${order.id}`);
    await expect(
      page.getByText(order.order_number).first(),
      'Merchant Order Details must render the order after a refund is recorded without API response validation failure.',
    ).toBeVisible({ timeout: 5_000 });
    await expect(page.getByText('API response validation failed')).toHaveCount(0);
  });
});
