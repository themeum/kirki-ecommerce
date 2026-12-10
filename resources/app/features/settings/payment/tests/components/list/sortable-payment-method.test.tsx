import { DndContext } from '@dnd-kit/core';
import { SortableContext } from '@dnd-kit/sortable';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ComponentProps } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { StackedItems } from '@/components/ui/stacked-items';
import SortablePaymentMethod from '@/features/settings/payment/components/list/sortable-payment-method';

type RowProps = Partial<ComponentProps<typeof SortablePaymentMethod>>;

const renderRow = (props: RowProps = {}) =>
  render(
    <DndContext>
      <SortableContext items={['stripe']}>
        <StackedItems>
          <SortablePaymentMethod
            method={{ id: 'stripe', name: 'Stripe', is_offline: false, is_enabled: true }}
            onEdit={vi.fn()}
            onDelete={vi.fn()}
            onToggle={vi.fn()}
            {...props}
          />
        </StackedItems>
      </SortableContext>
    </DndContext>,
  );

describe('SortablePaymentMethod update', () => {
  afterEach(cleanup);

  it('shows an Update now button and no badge for an offered update', () => {
    renderRow({ updateStatus: 'update-available' });

    expect(screen.getByRole('button', { name: 'Update Stripe' }).textContent).toContain(
      'Update now',
    );
    expect(screen.queryByText('Update available')).toBeNull();
  });

  it('calls the update when the Update button is pressed', () => {
    const onUpdate = vi.fn();
    renderRow({ updateStatus: 'update-available', onUpdate });

    fireEvent.click(screen.getByRole('button', { name: 'Update Stripe' }));

    expect(onUpdate).toHaveBeenCalledTimes(1);
  });

  it('keeps the natural width of the Update now button', () => {
    renderRow({ updateStatus: 'update-available' });

    expect(getComputedStyle(screen.getByRole('button', { name: 'Update Stripe' })).width).toBe(
      'auto',
    );
  });

  it('shows the button as busy during the update', () => {
    renderRow({ updateStatus: 'update-available', isUpdating: true });

    expect(screen.getByRole('button', { name: 'Update Stripe' }).getAttribute('aria-busy')).toBe(
      'true',
    );
  });

  it('shows no badge and no Update button for a blocked update', () => {
    renderRow({ updateStatus: 'update-blocked' });

    expect(screen.queryByText('Update available')).toBeNull();
    expect(screen.queryByRole('button', { name: 'Update Stripe' })).toBeNull();
  });

  it('shows no badge and no Update button without an update', () => {
    renderRow({ updateStatus: 'added' });

    expect(screen.queryByText('Update available')).toBeNull();
    expect(screen.queryByRole('button', { name: 'Update Stripe' })).toBeNull();
  });
});

describe('SortablePaymentMethod delete', () => {
  afterEach(cleanup);

  it('shows the delete button on the PayPal row', () => {
    const onDelete = vi.fn();
    const paypal = { id: 'paypal', name: 'PayPal', is_offline: false, is_enabled: true };
    renderRow({ method: paypal, onDelete });

    fireEvent.click(screen.getByRole('button', { name: 'Delete PayPal' }));

    expect(onDelete).toHaveBeenCalledWith(paypal);
  });
});
