import { expect, type Page } from '@playwright/test';

import type { CreatedProduct, WpApiClient } from './wp-api';

type CheckoutSettingsSnapshot = {
  is_allowed_guest_checkout?: boolean | null;
  checkout_configuration?: {
    address_line_validation?: string | null;
    phone_number_validation?: string | null;
    company_name_validation?: string | null;
    company_id_validation?: string | null;
    vat_identification_number_validation?: string | null;
    can_apply_coupon_code?: boolean | null;
    show_customer_note?: boolean | null;
  } | null;
};

type GeneralSettingsCountry = {
  store_address?: {
    country?: string | null;
    state?: string | null;
    city?: string | null;
    postal_code?: string | null;
  } | null;
};

type CountryEntry = {
  code: string;
  name?: string;
  states?: Array<{ id: string | number; code?: string; name: string }>;
};

type CountriesResponse = CountryEntry[] | { results?: CountryEntry[] };

export type StoreDestination = {
  country: string;
  stateId?: string;
  stateCode?: string;
  stateName?: string;
  city: string;
  postalCode: string;
};

export type GeneralSettingsSnapshot = {
  store_name?: string | null;
  store_email?: string | null;
  store_logo?: { id?: number | null } | number | null;
  store_phone?: string | null;
  store_tax_id?: string | null;
  store_address?: {
    address_line_1?: string | null;
    address_line_2?: string | null;
    city?: string | null;
    state?: string | null;
    postal_code?: string | null;
    country?: string | null;
  } | null;
  selling_location_type?: string | null;
  selling_countries?: string[] | null;
  order_number?: {
    prefix?: string | null;
    suffix?: string | null;
  } | null;
  invoice_number?: {
    prefix?: string | null;
    sequence?: string | null;
    suffix?: string | null;
    apply_year_prefix?: boolean | null;
    reset_sequence_every_year?: boolean | null;
  } | null;
  is_tax_calculation_enabled?: boolean | null;
};

export const toGeneralSettingsPayload = (
  settings: GeneralSettingsSnapshot,
): Record<string, unknown> => {
  const logoId =
    settings.store_logo && typeof settings.store_logo === 'object'
      ? (settings.store_logo.id ?? null)
      : (settings.store_logo ?? null);

  return {
    store_name: settings.store_name || null,
    store_email: settings.store_email || null,
    store_logo: logoId,
    store_phone: settings.store_phone || null,
    store_tax_id: settings.store_tax_id || null,
    store_address: {
      address_line_1: settings.store_address?.address_line_1 || null,
      address_line_2: settings.store_address?.address_line_2 || null,
      city: settings.store_address?.city || null,
      state: settings.store_address?.state || null,
      postal_code: settings.store_address?.postal_code || null,
      country: settings.store_address?.country || null,
    },
    selling_location_type: settings.selling_location_type || 'all-countries',
    selling_countries: settings.selling_countries ?? [],
    order_number: {
      prefix: settings.order_number?.prefix ?? '',
      suffix: settings.order_number?.suffix ?? '',
    },
    invoice_number: {
      prefix: settings.invoice_number?.prefix ?? '',
      sequence: settings.invoice_number?.sequence ?? '000001',
      suffix: settings.invoice_number?.suffix ?? '',
      apply_year_prefix: Boolean(settings.invoice_number?.apply_year_prefix),
      reset_sequence_every_year: Boolean(settings.invoice_number?.apply_year_prefix)
        ? Boolean(settings.invoice_number?.reset_sequence_every_year)
        : false,
    },
    is_tax_calculation_enabled: settings.is_tax_calculation_enabled ?? true,
  };
};

export const toCheckoutSettingsPayload = (
  snapshot: CheckoutSettingsSnapshot,
): Record<string, unknown> => {
  const config = snapshot.checkout_configuration ?? {};

  return {
    is_allowed_guest_checkout: Boolean(snapshot.is_allowed_guest_checkout),
    checkout_configuration: {
      address_line_validation: config.address_line_validation || 'required',
      phone_number_validation: config.phone_number_validation || 'optional',
      company_name_validation: config.company_name_validation || 'optional',
      company_id_validation: config.company_id_validation || 'optional',
      vat_identification_number_validation:
        config.vat_identification_number_validation || 'optional',
      can_apply_coupon_code: config.can_apply_coupon_code ?? true,
      show_customer_note: Boolean(config.show_customer_note),
    },
  };
};

