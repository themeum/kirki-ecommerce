/**
 * Alpine component: productReviews
 * Filters, sorts and loads the rows of the Customer Reviews section.
 * Rows come from the server as HTML, with the same view that printed the first page.
 */

import { reviewsApi } from '../api/reviews';
import { toastManager } from '../services/toast/runtime';
import type { ReviewWindow } from './review-modal';

type ReviewSort = 'recent' | 'highest' | 'lowest';

type ProductReviewsConfig = {
  productId: number;
  pageSize: number;
  total: number;
  hasMore: boolean;
  hasOwn: boolean;
  reviewWindow: ReviewWindow;
};

const FILTER_PARAMS: Record<string, Record<string, number>> = {
  all: {},
  verified: { verified: 1 },
  five: { rating: 5 },
  critical: { max_rating: 2 },
};

const SORT_PARAMS: Record<ReviewSort, Record<string, string>> = {
  recent: { sort_by: 'created_at', sort_order: 'desc' },
  highest: { sort_by: 'rating', sort_order: 'desc' },
  lowest: { sort_by: 'rating', sort_order: 'asc' },
};

/** A filter is one of the named filters, or the number of stars of a rating bar. */
export function reviewListParams(filter: string, sort: ReviewSort, page: number, limit: number) {
  return {
    ...(FILTER_PARAMS[filter] ?? { rating: Number(filter) }),
    ...SORT_PARAMS[sort],
    page,
    limit,
  };
}

export function productReviews(config: ProductReviewsConfig) {
  const { __, sprintf } = window.wp.i18n;

  return {
    filter: 'all',
    sort: 'recent' as ReviewSort,
    page: 1,
    total: config.total,
    hasMore: config.hasMore,
    isLoading: false,
    isDeleting: false,
    deleteError: '',
    requestId: 0,

    get showingText(): string {
      const shown = Math.min(this.page * config.pageSize, this.total);

      return config.hasOwn
        ? sprintf(__('Showing %1$s of %2$s other reviews', 'kirki-ecommerce'), shown, this.total)
        : sprintf(__('Showing %1$s of %2$s reviews', 'kirki-ecommerce'), shown, this.total);
    },

    setFilter(filter: string) {
      return this.load(this.filter === filter ? 'all' : filter, this.sort, 1);
    },

    setSort(sort: ReviewSort) {
      return this.load(this.filter, sort, 1);
    },

    loadMore() {
      return this.load(this.filter, this.sort, this.page + 1);
    },

    async load(filter: string, sort: ReviewSort, page: number) {
      const requestId = ++this.requestId;
      this.isLoading = true;

      try {
        const params = reviewListParams(filter, sort, page, config.pageSize);
        const { reviews } = (await reviewsApi.getRows(config.productId, params)).data;

        if (requestId !== this.requestId) {
          return;
        }

        const list = (this as any).$refs.list as HTMLElement;

        if (page === 1) {
          list.innerHTML = reviews.results;
        } else {
          list.insertAdjacentHTML('beforeend', reviews.results);
        }

        this.filter = filter;
        this.sort = sort;
        this.page = page;
        this.total = reviews.total;
        this.hasMore = reviews.has_more_pages;
      } catch {
        if (requestId === this.requestId) {
          toastManager.error(
            __('Reviews could not be loaded. Please try again.', 'kirki-ecommerce'),
          );
        }
      } finally {
        if (requestId === this.requestId) {
          this.isLoading = false;
        }
      }
    },

    openWindow() {
      (this as any).$dispatch('kecom-review-open', config.reviewWindow);
    },

    async deleteReview() {
      const { review } = config.reviewWindow.products[0];

      if (!review || this.isDeleting) {
        return;
      }

      this.isDeleting = true;
      this.deleteError = '';

      try {
        await reviewsApi.delete(review.id);
        window.location.reload();
      } catch (error) {
        this.deleteError = (error as Error).message;
        this.isDeleting = false;
      }
    },
  };
}
