import fs from 'node:fs';
import path from 'node:path';

import { expect, test as setup } from '@playwright/test';

import { DASHBOARD_BASE_PATH, waitForDashboardReady } from '../helpers/dashboard';
import { e2eEnv } from '../helpers/env';

setup('authenticate WordPress admin', async ({ page, request }) => {
  const loginUrl = `${e2eEnv.wpUrl}/wp-login.php`;

  try {
    const probe = await request.get(loginUrl, { timeout: 10_000 });

    if (probe.status() >= 500) {
      throw new Error(`HTTP ${probe.status()}`);
    }
  } catch (error) {
    const detail = error instanceof Error ? error.message : String(error);
    throw new Error(
      `WordPress at ${e2eEnv.wpUrl} is unreachable (${detail}). Start the Docker stack with ./bin/dev-up before running Playwright E2E tests.`,
    );
  }

  await page.goto(loginUrl, { waitUntil: 'load' });
  const userInput = page.locator('#user_login');
  const passInput = page.locator('#user_pass');
  await userInput.fill(e2eEnv.adminUser);
  await passInput.fill(e2eEnv.adminPassword);
  await expect(userInput).toHaveValue(e2eEnv.adminUser);
  await expect(passInput).toHaveValue(e2eEnv.adminPassword);
  await page.locator('#wp-submit').click();

  await page.waitForURL(/\/wp-admin\//, { waitUntil: 'domcontentloaded', timeout: 30_000 });

  await page.goto(DASHBOARD_BASE_PATH, { waitUntil: 'domcontentloaded' });

  if (!e2eEnv.skipWebServer) {
    await waitForDashboardReady(page);
  }

  const hasNonce = await page.evaluate(() => Boolean(window.kirki_ecommerce?.rest_nonce));
  expect(
    hasNonce,
    'window.kirki_ecommerce.rest_nonce was not injected on the merchant dashboard page',
  ).toBe(true);

  fs.mkdirSync(path.dirname(e2eEnv.adminAuthFile), { recursive: true });
  await page.context().storageState({ path: e2eEnv.adminAuthFile });
});
