import { type ConsoleMessage, expect, type Page } from '@playwright/test';

export type KirkiEcommerceRuntimeConfig = {
  site_url: string;
  site_title: string;
  rest_url_base: string;
  rest_nonce: string;
  version: string;
  is_dev: boolean;
  assets_url: string;
  is_onboarded: boolean;
  is_setup_complete: boolean;
};

declare global {
  interface Window {
    kirki_ecommerce?: KirkiEcommerceRuntimeConfig;
  }
}

export const DASHBOARD_BASE_PATH = '/wp-admin/admin.php?page=kirki-ecommerce';

export const dashboardUrl = (hashRoute = '/'): string => {
  const normalized = hashRoute.startsWith('/') ? hashRoute : `/${hashRoute}`;
  return `${DASHBOARD_BASE_PATH}#${normalized}`;
};

export const waitForDashboardReady = async (page: Page): Promise<void> => {
  const readyRoot = page.locator('#kirki-ecommerce-root.kirki-ecommerce-root--ready');
  await expect(readyRoot).toBeAttached({ timeout: 30_000 });
  await expect(readyRoot).toHaveCSS('visibility', 'visible', { timeout: 30_000 });
};

const IGNORED_WP_CORE_CONSOLE_ERRORS = [
  'Permissions policy violation: unload is not allowed in this document.',
];

const isIgnoredFaviconNotFound = (text: string, locationUrl: string): boolean => {
  return text.includes('status of 404') && locationUrl.endsWith('/favicon.ico');
};

export class DashboardHelper {
  private readonly consoleErrors: string[] = [];
  private readonly pageErrors: string[] = [];
  private disposed = false;

  private readonly onConsole = (message: ConsoleMessage): void => {
    if (message.type() !== 'error') {
      return;
    }

    const text = message.text();
    const locationUrl = message.location()?.url ?? '';

    if (
      IGNORED_WP_CORE_CONSOLE_ERRORS.some((ignored) => text.includes(ignored)) ||
      isIgnoredFaviconNotFound(text, locationUrl)
    ) {
      return;
    }

    this.consoleErrors.push(locationUrl ? `${text} (${locationUrl})` : text);
  };

  private readonly onPageError = (error: Error): void => {
    this.pageErrors.push(error.stack ?? error.message);
  };

  constructor(private readonly page: Page) {
    this.page.on('console', this.onConsole);
    this.page.on('pageerror', this.onPageError);
  }

  async goto(hashRoute = '/'): Promise<void> {
    await this.page.goto(dashboardUrl(hashRoute), { waitUntil: 'domcontentloaded' });
    await waitForDashboardReady(this.page);
  }

  async reload(): Promise<void> {
    await this.page.reload({ waitUntil: 'domcontentloaded' });
    await waitForDashboardReady(this.page);
  }

  async getConfig(): Promise<KirkiEcommerceRuntimeConfig> {
    const config = await this.page.evaluate(() => window.kirki_ecommerce);

    if (!config) {
      throw new Error('window.kirki_ecommerce is not available on the current page.');
    }

    return config;
  }

  async getHashPath(): Promise<string> {
    return this.page.evaluate(() => {
      const hash = window.location.hash;
      return hash.startsWith('#') ? hash.slice(1) : '/';
    });
  }

  clearRecordedErrors(): void {
    this.consoleErrors.length = 0;
    this.pageErrors.length = 0;
  }

  assertNoRuntimeErrors(): void {
    expect(this.pageErrors, `Uncaught page errors:\n${this.pageErrors.join('\n')}`).toEqual([]);
    expect(this.consoleErrors, `Browser console errors:\n${this.consoleErrors.join('\n')}`).toEqual(
      [],
    );
  }

  dispose(): void {
    if (this.disposed) {
      return;
    }

    this.disposed = true;
    this.page.off('console', this.onConsole);
    this.page.off('pageerror', this.onPageError);
  }
}
