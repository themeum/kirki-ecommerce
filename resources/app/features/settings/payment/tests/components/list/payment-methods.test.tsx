import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { http, HttpResponse } from 'msw';
import { afterEach, describe, expect, it } from 'vitest';

import { endpoints } from '@/config/endpoints';
import { paymentKeys } from '@/features/settings';
import PaymentMethods from '@/features/settings/payment/components/list/payment-methods';
import { usePaymentMethodsQuery } from '@/features/settings/payment/services/payment';
import { server } from '@/tests/msw/server';

const baseUrl = window.kirki_ecommerce.rest_url_base;

describe('PaymentMethods row update', () => {
  afterEach(cleanup);

  it('updates the gateway from its row without opening the popover', async () => {
    let updateBody: unknown = null;

    server.use(
      http.get(`${baseUrl}${endpoints.ONLINE_PAYMENTS_INSTALLABLE}`, () =>
        HttpResponse.json({
          success: true,
          message: '',
          data: [{ id: 'stripe', name: 'Stripe', is_installed: true, update_available: true }],
        }),
      ),
      http.post(`${baseUrl}${endpoints.ONLINE_PAYMENTS_UPDATE_PLUGIN}`, async ({ request }) => {
        updateBody = await request.json();

        return HttpResponse.json({ success: true, message: '', data: { id: 'stripe' } });
      }),
    );

    const queryClient = new QueryClient({
      defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
    });

    render(
      <QueryClientProvider client={queryClient}>
        <PaymentMethods
          paymentMethods={[{ id: 'stripe', name: 'Stripe', is_offline: false, is_enabled: true }]}
        />
      </QueryClientProvider>,
    );

    fireEvent.click(await screen.findByRole('button', { name: 'Update Stripe' }));

    await waitFor(() => {
      expect(updateBody).toEqual({ id: 'stripe' });
    });
    expect(screen.queryByPlaceholderText(/search/i)).toBeNull();
  });
});

describe('PaymentMethods gateway remove', () => {
  afterEach(cleanup);

  it('asks to remove a gateway with a text that does not mention plugins', async () => {
    const queryClient = new QueryClient({
      defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
    });

    render(
      <QueryClientProvider client={queryClient}>
        <PaymentMethods
          paymentMethods={[{ id: 'paypal', name: 'PayPal', is_offline: false, is_enabled: true }]}
        />
      </QueryClientProvider>,
    );

    fireEvent.click(screen.getByRole('button', { name: 'Delete PayPal' }));

    const description = await screen.findByText(
      'Customers will no longer be able to pay with this gateway at checkout. Its settings are saved, so you can add it back at any time with the Add button.',
    );
    expect(screen.getByText('Remove payment gateway?')).toBeTruthy();
    expect(description.textContent).not.toMatch(/plugin/i);
  });
});

const EMPTY_TEXT = 'No payment methods yet. Add one so customers can pay at checkout.';

const PaymentMethodsFromQuery = () => {
  const { data = [] } = usePaymentMethodsQuery();

  return <PaymentMethods paymentMethods={data} />;
};

describe('PaymentMethods empty state', () => {
  afterEach(cleanup);

  it('shows the empty state when no method is listed', () => {
    const queryClient = new QueryClient();

    render(
      <QueryClientProvider client={queryClient}>
        <PaymentMethods paymentMethods={[]} />
      </QueryClientProvider>,
    );

    expect(screen.getByText(EMPTY_TEXT)).toBeTruthy();
    expect(screen.queryByRole('button', { name: /^Delete / })).toBeNull();
  });

  it('shows the empty state after the last method is removed', async () => {
    server.use(
      http.get(`${baseUrl}${endpoints.PAYMENT_METHODS}`, () =>
        HttpResponse.json({ success: true, message: '', data: [] }),
      ),
      http.delete(`${baseUrl}${endpoints.ONLINE_PAYMENT('paypal')}`, () =>
        HttpResponse.json({ success: true, message: 'Payment gateway removed' }),
      ),
    );

    const queryClient = new QueryClient({
      defaultOptions: {
        queries: { retry: false, staleTime: Infinity },
        mutations: { retry: false },
      },
    });
    queryClient.setQueryData(paymentKeys.methods.all, [
      { id: 'paypal', name: 'PayPal', is_offline: false, is_enabled: true },
    ]);

    render(
      <QueryClientProvider client={queryClient}>
        <PaymentMethodsFromQuery />
      </QueryClientProvider>,
    );

    expect(screen.queryByText(EMPTY_TEXT)).toBeNull();

    fireEvent.click(screen.getByRole('button', { name: 'Delete PayPal' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Remove' }));

    expect(await screen.findByText(EMPTY_TEXT)).toBeTruthy();
  });
});
