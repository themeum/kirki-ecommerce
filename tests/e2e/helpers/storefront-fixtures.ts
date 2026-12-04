import { expect, test as base } from '@playwright/test';

import { startPageCoverage, stopAndCollectPageCoverage } from './coverage';
import { createCustomerSession, type CustomerSession } from './customer';
import { StorefrontHelper } from './storefront';
import { WpApiClient } from './wp-api';

type StorefrontFixtures = {
  coverageCollector: void;
  adminApi: WpApiClient;
  storefront: StorefrontHelper;
  customerSession: CustomerSession;
  uniqueId: string;
};

export const test = base.extend<StorefrontFixtures>({
  coverageCollector: [
    async ({ page }, use) => {
      const started = await startPageCoverage(page);

      try {
        await use();
      } finally {
        await stopAndCollectPageCoverage(page, started);
      }
    },
    { auto: true },
  ],
  adminApi: async ({ browser }, use) => {
    const client = await WpApiClient.fromAdminContext(browser);

    try {
      await use(client);
    } finally {
      await client.dispose();
    }
  },
  storefront: async ({ page, adminApi }, use, testInfo) => {
    const helper = new StorefrontHelper(page, adminApi);
    await use(helper);

    try {
      if (testInfo.status === testInfo.expectedStatus) {
        helper.assertNoRuntimeErrors();
      }
    } finally {
      helper.dispose();
    }
  },
  customerSession: async ({ browser, adminApi, uniqueId }, use, testInfo) => {
    const session = await createCustomerSession(browser, adminApi, uniqueId);

    try {
      await use(session);
    } finally {
      await session.dispose(testInfo.status === testInfo.expectedStatus);
    }
  },
  uniqueId: async ({}, use) => {
    const suffix = Math.random().toString(36).slice(2, 6);
    await use(`e2e-${Date.now().toString(36)}-${suffix}`);
  },
});

export { expect };
