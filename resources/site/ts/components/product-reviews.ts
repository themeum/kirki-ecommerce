/**
 * Alpine components: productReviews and ownReview
 * productReviews loads more rows of the Customer Reviews section, most recent first.
 * ownReview runs the inline edit, delete and reply forms of the visitor's own review.
 * Rows and replies come from the server as HTML, with the same views that printed the page.
 */

import type { OwnReview } from '../api/reviews';
import { reviewsApi } from '../api/reviews';
import { toastManager } from '../services/toast/runtime';
import type { ReviewWindow } from './review-modal';
import { reviewContentError, SAVED_MESSAGE_KEY } from './review-modal';

type ProductReviewsConfig = {
  productId: number;
  pageSize: number;
  total: number;
  hasMore: boolean;
  hasOwn: boolean;
  reviewWindow: ReviewWindow;
};

type OwnReviewMode = 'view' | 'edit' | 'delete' | 'reply' | 'reply-edit' | 'reply-delete';

export const LIST_PARAMS = { sort_by: 'created_at', sort_order: 'desc' };

export function productReviews(config: ProductReviewsConfig) {
  const { __, sprintf } = window.wp.i18n;

  return {
    page: 1,
    total: config.total,
    hasMore: config.hasMore,
    isLoading: false,

    get showingText(): string {
      const shown = Math.min(this.page * config.pageSize, this.total);

      return config.hasOwn
        ? sprintf(__('Showing %1$s of %2$s other reviews', 'kirki-ecommerce'), shown, this.total)
        : sprintf(__('Showing %1$s of %2$s reviews', 'kirki-ecommerce'), shown, this.total);
    },

    async loadMore() {
      if (this.isLoading) {
        return;
      }

      this.isLoading = true;

      try {
        const page = this.page + 1;
        const params = { ...LIST_PARAMS, page, limit: config.pageSize };
        const { reviews } = (await reviewsApi.getRows(config.productId, params)).data;

        ((this as any).$refs.list as HTMLElement).insertAdjacentHTML('beforeend', reviews.results);
        this.page = page;
        this.total = reviews.total;
        this.hasMore = reviews.has_more_pages;
      } catch {
        toastManager.error(__('Reviews could not be loaded. Please try again.', 'kirki-ecommerce'));
      } finally {
        this.isLoading = false;
      }
    },

    openWindow() {
      (this as any).$dispatch('kecom-review-open', config.reviewWindow);
    },
  };
}

export function ownReview(review: Pick<OwnReview, 'id' | 'rating' | 'title' | 'content'>) {
  const { __ } = window.wp.i18n;

  return {
    mode: 'view' as OwnReviewMode,
    rating: review.rating,
    hover: 0,
    title: review.title ?? '',
    content: review.content ?? '',
    contentError: '',
    replyDraft: '',
    editingReplyId: 0,
    confirmReplyId: 0,
    error: '',
    isSaving: false,

    /** Only one inline form is open at a time; opening one closes the others. */
    openForm(mode: OwnReviewMode) {
      this.closeForms();
      this.mode = mode;
    },

    closeForms() {
      Object.assign(this, {
        mode: 'view',
        rating: review.rating,
        hover: 0,
        title: review.title ?? '',
        content: review.content ?? '',
        contentError: '',
        replyDraft: '',
        editingReplyId: 0,
        confirmReplyId: 0,
        error: '',
      });
    },

    editReply(replyId: number, text: string) {
      this.openForm('reply-edit');
      this.editingReplyId = replyId;
      this.replyDraft = text;
    },

    askDeleteReply(replyId: number) {
      this.openForm('reply-delete');
      this.confirmReplyId = replyId;
    },

    async saveReview() {
      this.contentError = reviewContentError(this.content);

      if (this.isSaving || this.rating < 1 || this.contentError) {
        return;
      }

      this.isSaving = true;
      this.error = '';

      try {
        const { data } = await reviewsApi.update(review.id, {
          rating: this.rating,
          title: this.title.trim() || null,
          content: this.content.trim() || null,
        });
        const message =
          data.status === 'pending'
            ? __('Your changes are saved and wait for approval.', 'kirki-ecommerce')
            : __('Your changes are saved.', 'kirki-ecommerce');

        // The status, the summary and the bars can change, so the page loads again and shows the message.
        window.sessionStorage.setItem(SAVED_MESSAGE_KEY, message);
        window.location.reload();
      } catch (error) {
        this.error = (error as Error).message;
        this.isSaving = false;
      }
    },

    async deleteReview() {
      if (this.isSaving) {
        return;
      }

      this.isSaving = true;
      this.error = '';

      try {
        await reviewsApi.delete(review.id);
        window.location.reload();
      } catch (error) {
        this.error = (error as Error).message;
        this.isSaving = false;
      }
    },

    async saveReply() {
      const content = this.replyDraft.trim();

      if (this.isSaving || content === '') {
        return;
      }

      this.isSaving = true;
      this.error = '';

      try {
        if (this.editingReplyId) {
          const { data } = await reviewsApi.updateReply(review.id, this.editingReplyId, content);
          replyNode(this.editingReplyId)?.replaceWith(htmlToNode(data.html));
        } else {
          const { data } = await reviewsApi.createReply(review.id, content);
          ((this as any).$refs.replies as HTMLElement).insertAdjacentHTML('beforeend', data.html);
        }

        this.closeForms();
      } catch (error) {
        this.error = (error as Error).message;
      } finally {
        this.isSaving = false;
      }
    },

    async deleteReply(replyId: number) {
      if (this.isSaving) {
        return;
      }

      this.isSaving = true;
      this.error = '';

      try {
        await reviewsApi.deleteReply(review.id, replyId);
        replyNode(replyId)?.remove();
        this.closeForms();
      } catch (error) {
        this.error = (error as Error).message;
      } finally {
        this.isSaving = false;
      }
    },
  };
}

function replyNode(replyId: number): HTMLElement | null {
  return document.getElementById(`kecom-review-reply-${replyId}`);
}

function htmlToNode(html: string): Node {
  const template = document.createElement('template');
  template.innerHTML = html.trim();

  return template.content;
}
