import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { http, HttpResponse } from 'msw';
import { afterEach, describe, expect, it } from 'vitest';

import { endpoints } from '@/config/endpoints';
import PaymentMethods from '@/features/settings/payment/components/list/payment-methods';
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
