import { createCustomerSession } from '../helpers/customer';
import { expect, test } from '../helpers/fixtures';
import {
  buildSimpleProductPayload,
  customerApiRequest,
  getDefaultVariantId,
  resolveStoreDestination,
  seedDeliveredOrder,
} from '../helpers/storefront-data';

type ProductSettingsSnapshot = {
  shop_page?: number | null;
  weight_unit?: string | null;
  dimension_unit?: string | null;
  is_enabled_reviews?: boolean;
  review_permission?: string;
  review_moderation?: string;
  low_stock_threshold?: number | null;
};

type AdminReviewEntry = {
  id: number;
  status: 'pending' | 'approved' | 'hidden' | 'spam';
  rating: number;
  title: string | null;
  content: string | null;
  is_verified: boolean;
  has_reply: boolean;
  updated_at: string;
  replies: Array<{
    id: number;
    author_type: 'store' | 'customer';
    content: string;
  }>;
};

type AdminReviewListResponse = {
  reviews: {
    results: AdminReviewEntry[];
    total: number;
    has_records: boolean;
  };
  counts: {
    all: number;
    pending: number;
    approved: number;
    hidden: number;
    spam: number;
  };
};

test.describe('Merchant product reviews settings and moderation', () => {
  test('configures product review settings and review request email schedule with reload persistence', async ({
    page,
    dashboard,
    wpApi,
  }) => {
    test.setTimeout(120_000);

    await wpApi.snapshotSettings('product');
    await wpApi.snapshotSettings('email');

    // 1. Settings -> Products -> Reviews card (#/settings/products)
    await test.step('Products review settings card toggle and persistence', async () => {
      await dashboard.goto('/settings/products');
      const reviewsCard = page.locator('[data-search-id="products.reviews"]');
      await expect(reviewsCard).toBeVisible({ timeout: 15_000 });

      const enableSwitch = reviewsCard.getByRole('switch', { name: 'Enable reviews' });
      await expect(enableSwitch).toBeVisible();

      // Turn reviews off first to verify dependent controls collapse
      if ((await enableSwitch.getAttribute('aria-checked')) === 'true') {
        await enableSwitch.click();
      }
      await expect(reviewsCard.getByText('Who can review')).toHaveCount(0);
      await expect(reviewsCard.getByText('Review before publishing')).toHaveCount(0);

      // Turn reviews on and configure Any logged-in customer + auto publish
      await enableSwitch.click();
      await expect(reviewsCard.getByText('Who can review')).toBeVisible();
      await expect(reviewsCard.getByText('Review before publishing')).toBeVisible();

      const permissionSelect = reviewsCard.getByRole('combobox');
      await permissionSelect.click();
      await page.getByRole('option', { name: 'Any logged-in customer', exact: true }).click();
      await expect(
        reviewsCard.getByRole('img', {
          name: 'Customers who bought the product still get a Verified buyer mark.',
        }),
      ).toBeVisible();

      const moderationSwitch = reviewsCard.getByRole('switch', {
        name: /Review before publishing/,
      });
      if ((await moderationSwitch.getAttribute('aria-checked')) === 'true') {
        await moderationSwitch.click();
      }

      const saveAutoRes = page.waitForResponse(
        (response) =>
          response.url().includes('/settings') &&
          response.request().method() === 'PUT' &&
          response.ok(),
      );
      await page.getByRole('button', { name: 'Save', exact: true }).click();
      await saveAutoRes;

      await dashboard.reload();
      const reloadedCard = page.locator('[data-search-id="products.reviews"]');
      await expect(
        reloadedCard.getByRole('switch', { name: 'Enable reviews' }),
      ).toHaveAttribute('aria-checked', 'true');
      await expect(reloadedCard.getByRole('combobox')).toContainText('Any logged-in customer');
      await expect(
        reloadedCard.getByRole('switch', { name: /Review before publishing/ }),
      ).toHaveAttribute('aria-checked', 'false');

      const savedSettings = await wpApi.getSettings<ProductSettingsSnapshot>('product');
      expect(savedSettings.is_enabled_reviews).toBe(true);
      expect(savedSettings.review_permission).toBe('logged_in');
      expect(savedSettings.review_moderation).toBe('auto');

      // Switch back to Verified buyers only + manual moderation and verify persistence
      await reloadedCard.getByRole('combobox').click();
      await page.getByRole('option', { name: 'Verified buyers only', exact: true }).click();
      await expect(
        reloadedCard.getByRole('img', {
          name: 'Only customers with a delivered order for the product can review it.',
        }),
      ).toBeVisible();

      await reloadedCard.getByRole('switch', { name: /Review before publishing/ }).click();
      const saveManualRes = page.waitForResponse(
        (response) =>
          response.url().includes('/settings') &&
          response.request().method() === 'PUT' &&
          response.ok(),
      );
      await page.getByRole('button', { name: 'Save', exact: true }).click();
      await saveManualRes;

      const updatedSettings = await wpApi.getSettings<ProductSettingsSnapshot>('product');
      expect(updatedSettings.review_permission).toBe('verified_buyers');
      expect(updatedSettings.review_moderation).toBe('manual');
    });

    // 2. Settings -> Email -> Review Request notification template schedule
    await test.step('Review Request email template schedule and preview', async () => {
      await dashboard.goto('/settings/email/customer/order/review_request');
      await expect(page.getByText('Review Request', { exact: true }).first()).toBeVisible({
        timeout: 15_000,
      });

      const delayInput = page.getByLabel('Send after delivery');
      await expect(delayInput).toBeVisible();
      await delayInput.fill('5');

      const unitSelect = page.getByRole('combobox', { name: 'Unit' });
      await unitSelect.click();
      await page.getByRole('option', { name: 'Hours', exact: true }).click();

      const reminderSwitch = page.getByRole('switch', { name: /Send one reminder/ });
      await expect(reminderSwitch).toBeVisible();
      if ((await reminderSwitch.getAttribute('aria-checked')) !== 'true') {
        await reminderSwitch.click();
      }

      const reminderDaysInput = page.getByLabel('Days after the first email');
      await expect(reminderDaysInput).toBeVisible();
      await reminderDaysInput.fill('7');

      const saveTemplateRes = page.waitForResponse(
        (response) =>
          response.url().includes('/settings') &&
          response.request().method() === 'PUT' &&
          response.ok(),
      );
      await page.getByRole('button', { name: 'Save', exact: true }).click();
      await saveTemplateRes;

      await dashboard.reload();
      await expect(page.getByLabel('Send after delivery')).toHaveValue('5');
      await expect(page.getByRole('combobox', { name: 'Unit' })).toContainText('Hours');
      await expect(page.getByRole('switch', { name: /Send one reminder/ })).toHaveAttribute(
        'aria-checked',
        'true',
      );
      await expect(page.getByLabel('Days after the first email')).toHaveValue('7');
    });
  });

  test('moderates reviews, filters via summary tiles/bars/popover, manages multi-reply threads, and runs bulk actions on #/reviews', async ({
    browser,
    page,
    dashboard,
    wpApi,
    uniqueId,
  }) => {
    test.setTimeout(180_000);

    const productSettings = await wpApi.snapshotSettings<ProductSettingsSnapshot>('product');
    await wpApi.updateSettings('product', {
      ...productSettings,
      is_enabled_reviews: true,
      review_permission: 'logged_in',
      review_moderation: 'manual',
    });

    const destination = await resolveStoreDestination(wpApi);
    const productA = await wpApi.createProduct(
      buildSimpleProductPayload(`E2E Review Alpha ${uniqueId.slice(-5)}`, '35.00'),
    );
    const productB = await wpApi.createProduct(
      buildSimpleProductPayload(`E2E Review Beta ${uniqueId.slice(-5)}`, '45.00'),
    );
    const variantAId = await getDefaultVariantId(wpApi, productA.id);

    const customerA = await createCustomerSession(browser, wpApi, `${uniqueId}-a`);
    const customerB = await createCustomerSession(browser, wpApi, `${uniqueId}-b`);

    try {
      // Seed delivered order so Customer A is a verified buyer of Product A
      const deliveredOrderA = await seedDeliveredOrder(wpApi, {
        productId: productA.id,
        variantId: variantAId,
        customerId: customerA.customerId,
        firstName: customerA.firstName,
        lastName: customerA.lastName,
        email: customerA.email,
        destination,
      });

      const titleA = `Verified Alpha Praise ${uniqueId.slice(-5)}`;
      const contentA = `This verified product exceeded every expectation during daily use (${uniqueId}).`;
      const titleB = `Unverified Beta Feedback ${uniqueId.slice(-5)}`;
      const contentB = `Solid product overall with comfortable build quality for testing (${uniqueId}).`;

      await customerA.storefront.gotoProduct(productA.slug);
      const createResA = await customerApiRequest<Array<{ id: number }>>(
        customerA.page,
        'POST',
        '/account/reviews',
        {
          reviews: [
            {
              product_id: productA.id,
              rating: 5,
              title: titleA,
              content: contentA,
            },
          ],
        },
      );
      expect(createResA.status).toBe(201);
      const reviewAId = createResA.body.data?.[0]?.id;
      expect(reviewAId).toBeGreaterThan(0);
      wpApi.registerReviewCleanup(reviewAId!);

      await customerB.storefront.gotoProduct(productB.slug);
      const createResB = await customerApiRequest<Array<{ id: number }>>(
        customerB.page,
        'POST',
        '/account/reviews',
        {
          reviews: [
            {
              product_id: productB.id,
              rating: 4,
              title: titleB,
              content: contentB,
            },
          ],
        },
      );
      expect(createResB.status).toBe(201);
      const reviewBId = createResB.body.data?.[0]?.id;
      expect(reviewBId).toBeGreaterThan(0);
      wpApi.registerReviewCleanup(reviewBId!);

      await dashboard.goto('/reviews');
      await expect(page.getByRole('heading', { name: 'Reviews', exact: true })).toBeVisible({
        timeout: 15_000,
      });

      const rowA = page.locator('tbody tr', { hasText: titleA }).first();
      const rowB = page.locator('tbody tr', { hasText: titleB }).first();
      await expect(rowA).toBeVisible({ timeout: 15_000 });
      await expect(rowB).toBeVisible();
      await expect(rowA.getByText('Pending', { exact: true })).toBeVisible();
      await expect(rowA.getByRole('img', { name: 'Verified buyer' })).toBeVisible();

      // 1. Open Review Modal for pending review A -> Publish and reply in one action
      const firstStoreReply = `Thank you for the verified feedback (${uniqueId.slice(-4)}).`;
      await rowA.click();
      const modal = page.getByRole('dialog');
      await expect(modal).toBeVisible();
      await expect(modal.getByText(productA.title)).toBeVisible();
      await expect(
        modal.getByRole('link', { name: `Order #${deliveredOrderA.order_number}` }),
      ).toBeVisible();
      await expect(modal.getByText(titleA)).toBeVisible();
      await expect(modal.getByText(contentA)).toBeVisible();
      await expect(modal.getByRole('button', { name: 'Publish', exact: true })).toBeVisible();

      const replyBox = modal.getByLabel('Write a public reply');
      await replyBox.fill(firstStoreReply);
      await expect(
        modal.getByRole('button', { name: 'Publish and reply', exact: true }),
      ).toBeVisible();

      const approveAndReplyRes = Promise.all([
        page.waitForResponse(
          (res) =>
            res.url().includes('/reviews/bulk') &&
            res.request().method() === 'POST' &&
            res.ok(),
        ),
        page.waitForResponse(
          (res) =>
            res.url().includes(`/reviews/${reviewAId}/replies`) &&
            res.request().method() === 'POST' &&
            res.ok(),
        ),
      ]);
      await modal.getByRole('button', { name: 'Publish and reply', exact: true }).click();
      await approveAndReplyRes;
      await expect(modal).toBeHidden();

      await expect(rowA.getByText('Pending', { exact: true })).toHaveCount(0);
      await expect(rowA.getByText('Replied', { exact: true })).toBeVisible();

      // 2. Summary card: click "To publish" tile to filter pending reviews, then publish B via row menu
      const toPublishTile = page.getByRole('button', { name: /To publish/ });
      await expect(toPublishTile).toBeVisible({ timeout: 15_000 });
      await toPublishTile.click();
      await expect(rowB).toBeVisible();
      await expect(rowA).toHaveCount(0);

      // Publish review B from row actions menu
      await rowB.hover();
      await rowB.locator('button').last().click();
      const publishBRes = page.waitForResponse(
        (res) =>
          res.url().includes('/reviews/bulk') &&
          res.request().method() === 'POST' &&
          res.ok(),
      );
      await page.getByRole('menuitem', { name: 'Publish', exact: true }).click();
      await publishBRes;

      // Clear filter via Clear search and filters or reload to full view
      await dashboard.goto('/reviews');
      await expect(rowA).toBeVisible({ timeout: 15_000 });
      await expect(rowB).toBeVisible();

      // 3. Summary card: "Need a reply" tile filters to B (published with no reply)
      const needsReplyTile = page.getByRole('button', { name: /Need a reply/ });
      await expect(needsReplyTile).toBeVisible();
      await needsReplyTile.click();
      await expect(rowB).toBeVisible();
      await expect(rowA).toHaveCount(0);
      await needsReplyTile.click();
      await expect(rowA).toBeVisible();

      // 4. Summary rating bar filter (5 stars -> shows A, hides B)
      const fiveStarBar = page.getByRole('button', { name: /5 stars:/ });
      await fiveStarBar.click();
      await expect(rowA).toBeVisible();
      await expect(rowB).toHaveCount(0);
      await fiveStarBar.click();
      await expect(rowB).toBeVisible();

      // 5. Filter popover (Rating + Product server-backed search)
      await page.getByRole('button', { name: /^Filter$/ }).click();
      const filterMenu = page.getByRole('menu', { name: 'Filter' });
      await expect(filterMenu).toBeVisible();

      const ratingTrigger = filterMenu.getByRole('combobox').nth(1);
      await ratingTrigger.click();
      await page.getByRole('option', { name: '4 stars', exact: true }).click();

      const productCombo = filterMenu.getByRole('combobox').nth(2);
      await productCombo.click();
      const productSearch = page.getByPlaceholder('Search products');
      await expect(productSearch).toBeVisible();
      await productSearch.fill(productB.title);
      await page.getByRole('option', { name: productB.title, exact: true }).click();

      await filterMenu.getByRole('button', { name: 'Apply Filter', exact: true }).click();
      await expect(rowB).toBeVisible();
      await expect(rowA).toHaveCount(0);

      await page.getByRole('button', { name: 'Clear all filters' }).click();
      await expect(rowA).toBeVisible();

      // 6. Search box filters by review title
      const searchInput = page.getByPlaceholder(/Search/i).first();
      await searchInput.fill(titleA);
      await expect(rowA).toBeVisible();
      await expect(rowB).toHaveCount(0);
      await searchInput.fill('');
      await expect(rowB).toBeVisible();

      // 7. Multi-reply thread: customer posts a reply -> merchant edits store reply, posts a 2nd reply, deletes customer reply
      const customerFollowUp = `Thanks for replying! Still works great (${uniqueId.slice(-4)}).`;
      const customerReplyRes = await customerApiRequest<{ reply: { id: number } }>(
        customerA.page,
        'POST',
        `/account/reviews/${reviewAId}/replies`,
        { content: customerFollowUp },
      );
      expect(customerReplyRes.status).toBe(201);

      await dashboard.reload();
      await expect(rowA).toBeVisible({ timeout: 15_000 });

      // Customer reply puts Review A back into "Need a reply"
      await page.getByRole('button', { name: /Need a reply/ }).click();
      await expect(rowA).toBeVisible();
      await page.getByRole('button', { name: /Need a reply/ }).click();

      await rowA.click();
      await expect(modal).toBeVisible();

      const storeReplySection = modal.getByRole('region', { name: 'Store reply' }).first();
      const customerReplySection = modal.getByRole('region', { name: 'Customer reply' }).first();
      await expect(storeReplySection).toContainText(firstStoreReply);
      await expect(customerReplySection).toContainText(customerFollowUp);
      await expect(customerReplySection).toContainText('Customer');

      // Customer reply has Delete button, never Edit button
      await customerReplySection.hover();
      await expect(
        customerReplySection.getByRole('button', { name: 'Edit reply' }),
      ).toHaveCount(0);
      await expect(
        customerReplySection.getByRole('button', { name: 'Delete reply' }),
      ).toBeVisible();

      // Edit the store reply inline
      const editedStoreReply = `Updated store reply for verified buyer (${uniqueId.slice(-4)}).`;
      await storeReplySection.hover();
      await storeReplySection.getByRole('button', { name: 'Edit reply' }).click();
      await storeReplySection.getByLabel('Edit the reply').fill(editedStoreReply);
      const editReplyRes = page.waitForResponse(
        (res) =>
          res.url().includes(`/reviews/${reviewAId}/replies/`) &&
          res.request().method() === 'PUT' &&
          res.ok(),
      );
      await storeReplySection.getByRole('button', { name: 'Save reply', exact: true }).click();
      await editReplyRes;
      await expect(storeReplySection).toContainText(editedStoreReply);

      // Delete customer reply from modal
      await customerReplySection.hover();
      await customerReplySection.getByRole('button', { name: 'Delete reply' }).click();
      const deleteConfirmDialog = page.getByRole('dialog').last();
      await expect(deleteConfirmDialog.getByText('Delete this reply?')).toBeVisible();
      const deleteReplyRes = page.waitForResponse(
        (res) =>
          res.url().includes(`/reviews/${reviewAId}/replies/`) &&
          res.request().method() === 'DELETE' &&
          res.ok(),
      );
      await deleteConfirmDialog.getByRole('button', { name: 'Delete', exact: true }).click();
      await deleteReplyRes;
      await expect(modal.getByRole('region', { name: 'Customer reply' })).toHaveCount(0);

      // Post a second store reply (multiple replies per review)
      const secondStoreReply = `Second follow-up note from the store (${uniqueId.slice(-4)}).`;
      await modal.getByLabel('Write a public reply').fill(secondStoreReply);
      const secondReplyRes = page.waitForResponse(
        (res) =>
          res.url().includes(`/reviews/${reviewAId}/replies`) &&
          res.request().method() === 'POST' &&
          res.ok(),
      );
      await modal.getByRole('button', { name: 'Post reply', exact: true }).click();
      await secondReplyRes;
      await expect(modal).toBeHidden();

      // Re-open modal and verify both store replies persist
      await rowA.click();
      await expect(modal).toBeVisible();
      await expect(modal.getByRole('region', { name: 'Store reply' })).toHaveCount(2);
      await expect(modal.getByText(editedStoreReply)).toBeVisible();
      await expect(modal.getByText(secondStoreReply)).toBeVisible();

      // 8. Spam status disables replies in modal and merchant status actions preserve updated_at
      const beforeStatusChange = await wpApi.get<AdminReviewListResponse>('/reviews', {
        search: titleA,
      });
      const initialUpdatedAt = beforeStatusChange.reviews.results.find(
        (r) => r.id === reviewAId,
      )?.updated_at;
      expect(initialUpdatedAt).toBeTruthy();

      // Mark as spam via modal menu
      await modal.locator('button[aria-haspopup="menu"]').first().click();
      const markSpamRes = page.waitForResponse(
        (res) =>
          res.url().includes('/reviews/bulk') &&
          res.request().method() === 'POST' &&
          res.ok(),
      );
      await page.getByRole('menuitem', { name: 'Mark as spam', exact: true }).click();
      await markSpamRes;
      await expect(modal).toBeHidden();

      // Reload into Spam filter so table state resets cleanly, then open the spam review modal
      await dashboard.goto('/reviews?status=spam');
      await dashboard.reload();
      const spamRowA = page.locator('tbody tr', { hasText: titleA }).first();
      await expect(spamRowA).toBeVisible({ timeout: 15_000 });
      await spamRowA.click();
      await expect(modal).toBeVisible();
      await expect(
        modal.getByText('Replies are off for spam. Choose Not spam to reply.'),
      ).toBeVisible();
      await expect(modal.getByRole('button', { name: 'Not spam', exact: true })).toBeVisible();

      const notSpamRes = page.waitForResponse(
        (res) =>
          res.url().includes('/reviews/bulk') &&
          res.request().method() === 'POST' &&
          res.ok(),
      );
      await modal.getByRole('button', { name: 'Not spam', exact: true }).click();
      await notSpamRes;
      await expect(modal).toBeHidden();

      const afterStatusChange = await wpApi.get<AdminReviewListResponse>('/reviews', {
        search: titleA,
      });
      const finalUpdatedAt = afterStatusChange.reviews.results.find(
        (r) => r.id === reviewAId,
      )?.updated_at;
      expect(finalUpdatedAt).toBe(initialUpdatedAt);

      // 9. Bulk actions: select both reviews -> Bulk Hide -> Bulk Publish -> Bulk Delete
      await dashboard.goto('/reviews');
      await expect(rowA).toBeVisible({ timeout: 15_000 });
      await expect(rowB).toBeVisible();

      const runBulkAction = async (actionLabel: string, confirmDeleteDialog = false) => {
        await rowA.getByRole('checkbox').first().click();
        await rowB.getByRole('checkbox').first().click();
        await expect(page.getByText('2 selected')).toBeVisible();

        const bulkSelect = page
          .getByRole('combobox')
          .filter({ hasText: /^Select$/ })
          .first();
        await bulkSelect.click();
        await page.getByRole('option', { name: actionLabel, exact: true }).click();

        const bulkRes = page.waitForResponse(
          (res) =>
            res.url().includes('/reviews/bulk') &&
            res.request().method() === 'POST' &&
            res.ok(),
        );
        await page.getByRole('button', { name: 'Apply', exact: true }).click();

        if (confirmDeleteDialog) {
          const confirmDialog = page.getByRole('dialog');
          await expect(confirmDialog.getByText('Delete 2 reviews?')).toBeVisible();
          await confirmDialog.getByRole('button', { name: 'Delete', exact: true }).click();
        }

        await bulkRes;
      };

      await runBulkAction('Hide');
      await expect(rowA.getByText('Hidden', { exact: true })).toBeVisible();
      await expect(rowB.getByText('Hidden', { exact: true })).toBeVisible();

      await runBulkAction('Publish');
      await expect(rowA.getByText('Hidden', { exact: true })).toHaveCount(0);
      await expect(rowB.getByText('Hidden', { exact: true })).toHaveCount(0);

      await runBulkAction('Delete', true);
      await expect(rowA).toHaveCount(0);
      await expect(rowB).toHaveCount(0);
    } finally {
      await customerA.dispose(true);
      await customerB.dispose(true);
    }
  });
});
