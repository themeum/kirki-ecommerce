import { assert, beforeEach, describe, expect, it } from 'vitest';

import {
  OrderCalculationRequestSchema,
  OrderFormSchema,
  OrderPartialFormSchema,
} from '@/features/orders/schemas/forms/order-form';
import { cacheAddressRules } from '@/libs/address-rules';
import { getDefaults } from '@/libs/zod';

const buildCoupon = (id: number, code: string | null) => ({
  id,
  method: 'code' as const,
  title: `Coupon ${id}`,
  code,
  discount_type: 'amount-off' as const,
  status: 'active' as const,
});

describe('OrderFormSchema', () => {
  const base = {
    order_id: 41,
    items: [{ variant_id: 12, quantity: 2 }],
    currency_code: 'USD',
    coupon_codes: [],
    customer_id: 7,
    customer_first_name: 'John',
    customer_last_name: 'Doe',
    shipping_method: 'flat_rate',
    shipping_first_name: 'John',
    shipping_last_name: 'Doe',
    shipping_address_line1: '221B Baker Street',
    shipping_address_line2: null,
    shipping_city: 'London',
    shipping_state: 'Greater London',
    shipping_postal_code: 'NW1 6XE',
    shipping_country: 'GB',
    shipping_phone: null,
    shipping_email: null,
    shipping_company: null,
    is_billing_same_as_shipping: true,
    order_notes: null,
  };

  const separateBilling = {
    ...base,
    is_billing_same_as_shipping: false,
    billing_first_name: 'Jane',
    billing_last_name: 'Roe',
    billing_address_line1: '10 Downing Street',
    billing_address_line2: 'Flat 2',
    billing_city: 'Westminster',
    billing_state: 'Greater London',
    billing_postal_code: 'SW1A 2AA',
    billing_country: 'GB',
    billing_phone: '+44 20 7925 0918',
    billing_email: 'jane@example.com',
    billing_company: 'Acme Ltd',
  };

  it('produces the exact payload for a fully filled form billed to the shipping address', () => {
    const result = OrderFormSchema.parse(base);

    expect(result).toEqual({
      customer_id: 7,
      customer_first_name: 'John',
      customer_last_name: 'Doe',
      customer_email: null,
      customer_phone: null,
      items: [{ variant_id: 12, quantity: 2 }],
      currency_code: 'USD',
      coupon_codes: [],
      shipping_method: 'flat_rate',
      shipping_first_name: 'John',
      shipping_last_name: 'Doe',
      shipping_address_line1: '221B Baker Street',
      shipping_address_line2: null,
      shipping_city: 'London',
      shipping_state: 'Greater London',
      shipping_postal_code: 'NW1 6XE',
      shipping_country: 'GB',
      shipping_phone: null,
      shipping_email: null,
      shipping_company: null,
      is_billing_same_as_shipping: true,
      billing_first_name: 'John',
      billing_last_name: 'Doe',
      billing_address_line1: '221B Baker Street',
      billing_address_line2: null,
      billing_city: 'London',
      billing_state: 'Greater London',
      billing_postal_code: 'NW1 6XE',
      billing_country: 'GB',
      billing_phone: null,
      billing_email: null,
      billing_company: null,
      order_notes: null,
      flags: null,
      is_manual: true,
    });
  });

  it.each(['customer_first_name', 'customer_last_name'] as const)(
    'rejects an empty %s',
    (field) => {
      const result = OrderFormSchema.safeParse({ ...base, [field]: '' });

      assert(!result.success);
      expect(result.error.issues.map((issue) => issue.path[0])).toContain(field);
    },
  );

  it('keeps the id of an existing line and sends a new line without one', () => {
    const result = OrderFormSchema.parse({
      ...base,
      items: [
        { id: 7, variant_id: 12, quantity: 2 },
        { variant_id: 15, quantity: 1 },
      ],
    });

    expect(result.items).toEqual([
      { id: 7, variant_id: 12, quantity: 2 },
      { variant_id: 15, quantity: 1 },
    ]);
  });

  it('sends the excluded automatic coupon codes when the order is new', () => {
    const result = OrderFormSchema.parse({
      ...base,
      order_id: null,
      excluded_coupon_codes: [buildCoupon(10, 'AUTO10')],
    });

    expect(result.excluded_coupon_codes).toEqual(['AUTO10']);
  });

  it('sends no excluded coupon codes when an existing order is saved', () => {
    const result = OrderFormSchema.parse({
      ...base,
      excluded_coupon_codes: [buildCoupon(10, 'AUTO10')],
    });

    expect(result).not.toHaveProperty('excluded_coupon_codes');
  });

  it('does not put order_id in the save payload', () => {
    const result = OrderFormSchema.parse(base);

    expect(result).not.toHaveProperty('order_id');
  });

  it('copies the shipping address into the billing fields when billing is same as shipping', () => {
    const result = OrderFormSchema.parse({ ...separateBilling, is_billing_same_as_shipping: true });

    expect(result.billing_first_name).toBe('John');
    expect(result.billing_postal_code).toBe('NW1 6XE');
    expect(result.billing_company).toBeNull();
  });

  it('accepts a fully filled separate billing address', () => {
    const result = OrderFormSchema.safeParse(separateBilling);

    expect(result.success).toBe(true);
  });

  it('maps billing_postal_code to billing_postal_code for a separate billing address', () => {
    const result = OrderFormSchema.parse(separateBilling);

    expect(result.billing_postal_code).toBe('SW1A 2AA');
    expect(result.billing_first_name).toBe('Jane');
    expect(result.billing_address_line2).toBe('Flat 2');
    expect(result.billing_company).toBe('Acme Ltd');
  });

  it('reports a blank separate billing field at its own path', () => {
    const result = OrderFormSchema.safeParse({ ...separateBilling, billing_city: '' });

    assert(!result.success);
    expect(result.error.issues[0].path).toEqual(['billing_city']);
    expect(result.error.issues[0].message).toBe('City is required');
  });

  it('sends null for the optional billing fields left blank on a separate address', () => {
    const result = OrderFormSchema.parse({
      ...separateBilling,
      billing_address_line2: null,
      billing_phone: null,
      billing_email: null,
      billing_company: null,
    });

    expect(result.billing_address_line2).toBeNull();
    expect(result.billing_phone).toBeNull();
    expect(result.billing_email).toBeNull();
    expect(result.billing_company).toBeNull();
  });

  it('sends null for optional shipping fields left as an empty string', () => {
    const result = OrderFormSchema.parse({
      ...base,
      shipping_address_line2: '',
      shipping_phone: '',
      shipping_company: '   ',
    });

    expect(result.shipping_address_line2).toBeNull();
    expect(result.shipping_phone).toBeNull();
    expect(result.shipping_company).toBeNull();
  });

  it('sends null for optional billing fields left as an empty string', () => {
    const result = OrderFormSchema.parse({
      ...separateBilling,
      billing_address_line2: '',
      billing_company: '   ',
    });

    expect(result.billing_address_line2).toBeNull();
    expect(result.billing_company).toBeNull();
  });

  it('trims a retained optional value', () => {
    const result = OrderFormSchema.parse({ ...base, shipping_address_line2: ' Flat 2 ' });

    expect(result.shipping_address_line2).toBe('Flat 2');
  });

  it('outputs the trimmed code of each selected coupon and drops blank ones', () => {
    expect(
      OrderFormSchema.parse({
        ...base,
        coupon_codes: [
          buildCoupon(1, '  SAVE10  '),
          buildCoupon(2, '  '),
          buildCoupon(3, null),
          buildCoupon(4, 'WELCOME'),
        ],
      }).coupon_codes,
    ).toEqual(['SAVE10', 'WELCOME']);
    expect(OrderFormSchema.parse({ ...base, coupon_codes: [] }).coupon_codes).toEqual([]);
  });

  it('includes a provided order_notes value in the form payload', () => {
    const result = OrderFormSchema.parse({ ...base, order_notes: 'Leave at the door' });

    expect(result.order_notes).toBe('Leave at the door');
  });

  it('sends null rather than undefined for every omitted optional field', () => {
    const result = OrderFormSchema.parse({
      order_id: base.order_id,
      items: base.items,
      customer_id: base.customer_id,
      customer_first_name: base.customer_first_name,
      customer_last_name: base.customer_last_name,
      shipping_method: base.shipping_method,
      shipping_first_name: base.shipping_first_name,
      shipping_last_name: base.shipping_last_name,
      shipping_address_line1: base.shipping_address_line1,
      shipping_city: base.shipping_city,
      shipping_state: base.shipping_state,
      shipping_postal_code: base.shipping_postal_code,
      shipping_country: base.shipping_country,
      is_billing_same_as_shipping: true,
    });

    expect(result.currency_code).toBeNull();
    expect(result.coupon_codes).toEqual([]);
    expect(result.customer_email).toBeNull();
    expect(result.shipping_address_line2).toBeNull();
    expect(result.shipping_phone).toBeNull();
    expect(result.shipping_email).toBeNull();
    expect(result.shipping_company).toBeNull();
    expect(result.order_notes).toBeNull();
  });

  it('defaults is_manual to true and is_billing_same_as_shipping to false', () => {
    const result = OrderFormSchema.parse({
      ...separateBilling,
      is_billing_same_as_shipping: undefined,
    });

    expect(result.is_manual).toBe(true);
    expect(result.is_billing_same_as_shipping).toBe(false);
  });

  it('rejects a missing customer', () => {
    const newOrder = { ...base, order_id: null };

    expect(OrderFormSchema.safeParse({ ...newOrder, customer_id: null }).success).toBe(false);
    expect(OrderFormSchema.safeParse({ ...newOrder, customer_id: undefined }).success).toBe(false);
  });

  it('rejects a missing shipping method', () => {
    expect(OrderFormSchema.safeParse({ ...base, shipping_method: null }).success).toBe(false);
    expect(OrderFormSchema.safeParse({ ...base, shipping_method: '' }).success).toBe(false);
  });

  it('rejects a blank value in any shipping field every country needs', () => {
    const requiredShippingFields = [
      'shipping_first_name',
      'shipping_last_name',
      'shipping_address_line1',
      'shipping_city',
      'shipping_country',
    ] as const;

    requiredShippingFields.forEach((field) => {
      expect(OrderFormSchema.safeParse({ ...base, [field]: '   ' }).success).toBe(false);
      expect(OrderFormSchema.safeParse({ ...base, [field]: null }).success).toBe(false);
    });
  });

  describe('state and postal code follow the country', () => {
    beforeEach(() => {
      cacheAddressRules([
        {
          name: 'Japan',
          code: 'JP',
          states: [],
          address_rules: {
            state: { mode: 'required', label: 'Prefecture' },
            postal_code: { mode: 'required' },
          },
        },
        {
          name: 'Singapore',
          code: 'SG',
          states: [],
          address_rules: {
            state: { mode: 'hidden', label: 'Council' },
            postal_code: { mode: 'required' },
          },
        },
        {
          name: 'Hong Kong',
          code: 'HK',
          states: [],
          address_rules: {
            state: { mode: 'required', label: 'Region' },
            postal_code: { mode: 'hidden' },
          },
        },
      ]);
    });

    it('accepts an order with no state when the country has none', () => {
      const result = OrderFormSchema.safeParse({
        ...base,
        shipping_country: 'SG',
        shipping_state: null,
      });

      assert(result.success);
      expect(result.data.shipping_state).toBeNull();
    });

    it('rejects a missing state when the country requires one', () => {
      expect(
        OrderFormSchema.safeParse({ ...base, shipping_country: 'JP', shipping_state: null })
          .success,
      ).toBe(false);
    });

    /**
     * `sprintf` is the identity-ish fallback from `@/wpi18n` here (no
     * `window.wp.i18n` in the test environment), so this asserts the term
     * that reaches the message rather than the assembled sentence.
     */
    it('names the country term in the error rather than "State"', () => {
      const result = OrderFormSchema.safeParse({
        ...base,
        shipping_country: 'JP',
        shipping_state: '   ',
      });

      assert(!result.success);
      const issue = result.error.issues.find((item) => item.path.join('.') === 'shipping_state');
      expect(issue?.message).toContain('Prefecture');
      expect(issue?.message).not.toContain('State');
    });

    it('accepts an order with no postal code when the country has none', () => {
      const result = OrderFormSchema.safeParse({
        ...base,
        shipping_country: 'HK',
        shipping_postal_code: null,
      });

      assert(result.success);
      expect(result.data.shipping_postal_code).toBeNull();
    });

    it('sends null for a shipping state or postal code left as an empty string', () => {
      const withoutState = OrderFormSchema.safeParse({
        ...base,
        shipping_country: 'SG',
        shipping_state: '',
      });
      const withoutPostalCode = OrderFormSchema.safeParse({
        ...base,
        shipping_country: 'HK',
        shipping_postal_code: '',
      });

      assert(withoutState.success);
      assert(withoutPostalCode.success);
      expect(withoutState.data.shipping_state).toBeNull();
      expect(withoutPostalCode.data.shipping_postal_code).toBeNull();
    });

    it('sends null for a billing state or postal code left as an empty string', () => {
      const withoutState = OrderFormSchema.safeParse({
        ...separateBilling,
        billing_country: 'SG',
        billing_state: '',
      });
      const withoutPostalCode = OrderFormSchema.safeParse({
        ...separateBilling,
        billing_country: 'HK',
        billing_postal_code: '',
      });

      assert(withoutState.success);
      assert(withoutPostalCode.success);
      expect(withoutState.data.billing_state).toBeNull();
      expect(withoutPostalCode.data.billing_postal_code).toBeNull();
    });

    it('sends null for the billing state and postal code copied from a blank shipping value', () => {
      const withoutState = OrderFormSchema.safeParse({
        ...base,
        shipping_country: 'SG',
        shipping_state: '',
      });
      const withoutPostalCode = OrderFormSchema.safeParse({
        ...base,
        shipping_country: 'HK',
        shipping_postal_code: '',
      });

      assert(withoutState.success);
      assert(withoutPostalCode.success);
      expect(withoutState.data.billing_state).toBeNull();
      expect(withoutPostalCode.data.billing_postal_code).toBeNull();
    });

    it('applies the billing country rules, not the shipping ones', () => {
      const withoutBillingState = {
        ...separateBilling,
        billing_country: 'SG',
        billing_state: null,
      };

      expect(OrderFormSchema.safeParse(withoutBillingState).success).toBe(true);
      expect(
        OrderFormSchema.safeParse({ ...withoutBillingState, billing_country: 'JP' }).success,
      ).toBe(false);
    });
  });

  it('getDefaults resolves only the two fields that declare a default', () => {
    const defaults = getDefaults(OrderFormSchema);

    expect(defaults).toMatchObject({
      is_billing_same_as_shipping: false,
      is_manual: true,
    });
    expect(defaults.items).toBeUndefined();
  });
});

