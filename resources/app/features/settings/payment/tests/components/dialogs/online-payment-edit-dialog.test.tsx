import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import OnlinePaymentEditPopup from '@/features/settings/payment/components/dialogs/online-payment-edit-dialog';

const webhookUrl = 'https://store.test/wp-json/kirki/ecommerce/v1/payment/webhook/bkash';

const renderDialog = (hasWebhook?: boolean) => {
  render(
    <QueryClientProvider client={new QueryClient()}>
      <OnlinePaymentEditPopup
        editedItem={{ id: 'bkash', fields: [], has_webhook: hasWebhook, webhook_url: webhookUrl }}
        isOpen
        onClose={vi.fn()}
      />
    </QueryClientProvider>,
  );
};

describe('OnlinePaymentEditPopup webhook URL', () => {
  afterEach(cleanup);

  it.each([true, undefined])('shows the URL when has_webhook is %s', (hasWebhook) => {
    renderDialog(hasWebhook);

    expect(screen.getByText(webhookUrl)).toBeTruthy();
  });

  it('hides the URL and its label when has_webhook is false', () => {
    renderDialog(false);

    expect(screen.queryByText(webhookUrl)).toBeNull();
    expect(screen.queryByText(/Webhook URL/)).toBeNull();
  });
});
