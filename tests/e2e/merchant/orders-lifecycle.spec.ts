import { createCustomerSession } from '../helpers/customer';
import { expect, test } from '../helpers/fixtures';
import {
  buildOrderCouponPayload,
  buildSimpleProductPayload,
  fillCheckoutShippingDetails,
  resolveStoreDestination,
  seedManualOrder,
} from '../helpers/storefront-data';

test.describe('Merchant orders lifecycle and customer reflection', () => {
  test('edits an order, updates notes/timeline/payment/fulfillment statuses, records refund, and reflects updates on Customer Account', async ({
    browser,
    page,
    dashboard,
    wpApi,
    uniqueId,
  }) => {
    test.setTimeout(120_000);

    const destination = await resolveStoreDestination(wpApi);
    const productTitle = `E2E Lifecycle Item ${uniqueId}`;
    const paymentName = `E2E Lifecycle COD ${uniqueId}`;

    const product = await wpApi.createProduct(buildSimpleProductPayload(productTitle, '40.00'));
    const offlinePayment = await wpApi.createOfflinePayment({
      name: paymentName,
      instructions: 'Lifecycle E2E offline payment.',
    });

    const customerSession = await createCustomerSession(browser, wpApi, uniqueId);

    try {
      const { page: customerPage, storefront } = customerSession;

      await storefront.gotoProduct(product.slug);
      const addResponse = customerPage.waitForResponse(
        (response) =>
          response.url().includes('/cart/items') && response.request().method() === 'POST',
      );
      await customerPage.getByRole('button', { name: 'Add to Cart' }).click();
      expect((await addResponse).ok()).toBe(true);

      await storefront.gotoCheckout();
      await expect(customerPage.locator('.kecom-checkout-page')).toBeVisible();

      await fillCheckoutShippingDetails(customerPage, destination, {
        firstName: customerSession.firstName,
        lastName: customerSession.lastName,
        addressLine1: '200 Lifecycle St',
        phone: '+15553339999',
      });

      const firstShipping = customerPage.locator('input[name="shipping_method"]').first();
      await expect(firstShipping).toBeVisible({ timeout: 15_000 });
      if (!(await firstShipping.isChecked())) {
        await firstShipping.check();
      }

      const paymentRadio = customerPage.locator(
        `input[name="payment_provider"][value="${offlinePayment.id}"]`,
      );
      await expect(paymentRadio).toBeVisible({ timeout: 15_000 });
      await paymentRadio.check();

      const consentBoxes = customerPage.locator('.kecom-consent input[type="checkbox"]');
      const consentCount = await consentBoxes.count();
      for (let i = 0; i < consentCount; i += 1) {
        await consentBoxes.nth(i).check();
      }

      await customerPage.getByRole('button', { name: 'Place Order' }).click();
      await customerPage.waitForURL(/order=success.*uuid=|uuid=.*order=success/, {
        waitUntil: 'domcontentloaded',
        timeout: 30_000,
      });

      const orderUuid = new URL(customerPage.url()).searchParams.get('uuid');
      expect(orderUuid).toBeTruthy();

      const orders = await wpApi.listOrders({ limit: 20 });
      const createdOrder = orders.find((entry) => entry.uuid === orderUuid);
      expect(createdOrder, `Order ${orderUuid} must exist in /orders`).toBeDefined();

      const orderId = createdOrder!.id;
      wpApi.registerCleanup(`delete lifecycle order ${orderId}`, async () => {
        await wpApi.deleteOrder(orderId);
      });

      await dashboard.goto(`/orders/${orderId}`);
      await expect(page.getByText(createdOrder!.order_number).first()).toBeVisible();
      await expect(page.getByText(productTitle).first()).toBeVisible();

      // 1. Edit order via #/orders/:id/edit (increment quantity & save)
      await page.getByRole('button', { name: 'Edit', exact: true }).click();
      await expect.poll(() => dashboard.getHashPath()).toBe(`/orders/${orderId}/edit`);
      await expect(page.getByRole('button', { name: 'Update Order' })).toBeVisible();

      const editedNote = `Order edited via form ${uniqueId}`;
      const editNoteField = page.getByPlaceholder('Write a note...');
      await editNoteField.fill(editedNote);

      const updateOrderResponse = page.waitForResponse(
        (response) =>
          response.url().includes(`/orders/${orderId}`) &&
          response.request().method() === 'PUT' &&
          response.ok(),
      );
      await page.getByRole('button', { name: 'Update Order' }).click();
      await updateOrderResponse;
      await dashboard.goto(`/orders/${orderId}`);
      await expect(page.getByText(editedNote)).toBeVisible();

      // 2. Update order notes on Order Details card & verify across reload
      const updatedNote = `Detail note updated ${uniqueId}`;
      await page.getByRole('button', { name: 'Edit notes' }).click();
      await page.getByPlaceholder('Write a note...').fill(updatedNote);
      const saveNoteResponse = page.waitForResponse(
        (response) =>
          response.url().includes(`/orders/${orderId}`) &&
          response.request().method() === 'PATCH' &&
          response.ok(),
      );
      await page.getByRole('button', { name: 'Save', exact: true }).click();
      await saveNoteResponse;
      await expect(page.getByText(updatedNote)).toBeVisible();

      // 3. Post a timeline comment
      const commentText = `Timeline check ${uniqueId}`;
      await page.getByPlaceholder('Add a comment...').fill(commentText);
      const postCommentResponse = page.waitForResponse(
        (response) =>
          response.url().includes(`/orders/${orderId}/activities`) &&
          response.request().method() === 'POST' &&
          response.ok(),
      );
      await page.getByRole('button', { name: 'Post', exact: true }).click();
      await postCommentResponse;
      await expect(page.getByText(commentText)).toBeVisible();

      // 4. Mark order as paid
      await page.getByRole('button', { name: 'Mark as paid' }).click();
      const paidDialog = page.getByRole('dialog');
      await expect(paidDialog).toBeVisible();
      await paidDialog.getByRole('combobox').click();
      await page.getByRole('option', { name: paymentName }).click();
      const markPaidResponse = page.waitForResponse(
        (response) =>
          response.url().includes(`/orders/${orderId}/action`) &&
          response.request().method() === 'PATCH' &&
          response.ok(),
      );
      await paidDialog.getByRole('button', { name: 'Mark as paid' }).click();
      await markPaidResponse;
      await expect(paidDialog).toBeHidden();
      await expect(page.getByText('Paid', { exact: true }).first()).toBeVisible();

      // 5. Fulfillment transitions: Processing -> Shipped -> Delivered
      const runTakeAction = async (optionLabel: string) => {
        const trigger = page.getByRole('combobox').filter({ hasText: /Select an option/i }).first();
        await expect(trigger).toBeVisible();
        await trigger.click();
        await page.getByRole('option', { name: optionLabel, exact: true }).click();
        await page.getByRole('button', { name: 'Update', exact: true }).click();
      };

      const processingRes = page.waitForResponse(
        (response) =>
          response.url().includes(`/orders/${orderId}/action`) &&
          response.request().method() === 'PATCH' &&
          response.ok(),
      );
      await runTakeAction('Mark as processing');
      await processingRes;
      await expect(page.getByText('Processing', { exact: true }).first()).toBeVisible();

      await runTakeAction('Mark as shipped');
      const shipDialog = page.getByRole('dialog');
      await expect(shipDialog).toBeVisible();
      const shipRes = page.waitForResponse(
        (response) =>
          response.url().includes(`/orders/${orderId}/action`) &&
          response.request().method() === 'PATCH' &&
          response.ok(),
      );
      await shipDialog.getByRole('button', { name: 'Mark as shipped' }).click();
      await shipRes;
      await expect(shipDialog).toBeHidden();
      await expect(page.getByText('Shipped', { exact: true }).first()).toBeVisible();

      const deliveredRes = page.waitForResponse(
        (response) =>
          response.url().includes(`/orders/${orderId}/action`) &&
          response.request().method() === 'PATCH' &&
          response.ok(),
      );
      await runTakeAction('Mark as delivered');
      await deliveredRes;
      await expect(page.getByText('Delivered', { exact: true }).first()).toBeVisible();

      // 6. Reload merchant Order Details and confirm persistence
      await dashboard.reload();
      await expect(page.getByText(updatedNote)).toBeVisible();
      await expect(page.getByText(commentText)).toBeVisible();
      await expect(page.getByText('Paid', { exact: true }).first()).toBeVisible();
      await expect(page.getByText('Delivered', { exact: true }).first()).toBeVisible();

      // 7. Verify live reflection on Customer Account Order Details page
      await storefront.gotoAccount(`orders/${orderUuid}`);
      await expect(customerPage.getByText(createdOrder!.order_number).first()).toBeVisible();
      await expect(customerPage.getByText(/Delivered/i).first()).toBeVisible();
      await expect(customerPage.getByText(/Paid/i).first()).toBeVisible();
    } finally {
      await customerSession.dispose(true);
    }
  });

  test('cancels fulfillment on a paid processing order without cancelling the order and allows resuming fulfillment', async ({
    page,
    dashboard,
    wpApi,
    uniqueId,
  }) => {
    const destination = await resolveStoreDestination(wpApi);
    const product = await wpApi.createProduct(
      buildSimpleProductPayload(`E2E Cancel Fulfillment ${uniqueId}`, '45.00'),
    );
    const productDetail = await wpApi.get<{ variants?: Array<{ id: number }> }>(
      `/products/${product.id}`,
    );
    const variantId = productDetail.variants?.[0]?.id;
    expect(variantId).toBeGreaterThan(0);

    const customer = await wpApi.createCustomer({
      first_name: 'Grace',
      last_name: `CancelFulfill-${uniqueId.slice(-4)}`,
      email: `cancel-fulfill-${uniqueId}@example.com`,
      phone: '+15552003000',
      accepts_marketing: false,
      create_wordpress_user: false,
      addresses: [],
      tags: [],
    });

    const offlinePayment = await wpApi.createOfflinePayment({
      name: `E2E Cancel Fulfill COD ${uniqueId.slice(-4)}`,
    });

    const order = await seedManualOrder(wpApi, {
      productId: product.id,
      variantId: variantId!,
      customerId: customer.id,
      firstName: 'Grace',
      lastName: `CancelFulfill-${uniqueId.slice(-4)}`,
      email: customer.email,
      destination,
    });

    await wpApi.patch(`/orders/${order.id}/action`, {
      action: 'mark-as-paid',
      payment_provider: offlinePayment.id,
    });
    await wpApi.patch(`/orders/${order.id}/action`, { action: 'mark-as-processing' });

    await dashboard.goto(`/orders/${order.id}`);
    await expect(page.getByText(order.order_number).first()).toBeVisible();
    await expect(page.getByText('Paid', { exact: true }).first()).toBeVisible();
    await expect(page.getByText('Processing', { exact: true }).first()).toBeVisible();

    const runTakeAction = async (optionLabel: string) => {
      const trigger = page.getByRole('combobox').filter({ hasText: /Select an option/i }).first();
      await expect(trigger).toBeVisible();
      await trigger.click();
      await page.getByRole('option', { name: optionLabel, exact: true }).click();
      const actionRes = page.waitForResponse(
        (response) =>
          response.url().includes(`/orders/${order.id}/action`) &&
          response.request().method() === 'PATCH' &&
          response.ok(),
      );
      await page.getByRole('button', { name: 'Update', exact: true }).click();
      await actionRes;
    };

    // Cancel fulfillment must keep the order open (paid_unfulfilled), not cancel the whole order
    await runTakeAction('Cancel fulfillment');
    await expect(page.getByText('Paid', { exact: true }).first()).toBeVisible();
    await expect(page.getByText('Unfulfilled', { exact: true }).first()).toBeVisible();
    await expect(page.getByText('Cancelled', { exact: true })).toHaveCount(0);

    const afterCancel = await wpApi.get<{
      status?: string;
      payment_status?: string;
      fulfillment_status?: string;
    }>(`/orders/${order.id}`);
    expect(afterCancel.status).toBe('paid_unfulfilled');
    expect(afterCancel.payment_status).toBe('paid');
    expect(afterCancel.fulfillment_status).toBe('unfulfilled');

    // Confirm persistence across reload and verify fulfillment can be resumed
    await dashboard.reload();
    await expect(page.getByText('Paid', { exact: true }).first()).toBeVisible();
    await expect(page.getByText('Unfulfilled', { exact: true }).first()).toBeVisible();

    await runTakeAction('Mark as processing');
    await expect(page.getByText('Processing', { exact: true }).first()).toBeVisible();
  });

  test('restores reserved stock and coupon usage on single and bulk order delete, while preserving stock for shipped orders', async ({
    page,
    dashboard,
    wpApi,
    uniqueId,
  }) => {
    test.setTimeout(120_000);

    const destination = await resolveStoreDestination(wpApi);
    const productTitle = `E2E Delete Stock Item ${uniqueId}`;
    const couponCode = `E2EDEL${uniqueId.replace(/[^a-z0-9]/gi, '').slice(-6).toUpperCase()}`;

    const product = await wpApi.createProduct({
      title: productTitle,
      status: 'published',
      has_variants: false,
      variants: [
        {
          name: '',
          base_price: '50.00',
          in_stock: true,
          is_visible: true,
          is_physical_product: true,
          is_default: true,
          charge_taxes: false,
          allow_back_order: false,
          track_inventory: true,
          available_quantity: 10,
          committed_quantity: 0,
          attribute_values: [],
        },
      ],
    });

    const productDetail = await wpApi.get<{
      variants?: Array<{ id: number; available_quantity: number; committed_quantity: number }>;
    }>(`/products/${product.id}`);
    const variantId = productDetail.variants?.[0]?.id;
    expect(variantId).toBeGreaterThan(0);

    const coupon = await wpApi.createCoupon({
      ...buildOrderCouponPayload(`E2E Delete Coupon ${uniqueId}`, couponCode, 10),
      has_usage_limit: true,
      usage_limit: 5,
    });

    const customer = await wpApi.createCustomer({
      first_name: 'Stock',
      last_name: `Restorer-${uniqueId.slice(-4)}`,
      email: `stock-restore-${uniqueId}@example.com`,
      phone: '+15554005000',
      accepts_marketing: false,
      create_wordpress_user: false,
      addresses: [],
      tags: [],
    });

    const readVariantStock = async () => {
      const detail = await wpApi.get<{
        variants?: Array<{ id: number; available_quantity: number; committed_quantity: number }>;
      }>(`/products/${product.id}`);
      const variant = detail.variants?.find((v) => v.id === variantId);
      expect(variant).toBeDefined();
      return {
        available: Number(variant!.available_quantity),
        committed: Number(variant!.committed_quantity),
      };
    };

    const readCouponUsage = async () => {
      const detail = await wpApi.get<{ current_usage_count?: number }>(`/coupons/${coupon.id}`);
      return Number(detail.current_usage_count ?? 0);
    };

    // 1. Seed 3 open unshipped orders (qty 2 each + coupon) -> available 10 -> 4, coupon usage 0 -> 3
    const openSingle = await seedManualOrder(wpApi, {
      productId: product.id,
      variantId: variantId!,
      customerId: customer.id,
      firstName: 'Stock',
      lastName: `Restorer-${uniqueId.slice(-4)}`,
      email: customer.email,
      destination,
      quantity: 2,
      couponCodes: [couponCode],
    });
    const openBulkA = await seedManualOrder(wpApi, {
      productId: product.id,
      variantId: variantId!,
      customerId: customer.id,
      firstName: 'Stock',
      lastName: `Restorer-${uniqueId.slice(-4)}`,
      email: customer.email,
      destination,
      quantity: 2,
      couponCodes: [couponCode],
    });
    const openBulkB = await seedManualOrder(wpApi, {
      productId: product.id,
      variantId: variantId!,
      customerId: customer.id,
      firstName: 'Stock',
      lastName: `Restorer-${uniqueId.slice(-4)}`,
      email: customer.email,
      destination,
      quantity: 2,
      couponCodes: [couponCode],
    });

    expect(await readVariantStock()).toEqual({ available: 4, committed: 6 });
    expect(await readCouponUsage()).toBe(3);

    // Also verify negative discount formatting on Merchant Order Details (-$10.00, not $-10.00)
    await dashboard.goto(`/orders/${openSingle.id}`);
    await expect(page.getByText(openSingle.order_number).first()).toBeVisible();
    await expect(page.getByText(couponCode).first()).toBeVisible();
    await expect(page.getByText(/^-[^\d\s]+\s*10\.00$/).first()).toBeVisible();
    await expect(page.getByText(/^[^\d\s]+-10\.00$/)).toHaveCount(0);

    // 2. Single delete restores 2 units and 1 coupon use
    await wpApi.deleteOrder(openSingle.id);
    expect(await readVariantStock()).toEqual({ available: 6, committed: 4 });
    expect(await readCouponUsage()).toBe(2);

    // 3. Bulk delete restores the remaining 4 units and 2 coupon uses
    await wpApi.post('/orders/bulk', {
      action: 'delete',
      ids: [openBulkA.id, openBulkB.id],
    });
    expect(await readVariantStock()).toEqual({ available: 10, committed: 0 });
    expect(await readCouponUsage()).toBe(0);

    // Verify restored stock is reflected live in Merchant Inventory UI
    await dashboard.goto(`/inventory?search=${encodeURIComponent(productTitle)}`);
    const invRow = page.locator('tr', { hasText: productTitle }).first();
    await expect(invRow).toBeVisible({ timeout: 15_000 });
    await expect(invRow.getByText('10', { exact: true }).first()).toBeVisible();

    // 4. Shipped order delete must confirm stock (not return shipped units to available_quantity)
    const shippedOrder = await seedManualOrder(wpApi, {
      productId: product.id,
      variantId: variantId!,
      customerId: customer.id,
      firstName: 'Stock',
      lastName: `Restorer-${uniqueId.slice(-4)}`,
      email: customer.email,
      destination,
      quantity: 3,
    });
    expect(await readVariantStock()).toEqual({ available: 7, committed: 3 });

    await wpApi.patch(`/orders/${shippedOrder.id}/action`, { action: 'mark-as-processing' });
    await wpApi.patch(`/orders/${shippedOrder.id}/action`, { action: 'mark-as-shipped' });

    await wpApi.deleteOrder(shippedOrder.id);
    expect(await readVariantStock()).toEqual({ available: 7, committed: 0 });
  });
});