describe('OrderCalculationRequestSchema', () => {
  it('parses an empty form snapshot into an all-null payload with no items', () => {
    const result = OrderCalculationRequestSchema.parse({});

    expect(result).toEqual({
      order_id: null,
      customer_id: null,
      items: [],
      currency_code: null,
      coupon_codes: [],
      excluded_coupon_codes: [],
      payment_provider: null,
      shipping_method: null,
      shipping_first_name: null,
      shipping_last_name: null,
      shipping_address_line1: null,
      shipping_address_line2: null,
      shipping_city: null,
      shipping_state: null,
      shipping_postal_code: null,
      shipping_country: null,
      shipping_phone: null,
      shipping_email: null,
      shipping_company: null,
      billing_first_name: null,
      billing_last_name: null,
      billing_address_line1: null,
      billing_address_line2: null,
      billing_city: null,
      billing_state: null,
      billing_postal_code: null,
      billing_country: null,
      billing_phone: null,
      billing_email: null,
      billing_company: null,
      customer_first_name: null,
      customer_last_name: null,
      customer_email: null,
      customer_phone: null,
      is_manual: true,
    });
  });

  it('accepts a half-filled form that OrderFormSchema would reject', () => {
    expect(OrderFormSchema.safeParse({ items: [{ variant_id: 12, quantity: 2 }] }).success).toBe(
      false,
    );

    const result = OrderCalculationRequestSchema.parse({
      items: [{ variant_id: 12, quantity: 2 }],
    });

    expect(result.customer_id).toBeNull();
    expect(result.shipping_method).toBeNull();
    expect(result.items).toEqual([{ variant_id: 12, quantity: 2 }]);
  });

  it('forwards order_id and the id of an existing line, and leaves a new line without id', () => {
    const result = OrderCalculationRequestSchema.parse({
      order_id: 41,
      items: [
        { id: 7, variant_id: 12, quantity: 2 },
        { variant_id: 15, quantity: 1 },
      ],
    });

    expect(result.order_id).toBe(41);
    expect(result.items).toEqual([
      { id: 7, variant_id: 12, quantity: 2 },
      { variant_id: 15, quantity: 1 },
    ]);
  });

  it('sends null for an optional field left as an empty string', () => {
    const result = OrderCalculationRequestSchema.parse({ shipping_address_line2: '' });

    expect(result.shipping_address_line2).toBeNull();
  });

  it('sends null for a required field left as an empty string', () => {
    const result = OrderCalculationRequestSchema.parse({
      customer_first_name: '',
      customer_last_name: '   ',
      shipping_method: '',
      shipping_first_name: '',
      shipping_last_name: '',
      shipping_address_line1: '',
      shipping_city: '',
      shipping_state: '',
      shipping_postal_code: '',
      shipping_country: '',
      billing_first_name: '',
      billing_last_name: '',
      billing_address_line1: '',
      billing_city: '',
      billing_state: '',
      billing_postal_code: '',
      billing_country: '',
    });

    expect(result.customer_first_name).toBeNull();
    expect(result.customer_last_name).toBeNull();
    expect(result.shipping_method).toBeNull();
    expect(result.shipping_first_name).toBeNull();
    expect(result.shipping_last_name).toBeNull();
    expect(result.shipping_address_line1).toBeNull();
    expect(result.shipping_city).toBeNull();
    expect(result.shipping_state).toBeNull();
    expect(result.shipping_postal_code).toBeNull();
    expect(result.shipping_country).toBeNull();
    expect(result.billing_first_name).toBeNull();
    expect(result.billing_last_name).toBeNull();
    expect(result.billing_address_line1).toBeNull();
    expect(result.billing_city).toBeNull();
    expect(result.billing_state).toBeNull();
    expect(result.billing_postal_code).toBeNull();
    expect(result.billing_country).toBeNull();
  });

  it('keeps a filled required field as typed', () => {
    const result = OrderCalculationRequestSchema.parse({
      shipping_address_line1: '221B Baker Street',
      shipping_city: 'London',
      shipping_country: 'GB',
    });

    expect(result.shipping_address_line1).toBe('221B Baker Street');
    expect(result.shipping_city).toBe('London');
    expect(result.shipping_country).toBe('GB');
  });

  it('forwards the excluded automatic coupon codes for a new order', () => {
    const result = OrderCalculationRequestSchema.parse({
      excluded_coupon_codes: [buildCoupon(10, 'AUTO10')],
    });

    expect(result.excluded_coupon_codes).toEqual(['AUTO10']);
  });

  it('sends no excluded coupon codes when an existing order is recalculated', () => {
    const result = OrderCalculationRequestSchema.parse({
      order_id: 41,
      excluded_coupon_codes: [buildCoupon(10, 'AUTO10')],
    });

    expect(result).not.toHaveProperty('excluded_coupon_codes');
  });

  it('maps shipping_postal_code to shipping_postal_code and outputs trimmed coupon codes', () => {
    const result = OrderCalculationRequestSchema.parse({
      shipping_postal_code: 'NW1 6XE',
      coupon_codes: [buildCoupon(1, '  SAVE10  '), buildCoupon(2, '  ')],
    });

    expect(result.shipping_postal_code).toBe('NW1 6XE');
    expect(result.coupon_codes).toEqual(['SAVE10']);
  });

  it('forwards the billing block, shipping_company, payment_provider and customer contact fields, but not shipping_id/billing_id, is_billing_same_as_shipping or order_notes', () => {
    const result = OrderCalculationRequestSchema.parse({
      billing_first_name: 'Jane',
      billing_postal_code: 'SW1A 2AA',
      shipping_company: 'Acme Ltd',
      shipping_id: 4,
      billing_id: 9,
      payment_provider: 'stripe',
      customer_email: 'jane@example.com',
      customer_phone: '+44 20 7925 0918',
      order_notes: 'Leave at the door',
      is_billing_same_as_shipping: false,
      is_manual: false,
    });

    expect(result.billing_first_name).toBe('Jane');
    expect(result.billing_postal_code).toBe('SW1A 2AA');
    expect(result.shipping_company).toBe('Acme Ltd');
    expect(result.payment_provider).toBe('stripe');
    expect(result.customer_email).toBe('jane@example.com');
    expect(result.customer_phone).toBe('+44 20 7925 0918');
    expect(result.is_manual).toBe(false);

    expect(Object.keys(result)).not.toContain('shipping_id');
    expect(Object.keys(result)).not.toContain('billing_id');
    expect(Object.keys(result)).not.toContain('is_billing_same_as_shipping');
    expect(Object.keys(result)).not.toContain('order_notes');
  });

  it('does not default a billing field from shipping, unlike OrderFormSchema', () => {
    const result = OrderCalculationRequestSchema.parse({
      is_billing_same_as_shipping: true,
      shipping_first_name: 'John',
      shipping_city: 'London',
    });

    expect(result.billing_first_name).toBeNull();
    expect(result.billing_city).toBeNull();
  });
});