export const ensureGuestCheckoutEnabled = async (adminApi: WpApiClient): Promise<void> => {
  const snapshot = await adminApi.snapshotSettings<CheckoutSettingsSnapshot>(
    'checkout',
    toCheckoutSettingsPayload,
  );

  const normalized = toCheckoutSettingsPayload(snapshot);
  const config = normalized.checkout_configuration as Record<string, unknown>;

  if (normalized.is_allowed_guest_checkout !== true || config.can_apply_coupon_code !== true) {
    await adminApi.updateSettings('checkout', {
      ...normalized,
      is_allowed_guest_checkout: true,
      checkout_configuration: {
        ...config,
        can_apply_coupon_code: true,
      },
    });
  }
};

export const buildSimpleProductPayload = (
  title: string,
  basePrice = '25.00',
): Record<string, unknown> => {
  return {
    title,
    status: 'published',
    has_variants: false,
    variants: [
      {
        name: '',
        base_price: basePrice,
        in_stock: true,
        is_visible: true,
        is_physical_product: true,
        is_default: true,
        charge_taxes: false,
        allow_back_order: false,
        track_inventory: false,
        available_quantity: 25,
        committed_quantity: 0,
        attribute_values: [],
      },
    ],
  };
};

export const seedVariableProduct = async (
  adminApi: WpApiClient,
  uniqueId: string,
  options: {
    title: string;
    firstPrice?: string;
    secondPrice?: string;
  },
): Promise<{
  product: CreatedProduct;
  attributeName: string;
  firstOptionLabel: string;
  secondOptionLabel: string;
}> => {
  const suffix = uniqueId.slice(-6);
  const attributeName = `Size ${suffix}`;
  const firstOptionLabel = `Small ${suffix}`;
  const secondOptionLabel = `Large ${suffix}`;

  const attribute = await adminApi.post<{ id: number; name: string }>('/attributes', {
    name: attributeName,
    slug: `size-${suffix.toLowerCase()}`,
    type: 'list',
  });

  adminApi.registerCleanup(`delete attribute ${attribute.id}`, async () => {
    await adminApi.delete(`/attributes/${attribute.id}`);
  });

  const firstValue = await adminApi.post<{ id: number }>(`/attributes/${attribute.id}/values`, {
    attribute_id: attribute.id,
    value: firstOptionLabel,
  });

  const secondValue = await adminApi.post<{ id: number }>(`/attributes/${attribute.id}/values`, {
    attribute_id: attribute.id,
    value: secondOptionLabel,
  });

  const product = await adminApi.createProduct({
    title: options.title,
    status: 'published',
    has_variants: true,
    attributes: [
      {
        id: attribute.id,
        values: [firstValue.id, secondValue.id],
      },
    ],
    variants: [
      {
        name: firstOptionLabel,
        base_price: options.firstPrice ?? '30.00',
        in_stock: true,
        is_visible: true,
        is_physical_product: true,
        is_default: true,
        charge_taxes: false,
        allow_back_order: false,
        track_inventory: false,
        available_quantity: 20,
        committed_quantity: 0,
        attribute_values: [firstValue.id],
      },
      {
        name: secondOptionLabel,
        base_price: options.secondPrice ?? '45.00',
        in_stock: true,
        is_visible: true,
        is_physical_product: true,
        is_default: false,
        charge_taxes: false,
        allow_back_order: false,
        track_inventory: false,
        available_quantity: 20,
        committed_quantity: 0,
        attribute_values: [secondValue.id],
      },
    ],
  });

  return {
    product,
    attributeName,
    firstOptionLabel,
    secondOptionLabel,
  };
};

