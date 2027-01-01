import { createCustomerSession } from '../helpers/customer';
import {
  buildSimpleProductPayload,
  customerApiRequest,
  getDefaultVariantId,
  resolveStoreDestination,
  seedDeliveredOrder,
  seedManualOrder,
} from '../helpers/storefront-data';
import { expect, test } from '../helpers/storefront-fixtures';
import { wpCliEval } from '../helpers/wp-cli';

type ProductSettingsSnapshot = {
  shop_page?: number | null;
  weight_unit?: string | null;
  dimension_unit?: string | null;
  is_enabled_reviews?: boolean;
  review_permission?: string;
  review_moderation?: string;
  low_stock_threshold?: number | null;
};

const readProductJsonLd = async (
  page: import('@playwright/test').Page,
): Promise<Record<string, unknown> | null> => {
  return page.evaluate(() => {
    const scripts = Array.from(document.querySelectorAll('script[type="application/ld+json"]'));

    for (const script of scripts) {
      try {
        const parsed = JSON.parse(script.textContent ?? '') as Record<string, unknown>;
        if (parsed['@type'] === 'Product') {
          return parsed;
        }
      } catch {
        continue;
      }
    }

    return null;
  });
};

test.describe('Storefront product reviews', () => {
  test('enforces review visibility, eligibility states, inline edit/delete, rating-only publish, shop card rating, JSON-LD, and honeypot', async ({
    browser,
    page,
    storefront,
    adminApi,
    uniqueId,
  }) => {
    test.setTimeout(150_000);

    const productSettings = await adminApi.snapshotSettings<ProductSettingsSnapshot>('product');
    const destination = await resolveStoreDestination(adminApi);
    const productTitle = `E2E Review Product ${uniqueId.slice(-5)}`;
    const product = await adminApi.createProduct(buildSimpleProductPayload(productTitle, '32.00'));
    const variantId = await getDefaultVariantId(adminApi, product.id);

    // 1. Reviews disabled: section, rating link, and JSON-LD aggregateRating are hidden
    await adminApi.updateSettings('product', {
      ...productSettings,
      is_enabled_reviews: false,
    });

    await storefront.gotoProduct(product.slug);
    await expect(page.locator('#kecom-reviews')).toHaveCount(0);
    await expect(page.locator('a.kecom-rating')).toHaveCount(0);
    const disabledJsonLd = await readProductJsonLd(page);
    expect(disabledJsonLd?.aggregateRating).toBeUndefined();

    // 2. Reviews enabled (verified_buyers + manual): Guest sees login link with write_review=1
    await adminApi.updateSettings('product', {
      ...productSettings,
      is_enabled_reviews: true,
      review_permission: 'verified_buyers',
      review_moderation: 'manual',
    });

    await storefront.gotoProduct(product.slug);
    const reviewsSection = page.locator('#kecom-reviews');
    await expect(reviewsSection).toBeVisible();
    await expect(reviewsSection.getByText('No reviews yet')).toBeVisible();
    await expect(reviewsSection.getByText('Be the first to review this product.')).toBeVisible();

    const guestWriteLink = reviewsSection.getByRole('link', { name: 'Write a review' });
    await expect(guestWriteLink).toBeVisible();
    const guestHref = await guestWriteLink.getAttribute('href');
    expect(decodeURIComponent(guestHref ?? '')).toContain('write_review=1');

    // 3. Logged-in customer eligibility under verified_buyers: non-buyer -> undelivered order -> logged_in
    const customer = await createCustomerSession(browser, adminApi, uniqueId);

    try {
      const { page: customerPage, storefront: customerStorefront } = customer;

      // Non-buyer with verified_buyers sees neither button nor pending-order note
      await customerStorefront.gotoProduct(product.slug);
      await expect(customerPage.locator('#kecom-reviews')).toBeVisible();
      await expect(customerPage.locator('[data-write-review]')).toHaveCount(0);
      await expect(
        customerPage.getByText('You can review this once your order is delivered.'),
      ).toHaveCount(0);

      // Undelivered order shows delivery note + Track order link
      const openOrder = await seedManualOrder(adminApi, {
        productId: product.id,
        variantId,
        customerId: customer.customerId,
        firstName: customer.firstName,
        lastName: customer.lastName,
        email: customer.email,
        destination,
      });

      await customerStorefront.reload();
      await expect(
        customerPage.getByText('You can review this once your order is delivered.'),
      ).toBeVisible();
      await expect(
        customerPage.getByRole('link', { name: `Track order ${openOrder.order_number}` }),
      ).toBeVisible();

      // Switch to logged_in + manual moderation -> ?write_review=1 auto-opens dialog and strips param
      await adminApi.updateSettings('product', {
        ...productSettings,
        is_enabled_reviews: true,
        review_permission: 'logged_in',
        review_moderation: 'manual',
      });

      const urls = await customerStorefront.getUrls();
      await customerStorefront.gotoUrl(`${urls.shop}/${product.slug}/?write_review=1`);

      const dialog = customerPage.locator('dialog.kecom-review-dialog');
      await expect(dialog).toBeVisible({ timeout: 15_000 });
      await expect.poll(() => new URL(customerPage.url()).searchParams.has('write_review')).toBe(
        false,
      );
      await expect(
        dialog.getByText(
          'Not a verified purchase. Your review will show without the Verified purchase badge.',
        ),
      ).toBeVisible();

      // Submit button disabled before rating, short content (<20 chars) shows validation error
      const submitButton = dialog.getByRole('button', { name: 'Submit review', exact: true });
      await expect(submitButton).toBeDisabled();

      await dialog.locator('.kecom-review-stars label').nth(3).click();
      await expect(submitButton).toBeEnabled();

      await dialog.locator('#kecom-review-title-0').fill(`First Draft ${uniqueId.slice(-4)}`);
      await dialog.locator('#kecom-review-content-0').fill('Too short text.');
      await submitButton.click();
      await expect(
        dialog.getByText('Write at least 20 characters, or leave this empty.'),
      ).toBeVisible();

      // Submit valid written review -> held as pending under manual moderation
      const reviewTitle = `Detailed E2E Review ${uniqueId.slice(-4)}`;
      const reviewBody = `This product works reliably and matches the storefront description (${uniqueId}).`;
      await dialog.locator('#kecom-review-title-0').fill(reviewTitle);
      await dialog.locator('#kecom-review-content-0').fill(reviewBody);

      const submitRes = customerPage.waitForResponse(
        (res) =>
          res.url().includes('/account/reviews') &&
          res.request().method() === 'POST' &&
          res.status() === 201,
      );
      await submitButton.click();
      await submitRes;

      // Page reloads automatically and renders own pending review at top
      const ownCard = customerPage.locator('article.kecom-review-own');
      await expect(ownCard).toBeVisible({ timeout: 15_000 });
      await expect(ownCard.getByText('Your review', { exact: true })).toBeVisible();
      await expect(ownCard.getByText('Waiting for approval', { exact: true })).toBeVisible();
      await expect(ownCard.getByText('Verified purchase')).toHaveCount(0);
      await expect(ownCard.getByText(reviewTitle)).toBeVisible();
      await expect(ownCard.getByRole('button', { name: 'Reply', exact: true })).toHaveCount(0);

      // Edit own review inline to rating-only (5 stars, empty title & content) -> auto-publishes even under manual!
      await ownCard.getByRole('button', { name: 'Edit', exact: true }).click();
      await ownCard.locator('.kecom-review-stars label').nth(4).click();
      await ownCard.locator('#kecom-own-review-title').fill('');
      await ownCard.locator('#kecom-own-review-content').fill('');

      const editRes = customerPage.waitForResponse(
        (res) =>
          res.url().includes('/account/reviews/') &&
          res.request().method() === 'PUT' &&
          res.ok(),
      );
      await ownCard.getByRole('button', { name: 'Save changes', exact: true }).click();
      await editRes;

      await expect(ownCard).toBeVisible({ timeout: 15_000 });
      await expect(ownCard.getByText('Waiting for approval')).toHaveCount(0);
      await expect(ownCard.getByRole('button', { name: 'Reply', exact: true })).toBeVisible();

      // Verify product header rating link, summary score/bars, JSON-LD aggregateRating, and Shop card rating
      const headerRating = customerPage.locator('a.kecom-rating[href="#kecom-reviews"]');
      await expect(headerRating).toBeVisible();
      await expect(headerRating).toContainText('5.0');
      await expect(headerRating).toContainText('(1 review)');
      await expect(customerPage.locator('#kecom-reviews .kecom-reviews-score')).toHaveText('5.0');
      await expect(customerPage.locator('#kecom-reviews')).toContainText('Based on 1 review');

      const publishedJsonLd = await readProductJsonLd(customerPage);
      expect(publishedJsonLd?.aggregateRating).toMatchObject({
        '@type': 'AggregateRating',
        ratingValue: 5,
        reviewCount: 1,
      });

      await customerStorefront.gotoShop({ search: productTitle });
      const shopCard = customerPage.locator('.kecom-product-card', { hasText: productTitle }).first();
      await expect(shopCard).toBeVisible({ timeout: 15_000 });
      await expect(shopCard.locator('.kecom-rating')).toBeVisible();
      await expect(shopCard.locator('.kecom-rating-count')).toHaveText('(1)');

      // Return to product page, test inline Delete -> Keep cancel, then confirm Delete review
      await customerStorefront.gotoProduct(product.slug);
      await ownCard.getByRole('button', { name: 'Delete', exact: true }).click();
      await expect(ownCard.getByText('Delete this review? You cannot undo this.')).toBeVisible();
      await ownCard.getByRole('button', { name: 'Keep', exact: true }).click();
      await expect(ownCard.getByText('Delete this review? You cannot undo this.')).toBeHidden();

      await ownCard.getByRole('button', { name: 'Delete', exact: true }).click();
      const deleteRes = customerPage.waitForResponse(
        (res) =>
          res.url().includes('/account/reviews/') &&
          res.request().method() === 'DELETE' &&
          res.ok(),
      );
      await ownCard.getByRole('button', { name: 'Delete review', exact: true }).click();
      await deleteRes;

      await expect(customerPage.locator('article.kecom-review-own')).toHaveCount(0);
      await expect(customerPage.locator('[data-write-review]')).toBeVisible({ timeout: 15_000 });

      // Honeypot check: non-empty `website` returns 201 with empty list and stores nothing
      const honeypotRes = await customerApiRequest<unknown[]>(
        customerPage,
        'POST',
        '/account/reviews',
        {
          website: 'https://bot.example.com',
          reviews: [
            {
              product_id: product.id,
              rating: 5,
              title: 'Bot title',
              content: 'This spam submission must be dropped silently by the honeypot.',
            },
          ],
        },
      );
      expect(honeypotRes.status).toBe(201);
      expect(honeypotRes.body.data).toEqual([]);

      await customerStorefront.reload();
      await expect(customerPage.locator('article.kecom-review-own')).toHaveCount(0);
    } finally {
      await customer.dispose(true);
    }
  });

  test('supports multi-product delivered order review modal, Reviewed rating badge, customer replies, load more pagination, and hidden-review lock', async ({
    browser,
    page,
    storefront,
    adminApi,
    uniqueId,
  }) => {
    test.setTimeout(180_000);

    const productSettings = await adminApi.snapshotSettings<ProductSettingsSnapshot>('product');
    await adminApi.updateSettings('product', {
      ...productSettings,
      is_enabled_reviews: true,
      review_permission: 'verified_buyers',
      review_moderation: 'auto',
    });

    const destination = await resolveStoreDestination(adminApi);
    const productOne = await adminApi.createProduct(
      buildSimpleProductPayload(`E2E OrderRev One ${uniqueId.slice(-5)}`, '28.00'),
    );
    const productTwo = await adminApi.createProduct(
      buildSimpleProductPayload(`E2E OrderRev Two ${uniqueId.slice(-5)}`, '36.00'),
    );
    const variantOneId = await getDefaultVariantId(adminApi, productOne.id);
    const variantTwoId = await getDefaultVariantId(adminApi, productTwo.id);

    const customer = await createCustomerSession(browser, adminApi, `${uniqueId}-order`);

    try {
      const { page: customerPage, storefront: customerStorefront } = customer;

      const deliveredOrder = await seedDeliveredOrder(adminApi, {
        items: [
          { productId: productOne.id, variantId: variantOneId, quantity: 1 },
          { productId: productTwo.id, variantId: variantTwoId, quantity: 1 },
        ],
        customerId: customer.customerId,
        firstName: customer.firstName,
        lastName: customer.lastName,
        email: customer.email,
        destination,
      });

      // Public order tracking page must NEVER render Write a Review
      await storefront.gotoOrderTracking(deliveredOrder.uuid);
      await expect(page.locator('[data-write-review]')).toHaveCount(0);

      // Account orders list & order details show Write a Review
      await customerStorefront.gotoAccount('orders');
      const orderRow = customerPage
        .locator('tr, .kecom-order-row, .kecom-card', { hasText: deliveredOrder.order_number })
        .first();
      await expect(orderRow).toBeVisible({ timeout: 15_000 });
      await expect(orderRow.locator('[data-write-review]')).toBeVisible();

      await customerStorefront.gotoAccount(`orders/${deliveredOrder.uuid}`);
      const writeReviewBtn = customerPage.locator('[data-write-review]').first();
      await expect(writeReviewBtn).toBeVisible({ timeout: 15_000 });
      await writeReviewBtn.click();

      const dialog = customerPage.locator('dialog.kecom-review-dialog');
      await expect(dialog).toBeVisible();
      await expect(dialog.locator('#kecom-review-window-title')).toContainText(
        `Review your order ${deliveredOrder.order_number}`,
      );
      await expect(dialog.locator('.kecom-review-entry')).toHaveCount(2);

      // Rate ONLY the first product (5 stars) and skip the second product
      const firstEntry = dialog.locator('.kecom-review-entry', { hasText: productOne.title });
      await firstEntry.locator('.kecom-review-stars label').nth(4).click();
      await firstEntry.locator('input[type="text"]').fill(`Great First Item ${uniqueId.slice(-4)}`);
      await firstEntry
        .locator('textarea')
        .fill(`Very happy with the first item delivered in this order (${uniqueId}).`);

      const firstSubmitRes = customerPage.waitForResponse(
        (res) =>
          res.url().includes('/account/reviews') &&
          res.request().method() === 'POST' &&
          res.status() === 201,
      );
      await dialog.getByRole('button', { name: 'Submit review', exact: true }).click();
      const firstCreatedJson = (await (await firstSubmitRes).json()) as {
        data?: Array<{ id: number }>;
      };
      const reviewOneId = firstCreatedJson.data?.[0]?.id;
      expect(reviewOneId).toBeGreaterThan(0);
      adminApi.registerReviewCleanup(reviewOneId!);

      // Reloaded order details STILL shows Write a Review (for the 2nd unreviewed item)
      await expect(customerPage.locator('[data-write-review]').first()).toBeVisible({
        timeout: 15_000,
      });
      await customerPage.locator('[data-write-review]').first().click();
      await expect(dialog).toBeVisible();
      await expect(dialog.locator('.kecom-review-entry')).toHaveCount(1);
      await expect(dialog.locator('.kecom-review-entry')).toContainText(productTwo.title);

      // Rate the second product (3 stars) -> average rating across order = 4
      await dialog.locator('.kecom-review-stars label').nth(2).click();
      await dialog.locator('#kecom-review-title-0').fill(`Decent Second Item ${uniqueId.slice(-4)}`);
      await dialog
        .locator('#kecom-review-content-0')
        .fill(`Good enough second item for our multi-product review check (${uniqueId}).`);

      const secondSubmitRes = customerPage.waitForResponse(
        (res) =>
          res.url().includes('/account/reviews') &&
          res.request().method() === 'POST' &&
          res.status() === 201,
      );
      await dialog.getByRole('button', { name: 'Submit review', exact: true }).click();
      const secondCreatedJson = (await (await secondSubmitRes).json()) as {
        data?: Array<{ id: number }>;
      };
      const reviewTwoId = secondCreatedJson.data?.[0]?.id;
      expect(reviewTwoId).toBeGreaterThan(0);
      adminApi.registerReviewCleanup(reviewTwoId!);

      // Order details now shows "Reviewed · 4" badge instead of Write a Review
      await expect(customerPage.locator('[data-write-review]')).toHaveCount(0);
      const reviewedBadge = customerPage.locator('.kecom-order-reviewed').first();
      await expect(reviewedBadge).toBeVisible({ timeout: 15_000 });
      await expect(reviewedBadge).toContainText('Reviewed');
      await expect(reviewedBadge).toContainText('4');

      // Visit Product One page: verify Verified purchase badge + store & customer reply thread
      const storeReplyText = `Glad you enjoyed Product One (${uniqueId.slice(-4)}).`;
      await adminApi.addReviewReply(reviewOneId!, storeReplyText);

      await customerStorefront.gotoProduct(productOne.slug);
      const ownCard = customerPage.locator('article.kecom-review-own');
      await expect(ownCard).toBeVisible({ timeout: 15_000 });
      await expect(ownCard.getByText('Verified purchase')).toBeVisible();
      await expect(ownCard.getByText(storeReplyText)).toBeVisible();

      // Customer posts an inline reply (renders immediately without page reload)
      const customerReplyText = `Appreciate the fast response from the shop (${uniqueId.slice(-4)}).`;
      await ownCard.getByRole('button', { name: 'Reply', exact: true }).click();
      await ownCard.locator('#kecom-review-reply-new').fill(customerReplyText);

      const postReplyRes = customerPage.waitForResponse(
        (res) =>
          res.url().includes(`/account/reviews/${reviewOneId}/replies`) &&
          res.request().method() === 'POST' &&
          res.status() === 201,
      );
      await ownCard.getByRole('button', { name: 'Post reply', exact: true }).click();
      await postReplyRes;

      const customerReplyEl = ownCard.locator('.kecom-review-reply', {
        hasText: customerReplyText,
      });
      await expect(customerReplyEl).toBeVisible();
      await expect(customerReplyEl.getByText('Your reply', { exact: true })).toBeVisible();

      // Customer edits their reply via ellipsis popover (updates in place)
      const updatedCustomerReply = `Updated customer reply after using it longer (${uniqueId.slice(-4)}).`;
      await customerReplyEl.getByRole('button', { name: 'Reply options' }).click();
      await customerReplyEl.getByRole('button', { name: 'Edit', exact: true }).click();
      await ownCard.locator('textarea[id^="kecom-review-reply-edit-"]').fill(updatedCustomerReply);

      const editReplyRes = customerPage.waitForResponse(
        (res) =>
          res.url().includes(`/account/reviews/${reviewOneId}/replies/`) &&
          res.request().method() === 'PUT' &&
          res.ok(),
      );
      await ownCard.getByRole('button', { name: 'Save reply', exact: true }).click();
      await editReplyRes;

      const updatedReplyEl = ownCard.locator('.kecom-review-reply', {
        hasText: updatedCustomerReply,
      });
      await expect(updatedReplyEl).toBeVisible();

      // Reload confirms persistence, then delete own reply
      await customerStorefront.reload();
      await expect(ownCard.getByText(storeReplyText)).toBeVisible();
      await expect(ownCard.getByText(updatedCustomerReply)).toBeVisible();

      const persistedReplyEl = ownCard.locator('.kecom-review-reply', {
        hasText: updatedCustomerReply,
      });
      await persistedReplyEl.getByRole('button', { name: 'Reply options' }).click();
      await persistedReplyEl.getByRole('button', { name: 'Delete', exact: true }).click();

      const deleteReplyRes = customerPage.waitForResponse(
        (res) =>
          res.url().includes(`/account/reviews/${reviewOneId}/replies/`) &&
          res.request().method() === 'DELETE' &&
          res.ok(),
      );
      await persistedReplyEl.getByRole('button', { name: 'Delete reply', exact: true }).click();
      await deleteReplyRes;
      await expect(ownCard.getByText(updatedCustomerReply)).toHaveCount(0);

      // Load more reviews pagination: seed 6 extra approved reviews (page size = 5)
      const seededIdsRaw = wpCliEval(`
        $ids = [];
        for ($i = 1; $i <= 6; $i++) {
          $r = \\Kirki\\Ecommerce\\App\\Models\\Review::create([
            'product_id' => ${productOne.id},
            'user_id' => null,
            'order_item_id' => null,
            'author_name' => 'Shopper ' . $i,
            'author_email' => 'e2e-page-${uniqueId}-' . $i . '@example.com',
            'rating' => 5,
            'title' => 'Paged Review ${uniqueId.slice(-4)} #' . $i,
            'content' => 'Pagination verification review number ' . $i . ' with enough text.',
            'is_verified' => 0,
            'status' => 'approved',
          ]);
          $ids[] = (int) $r->id;
        }
        echo json_encode($ids);
      `);
      const seededIds = JSON.parse(seededIdsRaw) as number[];
      expect(seededIds).toHaveLength(6);
      adminApi.registerCleanup(`delete paged reviews for product ${productOne.id}`, async () => {
        await adminApi.bulkReviews('delete', seededIds);
      });

      await customerStorefront.reload();
      await expect(customerPage.getByText('Showing 5 of 6 other reviews')).toBeVisible({
        timeout: 15_000,
      });
      const loadMoreBtn = customerPage.getByRole('button', { name: 'Load more reviews' });
      await expect(loadMoreBtn).toBeVisible();

      const loadMoreRes = customerPage.waitForResponse(
        (res) =>
          res.url().includes(`/products/${productOne.id}/reviews`) &&
          res.url().includes('page=2') &&
          res.ok(),
      );
      await loadMoreBtn.click();
      await loadMoreRes;

      await expect(customerPage.getByText('Showing 6 of 6 other reviews')).toBeVisible();
      await expect(loadMoreBtn).toBeHidden();

      // Hidden review lock: admin hides customer's review -> Not published badge, no Delete/Reply, API DELETE returns 403
      await adminApi.bulkReviews('hide', [reviewOneId!]);
      await customerStorefront.reload();

      await expect(ownCard.getByText('Not published', { exact: true })).toBeVisible();
      await expect(ownCard.getByRole('button', { name: 'Delete', exact: true })).toHaveCount(0);
      await expect(ownCard.getByRole('button', { name: 'Reply', exact: true })).toHaveCount(0);

      const deleteHiddenRes = await customerApiRequest(
        customerPage,
        'DELETE',
        `/account/reviews/${reviewOneId}`,
      );
      expect(deleteHiddenRes.status).toBe(403);
    } finally {
      await customer.dispose(true);
    }
  });
});
