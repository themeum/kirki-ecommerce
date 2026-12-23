import { buildSimpleProductPayload } from '../helpers/storefront-data';
import { expect, test } from '../helpers/storefront-fixtures';

test.describe('Storefront out-of-stock and quantity limit guards', () => {
  test('blocks purchase of out-of-stock products and enforces stock quantity limits on Product and Cart pages', async ({
    page,
    adminApi,
    storefront,
    uniqueId,
  }) => {
    const outOfStockTitle = `E2E OOS Product ${uniqueId}`;
    const limitedTitle = `E2E Limited Stock ${uniqueId}`;

    const outOfStockProduct = await adminApi.createProduct({
      ...buildSimpleProductPayload(outOfStockTitle, '25.00'),
      variants: [
        {
          name: '',
          base_price: '25.00',
          in_stock: false,
          is_visible: true,
          is_physical_product: true,
          is_default: true,
          charge_taxes: false,
          allow_back_order: false,
          track_inventory: true,
          available_quantity: 0,
          committed_quantity: 0,
          attribute_values: [],
        },
      ],
    });

    const limitedProduct = await adminApi.createProduct({
      ...buildSimpleProductPayload(limitedTitle, '18.00'),
      variants: [
        {
          name: '',
          base_price: '18.00',
          in_stock: true,
          is_visible: true,
          is_physical_product: true,
          is_default: true,
          charge_taxes: false,
          allow_back_order: false,
          track_inventory: true,
          available_quantity: 2,
          committed_quantity: 0,
          attribute_values: [],
        },
      ],
    });

    // 1. Out-of-stock product displays out-of-stock UI and prevents adding to cart
    await storefront.gotoProduct(outOfStockProduct.slug);
    await expect(page.getByRole('heading', { name: outOfStockTitle })).toBeVisible();
    await expect(page.getByText(/Out of Stock/i).first()).toBeVisible();

    const oosAddButton = page.getByRole('button', { name: /Add to Cart/i });
    if ((await oosAddButton.count()) > 0) {
      await expect(oosAddButton.first()).toBeDisabled();
    }

    // 2. Limited-stock product clamps quantity to available stock (2) with warning toast
    await storefront.gotoProduct(limitedProduct.slug);
    await expect(page.getByRole('heading', { name: limitedTitle })).toBeVisible();

    const qtyInput = page.locator('.kecom-qty-input, input[type="number"]').first();
    await expect(qtyInput).toBeVisible();
    await qtyInput.fill('5');
    await qtyInput.dispatchEvent('change');
    await qtyInput.blur();

    await expect(qtyInput).toHaveValue('2');
    await expect(page.getByRole('button', { name: 'Increase' }).first()).toBeDisabled();

    const addRes = page.waitForResponse(
      (response) =>
        response.url().includes('/cart/items') && response.request().method() === 'POST',
    );
    await page.getByRole('button', { name: 'Add to Cart' }).click();
    expect((await addRes).ok()).toBe(true);
    await expect(page.getByRole('link', { name: 'View Cart' }).first()).toBeVisible({
      timeout: 10_000,
    });

    // 3. Cart page enforces maximum available quantity (2)
    await storefront.gotoCart();
    await expect(page.locator('.kecom-cart-page')).toBeVisible();
    await expect(page.getByText(limitedTitle).first()).toBeVisible();

    const cartQtyInput = page.locator('.kecom-cart-item input[type="number"], .kecom-qty-input').first();
    await expect(cartQtyInput).toHaveValue('2');

    const cartIncrementBtn = page.locator('.kecom-qty-increment, button[aria-label*="Increase"]').first();
    if ((await cartIncrementBtn.count()) > 0) {
      await expect(cartIncrementBtn).toBeDisabled();
    }
  });
});
