import { beforeEach, describe, expect, it, vi } from 'vitest';

import { checkoutApi } from '../api/checkout';
import type { CartCoupon, CartPricing, MoneyObject } from '../types';
import { checkout, getDiscountCoupons } from './checkout';

const { toastError, cartApiMock } = vi.hoisted(() => ({
  toastError: vi.fn(),
  cartApiMock: { update: vi.fn(), applyCoupon: vi.fn() },
}));

vi.mock('../api/cart', () => ({ buildCartApi: () => cartApiMock }));
vi.mock('../api/checkout', () => ({ checkoutApi: { create: vi.fn() } }));
vi.mock('../services/toast/runtime', () => ({
  toastManager: { success: vi.fn(), error: toastError },
}));

type PlaceableCheckout = ReturnType<typeof checkout> & { orderNotes: string };

function makeCheckout(orderNotes: string): PlaceableCheckout {
  const component = checkout() as PlaceableCheckout;

  Object.assign(component, {
    savedAddresses: [{ id: 1 }],
    selectedShippingMethod: 'method-0001',
    selectedPaymentMethod: 'paypal',
    billingSameAsShipping: true,
    cartData: { items: [{ product: { variant_id: 12 }, quantity: 1 }] },
    orderNotes,
  });

  return component;
}

beforeEach(() => {
  vi.mocked(checkoutApi.create).mockReset();
  vi.mocked(checkoutApi.create).mockResolvedValue({ data: { uuid: 'order-uuid' } } as never);

  (globalThis as { document?: unknown }).document = { querySelector: () => null };
  (window as { location?: unknown }).location = { href: 'https://example.test/checkout' };
});

describe('checkout placeOrder', () => {
  it('Customer leaves a note: sends the typed text as order_notes', async () => {
    await makeCheckout('Leave at front door').placeOrder();

    expect(checkoutApi.create).toHaveBeenCalledTimes(1);
    const payload = vi.mocked(checkoutApi.create).mock.calls[0][0] as Record<string, unknown>;
    expect(payload.order_notes).toBe('Leave at front door');
    expect(payload).not.toHaveProperty('customer_notes');
  });

  it('Customer leaves no note: sends order_notes as null', async () => {
    await makeCheckout('').placeOrder();

    expect(checkoutApi.create).toHaveBeenCalledTimes(1);
    const payload = vi.mocked(checkoutApi.create).mock.calls[0][0] as Record<string, unknown>;
    expect(payload).toHaveProperty('order_notes', null);
    expect(payload).not.toHaveProperty('customer_notes');
  });

  it('Order is placed and the gateway redirects: keeps the button disabled', async () => {
    vi.mocked(checkoutApi.create).mockResolvedValue({
      data: {
        uuid: 'order-uuid',
        payment_next_step: { type: 'redirect', value: 'https://gateway.test/pay' },
      },
    } as never);
    const component = makeCheckout('');

    await component.placeOrder();

    expect(window.location.href).toBe('https://gateway.test/pay');
    expect(component.loading).toBe(true);
  });

  it('Order fails: enables the button again', async () => {
    vi.mocked(checkoutApi.create).mockRejectedValue(new Error('Checkout failed'));
    const component = makeCheckout('');

    await component.placeOrder();

    expect(component.loading).toBe(false);
  });
});

describe('checkout with no payment method', () => {
  it('No gateway is listed: sends no order and shows an error', async () => {
    const component = makeCheckout('');
    component.selectedPaymentMethod = '';

    await component.placeOrder();

    expect(checkoutApi.create).not.toHaveBeenCalled();
    expect(component.paymentMethodError).toBe('No payment method is available.');
  });
});

describe('checkout country errors', () => {
  const rejectWith = (errors: Record<string, string[]>) =>
    vi.mocked(checkoutApi.create).mockRejectedValue(
      Object.assign(new Error('Validation failed!'), { errors }),
    );

  beforeEach(() => {
    toastError.mockReset();
  });

  it('Shipping country is not sold: shows a toast and keeps the field error', async () => {
    rejectWith({ shipping_country: ['We do not sell to this country.'] });
    const component = makeCheckout('');

    await component.placeOrder();

    expect(toastError).toHaveBeenCalledWith('We do not sell to this country.');
    expect(component.shippingErrors.country).toBe('We do not sell to this country.');
  });

  it('Shipping and billing country are not sold: shows one toast', async () => {
    rejectWith({
      shipping_country: ['We do not sell to this country.'],
      billing_country: ['We do not sell to this country.'],
    });

    await makeCheckout('').placeOrder();

    expect(toastError).toHaveBeenCalledTimes(1);
  });

  it('Another field fails: shows no toast', async () => {
    rejectWith({ shipping_city: ['The city field is required.'] });

    await makeCheckout('').placeOrder();

    expect(toastError).not.toHaveBeenCalled();
  });
});