describe('OrderPartialFormSchema', () => {
  it('keeps notes and flags', () => {
    expect(OrderPartialFormSchema.parse({ order_notes: 'Call first', flags: ['Urgent'] })).toEqual({
      order_notes: 'Call first',
      flags: ['Urgent'],
    });
  });

  it('keeps a single key and leaves the other out', () => {
    expect(OrderPartialFormSchema.parse({ order_notes: 'Call first' })).toEqual({
      order_notes: 'Call first',
    });
    expect(OrderPartialFormSchema.parse({ flags: ['Urgent'] })).toEqual({ flags: ['Urgent'] });
  });

  it('keeps a null so the field is cleared', () => {
    expect(OrderPartialFormSchema.parse({ order_notes: null })).toEqual({ order_notes: null });
    expect(OrderPartialFormSchema.parse({ flags: null })).toEqual({ flags: null });
  });

  it('drops every other order field', () => {
    const result = OrderPartialFormSchema.parse({
      order_notes: 'x',
      flags: [],
      customer_id: 7,
      items: [],
    });

    expect(Object.keys(result).sort()).toEqual(['flags', 'order_notes']);
  });

  it('rejects non-string flags', () => {
    expect(OrderPartialFormSchema.safeParse({ flags: [1] }).success).toBe(false);
  });
});
