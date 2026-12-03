import type { Page } from '@playwright/test';

import { DASHBOARD_BASE_PATH, waitForDashboardReady } from './dashboard';

type ApiEnvelope<T> = {
  success?: boolean;
  message?: string;
  data: T;
};

type CleanupEntry = {
  label: string;
  run: () => Promise<void>;
};

export class WpApiClient {
  private restUrlBase: string | null = null;
  private restNonce: string | null = null;
  private readonly cleanups: CleanupEntry[] = [];

  constructor(private readonly page: Page) {}

  private async ensureAuthContext(): Promise<{ baseUrl: string; nonce: string }> {
    const current = await this.page.evaluate(() => ({
      baseUrl: window.kirki_ecommerce?.rest_url_base ?? null,
      nonce: window.kirki_ecommerce?.rest_nonce ?? null,
    }));

    if (current.baseUrl && current.nonce) {
      this.restUrlBase = current.baseUrl.replace(/\/+$/, '');
      this.restNonce = current.nonce;
      return { baseUrl: this.restUrlBase, nonce: this.restNonce };
    }

    if (this.restUrlBase && this.restNonce) {
      return { baseUrl: this.restUrlBase, nonce: this.restNonce };
    }

    await this.page.goto(DASHBOARD_BASE_PATH, { waitUntil: 'domcontentloaded' });
    await waitForDashboardReady(this.page);

    const loaded = await this.page.evaluate(() => ({
      baseUrl: window.kirki_ecommerce?.rest_url_base ?? null,
      nonce: window.kirki_ecommerce?.rest_nonce ?? null,
    }));

    if (!loaded.baseUrl || !loaded.nonce) {
      throw new Error('Could not read rest_url_base or rest_nonce from window.kirki_ecommerce.');
    }

    this.restUrlBase = loaded.baseUrl.replace(/\/+$/, '');
    this.restNonce = loaded.nonce;
    return { baseUrl: this.restUrlBase, nonce: this.restNonce };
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

  async delete(endpointPath: string, allowNotFound = true): Promise<void> {
    await this.requestJson('DELETE', endpointPath, { allowNotFound });
  }

  async createProduct(payload: Record<string, unknown>): Promise<{ id: number; name: string }> {
    const created = await this.post<{ id: number; name: string }>('/products', payload);
    this.registerCleanup(`delete product ${created.id}`, async () => {
      await this.delete(`/products/${created.id}`);
    });
    return created;
  }

  async deleteProduct(id: number | string): Promise<void> {
    await this.delete(`/products/${id}`);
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

  async deleteCoupon(id: number | string): Promise<void> {
    await this.delete(`/coupons/${id}`);
  }

  async deleteOrder(id: number | string): Promise<void> {
    await this.delete(`/orders/${id}`);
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