export const buildOrderCouponPayload = (
  title: string,
  code: string,
  discountAmount = 5,
): Record<string, unknown> => {
  const start = new Date(Date.now() - 60 * 60 * 1000).toISOString().replace(/\.\d{3}Z$/, '+00:00');

  return {
    method: 'code',
    title,
    code,
    discount_type: 'amount-off',
    discount_target: 'order',
    discount_value_type: 'fixed',
    discount_amount: discountAmount,
    eligible_item_type: 'all-products',
    spend_condition_type: null,
    spend_condition_value: null,
    start_datetime: start,
    has_end_datetime: false,
    end_datetime: null,
    target_country_type: 'all-countries',
    target_countries: null,
    first_time_buyer_only: false,
    is_combinable: true,
    customer_include_eligibility: 'everyone',
    customer_exclude_eligibility: 'none',
    has_usage_limit: false,
    usage_limit: null,
    has_customer_limit: false,
    customer_limit: null,
    is_active: true,
  };
};

export const resolveStoreDestination = async (adminApi: WpApiClient): Promise<StoreDestination> => {
  const generalSettings = await adminApi.getSettings<GeneralSettingsCountry>('general');
  const country = generalSettings.store_address?.country || 'US';
  const countriesResponse = await adminApi.get<CountriesResponse>('/countries', { limit: -1 });
  const countries = Array.isArray(countriesResponse)
    ? countriesResponse
    : (countriesResponse.results ?? []);
  const countryData = countries.find((entry) => entry.code === country);
  const configuredState = generalSettings.store_address?.state ?? undefined;
  const matchedState =
    countryData?.states?.find(
      (state) => state.code === configuredState || String(state.id) === configuredState,
    ) ?? countryData?.states?.[0];

  const stateCode = configuredState || matchedState?.code || (matchedState ? String(matchedState.id) : undefined);

  return {
    country,
    stateId: matchedState ? String(matchedState.id) : undefined,
    stateCode,
    stateName: matchedState?.name,
    city: generalSettings.store_address?.city || 'Dhaka',
    postalCode: generalSettings.store_address?.postal_code || '1200',
  };
};

const isCartUpdateResponse = (response: { url: () => string; request: () => { method: () => string } }): boolean => {
  return /\/cart(\?|$)/.test(response.url()) && response.request().method() === 'PUT';
};

export const fillCheckoutShippingDetails = async (
  page: Page,
  destination: StoreDestination,
  details: {
    firstName: string;
    lastName: string;
    addressLine1: string;
    phone: string;
  },
): Promise<void> => {
  const countrySelect = page.locator('#shipping-country');
  const currentCountry = await countrySelect.inputValue();

  if (currentCountry !== destination.country) {
    const countryCartUpdate = page.waitForResponse(isCartUpdateResponse, { timeout: 15_000 });
    await countrySelect.selectOption(destination.country);
    await countryCartUpdate;
  }

  await page.locator('#shipping-first-name').fill(details.firstName);
  await page.locator('#shipping-last-name').fill(details.lastName);
  await page.locator('#shipping-address-line1').fill(details.addressLine1);
  await page.locator('#shipping-city').fill(destination.city);

  const stateSelect = page.locator('#shipping-state');
  if (await stateSelect.isVisible()) {
    await expect
      .poll(async () => stateSelect.locator('option').count(), { timeout: 10_000 })
      .toBeGreaterThan(1);

    let targetStateValue: string | null = null;

    if (
      destination.stateId &&
      (await stateSelect.locator(`option[value="${destination.stateId}"]`).count()) > 0
    ) {
      targetStateValue = destination.stateId;
    } else {
      targetStateValue = await stateSelect.locator('option').nth(1).getAttribute('value');
    }

    const currentState = await stateSelect.inputValue();
    if (targetStateValue && currentState !== targetStateValue) {
      const stateCartUpdate = page.waitForResponse(isCartUpdateResponse, { timeout: 15_000 });
      await stateSelect.selectOption(targetStateValue);
      await stateCartUpdate;
    }
  }

  const postalInput = page.locator('#shipping-postal-code');
  if (await postalInput.isVisible()) {
    await postalInput.fill(destination.postalCode);
  }

  const phoneInput = page.locator('#shipping-phone');
  if (await phoneInput.isVisible()) {
    await phoneInput.fill(details.phone);
  }
};

