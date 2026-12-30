import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { http, HttpResponse } from 'msw';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { endpoints } from '@/config/endpoints';
import RefundDialog from '@/features/orders/components/order-details/refund/refund-dialog';
import type { Order } from '@/features/orders/schemas/catalog/order';
import { server } from '@/tests/msw/server';

vi.mock('@/contexts/app-config-context', () => ({
  useAppConfig: () => ({
    settings: { base_currency: { code: 'USD', symbol: '$' }, currency_preferences: null },
  }),
}));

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

const euro = (raw: number) => ({
  raw,
  display: `€${raw.toFixed(2)}`,
  currency: { code: 'EUR', symbol: '€' },
});

const url = (path: string) => `${window.kirki_ecommerce.rest_url_base}${path}`;

const renderDialog = ({ isShippingRefundable = true, pending = 0 } = {}) => {
  const onCreate = vi.fn();
  const onClose = vi.fn();

  server.use(
    http.get(url(endpoints.ORDER_REFUNDABLE(ORDER_ID)), () =>
      HttpResponse.json({
        success: true,
        message: 'OK',
        data: {
          can_restock: true,
          base_refunded_money_object: money(0),
          base_pending_money_object: money(pending),
          base_refundable_money_object: money(110),
          invoiced_refundable_money_object: euro(99),
          items: [
            {
              order_item_id: 5,
              product_name: 'Shirt',
              quantity: 2,
              refunded_quantity: 0,
              refundable_quantity: 2,
              base_total_money_object: money(100),
              invoiced_total_money_object: euro(90),
            },
          ],
          shipping: {
            is_refundable: isShippingRefundable,
            base_total_money_object: money(10),
            invoiced_total_money_object: euro(9),
          },
        },
      }),
    ),
    http.post(url(endpoints.ORDER_REFUNDS(ORDER_ID)), async ({ request }) => {
      onCreate(await request.json());

      return HttpResponse.json({ success: true, message: 'OK', data: { id: ORDER_ID } });
    }),
  );

  render(
    <QueryClientProvider
      client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}
    >
      <RefundDialog
        order={{ id: ORDER_ID, order_number: '#1001' } as unknown as Order}
        onClose={onClose}
      />
    </QueryClientProvider>,
  );

  return { onCreate, onClose };
};

afterEach(cleanup);

describe('RefundDialog', () => {
  it('requests one refund of all items with the base total', async () => {
    const { onCreate, onClose } = renderDialog();

    const submit = await screen.findByRole('button', { name: 'Refund $100.00' });
    expect(screen.getByRole('heading', { name: 'Refund #1001' })).toBeInTheDocument();
    fireEvent.click(submit);
    fireEvent.click(submit);

    await waitFor(() => expect(onClose).toHaveBeenCalled());
    expect(onCreate).toHaveBeenCalledTimes(1);
    expect(onCreate).toHaveBeenCalledWith({
      items: [{ order_item_id: 5, quantity: 2 }],
      include_shipping: false,
      should_restock: true,
    });
  });

  it('adds the shipping only when the merchant selects it', async () => {
    const { onCreate } = renderDialog();

    await screen.findByRole('button', { name: /All items/ });
    const shipping = screen.getByRole('checkbox', { name: 'Refund shipping' });
    const product = screen.getByRole('checkbox', { name: 'Refund Shirt' });

    expect(shipping).not.toBeChecked();
    fireEvent.click(product);
    fireEvent.click(product);
    expect(shipping).not.toBeChecked();

    fireEvent.click(shipping);
    fireEvent.click(screen.getByRole('button', { name: 'Refund $110.00' }));

    await waitFor(() =>
      expect(onCreate).toHaveBeenCalledWith(expect.objectContaining({ include_shipping: true })),
    );
  });

  it('allows restock only when an item is selected', async () => {
    const { onCreate } = renderDialog();

    await screen.findByRole('button', { name: /All items/ });
    const restock = screen.getByRole('checkbox', { name: 'Restock items' });
    const product = screen.getByRole('checkbox', { name: 'Refund Shirt' });

    fireEvent.click(restock);
    expect(restock).not.toBeChecked();

    fireEvent.click(product);
    expect(restock).not.toBeChecked();
    expect(restock).toBeDisabled();

    fireEvent.click(product);
    expect(restock).toBeChecked();
    expect(restock).toBeEnabled();

    fireEvent.click(product);
    fireEvent.click(screen.getByRole('checkbox', { name: 'Refund shipping' }));
    fireEvent.click(screen.getByRole('button', { name: 'Refund $10.00' }));

    await waitFor(() =>
      expect(onCreate).toHaveBeenCalledWith({
        items: [],
        include_shipping: true,
        should_restock: false,
      }),
    );
  });

  it('shows the line amount, the stepper and a summary with nothing selected', async () => {
    renderDialog();

    await screen.findByRole('button', { name: /All items/ });
    expect(await screen.findAllByText('$100.00')).toHaveLength(2);
    expect(screen.getByRole('group', { name: 'Quantity for Shirt' })).toHaveTextContent('2of 2');

    fireEvent.click(screen.getByRole('checkbox', { name: 'Select all items' }));
    fireEvent.click(screen.getByRole('button', { name: /No items selected/ }));

    expect(screen.getByText('Select the items to refund')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Refund' })).toBeDisabled();
  });

  it('keeps a shipping row with the reason, and shows the pending amount', async () => {
    renderDialog({ isShippingRefundable: false, pending: 5 });

    expect(
      await screen.findByText(
        '$5.00 is already refunded ($5.00 still processing). You can refund up to $110.00 more.',
      ),
    ).toBeInTheDocument();

    expect(screen.getByText('Already refunded')).toBeInTheDocument();
    expect(screen.getByText('$0.00')).toBeInTheDocument();
    expect(screen.queryByRole('checkbox', { name: 'Refund shipping' })).not.toBeInTheDocument();
  });

  it('refunds a typed amount and rejects one above the limit', async () => {
    const { onCreate } = renderDialog();

    fireEvent.click(await screen.findByRole('button', { name: 'Refund an amount instead' }));
    const amount = screen.getByLabelText('Amount');

    fireEvent.change(amount, { target: { value: '200' } });
    expect(screen.getByText('Enter an amount up to $110.00.')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Refund' })).toBeDisabled();

    fireEvent.change(amount, { target: { value: '12,50' } });
    fireEvent.submit(amount.closest('form')!);

    await waitFor(() => expect(onCreate).toHaveBeenCalledWith({ base_amount: 12.5 }));
  });

  it('needs a note for the reason Other', async () => {
    const { onCreate } = renderDialog();

    fireEvent.keyDown(await screen.findByRole('combobox', { name: 'Reason (optional)' }), {
      key: 'Enter',
    });
    fireEvent.click(await screen.findByRole('option', { name: 'Other' }));

    expect(screen.getByRole('button', { name: 'Refund $100.00' })).toBeDisabled();

    fireEvent.change(screen.getByLabelText('Note'), { target: { value: 'Gift' } });
    fireEvent.click(screen.getByRole('button', { name: 'Refund $100.00' }));

    await waitFor(() =>
      expect(onCreate).toHaveBeenCalledWith(
        expect.objectContaining({ reason_type: 'other', reason: 'Gift' }),
      ),
    );
  });
});
