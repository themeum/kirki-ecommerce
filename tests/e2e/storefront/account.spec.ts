import {
  buildSimpleProductPayload,
  fillCheckoutShippingDetails,
  resolveStoreDestination,
} from '../helpers/storefront-data';
import { expect, test } from '../helpers/storefront-fixtures';

test.describe('Storefront customer account self-service', () => {
  test('verifies customer checkout orders, addresses CRUD, wishlist, profile update, and password change', async ({
    adminApi,
    customerSession,
    uniqueId,
  }) => {
    test.setTimeout(120_000);
    const { page, storefront } = customerSession;
    const destination = await resolveStoreDestination(adminApi);

    const productTitle = `E2E Account Product ${uniqueId}`;
    const paymentName = `E2E Account COD ${uniqueId}`;
    const product = await adminApi.createProduct(buildSimpleProductPayload(productTitle, '28.00'));
    const offlinePayment = await adminApi.createOfflinePayment({
      name: paymentName,
      instructions: 'Customer account E2E offline payment.',
    });

    await storefront.gotoProduct(product.slug);
    await expect(page.getByRole('heading', { name: productTitle })).toBeVisible();

    const addCartResponse = page.waitForResponse(
      (response) =>
        response.url().includes('/cart/items') && response.request().method() === 'POST',
    );
    await page.getByRole('button', { name: 'Add to Cart' }).click();
    expect((await addCartResponse).ok()).toBe(true);

    const addWishlistResponse = page.waitForResponse(
      (response) => response.url().includes('/wishlist') && response.request().method() === 'POST',
    );
    await page.getByRole('link', { name: 'Add to Wishlist' }).click();
    expect((await addWishlistResponse).ok()).toBe(true);

    await storefront.gotoCheckout();
    await expect(page.locator('.kecom-checkout-page')).toBeVisible();
    await expect(page.locator('.kecom-contact-user-email')).toHaveText(customerSession.email);

    await fillCheckoutShippingDetails(page, destination, {
      firstName: customerSession.firstName,
      lastName: customerSession.lastName,
      addressLine1: '500 Customer Ave',
      phone: '+15552223333',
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

    const orderUuid = new URL(page.url()).searchParams.get('uuid');
    expect(orderUuid).toBeTruthy();

    const orders = await adminApi.listOrders({ limit: 20 });
    const createdOrder = orders.find((entry) => entry.uuid === orderUuid);
    expect(createdOrder, `Order ${orderUuid} should exist in admin /orders`).toBeDefined();

    const orderId = createdOrder!.id;
    adminApi.registerCleanup(`delete customer order ${orderId}`, async () => {
      await adminApi.deleteOrder(orderId);
    });

    await storefront.gotoAccount();
    await expect(page.getByText(createdOrder!.order_number).first()).toBeVisible();

    await storefront.gotoAccount('orders');
    const orderRow = page.locator('tr', { hasText: createdOrder!.order_number }).first();
    await expect(orderRow).toBeVisible();
    await orderRow.getByRole('link', { name: 'View' }).click();

    await expect(page).toHaveURL(new RegExp(`/orders/${orderUuid}`));
    await expect(page.getByText(createdOrder!.order_number).first()).toBeVisible();
    await expect(page.getByText(productTitle).first()).toBeVisible();

    await storefront.gotoAccount('addresses');
    const addressLine1 = `742 Evergreen Way ${uniqueId.slice(-5)}`;
    const updatedLine1 = `999 Updated Blvd ${uniqueId.slice(-5)}`;

    await page.getByRole('button', { name: 'Add Address' }).click();
    const addressModal = page.locator('.kecom-address-modal-content');
    await expect(addressModal).toBeVisible();

    await addressModal.locator('#modal_address_country').selectOption(destination.country);
    await addressModal.locator('#modal_address_first_name').fill(customerSession.firstName);
    await addressModal.locator('#modal_address_last_name').fill(customerSession.lastName);
    await addressModal.locator('#modal_address_line1').fill(addressLine1);
    await addressModal.locator('#modal_address_city').fill(destination.city);

    const modalState = addressModal.locator('#modal_address_state');
    if (await modalState.isEnabled()) {
      if (
        destination.stateId &&
        (await modalState.locator(`option[value="${destination.stateId}"]`).count()) > 0
      ) {
        await modalState.selectOption(destination.stateId);
      } else if ((await modalState.locator('option').count()) > 1) {
        await modalState.selectOption({ index: 1 });
      }
    }

    await addressModal.locator('#modal_address_postal_code').fill(destination.postalCode);
    await addressModal.locator('#modal_address_phone').fill('+15553334444');
    await addressModal.locator('#modal_address_email').fill(customerSession.email);

    const createAddrResponse = page.waitForResponse(
      (response) =>
        response.url().includes('/account/addresses') && response.request().method() === 'POST',
    );
    await addressModal.getByRole('button', { name: 'Save', exact: true }).click();
    expect((await createAddrResponse).ok()).toBe(true);

    const createdCard = page.locator('.kecom-address-card', { hasText: addressLine1 });
    await expect(createdCard).toBeVisible({ timeout: 10_000 });

    await createdCard.getByRole('button', { name: 'Address options' }).click();
    await createdCard.getByRole('button', { name: 'Edit Address' }).click();
    await expect(addressModal).toBeVisible();
    await addressModal.locator('#modal_address_line1').fill(updatedLine1);

    const updateAddrResponse = page.waitForResponse(
      (response) =>
        response.url().includes('/account/addresses') && response.request().method() === 'PUT',
    );
    await addressModal.getByRole('button', { name: 'Save', exact: true }).click();
    expect((await updateAddrResponse).ok()).toBe(true);

    const updatedCard = page.locator('.kecom-address-card', { hasText: updatedLine1 });
    await expect(updatedCard).toBeVisible({ timeout: 10_000 });

    await storefront.reload();
    const persistedCard = page.locator('.kecom-address-card', { hasText: updatedLine1 });
    await expect(persistedCard).toBeVisible({ timeout: 10_000 });

    await persistedCard.getByRole('button', { name: 'Address options' }).click();
    await persistedCard.getByRole('button', { name: 'Delete' }).click();

    const deleteModal = page.locator('.kecom-address-delete-modal-content');
    await expect(deleteModal).toBeVisible();

    const deleteAddrResponse = page.waitForResponse(
      (response) =>
        response.url().includes('/account/addresses') && response.request().method() === 'DELETE',
    );
    await deleteModal.getByRole('button', { name: 'Delete', exact: true }).click();
    expect((await deleteAddrResponse).ok()).toBe(true);
    await expect(persistedCard).toBeHidden({ timeout: 10_000 });

    await storefront.gotoAccount('wishlist');
    await expect(page.locator('.kecom-product-card-title', { hasText: productTitle })).toBeVisible();

    await storefront.reload();
    await expect(page.locator('.kecom-product-card-title', { hasText: productTitle })).toBeVisible();

    await page.getByRole('button', { name: 'Clear Wishlist' }).click();
    const clearModal = page.locator('.kecom-modal:visible');
    await expect(clearModal).toBeVisible();
    await clearModal.getByRole('button', { name: 'Clear', exact: true }).click();
    await expect(page.locator('.kecom-product-card-title', { hasText: productTitle })).toBeHidden({
      timeout: 15_000,
    });

    await storefront.gotoAccount('manage');
    const updatedFirstName = 'Grace';
    const updatedLastName = `Updated-${uniqueId.slice(-4)}`;

    await page.locator('#kecom_first_name').fill(updatedFirstName);
    await page.locator('#kecom_last_name').fill(updatedLastName);

    const saveProfileResponse = page.waitForResponse(
      (response) =>
        response.url().includes('/account/profile') && response.request().method() === 'PUT',
    );
    await page.getByRole('button', { name: 'Save Changes' }).click();
    expect((await saveProfileResponse).ok()).toBe(true);

    await storefront.reload();
    await expect(page.locator('#kecom_first_name')).toHaveValue(updatedFirstName);
    await expect(page.locator('#kecom_last_name')).toHaveValue(updatedLastName);

    const newPassword = `NewE2ePass!${uniqueId.slice(-5)}88`;
    await page.getByRole('button', { name: 'Reset Password' }).click();
    await page.locator('#kecom_current_password').fill(customerSession.password);
    await page.locator('#kecom_new_password').fill(newPassword);
    await page.locator('#kecom_confirm_password').fill(newPassword);

    const passwordResponse = page.waitForResponse(
      (response) =>
        response.url().includes('/account/password-change') &&
        response.request().method() === 'PUT',
    );
    const reloadAfterPassword = page.waitForEvent('load', { timeout: 15_000 });
    await page.getByRole('button', { name: 'Update password' }).click();
    expect((await passwordResponse).ok()).toBe(true);
    await reloadAfterPassword;
    await storefront.waitForReady();

    await expect(page).not.toHaveURL(/wp-login\.php/);
    await expect(page.locator('#kecom_first_name')).toHaveValue(updatedFirstName);
  });
});
