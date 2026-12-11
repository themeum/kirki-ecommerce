import { expect, test } from '../helpers/fixtures';

test.describe('Merchant customers lifecycle', () => {
  test('creates, edits, persists across reload, and deletes a customer', async ({
    page,
    dashboard,
    wpApi,
    uniqueId,
  }) => {
    const firstName = 'Ada';
    const initialLastName = `Lovelace-${uniqueId}`;
    const updatedLastName = `Byron-${uniqueId}`;
    const email = `${uniqueId}@example.com`;

    await dashboard.goto('/customers/create');

    const emailInput = page.getByLabel('Email', { exact: true }).first();

    await expect(page.getByText('New Customer')).toBeVisible();
    await page.getByLabel('First Name', { exact: true }).fill(firstName);
    await page.getByLabel('Last Name', { exact: true }).fill(initialLastName);
    await emailInput.fill(email);
    await page.getByLabel('Phone Number', { exact: true }).fill('+15551234567');

    await page.getByRole('button', { name: 'Create' }).click();

    await expect.poll(() => dashboard.getHashPath()).toMatch(/^\/customers\/\d+$/);
    const createdPath = await dashboard.getHashPath();
    const customerId = Number(createdPath.split('/').pop());
    expect(customerId).toBeGreaterThan(0);

    wpApi.registerCleanup(`delete customer ${customerId}`, async () => {
      await wpApi.deleteCustomer(customerId);
    });

    await expect(page.getByText('Edit Customer')).toBeVisible();
    await expect(emailInput).toHaveValue(email);

    await page.getByLabel('Last Name', { exact: true }).fill(updatedLastName);
    const updateResponsePromise = page.waitForResponse(
      (response) =>
        response.url().includes(`/customers/${customerId}`) &&
        response.request().method() === 'PUT' &&
        response.ok(),
    );
    await page.getByRole('button', { name: 'Save' }).click();
    await updateResponsePromise;

    await dashboard.reload();
    await expect(page.getByText('Edit Customer')).toBeVisible();
    await expect(page.getByLabel('Last Name', { exact: true })).toHaveValue(updatedLastName);
    await expect(emailInput).toHaveValue(email);

    await dashboard.goto('/customers');
    await expect(page.getByText(`${firstName} ${updatedLastName}`)).toBeVisible();

    await wpApi.deleteCustomer(customerId);
    await dashboard.reload();
    await expect(page.getByText(`${firstName} ${updatedLastName}`)).toHaveCount(0);
  });
});
