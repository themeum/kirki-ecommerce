import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import RefreshPaymentButton from '@/features/orders/components/order-details/refresh-payment-button';
import type { Order } from '@/features/orders/schemas/catalog/order';
import { orderKeys } from '@/features/orders/services/query-keys';

const renderButton = ({
  isOffline = false as boolean | null,
  refundStatus = 'pending',
  client = new QueryClient(),
}) => {
  const order = {
    id: 42,
    payment_provider_is_offline: isOffline,
    refunds: [{ id: 1, status: refundStatus }],
  } as unknown as Order;

  return render(
    <QueryClientProvider client={client}>
      <RefreshPaymentButton order={order} />
    </QueryClientProvider>,
  );
};

afterEach(cleanup);

describe('RefreshPaymentButton', () => {
  it('loads the order again while an online refund is pending', () => {
    const client = new QueryClient();
    const invalidate = vi.spyOn(client, 'invalidateQueries');
    renderButton({ client });

    fireEvent.click(screen.getByRole('button', { name: 'Refresh payment status' }));

    expect(invalidate).toHaveBeenCalledWith({ queryKey: orderKeys.detail(42) });
    expect(invalidate).toHaveBeenCalledWith({ queryKey: orderKeys.activities(42) });
  });

  it.each([true, null])('is not shown when the offline flag is %s', (isOffline) => {
    renderButton({ isOffline });

    expect(screen.queryByRole('button')).not.toBeInTheDocument();
  });

  it.each(['completed', 'cancelled'])('is not shown when the refund is %s', (refundStatus) => {
    renderButton({ refundStatus });

    expect(screen.queryByRole('button')).not.toBeInTheDocument();
  });
});
