/**
 * Product reviews API
 */

import { apiRequest } from './client';
import { ENDPOINTS } from './endpoints';

export type ReviewFields = {
  rating: number;
  title: string | null;
  content: string | null;
};

export type ReviewEntry = ReviewFields & { product_id: number };

export type OwnReview = ReviewFields & { id: number; status: string };

type ReviewRowsResponse = {
  data: {
    reviews: {
      results: string;
      total: number;
      has_more_pages: boolean;
    };
  };
};

type ReviewResponse<T> = { data: T; message: string };

/** A customer reply and its HTML, rendered as the review author sees it. */
export type ReplyResult = {
  reply: {
    id: number;
    content: string;
    author_type: 'store' | 'customer';
    author_name: string;
    created_at: string;
  };
  html: string;
};

export const reviewsApi = {
  getRows(productId: number, params: Record<string, string | number>): Promise<ReviewRowsResponse> {
    return apiRequest<ReviewRowsResponse>(ENDPOINTS.products.reviews(productId), {
      params: { ...params, format: 'html' },
    });
  },

  create(reviews: ReviewEntry[], website: string): Promise<ReviewResponse<OwnReview[]>> {
    return apiRequest<ReviewResponse<OwnReview[]>>(ENDPOINTS.account.reviews, {
      method: 'POST',
      body: { reviews, website },
    });
  },

  update(id: number, review: ReviewFields): Promise<ReviewResponse<OwnReview>> {
    return apiRequest<ReviewResponse<OwnReview>>(ENDPOINTS.account.reviewSingle(id), {
      method: 'PUT',
      body: review,
    });
  },

  delete(id: number): Promise<ReviewResponse<boolean>> {
    return apiRequest<ReviewResponse<boolean>>(ENDPOINTS.account.reviewSingle(id), {
      method: 'DELETE',
    });
  },

  createReply(reviewId: number, content: string): Promise<ReviewResponse<ReplyResult>> {
    return apiRequest<ReviewResponse<ReplyResult>>(ENDPOINTS.account.reviewReplies(reviewId), {
      method: 'POST',
      body: { content },
    });
  },

  updateReply(
    reviewId: number,
    replyId: number,
    content: string,
  ): Promise<ReviewResponse<ReplyResult>> {
    return apiRequest<ReviewResponse<ReplyResult>>(
      ENDPOINTS.account.reviewReply(reviewId, replyId),
      {
        method: 'PUT',
        body: { content },
      },
    );
  },

  deleteReply(reviewId: number, replyId: number): Promise<ReviewResponse<boolean>> {
    return apiRequest<ReviewResponse<boolean>>(ENDPOINTS.account.reviewReply(reviewId, replyId), {
      method: 'DELETE',
    });
  },
};
