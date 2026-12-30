import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';

import RefundList from '@/features/orders/components/order-details/refund/refund-list';
import type { Order } from '@/features/orders/schemas/catalog/order';

const money = (raw: number) => ({ raw, display: `$${raw.toFixed(2)}` });

const units = (quantity: number) => ({ type: 'order_item', quantity });

const SHIPPING = { type: 'shipping', quantity: 0 };

const createRefund = (id: number, items: unknown[], status = 'completed') => ({
  id,
  status,
  items,
  created_at: '2026-12-29T12:00:00',
  base_amount_money_object: money(id),
});

const renderList = ({
  refunds = [] as unknown[],
  pending = 0,
  isOffline = false,
}) => {
  const order = {
    id: 42,
    payment_provider_name: 'Stripe',
    payment_provider_is_offline: isOffline,
    paid_at: '2026-12-28T10:00:00',
    refunds,
    totals: { base_total_money_object: money(143.2) },
    refund_summary: {
      base_pending_money_object: money(pending),
      base_net_payment_money_object: money(23.2),
    },
  } as unknown as Order;

  return render(
    <QueryClientProvider client={new QueryClient()}>
      <RefundList order={order} />
    </QueryClientProvider>,
  );
};

afterEach(cleanup);

describe('RefundList', () => {
  it('shows the payment, the refunds and the net payment as rows', () => {
    renderList({ refunds: [createRefund(120, [SHIPPING])] });

    expect(screen.getByText('Paid by customer')).toBeInTheDocument();
    expect(screen.getByText('Stripe · Dec 28')).toBeInTheDocument();
    expect(screen.getByText('$143.20')).toBeInTheDocument();
    expect(screen.getByText('Refunded')).toBeInTheDocument();
    expect(screen.getByText('Shipping · Dec 29 · Stripe')).toBeInTheDocument();
    expect(screen.getByText('−$120.00')).toBeInTheDocument();
    expect(screen.getByText('Net payment')).toBeInTheDocument();
    expect(screen.getByText('$23.20')).toBeInTheDocument();
    expect(screen.queryByText(/still/)).not.toBeInTheDocument();
    expect(screen.queryByRole('button')).not.toBeInTheDocument();
  });

  it.each([
    [[units(1)], '1 item'],
    [[units(1), units(2)], '3 items'],
    [[units(1), SHIPPING], '1 item + shipping'],
    [[{ type: 'custom', quantity: 0 }], 'An amount'],
  ])('names what was refunded: %#', (items, what) => {
    renderList({ refunds: [createRefund(1, items)] });

    expect(screen.getByText(`${what} · Dec 29 · Stripe`)).toBeInTheDocument();
  });

  it('marks a pending refund and keeps its actions', () => {
    renderList({ refunds: [createRefund(5, [units(1)], 'pending')], pending: 5 });

    expect(screen.getByText('Processing')).toBeInTheDocument();
    expect(screen.getByText('$5.00 still processing')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Mark as refunded' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Cancel refund' })).toBeInTheDocument();
  });

  it('says pending for an offline payment', () => {
    renderList({ refunds: [createRefund(5, [units(1)], 'pending')], pending: 5, isOffline: true });

    expect(screen.getByText('Pending')).toBeInTheDocument();
    expect(screen.getByText('$5.00 still pending')).toBeInTheDocument();
  });

  it('shows nothing without a refund', () => {
    const { container } = renderList({ refunds: [createRefund(1, [], 'cancelled')] });

    expect(container).toBeEmptyDOMElement();
  });
});
