import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { http, HttpResponse } from 'msw';
import { MemoryRouter } from 'react-router';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { endpoints } from '@/config/endpoints';
import ReviewModal from '@/features/reviews/components/review-modal/review-modal';
import type { Review } from '@/features/reviews/schemas/catalog/review';
import { server } from '@/tests/msw/server';

vi.mock('@/hooks', async (importOriginal) => ({
  ...(await importOriginal<object>()),
  useCurrentUser: () => ({ id: 1, display_name: 'Nadia Karim' }),
}));

const review: Review = {
  id: 1,
  status: 'pending',
  rating: 5,
  title: 'Excellent quality',
  content: 'Could not be happier.',
  is_verified: true,
  order_item_id: 3,
  order: { id: 2, order_number: '2026-2153' },
  product: { id: 4, title: 'Trucker Cap', slug: 'trucker-cap', image: null },
  customer: { name: 'Owen Ahmed', email: 'owen@example.com', user_id: 5 },
  has_reply: false,
  replies: [],
  created_at: '2026-10-13T10:00:00.000000Z',
  updated_at: '2026-10-13T10:00:00.000000Z',
};

const reply = {
  id: 9,
  review_id: 1,
  content: 'Thank you!',
  author_type: 'store' as const,
  user_id: 1,
  author_name: 'Sam Lee',
  created_at: '2026-10-14T10:00:00.000000Z',
  updated_at: '2026-10-14T10:00:00.000000Z',
};

const renderModal = (overrides: Partial<Review> = {}, onClose = vi.fn()) =>
  render(
    <QueryClientProvider client={new QueryClient()}>
      <MemoryRouter>
        <ReviewModal
          review={{ ...review, ...overrides }}
          isReplyFocused={false}
          onClose={onClose}
        />
      </MemoryRouter>
    </QueryClientProvider>,
  );

describe('ReviewModal', () => {
  afterEach(cleanup);

  it('shows the customer and current admin initials and an optional reply for a pending review', () => {
    renderModal();

    expect(screen.getByText('OA')).toBeTruthy();
    expect(screen.getByText('NK')).toBeTruthy();
    expect(screen.getByText('Pending')).toBeTruthy();
    expect(screen.getByText('Optional')).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Publish' })).toBeTruthy();
  });

  it('hides the optional hint and offers publish and reply when the reply has text', () => {
    renderModal();

    fireEvent.change(screen.getByLabelText('Write a public reply'), {
      target: { value: 'Thank you!' },
    });

    expect(screen.queryByText('Optional')).toBeNull();
    expect(screen.getByRole('button', { name: 'Publish and reply' })).toBeTruthy();
  });

  it('does not call the reply optional for a published review', () => {
    renderModal({ status: 'approved' });

    expect(screen.queryByText('Optional')).toBeNull();
    expect(screen.getByRole('button', { name: 'Post reply' })).toBeTruthy();
  });

  it('shows every reply with its author and keeps the box for a new reply', () => {
    renderModal({
      status: 'approved',
      has_reply: true,
      replies: [reply, { ...reply, id: 10, content: 'One more thing.', author_name: null }],
    });

    expect(screen.getByText('Thank you!')).toBeTruthy();
    expect(screen.getByText('Sam Lee')).toBeTruthy();
    expect(screen.getByText('SL')).toBeTruthy();
    expect(screen.getByText('One more thing.')).toBeTruthy();
    expect(screen.getByText('Admin')).toBeTruthy();
    expect(screen.getByLabelText('Write a public reply')).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Post reply' })).toBeTruthy();
  });

  it('labels a customer reply with the review author and offers only delete', () => {
    renderModal({
      status: 'approved',
      has_reply: false,
      replies: [
        {
          ...reply,
          author_type: 'customer',
          content: 'Fits well now.',
          user_id: 5,
          author_name: 'owen',
        },
      ],
    });

    expect(screen.getByText('Fits well now.')).toBeTruthy();
    expect(screen.getByRole('region', { name: 'Customer reply' })).toBeTruthy();
    expect(screen.getByText('· Customer')).toBeTruthy();
    expect(screen.getAllByText('Owen Ahmed').length).toBeGreaterThan(1);
    expect(screen.queryByRole('button', { name: 'Edit reply' })).toBeNull();
    expect(screen.getByRole('button', { name: 'Delete reply' })).toBeTruthy();
  });

  it('edits a reply in place, beside the box for a new reply', async () => {
    const saved = vi.fn();
    server.use(
      http.put(
        `${window.kirki_ecommerce.rest_url_base}${endpoints.REVIEW_REPLY(1, 9)}`,
        async ({ request }) => {
          saved(await request.json());
          return HttpResponse.json({ success: true, message: 'OK', data: reply });
        },
      ),
    );
    renderModal({ status: 'approved', has_reply: true, replies: [reply] });

    fireEvent.click(screen.getByRole('button', { name: 'Edit reply' }));
    fireEvent.change(screen.getByLabelText('Edit the reply'), { target: { value: 'Edited' } });

    expect(screen.getByLabelText<HTMLTextAreaElement>('Write a public reply').value).toBe('');

    fireEvent.click(screen.getByRole('button', { name: 'Save reply' }));

    await waitFor(() => expect(saved).toHaveBeenCalledWith({ content: 'Edited' }));
    await waitFor(() => expect(screen.queryByLabelText('Edit the reply')).toBeNull());
  });

  it('posts a new reply to a review that has one, then closes the dialog', async () => {
    const posted = vi.fn();
    const onClose = vi.fn();
    server.use(
      http.post(
        `${window.kirki_ecommerce.rest_url_base}${endpoints.REVIEW_REPLIES(1)}`,
        async ({ request }) => {
          posted(await request.json());
          return HttpResponse.json({ success: true, message: 'OK', data: reply }, { status: 201 });
        },
      ),
    );
    renderModal({ status: 'approved', has_reply: true, replies: [reply] }, onClose);

    fireEvent.change(screen.getByLabelText('Write a public reply'), {
      target: { value: 'A second reply' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Post reply' }));

    await waitFor(() => expect(posted).toHaveBeenCalledWith({ content: 'A second reply' }));
    await waitFor(() => expect(onClose).toHaveBeenCalled());
  });

  it('keeps focus in the reply box when a button is pressed', () => {
    renderModal();

    const isDefaultAllowed = fireEvent.mouseDown(screen.getByRole('button', { name: 'Publish' }));

    expect(isDefaultAllowed).toBe(false);
    expect(fireEvent.mouseDown(screen.getByLabelText('Write a public reply'))).toBe(true);
  });

  it('shows no reply box for a spam review', () => {
    renderModal({ status: 'spam' });

    expect(screen.queryByLabelText('Write a public reply')).toBeNull();
    expect(screen.getByRole('button', { name: 'Not spam' })).toBeTruthy();
  });
});
