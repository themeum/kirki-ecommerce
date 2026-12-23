import { expect, test } from '../helpers/fixtures';

type ListResponse<T> = T[] | { results?: T[] };

const unwrapList = <T>(res: ListResponse<T>): T[] => {
  return Array.isArray(res) ? res : (res.results ?? []);
};

test.describe('Merchant taxonomies CRUD', () => {
  test('creates, edits, persists across reload, and deletes Categories, Tags, Collections, and Brands', async ({
    page,
    dashboard,
    wpApi,
    uniqueId,
  }) => {
    test.setTimeout(120_000);

    // 1. Categories
    await test.step('Categories CRUD', async () => {
      const name = `E2E Category ${uniqueId}`;
      const updatedName = `E2E Category Updated ${uniqueId}`;

      await dashboard.goto('/categories');
      await page.getByRole('button', { name: /^(New Category|Create Category)$/ }).click();

      const dialog = page.getByRole('dialog');
      await expect(dialog).toBeVisible();
      await dialog.getByLabel('Name').fill(name);

      const createRes = page.waitForResponse(
        (response) =>
          response.url().includes('/categories') &&
          response.request().method() === 'POST' &&
          response.ok(),
      );
      await dialog.getByRole('button', { name: 'Add', exact: true }).click();
      await createRes;
      await expect(dialog).toBeHidden();

      const list = unwrapList(await wpApi.get<ListResponse<{ id: number; name: string }>>('/categories', { search: name }));
      const created = list.find((item) => item.name === name);
      expect(created).toBeDefined();
      let categoryDeleted = false;
      wpApi.registerCleanup(`delete category ${created!.id}`, async () => {
        if (!categoryDeleted) {
          await wpApi.delete(`/categories/${created!.id}`);
        }
      });

      const row = page.locator('tbody tr', { hasText: name }).first();
      await expect(row).toBeVisible();
      await row.hover();
      await row.getByRole('button', { name: 'Edit' }).click();

      const editDialog = page.getByRole('dialog');
      await expect(editDialog).toBeVisible();
      await editDialog.getByLabel('Name').fill(updatedName);
      const updateRes = page.waitForResponse(
        (response) =>
          response.url().includes(`/categories/${created!.id}`) &&
          response.request().method() === 'PUT' &&
          response.ok(),
      );
      await editDialog.getByRole('button', { name: 'Save', exact: true }).click();
      await updateRes;
      await expect(editDialog).toBeHidden();

      await dashboard.reload();
      await expect(page.getByText(updatedName)).toBeVisible();

      await wpApi.delete(`/categories/${created!.id}`);
      categoryDeleted = true;
      await dashboard.reload();
      await expect(page.getByText(updatedName)).toHaveCount(0);
    });

    // 2. Tags
    await test.step('Tags CRUD', async () => {
      const name = `E2E Tag ${uniqueId}`;
      const updatedName = `E2E Tag Updated ${uniqueId}`;

      await dashboard.goto('/tags');
      await page.getByRole('button', { name: /^(New Tag|Create Tag)$/ }).click();

      const dialog = page.getByRole('dialog');
      await expect(dialog).toBeVisible();
      await dialog.getByLabel('Name').fill(name);

      const createRes = page.waitForResponse(
        (response) =>
          response.url().includes('/tags') &&
          response.request().method() === 'POST' &&
          response.ok(),
      );
      await dialog.getByRole('button', { name: 'Add', exact: true }).click();
      await createRes;
      await expect(dialog).toBeHidden();

      const list = unwrapList(await wpApi.get<ListResponse<{ id: number; name: string }>>('/tags', { search: name }));
      const created = list.find((item) => item.name === name);
      expect(created).toBeDefined();
      let tagDeleted = false;
      wpApi.registerCleanup(`delete tag ${created!.id}`, async () => {
        if (!tagDeleted) {
          await wpApi.delete(`/tags/${created!.id}`);
        }
      });

      const row = page.locator('tbody tr', { hasText: name }).first();
      await expect(row).toBeVisible();
      await row.hover();
      await row.getByRole('button', { name: 'Edit' }).click();

      const editDialog = page.getByRole('dialog');
      await expect(editDialog).toBeVisible();
      await editDialog.getByLabel('Name').fill(updatedName);
      const updateRes = page.waitForResponse(
        (response) =>
          response.url().includes(`/tags/${created!.id}`) &&
          response.request().method() === 'PUT' &&
          response.ok(),
      );
      await editDialog.getByRole('button', { name: 'Save', exact: true }).click();
      await updateRes;
      await expect(editDialog).toBeHidden();

      await dashboard.reload();
      await expect(page.getByText(updatedName)).toBeVisible();

      await wpApi.delete(`/tags/${created!.id}`);
      tagDeleted = true;
      await dashboard.reload();
      await expect(page.getByText(updatedName)).toHaveCount(0);
    });

    // 3. Collections
    await test.step('Collections CRUD', async () => {
      const title = `E2E Collection ${uniqueId}`;
      const updatedTitle = `E2E Collection Updated ${uniqueId}`;

      await dashboard.goto('/collections');
      await page.getByRole('button', { name: /^(Add Collection|Create Collection)$/ }).click();
      await expect(page.getByText('New Collection')).toBeVisible();

      await page.locator('#title').fill(title);
      await page.getByRole('button', { name: 'Create', exact: true }).click();
      await expect.poll(() => dashboard.getHashPath()).toMatch(/^\/collections\/\d+$/);

      const collectionId = Number((await dashboard.getHashPath()).split('/').pop());
      expect(collectionId).toBeGreaterThan(0);
      let collectionDeleted = false;
      wpApi.registerCleanup(`delete collection ${collectionId}`, async () => {
        if (!collectionDeleted) {
          await wpApi.delete(`/collections/${collectionId}`);
        }
      });

      await expect(page.getByText('Edit Collection')).toBeVisible();
      await page.locator('#title').fill(updatedTitle);
      const updateRes = page.waitForResponse(
        (response) =>
          response.url().includes(`/collections/${collectionId}`) &&
          response.request().method() === 'PUT' &&
          response.ok(),
      );
      await page.getByRole('button', { name: 'Save', exact: true }).click();
      await updateRes;

      await dashboard.reload();
      await expect(page.locator('#title')).toHaveValue(updatedTitle);

      await dashboard.goto('/collections');
      await expect(page.getByText(updatedTitle)).toBeVisible();

      await wpApi.delete(`/collections/${collectionId}`);
      collectionDeleted = true;
      await dashboard.reload();
      await expect(page.getByText(updatedTitle)).toHaveCount(0);
    });

    // 4. Brands
    await test.step('Brands CRUD', async () => {
      const name = `E2E Brand ${uniqueId}`;
      const updatedName = `E2E Brand Updated ${uniqueId}`;

      await dashboard.goto('/brands');
      await page.getByRole('button', { name: /^(New Brand|Add brand|Create Brand)$/i }).click();

      const dialog = page.getByRole('dialog');
      await expect(dialog).toBeVisible();
      await dialog.getByLabel('Name').fill(name);

      const createRes = page.waitForResponse(
        (response) =>
          response.url().includes('/brands') &&
          response.request().method() === 'POST' &&
          response.ok(),
      );
      await dialog.getByRole('button', { name: 'Add', exact: true }).click();
      await createRes;
      await expect(dialog).toBeHidden();

      const list = unwrapList(await wpApi.get<ListResponse<{ id: number; name: string }>>('/brands', { search: name }));
      const created = list.find((item) => item.name === name);
      expect(created).toBeDefined();
      let brandDeleted = false;
      wpApi.registerCleanup(`delete brand ${created!.id}`, async () => {
        if (!brandDeleted) {
          await wpApi.delete(`/brands/${created!.id}`);
        }
      });

      const row = page.locator('tbody tr', { hasText: name }).first();
      await expect(row).toBeVisible();
      await row.hover();
      await row.getByRole('button', { name: 'Edit' }).click();

      const editDialog = page.getByRole('dialog');
      await expect(editDialog).toBeVisible();
      await editDialog.getByLabel('Name').fill(updatedName);
      const updateRes = page.waitForResponse(
        (response) =>
          response.url().includes(`/brands/${created!.id}`) &&
          response.request().method() === 'PUT' &&
          response.ok(),
      );
      await editDialog.getByRole('button', { name: 'Save', exact: true }).click();
      await updateRes;
      await expect(editDialog).toBeHidden();

      await dashboard.reload();
      await expect(page.getByText(updatedName)).toBeVisible();

      await wpApi.delete(`/brands/${created!.id}`);
      brandDeleted = true;
      await dashboard.reload();
      await expect(page.getByText(updatedName)).toHaveCount(0);
    });
  });
});
