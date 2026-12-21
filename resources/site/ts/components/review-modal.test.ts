import { beforeEach, describe, expect, it, vi } from 'vitest';

import { purchaseLine, reviewContentError, reviewModal, SAVED_MESSAGE_KEY } from './review-modal';

const { create, update, success } = vi.hoisted(() => ({
  create: vi.fn(),
  update: vi.fn(),
  success: vi.fn(),
}));

vi.mock('../api/reviews', () => ({ reviewsApi: { create, update } }));
vi.mock('../services/toast/runtime', () => ({ toastManager: { success } }));

const PRODUCTS = [
  { id: 1, title: 'Lamp', image: 'lamp.jpg' },
  { id: 2, title: 'Chair', image: 'chair.jpg' },
  { id: 3, title: 'Table', image: 'table.jpg' },
];

function openModal(options: Parameters<ReturnType<typeof reviewModal>['open']>[0]) {
  const modal = reviewModal();
  Object.assign(modal, { $root: { showModal: vi.fn(), close: vi.fn() } });
  modal.open(options);

  return modal;
}

describe('reviewModal', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    const items = new Map<string, string>();
    Object.assign(window, {
      sessionStorage: {
        getItem: (key: string) => items.get(key) ?? null,
        setItem: (key: string, value: string) => items.set(key, value),
        removeItem: (key: string) => items.delete(key),
      },
    });
  });

  it('sends the rated products only, with empty text as null', async () => {
    const modal = openModal({ products: PRODUCTS, orderNumber: '#10' });
    create.mockResolvedValueOnce({ data: [], message: 'Thank you.' });
    modal.entries[0].rating = 5;
    modal.entries[2].rating = 3;
    modal.entries[2].title = ' Solid ';
    modal.entries[2].content = 'It is heavy and it does not move.';

    expect(modal.submitLabel).toBe('Submit 2 reviews');
    await modal.submit();

    expect(create).toHaveBeenCalledWith(
      [
        { product_id: 1, rating: 5, title: null, content: null },
        { product_id: 3, rating: 3, title: 'Solid', content: 'It is heavy and it does not move.' },
      ],
      '',
    );
    expect(window.sessionStorage.getItem(SAVED_MESSAGE_KEY)).toBe('Thank you.');
    expect((modal as any).$root.close).toHaveBeenCalledOnce();
  });

  it('shows the saved message as a toast after the reload, one time', () => {
    window.sessionStorage.setItem(SAVED_MESSAGE_KEY, 'Thank you.');
    Object.assign(window, { location: { href: 'https://example.test/product/lamp' } });

    reviewModal().init();
    reviewModal().init();

    expect(success.mock.calls).toEqual([['Thank you.']]);
    expect(window.sessionStorage.getItem(SAVED_MESSAGE_KEY)).toBeNull();
  });

  it('sends nothing without a rating', async () => {
    const modal = openModal({ products: PRODUCTS });

    await modal.submit();

    expect(create).not.toHaveBeenCalled();
  });

  it.each([
    [0, true],
    [1, false],
    [19, false],
    [20, true],
  ])('handles a text of %i characters', async (length, isValid) => {
    const modal = openModal({ products: [PRODUCTS[0]] });
    create.mockResolvedValue({ data: [], message: 'Thank you.' });
    modal.entries[0].rating = 4;
    modal.entries[0].content = 'a'.repeat(length);

    await modal.submit();

    expect(Boolean(modal.entries[0].error)).toBe(!isValid);
    expect(create.mock.calls).toHaveLength(isValid ? 1 : 0);
  });

  it('fills the window with the own review and updates it', async () => {
    const modal = openModal({
      products: [
        {
          ...PRODUCTS[0],
          review: { id: 9, rating: 2, title: null, content: 'The shade has a small scratch.' },
        },
      ],
    });
    update.mockResolvedValueOnce({
      data: { id: 9, rating: 4, title: null, content: null, status: 'pending' },
      message: 'ok',
    });
    modal.entries[0].rating = 4;

    await modal.submit();

    expect(update).toHaveBeenCalledWith(9, {
      rating: 4,
      title: null,
      content: 'The shade has a small scratch.',
    });
    expect(window.sessionStorage.getItem(SAVED_MESSAGE_KEY)).toContain('approval');
  });

  it('updates each review of a repeat order, and reloads after a part of them is saved', async () => {
    const reload = vi.fn();
    Object.assign(window, { location: { reload } });
    const review = { rating: 5, title: null, content: null };
    const modal = openModal({
      products: [
        { ...PRODUCTS[0], review: { id: 9, ...review } },
        { ...PRODUCTS[1], review: { id: 10, ...review } },
      ],
    });
    update
      .mockResolvedValueOnce({ data: { status: 'approved' }, message: 'ok' })
      .mockRejectedValueOnce(new Error('offline'));
    modal.entries[1].rating = 2;

    await modal.submit();

    expect(update.mock.calls.map(([id, fields]) => [id, fields.rating])).toEqual([
      [9, 5],
      [10, 2],
    ]);
    expect(modal.error).toBe('offline');
    expect(window.sessionStorage.getItem(SAVED_MESSAGE_KEY)).toBeNull();
    expect((modal as any).$root.close).not.toHaveBeenCalled();
    modal.handleClosed();
    expect(reload).toHaveBeenCalledOnce();
  });

  it('keeps the text and shows the message when the server refuses', async () => {
    const modal = openModal({ products: [PRODUCTS[0]] });
    create.mockRejectedValueOnce(new Error('You have already reviewed this product.'));
    modal.entries[0].rating = 1;
    modal.entries[0].title = 'Broken';

    await modal.submit();

    expect(modal.error).toBe('You have already reviewed this product.');
    expect(modal.entries[0].title).toBe('Broken');
    expect((modal as any).$root.close).not.toHaveBeenCalled();
  });
});

describe('purchaseLine', () => {
  it('names the delivery date and the order, or the order only', () => {
    const purchase = { order_number: '#1815', delivered_on: '12 Dec 2026', variant: null };

    expect(purchaseLine(purchase)).toBe('Delivered 12 Dec 2026 · Order #1815');
    expect(purchaseLine({ ...purchase, delivered_on: null })).toBe('Order #1815');
  });
});

describe('reviewContentError', () => {
  it('accepts an empty text or 20 characters, and refuses a shorter text', () => {
    expect(reviewContentError('   ')).toBe('');
    expect(reviewContentError('x'.repeat(20))).toBe('');
    expect(reviewContentError('Too short')).toContain('20');
  });
});
