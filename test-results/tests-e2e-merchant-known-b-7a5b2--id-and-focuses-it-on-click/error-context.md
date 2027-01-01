# Instructions

- Following Playwright test failed.
- Explain why, be concise, respect Playwright best practices.
- Provide a snippet of code with the fix, if possible.

# Test info

- Name: tests/e2e/merchant/known-bugs.spec.ts >> Merchant known bugs (SQA expected-fail regressions) >> Coupon Code label is associated with its input via htmlFor/id and focuses it on click
- Location: tests/e2e/merchant/known-bugs.spec.ts:61:3

# Error details

```
Error: page.goto: Protocol error (Page.navigate): Cannot navigate to invalid URL
Call log:
  - navigating to "/wp-admin/admin.php?page=kirki-ecommerce#/coupons/create", waiting until "domcontentloaded"

```

# Test source

```ts
  1   | import { type ConsoleMessage, expect, type Page } from '@playwright/test';
  2   | 
  3   | export type KirkiEcommerceRuntimeConfig = {
  4   |   site_url: string;
  5   |   site_title: string;
  6   |   rest_url_base: string;
  7   |   rest_nonce: string;
  8   |   version: string;
  9   |   is_dev: boolean;
  10  |   assets_url: string;
  11  |   is_onboarded: boolean;
  12  |   is_setup_complete: boolean;
  13  | };
  14  | 
  15  | declare global {
  16  |   interface Window {
  17  |     kirki_ecommerce?: KirkiEcommerceRuntimeConfig;
  18  |   }
  19  | }
  20  | 
  21  | export const DASHBOARD_BASE_PATH = '/wp-admin/admin.php?page=kirki-ecommerce';
  22  | 
  23  | export const dashboardUrl = (hashRoute = '/'): string => {
  24  |   const normalized = hashRoute.startsWith('/') ? hashRoute : `/${hashRoute}`;
  25  |   return `${DASHBOARD_BASE_PATH}#${normalized}`;
  26  | };
  27  | 
  28  | export const waitForDashboardReady = async (page: Page): Promise<void> => {
  29  |   const readyRoot = page.locator('#kirki-ecommerce-root.kirki-ecommerce-root--ready');
  30  |   await expect(readyRoot).toBeAttached({ timeout: 30_000 });
  31  |   await expect(readyRoot).toHaveCSS('visibility', 'visible', { timeout: 30_000 });
  32  | };
  33  | 
  34  | const IGNORED_WP_CORE_CONSOLE_ERRORS = [
  35  |   'Permissions policy violation: unload is not allowed in this document.',
  36  | ];
  37  | 
  38  | const isIgnoredFaviconNotFound = (text: string, locationUrl: string): boolean => {
  39  |   return text.includes('status of 404') && locationUrl.endsWith('/favicon.ico');
  40  | };
  41  | 
  42  | export class DashboardHelper {
  43  |   private readonly consoleErrors: string[] = [];
  44  |   private readonly pageErrors: string[] = [];
  45  |   private disposed = false;
  46  | 
  47  |   private readonly onConsole = (message: ConsoleMessage): void => {
  48  |     if (message.type() !== 'error') {
  49  |       return;
  50  |     }
  51  | 
  52  |     const text = message.text();
  53  |     const locationUrl = message.location()?.url ?? '';
  54  | 
  55  |     if (
  56  |       IGNORED_WP_CORE_CONSOLE_ERRORS.some((ignored) => text.includes(ignored)) ||
  57  |       isIgnoredFaviconNotFound(text, locationUrl)
  58  |     ) {
  59  |       return;
  60  |     }
  61  | 
  62  |     this.consoleErrors.push(locationUrl ? `${text} (${locationUrl})` : text);
  63  |   };
  64  | 
  65  |   private readonly onPageError = (error: Error): void => {
  66  |     this.pageErrors.push(error.stack ?? error.message);
  67  |   };
  68  | 
  69  |   constructor(private readonly page: Page) {
  70  |     this.page.on('console', this.onConsole);
  71  |     this.page.on('pageerror', this.onPageError);
  72  |   }
  73  | 
  74  |   async goto(hashRoute = '/'): Promise<void> {
> 75  |     await this.page.goto(dashboardUrl(hashRoute), { waitUntil: 'domcontentloaded' });
      |                     ^ Error: page.goto: Protocol error (Page.navigate): Cannot navigate to invalid URL
  76  |     await waitForDashboardReady(this.page);
  77  |   }
  78  | 
  79  |   async reload(): Promise<void> {
  80  |     await this.page.reload({ waitUntil: 'domcontentloaded' });
  81  |     await waitForDashboardReady(this.page);
  82  |   }
  83  | 
  84  |   async getConfig(): Promise<KirkiEcommerceRuntimeConfig> {
  85  |     const config = await this.page.evaluate(() => window.kirki_ecommerce);
  86  | 
  87  |     if (!config) {
  88  |       throw new Error('window.kirki_ecommerce is not available on the current page.');
  89  |     }
  90  | 
  91  |     return config;
  92  |   }
  93  | 
  94  |   async getHashPath(): Promise<string> {
  95  |     return this.page.evaluate(() => {
  96  |       const hash = window.location.hash;
  97  |       return hash.startsWith('#') ? hash.slice(1) : '/';
  98  |     });
  99  |   }
  100 | 
  101 |   clearRecordedErrors(): void {
  102 |     this.consoleErrors.length = 0;
  103 |     this.pageErrors.length = 0;
  104 |   }
  105 | 
  106 |   assertNoRuntimeErrors(): void {
  107 |     expect(this.pageErrors, `Uncaught page errors:\n${this.pageErrors.join('\n')}`).toEqual([]);
  108 |     expect(this.consoleErrors, `Browser console errors:\n${this.consoleErrors.join('\n')}`).toEqual(
  109 |       [],
  110 |     );
  111 |   }
  112 | 
  113 |   dispose(): void {
  114 |     if (this.disposed) {
  115 |       return;
  116 |     }
  117 | 
  118 |     this.disposed = true;
  119 |     this.page.off('console', this.onConsole);
  120 |     this.page.off('pageerror', this.onPageError);
  121 |   }
  122 | }
  123 | 
```