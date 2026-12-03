import { type ConsoleMessage, expect, type Page } from '@playwright/test';

import type { KirkiEcommerceRuntimeConfig } from './dashboard';
import { e2eEnv } from './env';
import type { WpApiClient } from './wp-api';

declare global {
  interface Window {
    Alpine?: unknown;
  }
}

export type StorefrontUrls = {
  shop: string;
  cart: string;
  checkout: string;
  account: string;
};

const isIgnoredFaviconNotFound = (text: string, locationUrl: string): boolean => {
  return text.includes('status of 404') && locationUrl.endsWith('/favicon.ico');
};

export const waitForStorefrontReady = async (page: Page): Promise<void> => {
  await page.waitForFunction(
    () => Boolean(window.Alpine && window.kirki_ecommerce),
    undefined,
    { timeout: 30_000 },
  );
};

export class StorefrontHelper {
  private readonly consoleErrors: string[] = [];
  private readonly pageErrors: string[] = [];
  private disposed = false;
  private cachedUrls: StorefrontUrls | null = null;

  private readonly onConsole = (message: ConsoleMessage): void => {
    if (message.type() !== 'error') {
      return;
    }

    const text = message.text();
    const locationUrl = message.location()?.url ?? '';

    if (isIgnoredFaviconNotFound(text, locationUrl)) {
      return;
    }

    this.consoleErrors.push(locationUrl ? `${text} (${locationUrl})` : text);
  };

  private readonly onPageError = (error: Error): void => {
    this.pageErrors.push(error.stack ?? error.message);
  };

  constructor(
    private readonly page: Page,
    private readonly adminApi: WpApiClient,
  ) {
    this.page.on('console', this.onConsole);
    this.page.on('pageerror', this.onPageError);
  }

  async getUrls(): Promise<StorefrontUrls> {
    if (this.cachedUrls) {
      return this.cachedUrls;
    }

    const pages = await this.adminApi.getStorefrontPages();
    const resolvePageUrl = (key: keyof StorefrontUrls): string => {
      const entry = pages.find((item) => item.key === key);

      if (!entry || entry.status !== 'active' || !entry.url) {
        throw new Error(
          `Kirki eCommerce storefront page "${key}" is missing or inactive (status: ${entry?.status ?? 'not-found'}). Run store onboarding or POST /pages/fix before running storefront E2E tests.`,
        );
      }

      return entry.url.replace(/\/+$/, '');
    };

    this.cachedUrls = {
      shop: resolvePageUrl('shop'),
      cart: resolvePageUrl('cart'),
      checkout: resolvePageUrl('checkout'),
      account: resolvePageUrl('account'),
    };

    return this.cachedUrls;
  }

  async gotoUrl(url: string): Promise<void> {
    await this.page.goto(url, { waitUntil: 'domcontentloaded' });
    await waitForStorefrontReady(this.page);
  }

  async gotoShop(params?: Record<string, string>): Promise<void> {
    const urls = await this.getUrls();
    const target = new URL(`${urls.shop}/`);

    if (params) {
      for (const [key, value] of Object.entries(params)) {
        target.searchParams.set(key, value);
      }
    }

    await this.gotoUrl(target.toString());
  }

  async gotoProduct(slug: string): Promise<void> {
    const urls = await this.getUrls();
    const normalizedSlug = slug.replace(/^\/+|\/+$/g, '');
    await this.gotoUrl(`${urls.shop}/${normalizedSlug}/`);
  }

  async gotoCart(): Promise<void> {
    const urls = await this.getUrls();
    await this.gotoUrl(`${urls.cart}/`);
  }

  async gotoCheckout(): Promise<void> {
    const urls = await this.getUrls();
    await this.gotoUrl(`${urls.checkout}/`);
  }

  async gotoAccount(subpath = ''): Promise<void> {
    const urls = await this.getUrls();
    const normalized = subpath.replace(/^\/+|\/+$/g, '');
    const target = normalized ? `${urls.account}/${normalized}/` : `${urls.account}/`;
    await this.gotoUrl(target);
  }

  async gotoOrderTracking(orderUuid: string): Promise<void> {
    await this.gotoUrl(`${e2eEnv.wpUrl}/kirki-ecommerce-order/${orderUuid}/`);
  }

  async reload(): Promise<void> {
    await this.page.reload({ waitUntil: 'domcontentloaded' });
    await waitForStorefrontReady(this.page);
  }

  async waitForReady(): Promise<void> {
    await waitForStorefrontReady(this.page);
  }

  async getConfig(): Promise<KirkiEcommerceRuntimeConfig> {
    const config = await this.page.evaluate(() => window.kirki_ecommerce);

    if (!config) {
      throw new Error('window.kirki_ecommerce is not available on the current storefront page.');
    }

    return config;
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