export const seedManualOrder = async (
  wpApi: WpApiClient,
  options: {
    productId?: number;
    variantId?: number;
    quantity?: number;
    items?: Array<{ productId: number; variantId: number; quantity?: number }>;
    customerId: number;
    firstName: string;
    lastName: string;
    email: string;
    destination: StoreDestination;
    couponCodes?: string[];
  },
): Promise<{ id: number; uuid: string; order_number: string }> => {
  const orderItems = options.items?.length
    ? options.items.map((item) => ({
        product_id: item.productId,
        variant_id: item.variantId,
        quantity: item.quantity ?? 1,
      }))
    : [
        {
          product_id: options.productId!,
          variant_id: options.variantId!,
          quantity: options.quantity ?? 1,
        },
      ];

  const shippingFields = {
    shipping_first_name: options.firstName,
    shipping_last_name: options.lastName,
    shipping_email: options.email,
    shipping_phone: '+15551112222',
    shipping_country: options.destination.country,
    ...(options.destination.stateId ? { shipping_state: options.destination.stateId } : {}),
    shipping_city: options.destination.city,
    shipping_address_line1: '100 Manual Order Ln',
    shipping_postal_code: options.destination.postalCode,
  };

  const calculation = await wpApi.post<{
    available_shipping_methods?: Array<{ id: string | number }>;
  }>('/calculate/order', {
    items: orderItems,
    customer_id: options.customerId,
    ...(options.couponCodes?.length ? { coupon_codes: options.couponCodes } : {}),
    ...shippingFields,
    is_billing_same_as_shipping: true,
  });

  const shippingMethodId = calculation.available_shipping_methods?.[0]?.id;
  if (!shippingMethodId) {
    throw new Error('POST /calculate/order returned no available_shipping_methods for store destination.');
  }

  return wpApi.createOrder({
    is_manual: true,
    customer_id: options.customerId,
    customer_first_name: options.firstName,
    customer_last_name: options.lastName,
    customer_email: options.email,
    items: orderItems,
    ...(options.couponCodes?.length ? { coupon_codes: options.couponCodes } : {}),
    shipping_method: String(shippingMethodId),
    ...shippingFields,
    is_billing_same_as_shipping: true,
  });
};

export const seedDeliveredOrder = async (
  wpApi: WpApiClient,
  options: Parameters<typeof seedManualOrder>[1],
): Promise<{ id: number; uuid: string; order_number: string }> => {
  const order = await seedManualOrder(wpApi, options);
  await wpApi.patch(`/orders/${order.id}/action`, { action: 'mark-as-processing' });
  await wpApi.patch(`/orders/${order.id}/action`, { action: 'mark-as-shipped' });
  await wpApi.patch(`/orders/${order.id}/action`, { action: 'mark-as-delivered' });
  return order;
};

export const getDefaultVariantId = async (
  wpApi: WpApiClient,
  productId: number,
): Promise<number> => {
  const detail = await wpApi.get<{ variants?: Array<{ id: number }> }>(`/products/${productId}`);
  const variantId = detail.variants?.[0]?.id;

  if (!variantId) {
    throw new Error(`Product ${productId} has no variants.`);
  }

  return variantId;
};

export const customerApiRequest = async <T>(
  customerPage: Page,
  method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE',
  endpointPath: string,
  data?: unknown,
): Promise<{ status: number; ok: boolean; body: { success?: boolean; message?: string; data?: T } }> => {
  const config = await customerPage.evaluate(() => ({
    baseUrl: window.kirki_ecommerce?.rest_url_base ?? null,
    nonce: window.kirki_ecommerce?.rest_nonce ?? null,
  }));

  if (!config.baseUrl || !config.nonce) {
    throw new Error('Customer page must be on a storefront page before calling customerApiRequest.');
  }

  const baseUrl = config.baseUrl.replace(/\/+$/, '');
  const normalizedPath = endpointPath.startsWith('/') ? endpointPath : `/${endpointPath}`;
  const response = await customerPage.request.fetch(`${baseUrl}${normalizedPath}`, {
    method,
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'X-WP-Nonce': config.nonce,
    },
    ...(data !== undefined ? { data } : {}),
  });

  const body = (await response.json().catch(() => ({}))) as {
    success?: boolean;
    message?: string;
    data?: T;
  };

  return {
    status: response.status(),
    ok: response.ok(),
    body,
  };
};
