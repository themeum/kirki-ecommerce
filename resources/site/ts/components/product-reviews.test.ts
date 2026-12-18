import { beforeEach, describe, expect, it, vi } from 'vitest';

import { productReviews, reviewListParams } from './product-reviews';

const { getRows, toastError } = vi.hoisted(() => ({ getRows: vi.fn(), toastError: vi.fn() }));

vi.mock('../api/reviews', () => ({ reviewsApi: { getRows } }));
vi.mock('../services/toast/runtime', () => ({ toastManager: { error: toastError } }));

function rows(html: string, total: number, hasMore: boolean) {
  return { data: { reviews: { results: html, total, has_more_pages: hasMore } } };
}

function makeSection(overrides: Record<string, unknown> = {}) {
  const list = {
    innerHTML: 'first page',
    insertAdjacentHTML(_position: string, html: string) {
      this.innerHTML += html;
    },
  };
  const section = productReviews({
    productId: 7,
    pageSize: 5,
    total: 12,
    hasMore: true,
    hasOwn: false,
    reviewWindow: { products: [] },
    ...overrides,
  });
  Object.assign(section, { $refs: { list } });

  return { section, list };
}

describe('reviewListParams', () => {
  it.each([
    ['all', {}],
    ['verified', { verified: 1 }],
    ['five', { rating: 5 }],
    ['critical', { max_rating: 2 }],
    ['4', { rating: 4 }],
  ])('maps the %s filter', (filter, expected) => {
    expect(reviewListParams(filter, 'recent', 1, 5)).toEqual({
      ...expected,
      sort_by: 'created_at',
      sort_order: 'desc',
      page: 1,
      limit: 5,
    });
  });

  it('maps the rating sorts', () => {
    expect(reviewListParams('all', 'highest', 2, 5)).toMatchObject({ sort_by: 'rating', sort_order: 'desc', page: 2 });
    expect(reviewListParams('all', 'lowest', 1, 5)).toMatchObject({ sort_by: 'rating', sort_order: 'asc' });
  });
});

describe('productReviews', () => {
  beforeEach(() => vi.clearAllMocks());

  it('adds the next page under the shown reviews', async () => {
    const { section, list } = makeSection();
    getRows.mockResolvedValueOnce(rows('|second', 12, true)).mockResolvedValueOnce(rows('|third', 12, false));

    await section.loadMore();
    expect(list.innerHTML).toBe('first page|second');
    expect(section.page).toBe(2);

    await section.loadMore();
    expect(list.innerHTML).toBe('first page|second|third');
    expect(section.hasMore).toBe(false);
  });

  it('starts again at page one with a filter, and a second click clears it', async () => {
    const { section, list } = makeSection();
    section.page = 2;
    getRows.mockResolvedValueOnce(rows('critical', 1, false)).mockResolvedValueOnce(rows('all', 12, true));

    await section.setFilter('critical');
    expect(list.innerHTML).toBe('critical');
    expect([section.page, section.total, section.filter]).toEqual([1, 1, 'critical']);

    await section.setFilter('critical');
    expect(section.filter).toBe('all');
  });

  it('keeps the shown reviews and the state when loading fails', async () => {
    const { section, list } = makeSection();
    getRows.mockRejectedValueOnce(new Error('offline'));

    await section.loadMore();

    expect(list.innerHTML).toBe('first page');
    expect([section.page, section.hasMore, section.isLoading]).toEqual([1, true, false]);
    expect(toastError).toHaveBeenCalledOnce();
  });

  it('ignores an old answer that arrives after a newer one', async () => {
    const { section, list } = makeSection();
    let answerOld!: (value: ReturnType<typeof rows>) => void;
    getRows
      .mockReturnValueOnce(new Promise((resolve) => (answerOld = resolve)))
      .mockResolvedValueOnce(rows('new', 3, false));

    const old = section.setFilter('five');
    await section.setFilter('verified');
    answerOld(rows('old', 9, true));
    await old;

    expect(list.innerHTML).toBe('new');
    expect(section.filter).toBe('verified');
  });
});
