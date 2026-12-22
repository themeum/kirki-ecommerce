import type { Browser, BrowserContext, Page } from '@playwright/test';

import { DASHBOARD_BASE_PATH, waitForDashboardReady } from './dashboard';
import { e2eEnv } from './env';

type ApiEnvelope<T> = {
  success?: boolean;
  message?: string;
  data: T;
};

type CleanupEntry = {
  label: string;
  run: () => Promise<void>;
};

export type StorefrontPageEntry = {
  id: number | null;
  key: 'shop' | 'cart' | 'checkout' | 'account' | string;
  name: string;
  title: string;
  slug: string | null;
  url: string | null;
  status: 'active' | 'inactive' | 'not-found';
};

export type CreatedProduct = {
  id: number;
  title: string;
  slug: string;
  name?: string;
};

export type CreatedCoupon = {
  id: number;
  title: string;
  code: string;
};

export type CreatedOfflinePayment = {
  id: string;
  name: string;
  is_enabled: boolean;
  is_offline: boolean;
};

export type CreatedWpUser = {
  id: number;
  username: string;
  email: string;
  name: string;
};

export type CreatedWpPage = {
  id: number;
  slug: string;
  link: string;
  status: string;
};

export type CreatedEntity = {
  id: number;
  name?: string;
  title?: string;
  slug?: string;
};

export type AdminOrderSummary = {
  id: number;
  uuid: string;
  order_number: string;
  customer_id: number | null;
  customer?: {
    first_name?: string;
    last_name?: string;
    email?: string;
    phone?: string;
  };
  is_guest?: boolean;
  status?: string;
  items?: Array<{
    id?: number;
    product_id?: number;
    title?: string;
    quantity?: number;
  }>;
};

type WpApiClientOptions = {
  initMode?: 'dashboard' | 'storefront';
  ownedContext?: BrowserContext;
};

export class WpApiClient {
  private restUrlBase: string | null = null;
  private restNonce: string | null = null;
  private readonly cleanups: CleanupEntry[] = [];
  private readonly initMode: 'dashboard' | 'storefront';
  private readonly ownedContext?: BrowserContext;

  constructor(
    private readonly page: Page,
    options: WpApiClientOptions = {},
  ) {
    this.initMode = options.initMode ?? 'dashboard';
    this.ownedContext = options.ownedContext;
  }

  static async fromAdminContext(browser: Browser): Promise<WpApiClient> {
    const context = await browser.newContext({
      baseURL: e2eEnv.wpUrl,
      storageState: e2eEnv.adminAuthFile,
    });
    const page = await context.newPage();
    return new WpApiClient(page, { initMode: 'storefront', ownedContext: context });
  }

  private async ensureAuthContext(): Promise<{ baseUrl: string; nonce: string }> {
    if (this.restUrlBase && this.restNonce) {
      return { baseUrl: this.restUrlBase, nonce: this.restNonce };
    }

    const current = await this.page.evaluate(() => ({
      baseUrl: window.kirki_ecommerce?.rest_url_base ?? null,
      nonce: window.kirki_ecommerce?.rest_nonce ?? null,
    }));

    if (current.baseUrl && current.nonce) {
      this.restUrlBase = current.baseUrl.replace(/\/+$/, '');
      this.restNonce = current.nonce;
      return { baseUrl: this.restUrlBase, nonce: this.restNonce };
    }

    if (this.initMode === 'storefront') {
      await this.page.goto('/', { waitUntil: 'domcontentloaded' });
    } else {
      await this.page.goto(DASHBOARD_BASE_PATH, { waitUntil: 'domcontentloaded' });
      await waitForDashboardReady(this.page);
    }

    const loaded = await this.page.evaluate(() => ({
      baseUrl: window.kirki_ecommerce?.rest_url_base ?? null,
      nonce: window.kirki_ecommerce?.rest_nonce ?? null,
      isLoggedIn: (window.kirki_ecommerce as { is_logged_in?: boolean } | undefined)?.is_logged_in,
    }));

    if (!loaded.baseUrl || !loaded.nonce) {
      throw new Error('Could not read rest_url_base or rest_nonce from window.kirki_ecommerce.');
    }

    if (loaded.isLoggedIn === false) {
      throw new Error(
        'Admin authentication state is not logged in. Re-run the setup project to refresh tests/e2e/.auth/admin.json.',
      );
    }

    this.restUrlBase = loaded.baseUrl.replace(/\/+$/, '');
    this.restNonce = loaded.nonce;
    return { baseUrl: this.restUrlBase, nonce: this.restNonce };
  }

