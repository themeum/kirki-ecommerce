import { expect, test as base } from '@playwright/test';

import { DashboardHelper } from './dashboard';
import { WpApiClient } from './wp-api';

type E2EFixtures = {
  dashboard: DashboardHelper;
  wpApi: WpApiClient;
  uniqueId: string;
};

export const test = base.extend<E2EFixtures>({
  dashboard: async ({ page }, use, testInfo) => {
    const helper = new DashboardHelper(page);
    await use(helper);

    try {
      if (testInfo.status === testInfo.expectedStatus) {
        helper.assertNoRuntimeErrors();
      }
    } finally {
      helper.dispose();
    }
  },
  wpApi: async ({ page }, use) => {
    const client = new WpApiClient(page);

    try {
      await use(client);
    } finally {
      await client.runCleanups();
    }
  },
  uniqueId: async ({}, use) => {
    const suffix = Math.random().toString(36).slice(2, 6);
    await use(`e2e-${Date.now().toString(36)}-${suffix}`);
  },
});

export { expect };
