import { describe, expect, it } from 'vitest';

import {
  buildRefundReason,
  buildSelectionPayload,
  canRefund,
  getRefundAmounts,
  getRefundPaymentBadge,
  getShippingRefundNote,
  parseRefundAmount,
} from '@/features/orders/lib/refund';
import type { Order, Refundable } from '@/features/orders/schemas/catalog/order';

const createOrder = ({
  paymentStatus = 'paid',
  refundStatus = 'none',
  refundable = 110,
  statuses = [] as string[],
  isOffline = false,
}) =>
  ({
    payment_status: paymentStatus,
    payment_provider_is_offline: isOffline,
    refunds: statuses.map((status, id) => ({ id, status })),
    refund_summary: {
      refund_status: refundStatus,
      invoiced_refundable_money_object: { raw: 999 },
      base_refundable_money_object: { raw: refundable },
    },
  }) as unknown as Order;

describe('parseRefundAmount', () => {
  it.each([
    ['12.50', 12.5],
    ['12,50', 12.5],
    ['1,234.50', 1234.5],
    ['1.234,50', 1234.5],
    ['1,234', 1234],
    ['10', 10],
  ])('reads %s', (raw, amount) => {
    expect(parseRefundAmount(raw, 2)).toBe(amount);
  });

  it.each(['', '-5', 'abc', '10.005', '0', '.', '1e3'])('rejects "%s"', (raw) => {
    expect(parseRefundAmount(raw, 2)).toBeNull();
  });

  it('follows the decimals of the currency', () => {
    expect(parseRefundAmount('500', 0)).toBe(500);
    expect(parseRefundAmount('500.5', 0)).toBeNull();
    expect(parseRefundAmount('1.005', 3)).toBe(1.005);
  });
});

describe('buildSelectionPayload', () => {
  it('sends the selected units and the shipping', () => {
    expect(buildSelectionPayload({ 5: 2, 6: 0 }, true)).toEqual({
      items: [{ order_item_id: 5, quantity: 2 }],
      include_shipping: true,
    });
  });

  it('allows the shipping alone', () => {
    expect(buildSelectionPayload({ 5: 0 }, true)).toEqual({ items: [], include_shipping: true });
  });

  it('is null when nothing is selected', () => {
    expect(buildSelectionPayload({ 5: 0 }, false)).toBeNull();
  });
});

describe('buildRefundReason', () => {
  it('sends the type, and the note for other only', () => {
    expect(buildRefundReason('', 'ignored')).toEqual({});
    expect(buildRefundReason('damaged_or_faulty', 'ignored')).toEqual({
      reason_type: 'damaged_or_faulty',
    });
    expect(buildRefundReason('other', ' Box was open ')).toEqual({
      reason_type: 'other',
      reason: 'Box was open',
    });
  });
});

describe('canRefund', () => {
  it('needs a paid or refunded order with money left', () => {
    expect(canRefund(createOrder({}))).toBe(true);
    expect(canRefund(createOrder({ paymentStatus: 'refunded', refundable: 10 }))).toBe(true);
    expect(canRefund(createOrder({ refundable: 0 }))).toBe(false);
    expect(canRefund(createOrder({ paymentStatus: 'unpaid' }))).toBe(false);
  });
});

describe('getShippingRefundNote', () => {
  const freeShipping = {
    code: 'SHIPFREE',
    discount_type: 'free-shipping',
    base_discount_amount_money_object: { raw: 10 },
  };

  it('names the reason that shipping cannot be refunded', () => {
    expect(getShippingRefundNote({ coupons: [freeShipping] } as unknown as Order, 0)).toContain(
      'SHIPFREE',
    );
    expect(
      getShippingRefundNote({ shipping_method_type: 'local_pickup' } as unknown as Order, 0),
    ).toBe('Local pickup, no charge');
    expect(getShippingRefundNote({} as Order, 10)).toBe('Already refunded');
    expect(getShippingRefundNote({} as Order, 0)).toBe('No shipping charge');
  });
});

describe('getRefundPaymentBadge', () => {
  it('names a pending refund by the payment type', () => {
    expect(getRefundPaymentBadge(createOrder({ statuses: ['pending'] }))?.text).toBe(
      'Refund processing',
    );
    expect(
      getRefundPaymentBadge(createOrder({ statuses: ['pending'], isOffline: true }))?.text,
    ).toBe('Refund pending');
  });

  it('shows a completed partial refund', () => {
    expect(
      getRefundPaymentBadge(createOrder({ statuses: ['completed'], refundStatus: 'partial' }))?.text,
    ).toBe('Partially refunded');
  });

  it('leaves other orders to the payment status', () => {
    expect(getRefundPaymentBadge(createOrder({}))).toBeNull();
    expect(
      getRefundPaymentBadge(createOrder({ paymentStatus: 'refunded', refundStatus: 'full' })),
    ).toBeNull();
  });
});

const createRefundable = ({
  itemTotal = 116.71,
  refunded = 0,
  shipping = 10,
  refundable = 126.71,
} = {}) =>
  ({
    base_refundable_money_object: { raw: refundable },
    items: [
      {
        order_item_id: 5,
        quantity: 2,
        refunded_quantity: refunded,
        refundable_quantity: 2 - refunded,
        base_total_money_object: { raw: itemTotal },
      },
    ],
    shipping: { is_refundable: true, base_total_money_object: { raw: shipping } },
  }) as unknown as Refundable;

const selection = (quantity: number, includeShipping = false) => ({
  items: [{ order_item_id: 5, quantity }],
  include_shipping: includeShipping,
});

describe('getRefundAmounts', () => {
  it('rounds the units so that they add up to the paid total', () => {
    expect(getRefundAmounts(createRefundable(), selection(1), 2).total).toBe(58.36);
    expect(getRefundAmounts(createRefundable({ refunded: 1 }), selection(1), 2).total).toBe(58.35);
  });

  it('adds the selected shipping', () => {
    expect(getRefundAmounts(createRefundable(), selection(2, true), 2)).toEqual({
      items: { 5: 116.71 },
      shipping: 10,
      total: 126.71,
    });
  });

  it('stops at the refundable amount, items before shipping', () => {
    expect(getRefundAmounts(createRefundable({ refundable: 120 }), selection(2, true), 2)).toEqual({
      items: { 5: 116.71 },
      shipping: 3.29,
      total: 120,
    });
  });

  it('follows a currency without decimals', () => {
    const refundable = createRefundable({ itemTotal: 1001, shipping: 0, refundable: 1001 });

    expect(getRefundAmounts(refundable, selection(1), 0).total).toBe(501);
  });
});