  private getWpV2BaseUrl(restUrlBase: string): string {
    if (restUrlBase.includes('/kirki/ecommerce/v1')) {
      return restUrlBase.replace(/\/kirki\/ecommerce\/v1\/?$/, '/wp/v2');
    }

    return `${e2eEnv.wpUrl}/wp-json/wp/v2`;
  }

  private async requestJson<T>(
    method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE',
    endpointPath: string,
    options: {
      params?: Record<string, string | number | boolean>;
      data?: unknown;
      allowNotFound?: boolean;
    } = {},
  ): Promise<T | null> {
    const { baseUrl, nonce } = await this.ensureAuthContext();
    const normalizedPath = endpointPath.startsWith('/') ? endpointPath : `/${endpointPath}`;
    const url = new URL(`${baseUrl}${normalizedPath}`);

    if (options.params) {
      for (const [key, value] of Object.entries(options.params)) {
        url.searchParams.set(key, String(value));
      }
    }

    const response = await this.page.request.fetch(url.toString(), {
      method,
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-WP-Nonce': nonce,
      },
      ...(options.data !== undefined ? { data: options.data } : {}),
    });

    if (options.allowNotFound && response.status() === 404) {
      return null;
    }

    if (!response.ok()) {
      const body = await response.text();
      throw new Error(`REST ${method} ${normalizedPath} failed (${response.status()}): ${body}`);
    }

