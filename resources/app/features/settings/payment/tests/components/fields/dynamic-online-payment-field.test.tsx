import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { useForm } from 'react-hook-form';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { Form } from '@/components/ui/form';
import { DynamicOnlinePaymentFields } from '@/features/settings/payment/components/fields/dynamic-online-payment-field';

const walletOptions = [
  {
    value: 'applepay',
    label: 'Apple Pay',
    group: 'Wallets',
    fields: [{ name: 'merchant_id', label: 'Merchant ID', type: 'text', required: true }],
  },
  { value: 'promptpay', label: 'PromptPay', group: 'QR payments' },
];

const longOptions = Array.from({ length: 11 }, (_, index) => ({
  value: `bank_${index}`,
  label: `Bank ${index}`,
  group: 'Banks',
}));

const renderFields = (values: Record<string, unknown>, options: unknown[] = walletOptions) => {
  const onSubmit = vi.fn();
  const fields = [{ name: 'methods', label: 'Payment options', type: 'option_list', options }];

  const TestForm = () => {
    const form = useForm<Record<string, unknown>>({ defaultValues: values });

    return (
      <Form {...form}>
        <form onSubmit={form.handleSubmit(onSubmit)}>
          <DynamicOnlinePaymentFields fields={fields} />
          <button type="submit">Save</button>
          <button
            type="button"
            onClick={() => form.setError('merchant_id', { type: 'server', message: 'Not valid' })}
          >
            Fail
          </button>
        </form>
      </Form>
    );
  };

  render(<TestForm />);

  return { onSubmit };
};

const openMenu = () => {
  fireEvent.click(screen.getByRole('button', { name: 'Add an option' }));
};

const closeMenu = () => {
  fireEvent.keyDown(screen.getByRole('listbox'), { key: 'Escape' });
};

afterEach(cleanup);

describe('DynamicOnlinePaymentFields option_list', () => {
  it('shows no row and a hint when the value is absent', () => {
    renderFields({});

    expect(screen.getByText('Payment options')).toBeInTheDocument();
    expect(screen.getByText('No option is added. Use + to add one.')).toBeInTheDocument();
  });

  it('adds and removes options from the grouped menu, which stays open', () => {
    renderFields({ methods: [] });
    openMenu();

    expect(screen.getByText('Wallets')).toBeInTheDocument();
    expect(screen.getByText('QR payments')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('option', { name: 'PromptPay' }));
    expect(screen.getByRole('option', { name: 'PromptPay' })).toHaveAttribute(
      'aria-checked',
      'true',
    );
    expect(screen.getByText('1 of 2 added')).toBeInTheDocument();

    fireEvent.click(screen.getByRole('option', { name: 'PromptPay' }));
    expect(screen.queryByText('1 of 2 added')).not.toBeInTheDocument();
  });

  it('submits a list of the added values and keeps the values of a removed option', async () => {
    const { onSubmit } = renderFields({
      methods: ['applepay', 'promptpay'],
      merchant_id: 'merchant.test',
    });

    fireEvent.click(screen.getByRole('button', { name: 'Remove Apple Pay' }));
    fireEvent.click(screen.getByRole('button', { name: 'Save' }));

    await waitFor(() => expect(onSubmit).toHaveBeenCalled());
    expect(onSubmit.mock.calls[0][0]).toEqual({
      methods: ['promptpay'],
      merchant_id: 'merchant.test',
    });
  });

  it('collapses the rows and keeps the count', () => {
    renderFields({ methods: ['promptpay'] });

    fireEvent.click(screen.getByRole('button', { name: '1 of 2 added' }));

    expect(screen.queryByText('PromptPay')).not.toBeInTheDocument();
    expect(screen.getByText('1 of 2 added')).toBeInTheDocument();
  });

  it('has a search only above 10 options', () => {
    renderFields({ methods: [] }, longOptions.slice(0, 10));
    openMenu();
    expect(screen.queryByLabelText('Search options')).not.toBeInTheDocument();
    cleanup();

    renderFields({ methods: [] }, longOptions);
    openMenu();
    fireEvent.change(screen.getByLabelText('Search options'), { target: { value: 'bank 10' } });
    expect(screen.getAllByRole('option')).toHaveLength(1);

    fireEvent.change(screen.getByLabelText('Search options'), { target: { value: 'zzz' } });
    expect(screen.getByText('No results found.')).toBeInTheDocument();
  });

  it('opens an option that needs setup and clears the status when it is filled', () => {
    renderFields({ methods: [] });
    openMenu();
    fireEvent.click(screen.getByRole('option', { name: 'Apple Pay' }));
    closeMenu();

    expect(screen.getByText('Needs setup')).toBeInTheDocument();
    expect(screen.getByText('1 option needs setup')).toBeInTheDocument();

    fireEvent.change(screen.getByLabelText('Merchant ID'), { target: { value: 'merchant.test' } });
    expect(screen.queryByText('Needs setup')).not.toBeInTheDocument();
  });

  it('opens a closed list and row when a field of the option has an error', async () => {
    renderFields({ methods: ['applepay'], merchant_id: 'merchant.test' });
    fireEvent.click(screen.getByRole('button', { name: '1 of 2 added' }));
    expect(screen.queryByLabelText('Merchant ID')).not.toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'Fail' }));

    expect(await screen.findByLabelText('Merchant ID')).toBeInTheDocument();
    expect(screen.getByText('Not valid')).toBeInTheDocument();
  });
});
