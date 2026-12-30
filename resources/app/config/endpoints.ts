export const endpoints = {
  PRODUCTS: '/products',
  PRODUCT: (id: string | number) => `/products/${id}`,
  PRODUCTS_BULK: '/products/bulk',
  PRODUCT_VARIANTS: '/product-variants',
  PRODUCT_DUPLICATE: (id: string | number) => `/products/${id}/duplicate`,

  CATEGORIES: '/categories',
  CATEGORY: (id: string | number) => `/categories/${id}`,
  CATEGORIES_BULK: '/categories/bulk',

  TAGS: '/tags',
  TAG: (id: string | number) => `/tags/${id}`,
  TAGS_BULK: '/tags/bulk',

  BRANDS: '/brands',
  BRAND: (id: string | number) => `/brands/${id}`,
  BRANDS_BULK: '/brands/bulk',

  COLLECTIONS: '/collections',
  COLLECTION: (id: string | number) => `/collections/${id}`,
  COLLECTIONS_BULK: '/collections/bulk',

  CUSTOMERS: '/customers',
  CUSTOMER_LOCATIONS: '/customers/locations',
  CUSTOMER_CHECK_EMAIL: '/customers/check-email',
  CUSTOMER: (id: string | number) => `/customers/${id}`,
  CUSTOMERS_BULK: '/customers/bulk',

  ATTRIBUTES: '/attributes',
  ATTRIBUTE: (id: string | number) => `/attributes/${id}`,
  ATTRIBUTE_VALUES: (id: string | number) => `/attributes/${id}/values`,
  ATTRIBUTE_VALUE: (attributeId: string | number, valueId: string | number) =>
    `/attributes/${attributeId}/values/${valueId}`,
  ATTRIBUTE_VALUES_BULK: (attributeId: string | number) => `/attributes/${attributeId}/values/bulk`,
  ATTRIBUTE_VALUES_BATCH: (attributeId: string | number) =>
    `/attributes/${attributeId}/values/batch`,

  VARIANT: (id: string | number) => `/variants/${id}`,
  VARIANTS: '/variants',
  VARIANTS_BULK: '/variants/bulk',
  VARIANTS_BULK_BY_IDS: (ids: string | (string | number)[]) =>
    `/variants/bulk/${Array.isArray(ids) ? ids.join(',') : ids}`,
  VARIANT_GENERATE_SKU: '/variants/generate-sku',
  VARIANTS_GENERATE_SKUS: '/variants/generate-skus',

  ONBOARDING: '/onboarding',
  ONBOARDING_DEFAULTS: '/onboarding/defaults',
  ONBOARDING_SAMPLE_DATA: '/onboarding/sample-data',

  MIGRATION_SOURCES: '/migration/sources',
  MIGRATION_SCAN: '/migration/scan',
  MIGRATION_RUNS: '/migration/runs',
  MIGRATION_LATEST_RUN: '/migration/runs/latest',
  MIGRATION_RUN: (id: number) => `/migration/runs/${id}`,
  MIGRATION_RUN_CHUNK: (id: number) => `/migration/runs/${id}/chunk`,

  SETUP_CHECKLIST: '/setup-checklist',
  SETUP_CHECKLIST_COMPLETE_STEP: (step: string) => `/setup-checklist/${step}/complete`,

  DASHBOARD_OVERVIEW: '/dashboard/overview',
  DASHBOARD_ATTENTION: '/dashboard/attention',

  HOME_FIRST_SALE: '/home/first-sale',
  HOME_FIRST_SALE_CELEBRATED: '/home/first-sale/celebrated',
  HOME_FIRST_SALE_DISMISS: '/home/first-sale/dismiss',
  HOME_FIRST_SALE_FULFILL: '/home/first-sale/fulfill',

  ANALYTICS_METRIC: (key: string) => `/analytics/metrics/${key}`,
  ANALYTICS_REGIONS: '/analytics/regions',

  COUNTRIES: '/countries',

  CURRENCIES: '/currencies',
  CURRENCY: (id: string | number) => `/currencies/${id}`,
  CURRENCIES_LIST: '/currencies/list',
  CURRENCY_PROVIDERS: '/currency-exchange/providers',
  CURRENCY_EXCHANGE_PROVIDERS: '/currency-exchange/providers',
  CURRENCY_EXCHANGE_SYNC: '/currency-exchange/sync',

  COUPONS: '/coupons',
  COUPON: (id: string | number) => `/coupons/${id}`,
  COUPON_ACTION: (id: string | number) => `/coupons/${id}/action`,
  COUPONS_BULK: '/coupons/bulk',

  REVIEWS: '/reviews',
  REVIEWS_SUMMARY: '/reviews/summary',
  REVIEWS_BULK: '/reviews/bulk',
  REVIEW_REPLIES: (id: string | number) => `/reviews/${id}/replies`,
  REVIEW_REPLY: (id: string | number, replyId: string | number) =>
    `/reviews/${id}/replies/${replyId}`,

  PAGES: '/pages',
  PAGES_FIX: '/pages/fix',

  SETTINGS: '/settings',
  SETTINGS_SECTION: (key: string) => `/settings/${key}`,
  SETTINGS_BY_KEY: (key: string) => `/settings/${key}`,
  EMAIL_NOTIFICATION_PREVIEW: (type: string, group: string, key: string) =>
    `/settings/email/${type}/${group}/${key}/preview`,
  EMAIL_NOTIFICATION_SEND_TEST_MAIL: (type: string, group: string, key: string) =>
    `/settings/email/${type}/${group}/${key}/preview/test-mail`,
  EMAIL_NOTIFICATION_RESTORE: (type: string, group: string, key: string) =>
    `/settings/email/${type}/${group}/${key}/restore`,
  APP_CONFIG: '/app-config',

  SHIPPING_PROFILES: '/shipping-profiles',
  SHIPPING_PROFILE: (id: string | number) => `/shipping-profiles/${id}`,
  SHIPPING_BOXES: '/shipping-boxes',
  SHIPPING_BOX: (id: string | number) => `/shipping-boxes/${id}`,

  TAX_PROFILES: '/tax-profiles',
  TAX_PROFILE: (id: string | number) => `/tax-profiles/${id}`,

  PAYMENT_METHODS: '/payment-methods',
  PAYMENT_METHODS_ORDER: '/payment-methods/order',
  ONLINE_PAYMENTS: '/online-payments',
  ONLINE_PAYMENT: (id: string | number) => `/online-payments/${id}`,
  ONLINE_PAYMENTS_INSTALLABLE: '/online-payments/installable',
  ONLINE_PAYMENTS_INSTALL: '/online-payments/install',
  ONLINE_PAYMENTS_UPDATE_PLUGIN: '/online-payments/update',
  OFFLINE_PAYMENTS: '/offline-payments',
  OFFLINE_PAYMENT: (id: string | number) => `/offline-payments/${id}`,

  ORDER: (id: string | number) => `/orders/${id}`,
  ORDER_EDIT: (id: string | number) => `/orders/${id}/edit`,
  ORDER_ACTION: (id: string | number) => `/orders/${id}/action`,
  ORDERS: '/orders',
  ORDER_REFUNDABLE: (orderId: string | number) => `/orders/${orderId}/refundable`,
  ORDER_REFUNDS: (orderId: string | number) => `/orders/${orderId}/refunds`,
  ORDER_REFUND_ACTION: (orderId: string | number, refundId: string | number) =>
    `/orders/${orderId}/refunds/${refundId}/action`,
  SHIPPING_METHODS: '/shipping-methods',
  CALCULATE_ORDER: '/calculate/order',
  ORDER_ACTIVITIES: (orderId: string | number) => `/orders/${orderId}/activities`,
  ORDER_SHIPPING_CARRIERS: (orderId: string | number) => `/orders/${orderId}/shipping-carriers`,
  LAST_USED_SHIPPING_CARRIER: '/shipping-carriers/last-used',
  ORDER_ACTIVITY: (orderId: string | number, activityId: string | number) =>
    `/orders/${orderId}/activities/${activityId}`,
} as const;
