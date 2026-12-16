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

export const reviewsApi = {
  getRows(productId: number, params: Record<string, string | number>): Promise<ReviewRowsResponse> {
    return apiRequest<ReviewRowsResponse>(ENDPOINTS.products.reviews(productId), {
      params: { ...params, format: 'html' },
    });
  },

  create(reviews: ReviewEntry[], hpUrl: string): Promise<ReviewResponse<OwnReview[]>> {
    return apiRequest<ReviewResponse<OwnReview[]>>(ENDPOINTS.account.reviews, {
      method: 'POST',
      body: { reviews, hp_url: hpUrl },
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

  updateEmailPreference(
    userId: number,
    token: string,
    isSubscribed: boolean,
  ): Promise<ReviewResponse<{ is_subscribed: boolean }>> {
    return apiRequest<ReviewResponse<{ is_subscribed: boolean }>>(ENDPOINTS.reviewEmailPreference, {
      method: 'POST',
      body: { user_id: userId, token, is_subscribed: isSubscribed },
    });
  },
};
