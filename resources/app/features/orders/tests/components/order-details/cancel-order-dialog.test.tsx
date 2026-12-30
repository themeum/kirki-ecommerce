import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { http, HttpResponse } from 'msw';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { endpoints } from '@/config/endpoints';
import CancelOrderDialog from '@/features/orders/components/order-details/refund/cancel-order-dialog';
import type { Order } from '@/features/orders/schemas/catalog/order';
import { server } from '@/tests/msw/server';

vi.mock('@/features/orders/schemas/catalog/order', async (importOriginal) => {
  const { z } = await import('zod');

  return {
    ...(await importOriginal<Record<string, unknown>>()),
    OrderSchema: z.object({ id: z.number() }),
  };
});

const ORDER_ID = 42;

const money = (raw: number) => ({
  raw,
  display: `$${raw.toFixed(2)}`,
  currency: { code: 'USD', symbol: '$' },
});

const url = (path: string) => `${window.kirki_ecommerce.rest_url_base}${path}`;

const ok = (data: unknown) => HttpResponse.json({ success: true, message: 'OK', data });

const renderDialog = () => {
  const requests: [string, unknown][] = [];
  const onClose = vi.fn();

  server.use(
    http.get(url(endpoints.ORDER_REFUNDABLE(ORDER_ID)), () =>
      ok({
        can_restock: true,
        base_refunded_money_object: money(0),
        base_pending_money_object: money(0),
        base_refundable_money_object: money(110),
        items: [
          {
            order_item_id: 5,
            quantity: 2,
            refunded_quantity: 0,
            refundable_quantity: 2,
            base_total_money_object: money(100),
          },
        ],
        shipping: { is_refundable: true, base_total_money_object: money(10) },
      }),
    ),
    http.patch(url(endpoints.ORDER_ACTION(ORDER_ID)), async ({ request }) => {
      requests.push(['cancel', await request.json()]);

      return ok({ id: ORDER_ID });
    }),
    http.post(url(endpoints.ORDER_REFUNDS(ORDER_ID)), async ({ request }) => {
      requests.push(['refund', await request.json()]);

      return ok({ id: ORDER_ID });
    }),
  );

  render(
    <QueryClientProvider
      client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}
    >
      <CancelOrderDialog
        order={
          {
            id: ORDER_ID,
            order_number: '1001',
            payment_provider_name: 'Stripe',
            refund_summary: { base_refundable_money_object: money(110) },
          } as unknown as Order
        }
        onClose={onClose}
      />
    </QueryClientProvider>,
  );

  return { requests, onClose };
};

const confirm = async () => {
  const button = screen.getByRole('button', { name: 'Cancel order' });
  await waitFor(() => expect(button).toBeEnabled());
  fireEvent.click(button);
};

afterEach(cleanup);

describe('CancelOrderDialog', () => {
  it('cancels the order first and then refunds without restock', async () => {
    const { requests, onClose } = renderDialog();

    expect(screen.getByLabelText('Refund $110.00 to Stripe')).toBeChecked();
    await confirm();

    await waitFor(() => expect(onClose).toHaveBeenCalled());
    expect(requests).toEqual([
      ['cancel', { action: 'cancel-order' }],
      [
        'refund',
        {
          items: [{ order_item_id: 5, quantity: 2 }],
          include_shipping: true,
          should_restock: false,
        },
      ],
    ]);
  });

  it('only cancels when the refund is not selected', async () => {
    const { requests, onClose } = renderDialog();

    fireEvent.click(screen.getByLabelText('Refund $110.00 to Stripe'));
    await confirm();

    await waitFor(() => expect(onClose).toHaveBeenCalled());
    expect(requests.map(([name]) => name)).toEqual(['cancel']);
  });
});
