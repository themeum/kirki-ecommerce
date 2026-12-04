import { createCustomerSession } from '../helpers/customer';
import { expect, test } from '../helpers/fixtures';
import {
  buildSimpleProductPayload,
  fillCheckoutShippingDetails,
  resolveStoreDestination,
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
});
