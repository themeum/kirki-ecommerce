import { beforeEach, describe, expect, it, vi } from 'vitest';

import { LIST_PARAMS, ownReview, productReviews } from './product-reviews';

const { getRows, update, remove, createReply, updateReply, deleteReply, toastError } = vi.hoisted(
  () => ({
    getRows: vi.fn(),
    update: vi.fn(),
    remove: vi.fn(),
    createReply: vi.fn(),
    updateReply: vi.fn(),
    deleteReply: vi.fn(),
    toastError: vi.fn(),
  }),
);

vi.mock('../api/reviews', () => ({
  reviewsApi: { getRows, update, delete: remove, createReply, updateReply, deleteReply },
}));
vi.mock('../services/toast/runtime', () => ({ toastManager: { error: toastError } }));

function rows(html: string, total: number, hasMore: boolean) {
  return { data: { reviews: { results: html, total, has_more_pages: hasMore } } };
}

function htmlBox(html = '') {
  return {
    innerHTML: html,
    insertAdjacentHTML(_position: string, more: string) {
      this.innerHTML += more;
    },
  };
}

function makeSection() {
  const list = htmlBox('first page');
  const section = productReviews({
    productId: 7,
    pageSize: 5,
    total: 12,
    hasMore: true,
    hasOwn: false,
    reviewWindow: { products: [] },
  });
  Object.assign(section, { $refs: { list } });

  return { section, list };
}

function makeOwn() {
  const replies = htmlBox('<store reply>');
  const own = ownReview({ id: 9, rating: 4, title: 'Good lamp', content: null });
  Object.assign(own, { $refs: { replies } });

  return { own, replies };
}

describe('productReviews', () => {
  beforeEach(() => vi.clearAllMocks());

  it('adds the next page under the shown reviews, most recent first', async () => {
    const { section, list } = makeSection();
    getRows
      .mockResolvedValueOnce(rows('|second', 12, true))
      .mockResolvedValueOnce(rows('|third', 12, false));

    await section.loadMore();
    expect(getRows).toHaveBeenLastCalledWith(7, { ...LIST_PARAMS, page: 2, limit: 5 });
    expect(list.innerHTML).toBe('first page|second');
    expect(section.page).toBe(2);

    await section.loadMore();
    expect(list.innerHTML).toBe('first page|second|third');
    expect(section.hasMore).toBe(false);
  });

  it('keeps the shown reviews and the state when loading fails', async () => {
    const { section, list } = makeSection();
    getRows.mockRejectedValueOnce(new Error('offline'));

    await section.loadMore();

    expect(list.innerHTML).toBe('first page');
    expect([section.page, section.hasMore, section.isLoading]).toEqual([1, true, false]);
    expect(toastError).toHaveBeenCalledOnce();
  });
});

describe('ownReview', () => {
  const node = { replaceWith: vi.fn(), remove: vi.fn() };

  beforeEach(() => {
    vi.clearAllMocks();
    vi.stubGlobal('document', {
      getElementById: vi.fn(() => node),
      createElement: () => ({ innerHTML: '', content: 'new node' }),
    });
  });

  it('opens one inline form at a time and Cancel restores the review', () => {
    const { own } = makeOwn();

    own.openForm('edit');
    own.title = 'Changed';
    own.editReply(3, 'Old text');

    expect([own.mode, own.editingReplyId, own.replyDraft, own.title]).toEqual([
      'reply-edit',
      3,
      'Old text',
      'Good lamp',
    ]);

    own.closeForms();
    expect([own.mode, own.editingReplyId, own.replyDraft]).toEqual(['view', 0, '']);
  });

  it('adds a new reply at the end of the thread and closes the form', async () => {
    const { own, replies } = makeOwn();
    createReply.mockResolvedValueOnce({ data: { reply: { id: 5 }, html: '<my reply>' } });

    own.openForm('reply');
    own.replyDraft = '  Thanks  ';
    await own.saveReply();

    expect(createReply).toHaveBeenCalledWith(9, 'Thanks');
    expect(replies.innerHTML).toBe('<store reply><my reply>');
    expect(own.mode).toBe('view');
  });

  it('replaces an edited reply and removes a deleted one', async () => {
    const { own } = makeOwn();
    updateReply.mockResolvedValueOnce({ data: { reply: { id: 3 }, html: '<edited>' } });
    deleteReply.mockResolvedValueOnce({ data: true });

    own.editReply(3, 'Old');
    own.replyDraft = 'New';
    await own.saveReply();
    expect(updateReply).toHaveBeenCalledWith(9, 3, 'New');
    expect(node.replaceWith).toHaveBeenCalledWith('new node');

    own.askDeleteReply(3);
    await own.deleteReply(3);
    expect(deleteReply).toHaveBeenCalledWith(9, 3);
    expect(node.remove).toHaveBeenCalledOnce();
    expect(own.mode).toBe('view');
  });

  it('keeps the typed reply and shows the error when the server refuses', async () => {
    const { own, replies } = makeOwn();
    createReply.mockRejectedValueOnce(new Error('You can reply only to a published review.'));

    own.openForm('reply');
    own.replyDraft = 'Thanks';
    await own.saveReply();

    expect([own.mode, own.replyDraft, own.error, own.isSaving]).toEqual([
      'reply',
      'Thanks',
      'You can reply only to a published review.',
      false,
    ]);
    expect(replies.innerHTML).toBe('<store reply>');
  });

  it('does not send an empty reply', async () => {
    const { own } = makeOwn();

    own.openForm('reply');
    own.replyDraft = '   ';
    await own.saveReply();

    expect(createReply).not.toHaveBeenCalled();
  });

  it('checks the text before an edit is saved, then saves and reloads', async () => {
    const reload = vi.fn();
    const setItem = vi.fn();
    Object.assign(window, { location: { reload }, sessionStorage: { setItem } });
    update.mockResolvedValueOnce({ data: { status: 'pending' } });
    const { own } = makeOwn();

    own.openForm('edit');
    own.content = 'Too short';
    await own.saveReview();
    expect(update).not.toHaveBeenCalled();
    expect(own.contentError).not.toBe('');

    own.content = 'The light is even across the whole desk.';
    own.rating = 5;
    await own.saveReview();

    expect(update).toHaveBeenCalledWith(9, {
      rating: 5,
      title: 'Good lamp',
      content: 'The light is even across the whole desk.',
    });
    expect(setItem.mock.calls[0][1]).toContain('approval');
    expect(reload).toHaveBeenCalledOnce();
  });
});
