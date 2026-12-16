/**
 * Alpine component: reviewModal
 * The window where a customer writes or changes reviews, for one product or for the products of an order.
 * The component root is a <dialog>, which keeps the focus inside and closes with Escape.
 */

import type { OwnReview, ReviewEntry } from '../api/reviews';
import { reviewsApi } from '../api/reviews';

const MIN_CONTENT_LENGTH = 20;

type ReviewProduct = { id: number; title: string; image: string };

export type ReviewWindow = {
  products: ReviewProduct[];
  review?: Pick<OwnReview, 'id' | 'rating' | 'title' | 'content'> | null;
  orderNumber?: string;
};

type ReviewFormEntry = {
  product_id: number;
  product_title: string;
  image: string;
  rating: number;
  hover: number;
  title: string;
  content: string;
  error: string;
};

export function reviewPayload(entries: ReviewFormEntry[]): ReviewEntry[] {
  return entries
    .filter((entry) => entry.rating > 0)
    .map((entry) => ({
      product_id: entry.product_id,
      rating: entry.rating,
      title: entry.title.trim() || null,
      content: entry.content.trim() || null,
    }));
}

export function reviewModal() {
  const { __, _n, sprintf } = window.wp.i18n;

  const ratingWords = [
    __('Select a rating', 'kirki-ecommerce'),
    __('Poor', 'kirki-ecommerce'),
    __('Fair', 'kirki-ecommerce'),
    __('Good', 'kirki-ecommerce'),
    __('Very good', 'kirki-ecommerce'),
    __('Excellent', 'kirki-ecommerce'),
  ];

  return {
    entries: [] as ReviewFormEntry[],
    reviewId: 0,
    orderNumber: '',
    hpUrl: '',
    isSaving: false,
    error: '',
    savedMessage: '',

    get ratedEntries(): ReviewFormEntry[] {
      return this.entries.filter((entry) => entry.rating > 0);
    },

    get heading(): string {
      if (this.reviewId) {
        return __('Edit your review', 'kirki-ecommerce');
      }

      return this.entries.length > 1
        ? sprintf(__('Review your order %s', 'kirki-ecommerce'), this.orderNumber)
        : __('Write a review', 'kirki-ecommerce');
    },

    get submitLabel(): string {
      if (this.reviewId) {
        return __('Save changes', 'kirki-ecommerce');
      }

      const count = Math.max(1, this.ratedEntries.length);

      return count === 1
        ? __('Submit review', 'kirki-ecommerce')
        : sprintf(_n('Submit %s review', 'Submit %s reviews', count, 'kirki-ecommerce'), count);
    },

    init() {
      const url = new URL(window.location.href);

      if (!url.searchParams.has('write_review')) {
        return;
      }

      url.searchParams.delete('write_review');
      window.history.replaceState(null, '', url);
      (this as any).$nextTick(() => {
        document.querySelector<HTMLElement>('[data-write-review]')?.click();
      });
    },

    ratingWord(rating: number): string {
      return ratingWords[rating];
    },

    open({ products, review = null, orderNumber = '' }: ReviewWindow) {
      this.entries = products.map((product) => ({
        product_id: product.id,
        product_title: product.title,
        image: product.image,
        rating: review?.rating ?? 0,
        hover: 0,
        title: review?.title ?? '',
        content: review?.content ?? '',
        error: '',
      }));
      this.reviewId = review?.id ?? 0;
      this.orderNumber = orderNumber;
      this.error = '';
      this.savedMessage = '';
      ((this as any).$root as HTMLDialogElement).showModal();
    },

    close() {
      ((this as any).$root as HTMLDialogElement).close();
    },

    // The server prints the stars, the list and the buttons, so a saved review needs a fresh page.
    handleClosed() {
      if (this.savedMessage) {
        window.location.reload();
      }
    },

    validate(): boolean {
      this.ratedEntries.forEach((entry) => {
        const length = entry.content.trim().length;
        entry.error =
          length > 0 && length < MIN_CONTENT_LENGTH
            ? sprintf(
              __('Write at least %s characters, or leave this empty.', 'kirki-ecommerce'),
              MIN_CONTENT_LENGTH,
            )
            : '';
      });

      return this.ratedEntries.every((entry) => !entry.error);
    },

    async submit() {
      if (this.isSaving || this.ratedEntries.length === 0 || !this.validate()) {
        return;
      }

      this.isSaving = true;
      this.error = '';

      try {
        const payload = reviewPayload(this.entries);

        if (this.reviewId) {
          const { rating, title, content } = payload[0];
          const { data } = await reviewsApi.update(this.reviewId, { rating, title, content });
          this.savedMessage =
            data.status === 'pending'
              ? __('Your changes are saved and wait for approval.', 'kirki-ecommerce')
              : __('Your changes are saved.', 'kirki-ecommerce');
        } else {
          this.savedMessage = (await reviewsApi.create(payload, this.hpUrl)).message;
        }
      } catch (error) {
        const { message, errors } = error as Error & { errors?: Record<string, string[]> };
        this.error = Object.values(errors ?? {}).flat()[0] ?? message;
      } finally {
        this.isSaving = false;
      }
    },
  };
}