const money = (raw: number): MoneyObject => ({
  raw,
  display: `$${raw}`,
  currency: { code: 'USD', symbol: '$' },
});

const cartCoupon = (
  code: string,
  method: 'code' | 'automatic',
  discountType: string,
  amount: number,
): CartCoupon => ({
  code,
  method,
  title: `${code} title`,
  discount_type: discountType,
  discount_target: 'order',
  display_discount_amount_money_object: money(amount),
});

const pricingWith = (
  appliedCoupons: CartCoupon[],
  orderTargetedCoupons: CartCoupon[],
  orderDiscount: number,
) =>
  ({
    display_order_discount_money_object: money(orderDiscount),
    coupons: orderTargetedCoupons,
    applied_coupons: appliedCoupons,
    order_targeted_coupons: orderTargetedCoupons,
  }) as unknown as CartPricing;

describe('checkout coupon lists', () => {
  it('Cart with only an automatic coupon: one discount row and no coupon in the form', () => {
    const component = checkout();
    component.setCouponLists(pricingWith([], [cartCoupon('AUTO5', 'automatic', 'amount-off', 5)], 5));

    expect(component.appliedCoupons).toEqual([]);
    expect(component.discountCoupons.map((coupon) => coupon.code)).toEqual(['AUTO5']);
  });

  it('Free-shipping order coupon: gets no discount row', () => {
    const pricing = pricingWith([], [cartCoupon('SHIPFREE', 'code', 'free-shipping', 8)], 0);

    expect(getDiscountCoupons(pricing)).toEqual([]);
  });

  it('Several order coupons: discount rows add up to the order discount', () => {
    const pricing = pricingWith(
      [cartCoupon('SAVE10', 'code', 'amount-off', 10)],
      [
        cartCoupon('SAVE10', 'code', 'amount-off', 10),
        cartCoupon('AUTO5', 'automatic', 'amount-off', 5),
        cartCoupon('SHIPFREE', 'code', 'free-shipping', 8),
      ],
      15,
    );

    const rowTotal = getDiscountCoupons(pricing).reduce(
      (sum, coupon) => sum + (coupon.display_discount_amount_money_object?.raw ?? 0),
      0,
    );

    expect(rowTotal).toBe(pricing.display_order_discount_money_object.raw);
  });

  it('Customer places the order: sends only the applied coupon codes', async () => {
    const component = makeCheckout('');
    component.setCouponLists(
      pricingWith(
        [cartCoupon('SAVE10', 'code', 'amount-off', 10)],
        [
          cartCoupon('SAVE10', 'code', 'amount-off', 10),
          cartCoupon('AUTO5', 'automatic', 'amount-off', 5),
        ],
        15,
      ),
    );

    await component.placeOrder();

    const payload = vi.mocked(checkoutApi.create).mock.calls[0][0] as Record<string, unknown>;
    expect(payload.coupon_codes).toEqual(['SAVE10']);
  });
});

describe('checkout taxLineLabel', () => {
  it('Exclusive tax line with a rate: shows name and rate percent', () => {
    expect(checkout().taxLineLabel({ name: 'VAT', rate: '5.00' })).toBe('VAT 5%');
  });

  it('Tax line without a rate: shows the name only', () => {
    expect(checkout().taxLineLabel({ name: 'VAT', rate: 0 })).toBe('VAT');
  });
});

describe('checkout cart write race', () => {
  // A cart response the test resolves on demand, to control arrival order.
  const deferredCart = (label: string) => {
    let resolve!: () => void;
    const promise = new Promise<{ data: Record<string, unknown> }>((done) => {
      resolve = () => done({ data: { label, available_shipping_methods: [] } });
    });
    return { promise, resolve };
  };

  it('Older address update resolves last: keeps the newer cart', async () => {
    const component = checkout();
    const countryOnly = deferredCart('country');
    const withState = deferredCart('state');
    cartApiMock.update
      .mockReturnValueOnce(countryOnly.promise)
      .mockReturnValueOnce(withState.promise);

    const first = component.updateCart();
    const second = component.updateCart();
    withState.resolve();
    await second;
    countryOnly.resolve();
    await first;

    expect(component.cartData).toMatchObject({ label: 'state' });
  });

  it('Address update resolves after a newer coupon apply: keeps the coupon cart', async () => {
    const component = checkout();
    const address = deferredCart('address');
    cartApiMock.update.mockReturnValueOnce(address.promise);
    cartApiMock.applyCoupon.mockResolvedValueOnce({ data: { label: 'coupon', pricing: {} } });

    const update = component.updateCart();
    component.couponCode = 'SAVE10';
    await component.applyCoupon();
    address.resolve();
    await update;

    expect(component.cartData).toMatchObject({ label: 'coupon' });
  });
});