    const json = (await response.json()) as ApiEnvelope<T>;
    return json.data;
  }

  private async requestWpV2<T>(
    method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE',
    endpointPath: string,
    options: {
      params?: Record<string, string | number | boolean>;
      data?: unknown;
      allowNotFound?: boolean;
    } = {},
  ): Promise<T | null> {
    const { baseUrl, nonce } = await this.ensureAuthContext();
    const wpV2Base = this.getWpV2BaseUrl(baseUrl);
    const normalizedPath = endpointPath.startsWith('/') ? endpointPath : `/${endpointPath}`;
    const url = new URL(`${wpV2Base}${normalizedPath}`);

    if (options.params) {
      for (const [key, value] of Object.entries(options.params)) {
        url.searchParams.set(key, String(value));
      }
    }

    const response = await this.page.request.fetch(url.toString(), {
      method,
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-WP-Nonce': nonce,
      },
      ...(options.data !== undefined ? { data: options.data } : {}),
    });

    if (options.allowNotFound && response.status() === 404) {
      return null;
    }

    if (!response.ok()) {
      const body = await response.text();
      throw new Error(`WP REST ${method} ${normalizedPath} failed (${response.status()}): ${body}`);
    }

    return (await response.json()) as T;
  }

  registerCleanup(label: string, run: () => Promise<void>): void {
    this.cleanups.push({ label, run });
  }

  async runCleanups(): Promise<void> {
    const errors: string[] = [];

    while (this.cleanups.length > 0) {
      const entry = this.cleanups.pop();

      if (!entry) {
        continue;
      }

      try {
        await entry.run();
      } catch (error) {
        const message = error instanceof Error ? error.message : String(error);
        errors.push(`${entry.label}: ${message}`);
      }
    }

    if (errors.length > 0) {
      throw new Error(`E2E cleanup failed:\n${errors.join('\n')}`);
    }
  }

  async dispose(): Promise<void> {
    let cleanupError: unknown;

    try {
      await this.runCleanups();
    } catch (error) {
      cleanupError = error;
    } finally {
      if (this.ownedContext) {
        await this.ownedContext.close();
      }
    }

    if (cleanupError) {
      throw cleanupError;
    }
  }

  async get<T>(
    endpointPath: string,
    params?: Record<string, string | number | boolean>,
  ): Promise<T> {
    const data = await this.requestJson<T>('GET', endpointPath, { params });
    return data as T;
  }

  async post<T>(endpointPath: string, data?: unknown): Promise<T> {
    const result = await this.requestJson<T>('POST', endpointPath, { data });
    return result as T;
  }

  async put<T>(endpointPath: string, data?: unknown): Promise<T> {
    const result = await this.requestJson<T>('PUT', endpointPath, { data });
    return result as T;
  }

  async patch<T>(endpointPath: string, data?: unknown): Promise<T> {
    const result = await this.requestJson<T>('PATCH', endpointPath, { data });
    return result as T;
  }

  async delete(endpointPath: string, allowNotFound = true): Promise<void> {
    await this.requestJson('DELETE', endpointPath, { allowNotFound });
  }

  async createProduct(payload: Record<string, unknown>): Promise<CreatedProduct> {
    const created = await this.post<CreatedProduct>('/products', payload);
    this.registerCleanup(`delete product ${created.id}`, async () => {
      await this.delete(`/products/${created.id}`);
    });
    return created;
  }

  async deleteProduct(id: number | string): Promise<void> {
    await this.delete(`/products/${id}`);
  }

  async createCategory(payload: Record<string, unknown>): Promise<CreatedEntity> {
    const created = await this.post<CreatedEntity>('/categories', payload);
    this.registerCleanup(`delete category ${created.id}`, async () => {
      await this.delete(`/categories/${created.id}`);
    });
    return created;
  }

  async createTag(payload: Record<string, unknown>): Promise<CreatedEntity> {
    const created = await this.post<CreatedEntity>('/tags', payload);
    this.registerCleanup(`delete tag ${created.id}`, async () => {
      await this.delete(`/tags/${created.id}`);
    });
    return created;
  }

  async createCollection(payload: Record<string, unknown>): Promise<CreatedEntity> {
    const created = await this.post<CreatedEntity>('/collections', payload);
    this.registerCleanup(`delete collection ${created.id}`, async () => {
      await this.delete(`/collections/${created.id}`);
    });
    return created;
  }

  async createBrand(payload: Record<string, unknown>): Promise<CreatedEntity> {
    const created = await this.post<CreatedEntity>('/brands', payload);
    this.registerCleanup(`delete brand ${created.id}`, async () => {
      await this.delete(`/brands/${created.id}`);
    });
    return created;
  }

  async createAttribute(payload: Record<string, unknown>): Promise<CreatedEntity> {
    const created = await this.post<CreatedEntity>('/attributes', payload);
    this.registerCleanup(`delete attribute ${created.id}`, async () => {
      await this.delete(`/attributes/${created.id}`);
    });
    return created;
  }

  async createShippingProfile(payload: Record<string, unknown>): Promise<CreatedEntity> {
    const created = await this.post<CreatedEntity>('/shipping-profiles', payload);
    this.registerCleanup(`delete shipping profile ${created.id}`, async () => {
      await this.delete(`/shipping-profiles/${created.id}`);
    });
    return created;
  }

  async createTaxProfile(payload: Record<string, unknown>): Promise<CreatedEntity> {
    const created = await this.post<CreatedEntity>('/tax-profiles', payload);
    this.registerCleanup(`delete tax profile ${created.id}`, async () => {
      await this.delete(`/tax-profiles/${created.id}`);
    });
    return created;
  }

  async createCurrency(payload: Record<string, unknown>): Promise<CreatedEntity> {
    const created = await this.post<CreatedEntity>('/currencies', payload);
    this.registerCleanup(`delete currency ${created.id}`, async () => {
      await this.delete(`/currencies/${created.id}`);
    });
    return created;
  }

  async createOrder(payload: Record<string, unknown>): Promise<AdminOrderSummary> {
    const created = await this.post<AdminOrderSummary>('/orders', payload);
    this.registerCleanup(`delete order ${created.id}`, async () => {
      await this.delete(`/orders/${created.id}`);
    });
    return created;
  }

  async createWpPage(payload: {
    title: string;
    content: string;
    status?: 'publish' | 'draft';
    slug?: string;
  }): Promise<CreatedWpPage> {
    const created = await this.requestWpV2<CreatedWpPage>('POST', '/pages', {
      data: {
        status: 'publish',
        ...payload,
      },
    });

    if (!created) {
      throw new Error('WordPress page creation returned an empty response.');
    }

    this.registerCleanup(`delete wp page ${created.id}`, async () => {
      await this.deleteWpPage(created.id);
    });

    return created;
  }

  async deleteWpPage(id: number | string): Promise<void> {
    await this.requestWpV2('DELETE', `/pages/${id}`, {
      params: { force: true },
      allowNotFound: true,
    });
  }

  async uploadTestImage(filename = 'e2e-test-pixel.png'): Promise<{ id: number; source_url: string }> {
    const { baseUrl, nonce } = await this.ensureAuthContext();
    const wpV2Base = this.getWpV2BaseUrl(baseUrl);
    // Valid 1x1 PNG pixel
    const pngBuffer = Buffer.from(
      'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
      'base64',
    );

    const response = await this.page.request.fetch(`${wpV2Base}/media`, {
      method: 'POST',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'image/png',
        'Content-Disposition': `attachment; filename="${filename}"`,
        'X-WP-Nonce': nonce,
      },
      data: pngBuffer,
    });

    if (!response.ok()) {
      const body = await response.text();
      throw new Error(`WP REST POST /media failed (${response.status()}): ${body}`);
    }

    const uploaded = (await response.json()) as { id: number; source_url: string };
    this.registerCleanup(`delete wp media ${uploaded.id}`, async () => {
      await this.requestWpV2('DELETE', `/media/${uploaded.id}`, {
        params: { force: true },
        allowNotFound: true,
      });
    });

    return uploaded;
  }

  async createCustomer(
    payload: Record<string, unknown>,
  ): Promise<{ id: number; email: string; first_name?: string; last_name?: string }> {
    const created = await this.post<{
      id: number;
      email: string;
      first_name?: string;
      last_name?: string;
    }>('/customers', payload);
    this.registerCleanup(`delete customer ${created.id}`, async () => {
      await this.delete(`/customers/${created.id}`);
    });
    return created;
  }

  async deleteCustomer(id: number | string): Promise<void> {
    await this.delete(`/customers/${id}`);
  }

  async createCoupon(payload: Record<string, unknown>): Promise<CreatedCoupon> {
    const created = await this.post<CreatedCoupon>('/coupons', payload);
    this.registerCleanup(`delete coupon ${created.id}`, async () => {
      await this.delete(`/coupons/${created.id}`);
    });
    return created;
  }

  async deleteCoupon(id: number | string): Promise<void> {
    await this.delete(`/coupons/${id}`);
  }

  async createOfflinePayment(payload: {
    name: string;
    is_enabled?: boolean;
    is_offline?: boolean;
    instructions?: string;
  }): Promise<CreatedOfflinePayment> {
    const created = await this.post<CreatedOfflinePayment>('/offline-payments', {
      is_enabled: true,
      is_offline: true,
      ...payload,
    });
    this.registerCleanup(`delete offline payment ${created.id}`, async () => {
      await this.deleteOfflinePayment(created.id);
    });
    return created;
  }

  async deleteOfflinePayment(id: string): Promise<void> {
    await this.delete(`/offline-payments/${id}`);
  }

  async listOrders(
    params?: Record<string, string | number | boolean>,
  ): Promise<AdminOrderSummary[]> {
    const data = await this.get<
      AdminOrderSummary[] | { results?: AdminOrderSummary[]; data?: AdminOrderSummary[] }
    >('/orders', params);

    if (Array.isArray(data)) {
      return data;
    }

    return data.results ?? data.data ?? [];
  }

  async bulkReviews(
    action: 'approve' | 'unapprove' | 'hide' | 'spam' | 'delete',
    ids: number[],
  ): Promise<{ affected: number }> {
    return this.post<{ affected: number }>('/reviews/bulk', { action, ids });
  }

  async addReviewReply(
    reviewId: number,
    content: string,
  ): Promise<{ id: number; review_id: number; content: string; author_type: string }> {
    return this.post(`/reviews/${reviewId}/replies`, { content });
  }

  registerReviewCleanup(reviewId: number): void {
    this.registerCleanup(`delete review ${reviewId}`, async () => {
      await this.bulkReviews('delete', [reviewId]);
    });
  }

  async getOrder(id: number | string): Promise<AdminOrderSummary> {
    return this.get<AdminOrderSummary>(`/orders/${id}`);
  }

  async deleteOrder(id: number | string): Promise<void> {
    await this.delete(`/orders/${id}`);
  }

  async getStorefrontPages(): Promise<StorefrontPageEntry[]> {
    const advance = await this.getSettings<{ pages?: StorefrontPageEntry[] }>('advance');
    return advance.pages ?? [];
  }

  async createWpUser(payload: {
    username: string;
    email: string;
    password: string;
    first_name?: string;
    last_name?: string;
    name?: string;
    roles?: string[];
  }): Promise<CreatedWpUser> {
    const created = await this.requestWpV2<CreatedWpUser>('POST', '/users', {
      data: {
        roles: ['subscriber'],
        ...payload,
      },
    });

    if (!created) {
      throw new Error('WordPress user creation returned an empty response.');
    }

    this.registerCleanup(`delete wp user ${created.id}`, async () => {
      await this.deleteWpUser(created.id);
    });

    return created;
  }

  async deleteWpUser(id: number | string): Promise<void> {
    await this.requestWpV2('DELETE', `/users/${id}`, {
      params: { force: true, reassign: 1 },
      allowNotFound: true,
    });
  }

  async getSettings<T extends Record<string, unknown>>(key: string): Promise<T> {
    return this.get<T>(`/settings/${key}`);
  }

  async updateSettings(key: string, data: Record<string, unknown>): Promise<void> {
    await this.put('/settings', { key, data });
  }

  async snapshotSettings<T extends Record<string, unknown>>(
    key: string,
    toPayload?: (snapshot: T) => Record<string, unknown>,
  ): Promise<T> {
    const snapshot = await this.getSettings<T>(key);
    this.registerCleanup(`restore settings "${key}"`, async () => {
      await this.updateSettings(key, toPayload ? toPayload(snapshot) : snapshot);
    });
    return snapshot;
  }
}
