import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import OnlinePaymentEditPopup from '@/features/settings/payment/components/dialogs/online-payment-edit-dialog';
import type { OnlinePaymentFields } from '@/features/settings/payment/schemas/catalog/payment';
import { copyToClipboard } from '@/utils';

vi.mock('@/utils', async (importOriginal) => ({
  ...(await importOriginal<Record<string, unknown>>()),
  copyToClipboard: vi.fn(),
}));

const webhookUrl = 'https://store.test/wp-json/kirki/ecommerce/v1/payment/webhook/bkash';
const keyField = { name: 'secret_key', label: 'Secret Key', type: 'text' };
const sandboxField = { name: 'sandbox', label: 'Sandbox Mode', type: 'checkbox' };

const renderDialog = (hasWebhook?: boolean, fields: OnlinePaymentFields = []) => {
  render(
    <QueryClientProvider client={new QueryClient()}>
      <OnlinePaymentEditPopup
        editedItem={{ id: 'bkash', fields, has_webhook: hasWebhook, webhook_url: webhookUrl }}
        isOpen
        onClose={vi.fn()}
      />
    </QueryClientProvider>,
  );
};

const getSeparator = () => document.querySelector('[data-orientation="horizontal"][role="none"]');

const isBefore = (first: Element, second: Element) =>
  Boolean(first.compareDocumentPosition(second) & Node.DOCUMENT_POSITION_FOLLOWING);

afterEach(cleanup);

describe('OnlinePaymentEditPopup webhook URL', () => {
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

describe('OnlinePaymentEditPopup last section', () => {
  it('ends with the separator, Sandbox Mode, and the webhook URL', () => {
    renderDialog(true, [sandboxField, keyField]);

    const separator = getSeparator()!;
    const sandbox = screen.getByRole('switch');

    expect(isBefore(screen.getByLabelText('Secret Key'), separator)).toBe(true);
    expect(isBefore(separator, sandbox)).toBe(true);
    expect(isBefore(sandbox, screen.getByText(webhookUrl))).toBe(true);
  });

  it('puts the separator before the webhook URL without Sandbox Mode', () => {
    renderDialog(true, [keyField]);

    expect(isBefore(getSeparator()!, screen.getByText(webhookUrl))).toBe(true);
  });

  it('has no separator without Sandbox Mode and webhook', () => {
    renderDialog(false, [keyField]);

    expect(getSeparator()).toBeNull();
  });
});

describe('OnlinePaymentEditPopup copy button', () => {
  afterEach(() => vi.useRealTimers());

  const clickCopy = async () => {
    const button = screen.getByRole('button', { name: 'Copy webhook URL' });
    await act(async () => {
      fireEvent.click(button);
      await Promise.resolve();
    });

    return button;
  };

  it('shows a check after a copy, and then the copy icon again', async () => {
    vi.useFakeTimers();
    vi.mocked(copyToClipboard).mockResolvedValue(true);
    renderDialog(true);

    const button = await clickCopy();
    expect(copyToClipboard).toHaveBeenCalledWith(webhookUrl, { showSuccessToast: false });
    expect(button.querySelector('.lucide-check')).not.toBeNull();

    act(() => {
      vi.advanceTimersByTime(2000);
    });
    expect(button.querySelector('.lucide-check')).toBeNull();
    expect(button.querySelector('.lucide-copy')).not.toBeNull();
  });

  it('keeps the copy icon when the copy fails', async () => {
    vi.mocked(copyToClipboard).mockResolvedValue(false);
    renderDialog(true);

    const button = await clickCopy();
    expect(button.querySelector('.lucide-copy')).not.toBeNull();
  });
});
