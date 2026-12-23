import { type Browser, type BrowserContext, expect, type Page } from '@playwright/test';

import { startPageCoverage, stopAndCollectPageCoverage } from './coverage';
import { e2eEnv } from './env';
import { StorefrontHelper } from './storefront';
import type { WpApiClient } from './wp-api';

export type CustomerSession = {
  context: BrowserContext;
  page: Page;
  storefront: StorefrontHelper;
  userId: number;
  customerId: number;
  username: string;
  email: string;
  password: string;
  firstName: string;
  lastName: string;
  dispose: (checkErrors: boolean) => Promise<void>;
};

export const createCustomerSession = async (
  browser: Browser,
  adminApi: WpApiClient,
  uniqueId: string,
): Promise<CustomerSession> => {
  const safeToken = uniqueId.replace(/[^a-z0-9]/gi, '').toLowerCase();
  const username = `e2ecust_${safeToken}`;
  const email = `customer-${uniqueId}@example.com`;
  const password = `E2ePass!${safeToken.slice(-6)}9`;
  const firstName = 'Ada';
  const lastName = `Shopper-${uniqueId.slice(-4)}`;

  const wpUser = await adminApi.createWpUser({
    username,
    email,
    password,
    first_name: firstName,
    last_name: lastName,
    name: `${firstName} ${lastName}`,
    roles: ['subscriber'],
  });

  const customer = await adminApi.createCustomer({
    first_name: firstName,
    last_name: lastName,
    email,
    phone: '+15551234567',
    accepts_marketing: false,
    create_wordpress_user: false,
    addresses: [],
    tags: [],
  });

  const context = await browser.newContext({
    baseURL: e2eEnv.wpUrl,
    viewport: { width: 1440, height: 900 },
    storageState: { cookies: [], origins: [] },
  });

  const page = await context.newPage();
  const coverageStarted = await startPageCoverage(page);
  const loginUrl = `${e2eEnv.wpUrl}/wp-login.php`;

  await page.goto(loginUrl, { waitUntil: 'load' });
  const userInput = page.locator('#user_login');
  const passInput = page.locator('#user_pass');
  await userInput.fill(username);
  await passInput.fill(password);
  await expect(userInput).toHaveValue(username);
  await expect(passInput).toHaveValue(password);
  await page.locator('#wp-submit').click();

  await page.waitForURL((url) => !url.pathname.endsWith('/wp-login.php'), {
    waitUntil: 'domcontentloaded',
    timeout: 30_000,
  });

  const storefront = new StorefrontHelper(page, adminApi);

  return {
    context,
    page,
    storefront,
    userId: wpUser.id,
    customerId: customer.id,
    username,
    email,
    password,
    firstName,
    lastName,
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
