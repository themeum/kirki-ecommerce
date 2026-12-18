# Instructions

- Following Playwright test failed.
- Explain why, be concise, respect Playwright best practices.
- Provide a snippet of code with the fix, if possible.

# Test info

- Name: tests/e2e/merchant/known-bugs.spec.ts >> Merchant known bugs (SQA expected-fail regressions) >> deleting a product from Edit Product does not trigger a 404 GET /products/:id
- Location: tests/e2e/merchant/known-bugs.spec.ts:5:3

# Error details

```
Error: page.goto: Protocol error (Page.navigate): Cannot navigate to invalid URL
Call log:
  - navigating to "/wp-admin/admin.php?page=kirki-ecommerce", waiting until "domcontentloaded"

```

# Test source

```ts
  37  |   code: string;
  38  | };
  39  | 
  40  | export type CreatedOfflinePayment = {
  41  |   id: string;
  42  |   name: string;
  43  |   is_enabled: boolean;
  44  |   is_offline: boolean;
  45  | };
  46  | 
  47  | export type CreatedWpUser = {
  48  |   id: number;
  49  |   username: string;
  50  |   email: string;
  51  |   name: string;
  52  | };
  53  | 
  54  | export type CreatedWpPage = {
  55  |   id: number;
  56  |   slug: string;
  57  |   link: string;
  58  |   status: string;
  59  | };
  60  | 
  61  | export type CreatedEntity = {
  62  |   id: number;
  63  |   name?: string;
  64  |   title?: string;
  65  |   slug?: string;
  66  | };
  67  | 
  68  | export type AdminOrderSummary = {
  69  |   id: number;
  70  |   uuid: string;
  71  |   order_number: string;
  72  |   customer_id: number | null;
  73  |   customer?: {
  74  |     first_name?: string;
  75  |     last_name?: string;
  76  |     email?: string;
  77  |     phone?: string;
  78  |   };
  79  |   is_guest?: boolean;
  80  |   status?: string;
  81  |   items?: Array<{
  82  |     id?: number;
  83  |     product_id?: number;
  84  |     title?: string;
  85  |     quantity?: number;
  86  |   }>;
  87  | };
  88  | 
  89  | type WpApiClientOptions = {
  90  |   initMode?: 'dashboard' | 'storefront';
  91  |   ownedContext?: BrowserContext;
  92  | };
  93  | 
  94  | export class WpApiClient {
  95  |   private restUrlBase: string | null = null;
  96  |   private restNonce: string | null = null;
  97  |   private readonly cleanups: CleanupEntry[] = [];
  98  |   private readonly initMode: 'dashboard' | 'storefront';
  99  |   private readonly ownedContext?: BrowserContext;
  100 | 
  101 |   constructor(
  102 |     private readonly page: Page,
  103 |     options: WpApiClientOptions = {},
  104 |   ) {
  105 |     this.initMode = options.initMode ?? 'dashboard';
  106 |     this.ownedContext = options.ownedContext;
  107 |   }
  108 | 
  109 |   static async fromAdminContext(browser: Browser): Promise<WpApiClient> {
  110 |     const context = await browser.newContext({
  111 |       baseURL: e2eEnv.wpUrl,
  112 |       storageState: e2eEnv.adminAuthFile,
  113 |     });
  114 |     const page = await context.newPage();
  115 |     return new WpApiClient(page, { initMode: 'storefront', ownedContext: context });
  116 |   }
  117 | 
  118 |   private async ensureAuthContext(): Promise<{ baseUrl: string; nonce: string }> {
  119 |     if (this.restUrlBase && this.restNonce) {
  120 |       return { baseUrl: this.restUrlBase, nonce: this.restNonce };
  121 |     }
  122 | 
  123 |     const current = await this.page.evaluate(() => ({
  124 |       baseUrl: window.kirki_ecommerce?.rest_url_base ?? null,
  125 |       nonce: window.kirki_ecommerce?.rest_nonce ?? null,
  126 |     }));
  127 | 
  128 |     if (current.baseUrl && current.nonce) {
  129 |       this.restUrlBase = current.baseUrl.replace(/\/+$/, '');
  130 |       this.restNonce = current.nonce;
  131 |       return { baseUrl: this.restUrlBase, nonce: this.restNonce };
  132 |     }
  133 | 
  134 |     if (this.initMode === 'storefront') {
  135 |       await this.page.goto('/', { waitUntil: 'domcontentloaded' });
  136 |     } else {
> 137 |       await this.page.goto(DASHBOARD_BASE_PATH, { waitUntil: 'domcontentloaded' });
      |                       ^ Error: page.goto: Protocol error (Page.navigate): Cannot navigate to invalid URL
  138 |       await waitForDashboardReady(this.page);
  139 |     }
  140 | 
  141 |     const loaded = await this.page.evaluate(() => ({
  142 |       baseUrl: window.kirki_ecommerce?.rest_url_base ?? null,
  143 |       nonce: window.kirki_ecommerce?.rest_nonce ?? null,
  144 |       isLoggedIn: (window.kirki_ecommerce as { is_logged_in?: boolean } | undefined)?.is_logged_in,
  145 |     }));
  146 | 
  147 |     if (!loaded.baseUrl || !loaded.nonce) {
  148 |       throw new Error('Could not read rest_url_base or rest_nonce from window.kirki_ecommerce.');
  149 |     }
  150 | 
  151 |     if (loaded.isLoggedIn === false) {
  152 |       throw new Error(
  153 |         'Admin authentication state is not logged in. Re-run the setup project to refresh tests/e2e/.auth/admin.json.',
  154 |       );
  155 |     }
  156 | 
  157 |     this.restUrlBase = loaded.baseUrl.replace(/\/+$/, '');
  158 |     this.restNonce = loaded.nonce;
  159 |     return { baseUrl: this.restUrlBase, nonce: this.restNonce };
  160 |   }
  161 | 
  162 |   private getWpV2BaseUrl(restUrlBase: string): string {
  163 |     if (restUrlBase.includes('/kirki/ecommerce/v1')) {
  164 |       return restUrlBase.replace(/\/kirki\/ecommerce\/v1\/?$/, '/wp/v2');
  165 |     }
  166 | 
  167 |     return `${e2eEnv.wpUrl}/wp-json/wp/v2`;
  168 |   }
  169 | 
  170 |   private async requestJson<T>(
  171 |     method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE',
  172 |     endpointPath: string,
  173 |     options: {
  174 |       params?: Record<string, string | number | boolean>;
  175 |       data?: unknown;
  176 |       allowNotFound?: boolean;
  177 |     } = {},
  178 |   ): Promise<T | null> {
  179 |     const { baseUrl, nonce } = await this.ensureAuthContext();
  180 |     const normalizedPath = endpointPath.startsWith('/') ? endpointPath : `/${endpointPath}`;
  181 |     const url = new URL(`${baseUrl}${normalizedPath}`);
  182 | 
  183 |     if (options.params) {
  184 |       for (const [key, value] of Object.entries(options.params)) {
  185 |         url.searchParams.set(key, String(value));
  186 |       }
  187 |     }
  188 | 
  189 |     const response = await this.page.request.fetch(url.toString(), {
  190 |       method,
  191 |       headers: {
  192 |         Accept: 'application/json',
  193 |         'Content-Type': 'application/json',
  194 |         'X-WP-Nonce': nonce,
  195 |       },
  196 |       ...(options.data !== undefined ? { data: options.data } : {}),
  197 |     });
  198 | 
  199 |     if (options.allowNotFound && response.status() === 404) {
  200 |       return null;
  201 |     }
  202 | 
  203 |     if (!response.ok()) {
  204 |       const body = await response.text();
  205 |       throw new Error(`REST ${method} ${normalizedPath} failed (${response.status()}): ${body}`);
  206 |     }
  207 | 
  208 |     const json = (await response.json()) as ApiEnvelope<T>;
  209 |     return json.data;
  210 |   }
  211 | 
  212 |   private async requestWpV2<T>(
  213 |     method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE',
  214 |     endpointPath: string,
  215 |     options: {
  216 |       params?: Record<string, string | number | boolean>;
  217 |       data?: unknown;
  218 |       allowNotFound?: boolean;
  219 |     } = {},
  220 |   ): Promise<T | null> {
  221 |     const { baseUrl, nonce } = await this.ensureAuthContext();
  222 |     const wpV2Base = this.getWpV2BaseUrl(baseUrl);
  223 |     const normalizedPath = endpointPath.startsWith('/') ? endpointPath : `/${endpointPath}`;
  224 |     const url = new URL(`${wpV2Base}${normalizedPath}`);
  225 | 
  226 |     if (options.params) {
  227 |       for (const [key, value] of Object.entries(options.params)) {
  228 |         url.searchParams.set(key, String(value));
  229 |       }
  230 |     }
  231 | 
  232 |     const response = await this.page.request.fetch(url.toString(), {
  233 |       method,
  234 |       headers: {
  235 |         Accept: 'application/json',
  236 |         'Content-Type': 'application/json',
  237 |         'X-WP-Nonce': nonce,
```