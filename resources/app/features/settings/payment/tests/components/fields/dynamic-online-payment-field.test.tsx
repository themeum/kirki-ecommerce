import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { useForm } from 'react-hook-form';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { Form } from '@/components/ui/form';
import { DynamicOnlinePaymentFields } from '@/features/settings/payment/components/fields/dynamic-online-payment-field';

const fields = [
  { name: 'public_key', label: 'Public Key', type: 'text' },
  { name: 'method_googlepay', label: 'Google Pay', type: 'checkbox' },
  { name: 'merchant_id', label: 'Merchant ID', type: 'text', show_if: 'method_googlepay' },
];

const renderFields = (values: Record<string, unknown>) => {
  const onSubmit = vi.fn();

  const TestForm = () => {
    const form = useForm<Record<string, unknown>>({ defaultValues: values });

    return (
      <Form {...form}>
        <form onSubmit={form.handleSubmit(onSubmit)}>
          <DynamicOnlinePaymentFields fields={fields} />
          <button type="submit">Save</button>
        </form>
      </Form>
    );
  };

  render(<TestForm />);

  return { onSubmit };
};

afterEach(cleanup);

describe('DynamicOnlinePaymentFields', () => {
  it('shows a field without show_if and hides one whose switch is off', () => {
    renderFields({ public_key: '', method_googlepay: false, merchant_id: '' });

    expect(screen.getByLabelText('Public Key')).toBeInTheDocument();
    expect(screen.queryByLabelText('Merchant ID')).not.toBeInTheDocument();
  });

  it('follows the switch before any save', () => {
    renderFields({ public_key: '', method_googlepay: false, merchant_id: '' });

    fireEvent.click(screen.getByRole('switch'));
    expect(screen.getByLabelText('Merchant ID')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('switch'));
    expect(screen.queryByLabelText('Merchant ID')).not.toBeInTheDocument();
  });

  it('submits the value of a hidden field', async () => {
    const { onSubmit } = renderFields({
      public_key: '',
      method_googlepay: false,
      merchant_id: 'BCR2DN4T',
    });

    fireEvent.click(screen.getByRole('button', { name: 'Save' }));

    await waitFor(() => expect(onSubmit).toHaveBeenCalled());
    expect(onSubmit.mock.calls[0][0]).toMatchObject({ merchant_id: 'BCR2DN4T' });
  });
});
