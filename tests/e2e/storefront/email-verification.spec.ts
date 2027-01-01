import type { Browser } from '@playwright/test';

import { startPageCoverage, stopAndCollectPageCoverage } from '../helpers/coverage';
import { e2eEnv } from '../helpers/env';
import { StorefrontHelper } from '../helpers/storefront';
import {
  buildOrderCouponPayload,
  buildSimpleProductPayload,
  ensureGuestCheckoutEnabled,
  fillCheckoutShippingDetails,
  resolveStoreDestination,
} from '../helpers/storefront-data';
import { expect, test } from '../helpers/storefront-fixtures';
import type { WpApiClient } from '../helpers/wp-api';
import { wpCliUserMetaGet, wpCliUserUpdateEmail } from '../helpers/wp-cli';

const openLoggedInWpUser = async (
  browser: Browser,
  adminApi: WpApiClient,
  credentials: { username: string; password: string },
) => {
  const context = await browser.newContext({
    baseURL: e2eEnv.wpUrl,
    viewport: { width: 1440, height: 900 },
    storageState: { cookies: [], origins: [] },
  });
  const page = await context.newPage();
  const coverageStarted = await startPageCoverage(page);

  await page.goto(`${e2eEnv.wpUrl}/wp-login.php`, { waitUntil: 'load' });
  await page.locator('#user_login').fill(credentials.username);
  await page.locator('#user_pass').fill(credentials.password);
  await page.locator('#wp-submit').click();
  await page.waitForURL((url) => !url.pathname.endsWith('/wp-login.php'), {
    waitUntil: 'domcontentloaded',
    timeout: 30_000,
  });

  const storefront = new StorefrontHelper(page, adminApi);

  return {
    page,
    storefront,
    dispose: async (checkErrors: boolean) => {
      try {
        if (checkErrors) {
          storefront.assertNoRuntimeErrors();
        }
      } finally {
        await stopAndCollectPageCoverage(page, coverageStarted);
        storefront.dispose();
        await context.close();
      }
    },
  };
};

