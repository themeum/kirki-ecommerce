import { defineConfig, devices } from '@playwright/test';

import { e2eEnv } from './helpers/env';

const isCI = Boolean(process.env.CI);

export default defineConfig({
  testDir: '.',
  globalSetup: './global-setup.ts',
  globalTeardown: './global-teardown.ts',
  fullyParallel: false,
  workers: 1,
  forbidOnly: isCI,
  retries: isCI ? 2 : 0,
  timeout: 60_000,
  expect: {
    timeout: 15_000,
  },
  outputDir: 'test-results',
  reporter: isCI
    ? [['github'], ['html', { open: 'never', outputFolder: 'playwright-report' }]]
    : [['list'], ['html', { open: 'never', outputFolder: 'playwright-report' }]],
  use: {
    baseURL: e2eEnv.wpUrl,
    viewport: { width: 1440, height: 900 },
    screenshot: 'only-on-failure',
    trace: 'on-first-retry',
  },
  projects: [
    {
      name: 'setup',
      testMatch: /setup\/.*\.setup\.ts/,
    },
    {
      name: 'merchant-onboarding',
      testMatch: /merchant\/onboarding\.spec\.ts/,
      dependencies: ['setup'],
      use: {
        ...devices['Desktop Chrome'],
        viewport: { width: 1440, height: 900 },
        storageState: e2eEnv.adminAuthFile,
      },
    },
    {
      name: 'merchant-dashboard',
      testMatch: /merchant\/.*\.spec\.ts/,
      testIgnore: /merchant\/onboarding\.spec\.ts/,
      dependencies: ['merchant-onboarding'],
      use: {
        ...devices['Desktop Chrome'],
        viewport: { width: 1440, height: 900 },
        storageState: e2eEnv.adminAuthFile,
      },
    },
    {
      name: 'storefront',
      testMatch: /storefront\/.*\.spec\.ts/,
      dependencies: isCI ? ['setup', 'merchant-onboarding'] : ['setup'],
      use: {
        ...devices['Desktop Chrome'],
        viewport: { width: 1440, height: 900 },
        storageState: { cookies: [], origins: [] },
      },
    },
  ],
  ...(e2eEnv.skipWebServer
    ? {}
    : {
        webServer: {
          command: 'npm run dev:app',
          cwd: e2eEnv.repoRoot,
          url: `${e2eEnv.viteUrl}/@vite/client`,
          reuseExistingServer: !isCI,
          timeout: 60_000,
        },
      }),
});
