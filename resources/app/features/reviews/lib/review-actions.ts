import type { DataTableBulkAction } from '@/components/data-table';
import type { ReviewBulkAction, ReviewStatus } from '@/features/reviews/types';
import { __, _n, sprintf } from '@/wpi18n';

type ReviewRowAction = 'reply' | 'view-reply' | 'view' | ReviewBulkAction;

type ReviewActionTarget = {
  status: ReviewStatus;
  has_reply: boolean;
};

const getReviewRowActions = ({ status, has_reply }: ReviewActionTarget): ReviewRowAction[] => {
  const actions: ReviewRowAction[] = [];

  if (status === 'spam') {
    actions.push('view', 'approve');
  } else {
    actions.push(has_reply ? 'view-reply' : 'reply');
  }

  if (status === 'pending' || status === 'hidden') {
    actions.push('approve');
  }

  if (status === 'approved') {
    actions.push('hide');
  }

  if (status !== 'spam') {
    actions.push('spam');
  }

  actions.push('delete');

  return actions;
};

const getReviewRowActionLabel = (action: ReviewRowAction, status: ReviewStatus) => {
  const labels: Record<ReviewRowAction, string> = {
    reply: __('Reply', 'kirki-ecommerce'),
    'view-reply': __('View replies', 'kirki-ecommerce'),
    view: __('View', 'kirki-ecommerce'),
    approve:
      status === 'spam' ? __('Not spam', 'kirki-ecommerce') : __('Publish', 'kirki-ecommerce'),
    unapprove: __('Move to pending', 'kirki-ecommerce'),
    hide: __('Hide from store', 'kirki-ecommerce'),
    spam: __('Mark as spam', 'kirki-ecommerce'),
    delete: __('Delete', 'kirki-ecommerce'),
  };

  return labels[action];
};

const getReviewBulkActions = (statuses: ReviewStatus[]): DataTableBulkAction[] => {
  const actions: DataTableBulkAction[] = [];

  if (statuses.some((status) => status !== 'approved')) {
    actions.push({ value: 'approve', title: __('Publish', 'kirki-ecommerce') });
  }

  if (statuses.includes('approved')) {
    actions.push({ value: 'hide', title: __('Hide', 'kirki-ecommerce') });
  }

  if (statuses.some((status) => status !== 'spam')) {
    actions.push({ value: 'spam', title: __('Mark as spam', 'kirki-ecommerce') });
  }

  actions.push({ value: 'delete', title: __('Delete', 'kirki-ecommerce'), destructive: true });

  return actions;
};

const getReviewActionMessage = (action: ReviewBulkAction, from: ReviewStatus) => {
  const messages: Record<ReviewBulkAction, string> = {
    approve:
      from === 'spam'
        ? __('Marked as not spam', 'kirki-ecommerce')
        : __('Review published', 'kirki-ecommerce'),
    unapprove: __('Review moved to Pending', 'kirki-ecommerce'),
    hide: __('Review hidden from the store', 'kirki-ecommerce'),
    spam: __('Marked as spam', 'kirki-ecommerce'),
    delete: __('Review deleted', 'kirki-ecommerce'),
  };

  return messages[action];
};

const getReviewBulkMessage = (action: ReviewBulkAction, count: number) => {
  const messages: Record<ReviewBulkAction, string> = {
    approve: _n('%d review published', '%d reviews published', count, 'kirki-ecommerce'),
    unapprove: _n(
      '%d review moved to Pending',
      '%d reviews moved to Pending',
      count,
      'kirki-ecommerce',
    ),
    hide: _n('%d review hidden', '%d reviews hidden', count, 'kirki-ecommerce'),
    spam: _n('%d review marked as spam', '%d reviews marked as spam', count, 'kirki-ecommerce'),
    delete: _n('%d review deleted', '%d reviews deleted', count, 'kirki-ecommerce'),
  };

  return sprintf(messages[action], count);
};

export type { ReviewRowAction };

export {
  getReviewActionMessage,
  getReviewBulkActions,
  getReviewBulkMessage,
  getReviewRowActionLabel,
  getReviewRowActions,
};