test.describe('Storefront email verification and guest order merge protection', () => {
  test('prevents guest order takeover across email change and links guest orders only after verifying the matching email', async ({
    browser,
    page,
    adminApi,
    storefront,
    uniqueId,
  }) => {
    test.setTimeout(150_000);
    await ensureGuestCheckoutEnabled(adminApi);

    const safeToken = uniqueId.replace(/[^a-z0-9]/gi, '').toLowerCase();
    const victimEmail = `victim-${safeToken}@example.com`;
    const attackerEmail = `attacker-${safeToken}@example.com`;
    const productTitle = `E2E Verify Item ${uniqueId}`;
    const couponCode = `E2EVER${safeToken.slice(-6).toUpperCase()}`;

    const destination = await resolveStoreDestination(adminApi);
    const product = await adminApi.createProduct(buildSimpleProductPayload(productTitle, '40.00'));
    await adminApi.createCoupon(
      buildOrderCouponPayload(`E2E Verify Coupon ${uniqueId}`, couponCode, 10),
    );
    const offlinePayment = await adminApi.createOfflinePayment({
      name: `E2E Verify COD ${uniqueId.slice(-4)}`,
      instructions: 'Offline payment for email verification E2E.',
    });

    // 1. Place a guest order under victimEmail and verify storefront discount negative formatting
    await storefront.gotoProduct(product.slug);
    const addCartRes = page.waitForResponse(
      (response) =>
        response.url().includes('/cart/items') && response.request().method() === 'POST',
    );
    await page.getByRole('button', { name: 'Add to Cart' }).click();
    expect((await addCartRes).ok()).toBe(true);

    await storefront.gotoCheckout();
    await expect(page.locator('.kecom-checkout-page')).toBeVisible();

    await page.locator('#coupon-code').fill(couponCode);
    const applyCouponRes = page.waitForResponse(
      (response) => response.url().includes('/cart/coupon') && response.request().method() === 'POST',
    );
    await page.getByRole('button', { name: 'Apply Discount' }).click();
    expect((await applyCouponRes).ok()).toBe(true);

    const discountValue = page.locator('.kecom-discount-rows .kecom-summary-value').first();
    await expect(discountValue).toBeVisible();
    const discountText = (await discountValue.textContent())?.trim() ?? '';
    expect(discountText, 'Storefront discount must show minus sign before currency symbol').toMatch(
      /^-[^\d\s]+\d/,
    );
    expect(discountText).not.toMatch(/^[^\d\s]+-/);

    await page.locator('#contact-email').fill(victimEmail);
    await fillCheckoutShippingDetails(page, destination, {
      firstName: 'Victim',
      lastName: `Guest-${safeToken.slice(-4)}`,
      addressLine1: '101 Guest Lane',
      phone: '+15557008000',
    });

    const firstShipping = page.locator('input[name="shipping_method"]').first();
    await expect(firstShipping).toBeVisible({ timeout: 15_000 });
    if (!(await firstShipping.isChecked())) {
      await firstShipping.check();
    }

    const paymentRadio = page.locator(
      `input[name="payment_provider"][value="${offlinePayment.id}"]`,
    );
    await expect(paymentRadio).toBeVisible({ timeout: 15_000 });
    await paymentRadio.check();

    const consentBoxes = page.locator('.kecom-consent input[type="checkbox"]');
    const consentCount = await consentBoxes.count();
    for (let i = 0; i < consentCount; i += 1) {
      await consentBoxes.nth(i).check();
    }

    await page.getByRole('button', { name: 'Place Order' }).click();
    await page.waitForURL(/order=success.*uuid=|uuid=.*order=success/, {
      waitUntil: 'domcontentloaded',
      timeout: 30_000,
    });

    const orderUuid = new URL(page.url()).searchParams.get('uuid');
    expect(orderUuid).toBeTruthy();

    const orders = await adminApi.listOrders({ limit: 20 });
    const guestOrder = orders.find((entry) => entry.uuid === orderUuid);
    expect(guestOrder, `Guest order ${orderUuid} must exist`).toBeDefined();
    adminApi.registerCleanup(`delete guest order ${guestOrder!.id}`, async () => {
      await adminApi.deleteOrder(guestOrder!.id);
    });

    const storefrontUrls = await storefront.getUrls();

    // 2. Attacker registers with attackerEmail, requests a verification token, then changes email to victimEmail
    const attackerUsername = `e2eatt_${safeToken.slice(-8)}`;
    const attackerPassword = `AttPass!${safeToken.slice(-6)}9`;
    const attackerUser = await adminApi.createWpUser({
      username: attackerUsername,
      email: attackerEmail,
      password: attackerPassword,
      first_name: 'Attacker',
      last_name: 'User',
      roles: ['subscriber'],
    });

    const attackerSession = await openLoggedInWpUser(browser, adminApi, {
      username: attackerUsername,
      password: attackerPassword,
    });

    try {
      const { page: attackerPage, storefront: attackerStorefront } = attackerSession;
      await attackerStorefront.gotoAccount();

      await expect(
        attackerPage.getByText(
          'Confirm your email address to check for past orders and link them to your account',
        ),
      ).toBeVisible();
      await expect(attackerPage.getByText(guestOrder!.order_number)).toHaveCount(0);

      const resendRes = attackerPage.waitForResponse(
        (response) =>
          response.url().includes('/account/resend-verification-email') &&
          response.request().method() === 'POST',
      );
      await attackerPage.getByRole('button', { name: /Confirm Email/i }).click();
      await (await resendRes).text();
      await attackerPage.waitForTimeout(200);
      // Docker PHP has no local sendmail transport; wp_mail() fails AFTER token generation.
      attackerStorefront.clearRecordedErrors();

      const attackerToken = wpCliUserMetaGet(attackerUser.id, 'kecom_email_verification_token');
      const tokenBoundEmail = wpCliUserMetaGet(attackerUser.id, 'kecom_email_verification_email');
      expect(attackerToken).toBeTruthy();
      expect(tokenBoundEmail).toBe(attackerEmail);

      // Change attacker's WP email to victimEmail (fires profile_update -> ResetEmailVerificationOnEmailChange)
      wpCliUserUpdateEmail(attackerUser.id, victimEmail);

      expect(
        wpCliUserMetaGet(attackerUser.id, 'kecom_email_verification_token'),
        'Changing WP email must clear pending email verification token',
      ).toBeNull();

      // Replaying the pre-change token must fail and must NOT link victimEmail's guest order
      await attackerPage.goto(
        `${storefrontUrls.account}/action/?action=email_verify&token=${encodeURIComponent(attackerToken!)}`,
        { waitUntil: 'domcontentloaded' },
      );
      await attackerStorefront.waitForReady();

      await expect(
        attackerPage.getByText('The email verification link is invalid or has expired.'),
      ).toBeVisible();
      await expect(
        attackerPage.getByText(
          'Confirm your email address to check for past orders and link them to your account',
        ),
      ).toBeVisible();
      await expect(attackerPage.getByText(guestOrder!.order_number)).toHaveCount(0);

      const untouchedOrder = await adminApi.getOrder(guestOrder!.id);
      expect(untouchedOrder.customer_id).toBeNull();
    } finally {
      await attackerSession.dispose(true);
      await adminApi.deleteWpUser(attackerUser.id);
    }

    // 3. Legitimate user with victimEmail does NOT get guest orders before verification, then merges on verify
    const victimUsername = `e2evic_${safeToken.slice(-8)}`;
    const victimPassword = `VicPass!${safeToken.slice(-6)}9`;
    const victimUser = await adminApi.createWpUser({
      username: victimUsername,
      email: victimEmail,
      password: victimPassword,
      first_name: 'Victim',
      last_name: 'Legit',
      roles: ['subscriber'],
    });

    const victimSession = await openLoggedInWpUser(browser, adminApi, {
      username: victimUsername,
      password: victimPassword,
    });

    try {
      const { page: victimPage, storefront: victimStorefront } = victimSession;
      await victimStorefront.gotoAccount();

      // Creating a WP user no longer auto-attaches guest customers before email verification
      await expect(
        victimPage.getByText(
          'Confirm your email address to check for past orders and link them to your account',
        ),
      ).toBeVisible();
      await expect(victimPage.getByText(guestOrder!.order_number)).toHaveCount(0);

      const resendRes = victimPage.waitForResponse(
        (response) =>
          response.url().includes('/account/resend-verification-email') &&
          response.request().method() === 'POST',
      );
      await victimPage.getByRole('button', { name: /Confirm Email/i }).click();
      await (await resendRes).text();
      await victimPage.waitForTimeout(200);
      victimStorefront.clearRecordedErrors();

      const victimToken = wpCliUserMetaGet(victimUser.id, 'kecom_email_verification_token');
      expect(victimToken).toBeTruthy();

      await victimPage.goto(
        `${storefrontUrls.account}/action/?action=email_verify&token=${encodeURIComponent(victimToken!)}`,
        { waitUntil: 'domcontentloaded' },
      );
      await victimStorefront.waitForReady();

      await expect(
        victimPage.getByText(
          'Your email address has been verified successfully. Past orders have been linked to your account.',
        ),
      ).toBeVisible();
      await expect(
        victimPage.getByText(
          'Confirm your email address to check for past orders and link them to your account',
        ),
      ).toHaveCount(0);
      await expect(victimPage.getByText(guestOrder!.order_number).first()).toBeVisible();

      const mergedOrder = await adminApi.getOrder(guestOrder!.id);
      expect(mergedOrder.customer_id).toBeGreaterThan(0);

      const mergedCustomerId = mergedOrder.customer_id!;
      adminApi.registerCleanup(`delete merged customer ${mergedCustomerId}`, async () => {
        await adminApi.deleteCustomer(mergedCustomerId);
      });
    } finally {
      await victimSession.dispose(true);
    }
  });
});
