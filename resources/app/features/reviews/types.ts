import type { UseListParamsOptions } from '@/hooks/use-list-params';
import type { ListFilterConfig } from '@/types/list-state';
import { parseNumber, parseString } from '@/types/list-state';
import type { SuggestionOption } from '@/types/pages/common';
import { __ } from '@/wpi18n';

type ReviewStatus = 'pending' | 'approved' | 'hidden' | 'spam';

type ReviewBulkAction = 'approve' | 'unapprove' | 'hide' | 'spam' | 'delete';

type ReviewListFilter = {
  search?: string;
  status?: string;
  rating?: number;
  product_id?: number;
  needs_reply?: number;
};

const reviewListFilterConfig: ListFilterConfig<ReviewListFilter> = {
  keys: ['search', 'status', 'rating', 'product_id', 'needs_reply'],
  parsers: {
    search: { parse: parseString },
    status: { parse: parseString },
    rating: { parse: parseNumber },
    product_id: { parse: parseNumber },
    needs_reply: { parse: parseNumber },
  },
};

const reviewListOptions: UseListParamsOptions<ReviewListFilter> = {
  defaults: {
    search: '',
    sort_by: 'created_at',
    sort_order: 'desc',
    page: 1,
    limit: 20,
  },
  filter: reviewListFilterConfig,
};

const reviewStatusLabels: Record<ReviewStatus, string> = {
  pending: __('Pending', 'kirki-ecommerce'),
  approved: __('Published', 'kirki-ecommerce'),
  hidden: __('Hidden', 'kirki-ecommerce'),
  spam: __('Spam', 'kirki-ecommerce'),
};

const reviewStatusOptions: SuggestionOption[] = [
  { value: 'all', title: __('All except spam', 'kirki-ecommerce') },
  { value: 'pending', title: reviewStatusLabels.pending },
  { value: 'approved', title: reviewStatusLabels.approved },
  { value: 'hidden', title: reviewStatusLabels.hidden },
  { value: 'spam', title: reviewStatusLabels.spam },
];

export type { ReviewBulkAction, ReviewListFilter, ReviewStatus };

export { reviewListOptions, reviewStatusLabels, reviewStatusOptions };
