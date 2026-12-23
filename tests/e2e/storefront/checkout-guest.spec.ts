import {
  buildSimpleProductPayload,
  ensureGuestCheckoutEnabled,
  fillCheckoutShippingDetails,
  resolveStoreDestination,
} from '../helpers/storefront-data';
import { expect, test } from '../helpers/storefront-fixtures';

test.describe('Storefront guest checkout and order tracking', () => {
  test('completes guest checkout with offline payment, verifies order tracking and persisted order', async ({
    page,
    adminApi,
    storefront,
    uniqueId,
  }) => {
    await ensureGuestCheckoutEnabled(adminApi);

    const productTitle = `E2E Checkout Product ${uniqueId}`;
    const paymentName = `E2E Cash on Delivery ${uniqueId}`;
    const guestEmail = `guest-${uniqueId}@example.com`;

    const destination = await resolveStoreDestination(adminApi);
    const product = await adminApi.createProduct(buildSimpleProductPayload(productTitle, '35.00'));
    const offlinePayment = await adminApi.createOfflinePayment({
      name: paymentName,
      instructions: 'Pay with cash on delivery for E2E verification.',
    });

    await storefront.gotoProduct(product.slug);
    const addResponsePromise = page.waitForResponse(
      (response) =>
        response.url().includes('/cart/items') && response.request().method() === 'POST',
    );
    await page.getByRole('button', { name: 'Add to Cart' }).click();
    expect((await addResponsePromise).ok()).toBe(true);

    await storefront.gotoCheckout();
    await expect(page.locator('.kecom-checkout-page')).toBeVisible();

    await page.locator('#contact-email').fill(guestEmail);

    await fillCheckoutShippingDetails(page, destination, {
      firstName: 'Guest',
      lastName: `Buyer-${uniqueId.slice(-4)}`,
      addressLine1: '123 Checkout Lane',
      phone: '+15550101234',
    });

    const firstShippingRadio = page.locator('input[name="shipping_method"]').first();
    await expect(firstShippingRadio).toBeVisible({ timeout: 15_000 });
    if (!(await firstShippingRadio.isChecked())) {
      await firstShippingRadio.check();
    }

    const paymentRadio = page.locator(
      `input[name="payment_provider"][value="${offlinePayment.id}"]`,
    );
    await expect(paymentRadio).toBeVisible({ timeout: 15_000 });
    await paymentRadio.check();

    const consentCheckboxes = page.locator('.kecom-consent input[type="checkbox"]');
    const consentCount = await consentCheckboxes.count();
    for (let i = 0; i < consentCount; i += 1) {
      await consentCheckboxes.nth(i).check();
    }

    await page.getByRole('button', { name: 'Place Order' }).click();

    await page.waitForURL(/order=success.*uuid=|uuid=.*order=success/, {
      waitUntil: 'domcontentloaded',
      timeout: 30_000,
    });

    const successUrl = new URL(page.url());
    const orderUuid = successUrl.searchParams.get('uuid');
    expect(orderUuid, 'Checkout success URL must include an order uuid query param').toBeTruthy();

    const orders = await adminApi.listOrders({ limit: 20 });
    const createdSummary = orders.find((entry) => entry.uuid === orderUuid);
    expect(createdSummary, `Order ${orderUuid} should exist in admin /orders`).toBeDefined();

    const orderId = createdSummary!.id;
    adminApi.registerCleanup(`delete guest order ${orderId}`, async () => {
      await adminApi.deleteOrder(orderId);
    });

    await expect(page.getByRole('heading', { name: 'Order Placed Successfully' })).toBeVisible();
    await expect(page.getByText(productTitle).first()).toBeVisible();
    await expect(page.getByText(paymentName).first()).toBeVisible();

    const persistedOrder = await adminApi.getOrder(orderId);
    expect(persistedOrder.uuid).toBe(orderUuid);
    expect(persistedOrder.customer?.email).toBe(guestEmail);
    expect(persistedOrder.is_guest).toBe(true);

    await storefront.gotoOrderTracking(orderUuid!);
    await expect(page.locator('.kecom-order-tracking-page')).toBeVisible();
    await expect(page.getByText(persistedOrder.order_number).first()).toBeVisible();
    await expect(page.getByText(productTitle).first()).toBeVisible();
  });
});
