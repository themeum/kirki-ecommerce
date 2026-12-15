import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { z } from 'zod';

import { endpoints } from '@/config/endpoints';
import {
  ReviewListSchema,
  ReviewReplySchema,
  ReviewSummarySchema,
} from '@/features/reviews/schemas/catalog/review';
import { reviewKeys } from '@/features/reviews/services/query-keys';
import type { ReviewBulkAction, ReviewListFilter } from '@/features/reviews/types';
import { apiClient } from '@/libs/api';
import {
  parseData,
  parseMessage,
  parseResponse,
  toastMutationError,
  toastMutationSuccess,
} from '@/services/helpers';
import type { ListParams } from '@/types/list-state';

type BulkReviewVariables = {
  action: ReviewBulkAction;
  ids: number[];
  message?: string | null;
};

type SaveReviewReplyVariables = {
  id: number;
  replyId?: number;
  content: string;
  message?: string | null;
};

type DeleteReviewReplyVariables = {
  id: number;
  replyId: number;
  message?: string | null;
};

const getReviews = (params: ListParams<ReviewListFilter> = {}) =>
  apiClient
    .get(endpoints.REVIEWS, { params })
    .then((response) => parseData(ReviewListSchema, response));

const useReviewsQuery = (params: ListParams<ReviewListFilter> = {}) =>
  useQuery({
    queryKey: reviewKeys.list(params),
    queryFn: () => getReviews(params),
    placeholderData: keepPreviousData,
  });

const getReviewSummary = () =>
  apiClient
    .get(endpoints.REVIEWS_SUMMARY)
    .then((response) => parseData(ReviewSummarySchema, response));

const useReviewSummaryQuery = () =>
  useQuery({
    queryKey: reviewKeys.summary(),
    queryFn: getReviewSummary,
  });

const useInvalidateReviews = () => {
  const queryClient = useQueryClient();

  return () => queryClient.invalidateQueries({ queryKey: reviewKeys.all });
};

const bulkReviews = ({ action, ids }: BulkReviewVariables) =>
  apiClient
    .post(endpoints.REVIEWS_BULK, { action, ids })
    .then((response) => parseResponse(z.object({ affected: z.number() }), response));

const useBulkReviewMutation = () => {
  const invalidateReviews = useInvalidateReviews();

  return useMutation({
    mutationFn: bulkReviews,
    onSuccess(response, { message }) {
      if (message !== null) {
        toastMutationSuccess(message || response.message);
      }
      void invalidateReviews();
    },
    onError(error) {
      toastMutationError(error);
    },
  });
};

const saveReviewReply = ({ id, replyId, content }: SaveReviewReplyVariables) =>
  (replyId
    ? apiClient.put(endpoints.REVIEW_REPLY(id, replyId), { content })
    : apiClient.post(endpoints.REVIEW_REPLIES(id), { content })
  ).then((response) => parseResponse(ReviewReplySchema, response));

const useSaveReviewReplyMutation = () => {
  const invalidateReviews = useInvalidateReviews();

  return useMutation({
    mutationFn: saveReviewReply,
    onSuccess(response, { message }) {
      if (message !== null) {
        toastMutationSuccess(message || response.message);
      }
      void invalidateReviews();
    },
    onError(error) {
      toastMutationError(error);
    },
  });
};

const deleteReviewReply = ({ id, replyId }: DeleteReviewReplyVariables) =>
  apiClient.delete(endpoints.REVIEW_REPLY(id, replyId)).then((response) => parseMessage(response));

const useDeleteReviewReplyMutation = () => {
  const invalidateReviews = useInvalidateReviews();

  return useMutation({
    mutationFn: deleteReviewReply,
    onSuccess(response, { message }) {
      if (message !== null) {
        toastMutationSuccess(message || response.message);
      }
      void invalidateReviews();
    },
    onError(error) {
      toastMutationError(error);
    },
  });
};

export {
  useBulkReviewMutation,
  useDeleteReviewReplyMutation,
  useReviewsQuery,
  useReviewSummaryQuery,
  useSaveReviewReplyMutation,
};
