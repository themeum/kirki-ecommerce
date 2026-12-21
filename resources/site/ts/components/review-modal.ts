/**
 * Alpine component: reviewModal
 * The window where a customer writes or changes reviews, for one product or for the products of an order.
 * The component root is a <dialog>, which keeps the focus inside and closes with Escape.
 */

import type { OwnReview, ReviewEntry } from '../api/reviews';
import { reviewsApi } from '../api/reviews';
import { toastManager } from '../services/toast/runtime';

const MIN_CONTENT_LENGTH = 20;
// Keeps the saved message through the reload, so that the fresh page shows it as a toast.
export const SAVED_MESSAGE_KEY = 'kecom-review-saved';

/** The delivered purchase behind a review; null when the customer did not receive the product. */
type ReviewPurchase = {
  order_number: string;
  delivered_on: string | null;
  variant: string | null;
};

type ReviewProduct = {
  id: number;
  title: string;
  image: string;
  purchase?: ReviewPurchase | null;
  review?: Pick<OwnReview, 'id' | 'rating' | 'title' | 'content'> | null;
};

/** The products of one window all have a review to change, or all wait for a new one. */
export type ReviewWindow = {
  products: ReviewProduct[];
  orderNumber?: string;
};

type ReviewFormEntry = {
  review_id: number;
  product_id: number;
  product_title: string;
  image: string;
  purchase: ReviewPurchase | null;
  rating: number;
  hover: number;
  title: string;
  content: string;
  error: string;
};

/** The delivery date and order number of a purchase, for example "Delivered 12 Dec 2026 · Order #1815". */
export function purchaseLine({ order_number, delivered_on }: ReviewPurchase): string {
  const { __, sprintf } = window.wp.i18n;
  /* translators: %s: order number */
  const order = sprintf(__('Order %s', 'kirki-ecommerce'), order_number);

  /* translators: %s: delivery date */
  return delivered_on ? `${sprintf(__('Delivered %s', 'kirki-ecommerce'), delivered_on)} · ${order}` : order;
}

/** The error for a review text, or '' when it is empty or long enough. */
export function reviewContentError(content: string): string {
  const { __, sprintf } = window.wp.i18n;
  const length = content.trim().length;

  return length > 0 && length < MIN_CONTENT_LENGTH
    ? sprintf(
        __('Write at least %s characters, or leave this empty.', 'kirki-ecommerce'),
        MIN_CONTENT_LENGTH,
      )
    : '';
}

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
    orderNumber: '',
    website: '',
    isSaving: false,
    isChanged: false,
    error: '',

    get isEditing(): boolean {
      return Boolean(this.entries[0]?.review_id);
    },

    get ratedEntries(): ReviewFormEntry[] {
      return this.entries.filter((entry) => entry.rating > 0);
    },

    get heading(): string {
      if (this.isEditing) {
        return _n('Edit your review', 'Edit your reviews', this.entries.length, 'kirki-ecommerce');
      }

      return this.entries.length > 1
        ? sprintf(__('Review your order %s', 'kirki-ecommerce'), this.orderNumber)
        : __('Write a review', 'kirki-ecommerce');
    },

    get submitLabel(): string {
      if (this.isEditing) {
        return __('Save changes', 'kirki-ecommerce');
      }

      const count = Math.max(1, this.ratedEntries.length);

      return count === 1
        ? __('Submit review', 'kirki-ecommerce')
        : sprintf(_n('Submit %s review', 'Submit %s reviews', count, 'kirki-ecommerce'), count);
    },

    init() {
      const savedMessage = window.sessionStorage.getItem(SAVED_MESSAGE_KEY);

      if (savedMessage) {
        window.sessionStorage.removeItem(SAVED_MESSAGE_KEY);
        toastManager.success(savedMessage);
      }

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

    purchaseLine,

    open({ products, orderNumber = '' }: ReviewWindow) {
      this.entries = products.map(({ review, ...product }) => ({
        review_id: review?.id ?? 0,
        product_id: product.id,
        product_title: product.title,
        image: product.image,
        purchase: product.purchase ?? null,
        rating: review?.rating ?? 0,
        hover: 0,
        title: review?.title ?? '',
        content: review?.content ?? '',
        error: '',
      }));
      this.orderNumber = orderNumber;
      this.error = '';
      this.isChanged = false;
      ((this as any).$root as HTMLDialogElement).showModal();
    },

    close() {
      ((this as any).$root as HTMLDialogElement).close();
    },

    // The server prints the stars, the list and the buttons, so a saved review needs a fresh page.
    handleClosed() {
      if (this.isChanged) {
        window.location.reload();
      }
    },

    validate(): boolean {
      this.ratedEntries.forEach((entry) => {
        entry.error = reviewContentError(entry.content);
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
        let message: string;

        if (this.isEditing) {
          let isPending = false;

          for (const [index, { rating, title, content }] of payload.entries()) {
            const { data } = await reviewsApi.update(this.entries[index].review_id, {
              rating,
              title,
              content,
            });
            this.isChanged = true;
            isPending = isPending || data.status === 'pending';
          }

          message = isPending
            ? __('Your changes are saved and wait for approval.', 'kirki-ecommerce')
            : __('Your changes are saved.', 'kirki-ecommerce');
        } else {
          message = (await reviewsApi.create(payload, this.website)).message;
          this.isChanged = true;
        }

        window.sessionStorage.setItem(SAVED_MESSAGE_KEY, message);
        this.close();
      } catch (error) {
        const { message, errors } = error as Error & { errors?: Record<string, string[]> };
        this.error = Object.values(errors ?? {}).flat()[0] ?? message;
      } finally {
        this.isSaving = false;
      }
    },
  };
}
