import { describe, expect, it } from 'vitest';

import {
  getReviewActionMessage,
  getReviewBulkActions,
  getReviewBulkMessage,
  getReviewRowActionLabel,
  getReviewRowActions,
} from '@/features/reviews/lib/review-actions';

describe('getReviewRowActions', () => {
  it('offers reply, publish, spam and delete for a pending review without a reply', () => {
    expect(getReviewRowActions({ status: 'pending', has_reply: false })).toEqual([
      'reply',
      'approve',
      'spam',
      'delete',
    ]);
  });

  it('offers view reply, hide, spam and delete for a published review with a reply', () => {
    expect(getReviewRowActions({ status: 'approved', has_reply: true })).toEqual([
      'view-reply',
      'hide',
      'spam',
      'delete',
    ]);
  });

  it('offers publish for a hidden review', () => {
    expect(getReviewRowActions({ status: 'hidden', has_reply: false })).toEqual([
      'reply',
      'approve',
      'spam',
      'delete',
    ]);
  });

  it('offers view, not spam and delete for a spam review, never reply', () => {
    expect(getReviewRowActions({ status: 'spam', has_reply: true })).toEqual([
      'view',
      'approve',
      'delete',
    ]);
  });

  it('labels publish as not spam for a spam review', () => {
    expect(getReviewRowActionLabel('approve', 'spam')).toBe('Not spam');
    expect(getReviewRowActionLabel('approve', 'pending')).toBe('Publish');
  });
});

describe('getReviewBulkActions', () => {
  const values = (statuses: Parameters<typeof getReviewBulkActions>[0]) =>
    getReviewBulkActions(statuses).map((action) => action.value);

  it('gives publish, spam and delete for pending reviews', () => {
    expect(values(['pending', 'pending'])).toEqual(['approve', 'spam', 'delete']);
  });

  it('gives hide, spam and delete for published reviews', () => {
    expect(values(['approved'])).toEqual(['hide', 'spam', 'delete']);
  });

  it('gives publish and delete for spam reviews', () => {
    expect(values(['spam'])).toEqual(['approve', 'delete']);
  });

  it('gives every action for a mixed selection', () => {
    expect(values(['approved', 'pending', 'spam'])).toEqual(['approve', 'hide', 'spam', 'delete']);
  });

  it('marks delete as destructive', () => {
    expect(getReviewBulkActions(['hidden']).slice(-1)[0]).toMatchObject({
      value: 'delete',
      destructive: true,
    });
  });
});

describe('review action messages', () => {
  it('says a single review was published or marked as not spam', () => {
    expect(getReviewActionMessage('approve', 'pending')).toBe('Review published');
    expect(getReviewActionMessage('approve', 'spam')).toBe('Marked as not spam');
    expect(getReviewActionMessage('hide', 'approved')).toBe('Review hidden from the store');
  });

  it('puts the count in the bulk message', () => {
    expect(getReviewBulkMessage('approve', 5)).toContain('5');
    expect(getReviewBulkMessage('delete', 2)).toContain('2');
  });
});
